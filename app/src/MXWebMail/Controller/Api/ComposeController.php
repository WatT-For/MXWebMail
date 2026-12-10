<?php
declare(strict_types=1);

namespace MXWebMail\Controller\Api;
use MXWebMail\Files;
use MXWebMail\Http\JsonResponse;
use MXWebMail\Http\Request;
use MXWebMail\UserFacingException;

final class ComposeController extends BaseController
{
	public function composeSend(Request $request): JsonResponse
	{
		$this->requireWrite();
		$message = $this->app->composeBuilder()->build($this->composeInput($request));
		if (!$message) {
			throw new UserFacingException($this->t('errors.empty_body'), jsonCode: 'empty');
		}
		// Le cumul To+Cc+Bcc est la référence - SMTP envoie à GetRcpt() :
		// exiger un To explicite refuserait un envoi Cc/Cci-seul pourtant valide.
		if (!count($message->GetRcpt())) {
			throw new UserFacingException($this->t('errors.no_rcpt'), jsonCode: 'no_rcpt');
		}
		$this->app->mail()->send($message);
		// Marque le message d'origine \Answered - non bloquant (l'envoi a
		// réussi, un échec de marquage ne doit pas faire échouer la réponse).
		$replyUid = (int) $request->input('replyUid', 0);
		$replyFolder = $this->noCrlf((string) $request->input('replyFolder', ''), 'replyFolder');
		if ($replyUid > 0 && $replyFolder !== '') {
			try {
				$this->app->mail()->flags($replyFolder, $replyUid, '\Answered', true);
			} catch (\Throwable $e) {
				$this->app->log('warning', 'Marquage \\Answered échoué: ' . $e->getMessage());
			}
		}
		// Marque le(s) message(s) d'origine $Forwarded - non bloquant.
		// Cas simple (forwardUid/Folder) et multi-transfert (forwardItems)
		// alimentent la même table, un UID STORE par dossier via flagsMany.
		$fwdTargets = [];
		$fwdUid = (int) $request->input('forwardUid', 0);
		$fwdFolder = $this->noCrlf((string) $request->input('forwardFolder', ''), 'forwardFolder');
		$fwdTotal = 0;
		if ($fwdUid > 0 && $fwdFolder !== '') { $fwdTargets[$fwdFolder][] = $fwdUid; $fwdTotal = 1; }
		foreach ((array) $request->input('forwardItems', []) as $it) {
			// Cap strict 50, testé avant l'ajout : le total (forwardUid simple +
			// forwardItems) ne dépasse jamais 50 ; un item malformé ne consomme
			// pas le budget.
			if ($fwdTotal >= 50) { break; }
			$f = is_array($it) ? $this->noCrlf((string) ($it['folder'] ?? ''), 'forwardItems') : '';
			$u = (int) ($it['uid'] ?? 0);
			if ($f !== '' && $u > 0) { $fwdTargets[$f][] = $u; $fwdTotal++; }
		}
		foreach ($fwdTargets as $f => $uids) {
			try {
				$this->app->mail()->flagsMany($f, array_unique($uids), '$Forwarded', true);
			} catch (\Throwable $e) {
				$this->app->log('warning', 'Marquage $Forwarded echoue: ' . $e->getMessage());
			}
		}
		// Libère les streams des PJ (fopen dans le builder) : unlink
		// impossible sous Windows tant que $message vit.
		$rcpts = array_merge(
			(array) ($message->GetTo() ?? []),
			(array) ($message->GetCc() ?? []),
			(array) ($message->GetBcc() ?? []));
		unset($message);
		$this->app->tmpUploads()->cleanup((array) $request->input('attachments', []));
		// Brouillon rouvert puis envoyé : il est consommé. Non bloquant -
		// l'envoi a réussi, un échec de suppression ne doit pas faire
		// échouer la réponse.
		if (($ref = $this->draftRef($request)) !== null) {
			try {
				$this->app->mail()->deletePermanent($ref[0], $ref[1]);
			} catch (\Throwable $e) {
				$this->app->log('warning', 'Suppression brouillon consommé échouée: ' . $e->getMessage());
			}
		}

		// Fréquence des destinataires pour l'autocomplete contacts
		$autosave = $this->userSettings($this->app->sessionUserId())['contacts_autosave'] ?? true;
		if (!$autosave || !$this->app->config()->get('contacts_enable', true)) {
			return JsonResponse::ok();
		}
		// Dédup par adresse : même destinataire en To+Cc > une seule écriture.
		$seen = [];
		foreach ($rcpts as $rcpt) {
			$email = $rcpt->GetEmail(true);
			$k = strtolower($email);
			if ($email === '' || isset($seen[$k])) {
				continue;
			}
			$seen[$k] = true;
			try {
				$this->app->contacts()->touchRecipient(
					$this->app->sessionUserId(), $email, $rcpt->GetDisplayName());
			} catch (\Throwable $e) {
				$this->app->log('warning', 'Autosave contact échoué : ' . $e->getMessage());
			}
		}
		return JsonResponse::ok();
	}

	public function composeUpload(Request $request): JsonResponse
	{
		$this->requireWrite();
		if (empty($request->files['file'])) {
			throw new UserFacingException($this->t('errors.no_file'), jsonCode: 'no_file');
		}
		// La borne effective est le min des deux limites : un fichier qui
		// dépasserait le total autorisé par message ne pourrait jamais partir.
		$maxSize = min(
			(int) $this->app->config()->get('attachment_max_size', 25),
			(int) $this->app->config()->get('attachments_max_total', 25)
		) * 1024 * 1024;
		$f = $this->requireUpload($request, 'file', $maxSize);
		// Stockage tmp délégué au service : purge opportuniste, nom assaini,
		// hook attachment.upload (scan AV), sidecar .meta propriétaire.
		$created = $this->app->tmpUploads()->create($f['tmp_name'], (string) $f['name']);
		return JsonResponse::ok(['token' => $created['token'], 'name' => $created['name'], 'size' => $f['size']]);
	}

	/**
	 * Supprime une PJ temporaire (icône × de la modale compose, PJ
	 * abandonnées au reset). Idempotent : token absent/inconnu > ok quand
	 * même, le client enchaîne des deletes de fichiers déjà partis.
	 */
	public function composeUploadDelete(Request $request): JsonResponse
	{
		$this->requireWrite();
		$this->app->tmpUploads()->delete((string) $request->params['token']);
		return JsonResponse::ok();
	}

	public function composeSaveDraft(Request $request): JsonResponse
	{
		$this->requireWrite();
		// Un brouillon n'exige qu'un corps (sujet optionnel, comme tout
		// webmail standard) - le builder retourne null sinon.
		$message = $this->app->composeBuilder()->build($this->composeInput($request));
		if (!$message) {
			throw new UserFacingException($this->t('errors.empty_body'), jsonCode: 'empty');
		}
		$drafts = $this->app->mail()->specialFolder('drafts');
		if ($drafts === null) {
			throw new UserFacingException($this->t('errors.folder_role_none', ['role' => 'drafts']), jsonCode: 'role_none');
		}
		// Brouillon d'une réponse : la cible du flag \Answered (posé à
		// l'envoi) est persistée dans le message via X-Draft-Info - en-tête
		// interne, jamais écrit pour un envoi réel (le builder ne l'ajoute pas).
		$replyUid = (int) $request->input('replyUid', 0);
		$replyFolder = $this->noCrlf((string) $request->input('replyFolder', ''), 'replyFolder');
		if ($replyUid > 0 && $replyFolder !== '') {
			// SetCustomHeader (pas AddByName) : seul aHeadersValue est
			// sérialisé dans le root part du message sauvegardé.
			$message->SetCustomHeader(
				\MailSo\Mime\Enumerations\Header::X_DRAFT_INFO,
				"type=reply;uid={$replyUid};folder=" . base64_encode($replyFolder));
		} elseif (($fwdUid = (int) $request->input('forwardUid', 0)) > 0
			&& ($fwdFolder = $this->noCrlf((string) $request->input('forwardFolder', ''), 'forwardFolder')) !== '') {
			// Brouillon d'un transfert simple : meme mecanisme, type=forward.
			// (Le multi-transfert ne persiste pas ses cibles - un seul
			// en-tete X-Draft-Info, limitation acceptee.)
			$message->SetCustomHeader(
				\MailSo\Mime\Enumerations\Header::X_DRAFT_INFO,
				"type=forward;uid={$fwdUid};folder=" . base64_encode($fwdFolder));
		}
		// Ré-enregistrement d'un brouillon ouvert : REPLACE dans le dossier
		// où il vit (RFC 8508 ou append+expunge ciblé), APPEND dans Drafts
		// sinon - plus de doublon à chaque "Brouillon".
		$ref = $this->draftRef($request);
		$uid = $this->app->mail()->replaceMessage(
			$message->ToString(), $ref ? $ref[0] : $drafts, $ref ? $ref[1] : 0,
			['\\Seen', '\\Draft']);
		unset($message); // libère les streams des PJ (fopen dans le builder)
		// Pas de cleanup des tmp ici : le client référence encore les PJ par
		// token pour les enregistrements suivants (autosave) et l'envoi - les
		// tmp sont purgés à l'envoi, à la suppression explicite ou après 24 h.
		return JsonResponse::ok(['uid' => $uid, 'folder' => $ref ? $ref[0] : $drafts]);
	}

	public function responses(Request $request): JsonResponse
	{
		$this->requireReadOnly();
		return JsonResponse::ok($this->cannedResponses($this->app->sessionUserId()));
	}

	public function responseSave(Request $request): JsonResponse
	{
		$this->requireWrite();
		$uid = $this->app->sessionUserId();
		$data = (array) $request->json();
		$id = (int) ($data['id'] ?? 0);
		$name = trim((string) ($data['name'] ?? ''));
		$body = (string) ($data['body'] ?? '');
		if ($name === '' || mb_strlen($name) > 100 || trim($body) === ''
			|| strlen($body) > 65536) {
			throw new UserFacingException($this->t('errors.invalid_value', ['key' => 'name']), 400, jsonCode: 'validation');
		}
		$list = $this->cannedResponses($uid);
		foreach ($list as $r) {
			if (strcasecmp((string) $r['name'], $name) === 0 && (int) $r['id'] !== $id) {
				throw new UserFacingException($this->t('errors.invalid_value', ['key' => 'name']), 400, jsonCode: 'duplicate');
			}
		}
		if ($id) {
			$found = false;
			foreach ($list as &$r) {
				if ((int) $r['id'] === $id) {
					$r = ['id' => $id, 'name' => $name, 'body' => $body];
					$found = true;
					break;
				}
			}
			unset($r);
			if (!$found) {
				throw new UserFacingException($this->t('errors.not_found'), 404, jsonCode: 'not_found');
			}
		} else {
			if (count($list) >= 50) {
				throw new UserFacingException($this->t('errors.invalid_value', ['key' => 'name']), 400, jsonCode: 'limit');
			}
			$id = max([0, ...array_map(fn($r) => (int) $r['id'], $list)]) + 1;
			$list[] = ['id' => $id, 'name' => $name, 'body' => $body];
		}
		$this->app->settings()->set($uid, 'canned_responses', array_values($list));
		return JsonResponse::ok(['id' => $id]);
	}

	public function responseDelete(Request $request): JsonResponse
	{
		$this->requireWrite();
		$uid = $this->app->sessionUserId();
		$id = (int) $request->params['id'];
		$list = array_values(array_filter($this->cannedResponses($uid),
			fn($r) => (int) $r['id'] !== $id));
		$this->app->settings()->set($uid, 'canned_responses', $list);
		return JsonResponse::ok();
	}

	/**
	 * Entrée normalisée du ComposeMessageBuilder : extraction unique des
	 * champs de la requête (le service ne dépend pas de HTTP). priority et
	 * mdn restent bruts - le builder les compare strictement (true/'high',
	 * true/'1'/1). attachments est passé tel quel : le service rejoue la
	 * validation CRLF des folders dans l'ordre d'origine.
	 */
	private function composeInput(Request $request): array
	{
		return [
			'from' => (string) $request->input('from', $this->app->sessionEmail()),
			'to' => (string) $request->input('to', ''),
			'cc' => (string) $request->input('cc', ''),
			'bcc' => (string) $request->input('bcc', ''),
			'subject' => (string) $request->input('subject', ''),
			'priority' => $request->input('priority'),
			'mdn' => $request->input('mdn'),
			'inReplyTo' => (string) $request->input('inReplyTo', ''),
			'references' => (string) $request->input('references', ''),
			'html' => (string) $request->input('html', ''),
			'plain' => (string) $request->input('plain', ''),
			'attachments' => (array) $request->input('attachments', []),
		];
	}

	private function cannedResponses(int $uid): array
	{
		$raw = $this->app->settings()->get($uid, 'canned_responses', []);
		return is_array($raw) ? array_values($raw)
			: (json_decode((string) $raw, true) ?: []);
	}

	/**
	 * Référence du brouillon à remplacer/consommer : [folder, uid] si la
	 * cible est bien un brouillon, null sinon. Entrée client - sans
	 * contrôle, une requête forgée pourrait remplacer ou purger un message
	 * arbitraire. Accepté directement dans le dossier Drafts ; ailleurs
	 * le message doit porter le flag \Draft.
	 */
	private function draftRef(Request $request): ?array
	{
		$uid = (int) $request->input('draftUid', 0);
		$folder = trim((string) $request->input('draftFolder', ''));
		if ($uid <= 0 || $folder === '') {
			return null;
		}
		$folder = $this->noCrlf($folder, 'draftFolder');
		if ($folder === $this->app->mail()->specialFolder('drafts')) {
			return [$folder, $uid];
		}
		try {
			$msg = $this->app->mail()->message($folder, $uid);
		} catch (\Throwable) {
			return null;
		}
		return ($msg && ($msg['isDraft'] ?? false)) ? [$folder, $uid] : null;
	}

}
