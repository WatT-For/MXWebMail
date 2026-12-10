<?php
declare(strict_types=1);

namespace MXWebMail\Service;
use MXWebMail\Application\App;
use MXWebMail\Locale\Translates;
use MXWebMail\UserFacingException;

/**
 * Construction du Mime\Message d'envoi/brouillon - extrait de
 * ComposeController (O3) : port exact, la lecture Request est remplacée
 * par un tableau d'entrée normalisé fourni par le contrôleur. Clés
 * attendues : from, to, cc, bcc, subject, inReplyTo, references, html,
 * plain (string castées) ; priority, mdn (brutes, comparaisons strictes) ;
 * attachments (array - tokens string ou références {folder, uid, part?,
 * eml?}). Retourne null si ni html ni plain (logique brouillon vs envoi
 * tranchée par le contrôleur).
 */
final class ComposeMessageBuilder
{
	use Translates;

	public function __construct(private App $app) {}

	public function build(array $in): ?\MailSo\Mime\Message
	{
		$message = new \MailSo\Mime\Message();
		$message->DoesNotAddDefaultXMailer();
		try {
			$message->SetFrom(\MailSo\Mime\Email::Parse((string) $in['from']));
		} catch (\ValueError) {
			throw new UserFacingException($this->t('errors.invalid_value', ['key' => 'from']), 400, jsonCode: 'validation');
		}
		// L'expéditeur doit être l'adresse du compte ou une identité déclarée :
		// sans contrôle serveur, un client pourrait usurper n'importe quel From.
		$fromEmail = strtolower($message->GetFrom()?->GetEmail(true) ?? '');
		// GetEmail(true) décode l'IDN : les deux formes (stockée brute et
		// UTF-8) sont admises - une identité saisie en punycode doit matcher.
		$allowedFrom = [];
		$identity = null;
		foreach ($this->app->identities()->allForUser($this->app->sessionUserId()) as $i) {
			$ie = strtolower((string) $i['email']);
			$iu = strtolower(\MXWebMailLib\IDN::emailToUtf8((string) $i['email']));
			$allowedFrom[] = $ie;
			$allowedFrom[] = $iu;
			if ($identity === null && in_array($fromEmail, [$ie, $iu], true)) {
				$identity = $i;
			}
		}
		$allowedFrom[] = strtolower($this->app->sessionEmail());
		$allowedFrom[] = strtolower(\MXWebMailLib\IDN::emailToUtf8($this->app->sessionEmail()));
		if ($fromEmail === '' || !in_array($fromEmail, $allowedFrom, true)) {
			throw new UserFacingException($this->t('errors.from_denied'), 403, jsonCode: 'forbidden');
		}
		// Champs de l'identité appliqués : nom affiché du From et Reply-To.
		if ($identity) {
			$idName = str_replace(["\r", "\n"], ' ', trim((string) ($identity['name'] ?? '')));
			if ($idName !== '') {
				$message->SetFrom(new \MailSo\Mime\Email(
					$message->GetFrom()->GetEmail(), $idName));
			}
			$idReplyTo = trim((string) ($identity['reply_to'] ?? ''));
			if ($idReplyTo !== '') {
				$rt = new \MailSo\Mime\EmailCollection($idReplyTo);
				if ($rt->count()) {
					$message->SetReplyTo($rt);
				}
			}
		}
		// Parse strict : le parseur de collection ignore silencieusement les
		// segments invalides - sans contrôle, "a@b.com, mauvaise" partirait à
		// a@b.com en laissant croire que "mauvaise" était destinataire.
		[$oTo, $badTo] = \MailSo\Mime\EmailCollection::ParseStrict((string) $in['to']);
		[$oCc, $badCc] = \MailSo\Mime\EmailCollection::ParseStrict((string) $in['cc']);
		[$oBcc, $badBcc] = \MailSo\Mime\EmailCollection::ParseStrict((string) $in['bcc']);
		$rejected = array_merge($badTo, $badCc, $badBcc);
		// ParseStrict ne rejette que les ValueError francs : les segments
		// parsables mais invalides ("pasuneadresse", "a@@b") passent. La
		// frontière d'émission exige une vraie adresse - même contrôle qu'à
		// la création des identités (IDN admis via sa forme ASCII).
		foreach ([$oTo, $oCc, $oBcc] as $oColl) {
			foreach ($oColl as $oE) {
				$sMail = (string) $oE->GetEmail(true);
				if (!filter_var(\MXWebMailLib\IDN::emailToAscii($sMail), FILTER_VALIDATE_EMAIL)) {
					$rejected[] = $sMail;
				}
			}
		}
		if ($rejected) {
			$rejected = array_values(array_unique($rejected));
			throw new UserFacingException($this->t('errors.bad_rcpt', ['list' => implode(', ', array_slice($rejected, 0, 5))]), 400);
		}
		$message->SetTo($oTo);
		$message->SetCc($oCc);
		// Le Bcc de l'identité est fusionné avec celui du formulaire, sans doublon
		// (un brouillon rouvert peut déjà contenir le Bcc d'identité).
		if ($identity && ($idBcc = trim((string) ($identity['bcc'] ?? ''))) !== '') {
			$aHave = array();
			foreach ($oBcc as $oE) { $aHave[] = strtolower($oE->GetEmail()); }
			foreach (new \MailSo\Mime\EmailCollection($idBcc) as $oE) {
				if (!\in_array(strtolower($oE->GetEmail()), $aHave, true)) {
					$oBcc->append($oE);
					$aHave[] = strtolower($oE->GetEmail());
				}
			}
		}
		$message->SetBcc($oBcc);
		// CR/LF neutralisés à la source : ces valeurs partent dans des
		// en-têtes MIME (Subject, In-Reply-To, References).
		$message->SetSubject(str_replace(["\r", "\n"], ' ', (string) $in['subject']));
		if ($in['priority'] === true || $in['priority'] === 'high') {
			$message->SetPriority(\MailSo\Mime\Enumerations\MessagePriority::HIGH);
		}
		// Accusé de réception (RFC 3798) : From validé, jamais l'input brut.
		// SetReadReceipt (pas AddByName) : seuls les en-têtes posés via les
		// setters dédiés/SetCustomHeader sont sérialisés dans le root part -
		// la collection Headers du message ne part jamais dans le flux.
		if ($in['mdn'] === true || $in['mdn'] === '1'
			|| $in['mdn'] === 1) {
			$message->SetReadReceipt($fromEmail);
		}
		$message->SetInReplyTo(str_replace(["\r", "\n"], '', (string) $in['inReplyTo']));
		$message->SetReferences(str_replace(["\r", "\n"], '', (string) $in['references']));
		$message->RegenerateMessageId(\MailSo\Smtp\SmtpClient::EhloHelper());

		$html = (string) $in['html'];
		$plain = (string) $in['plain'];
		// Le marqueur de position du curseur de signature ne doit jamais partir dans un mail
		$html = (string) preg_replace(
			'#<span[^>]*class="[^"]*mxwm-sig-caret[^"]*"[^>]*>.*?</span>#s', '', $html);
		// Sorties by-ref de BuildHtml : typées array, un null > TypeError.
		$foundCids = [];
		$foundData = [];
		$foundLoc = [];
		if ($html !== '') {
			// multipart/alternative : plain + html (quoted-printable)
			$alt = new \MailSo\Mime\Part();
			$alt->Headers->AddByName(\MailSo\Mime\Enumerations\Header::CONTENT_TYPE, 'multipart/alternative');
			$message->SubParts->append($alt);

			$html = \MailSo\Base\HtmlUtils::BuildHtml($html, $foundCids, $foundData, $foundLoc);
			$alt->addPlain($plain !== '' ? $plain : \MailSo\Base\HtmlUtils::ConvertHtmlToPlain($html));

			$htmlPart = new \MailSo\Mime\Part();
			$htmlPart->Headers->AddByName(\MailSo\Mime\Enumerations\Header::CONTENT_TYPE, 'text/html; charset=utf-8');
			$htmlPart->Headers->AddByName(\MailSo\Mime\Enumerations\Header::CONTENT_TRANSFER_ENCODING, 'quoted-printable');
			$htmlPart->Body = \MailSo\Base\StreamWrappers\Binary::CreateStream(
				\MailSo\Base\ResourceRegistry::CreateMemoryResourceFromString(
					preg_replace('/\\r?\\n/su', "\r\n", trim($html))
				),
				'convert.quoted-printable-encode'
			);
			$alt->SubParts->append($htmlPart);
		} elseif ($plain !== '') {
			$message->addPlain($plain);
		} else {
			return null;
		}

		// Pièces jointes : tokens tmp uploadés (string), ou références à une
		// PJ d'un message existant {folder, uid, part} - brouillon rouvert ou
		// transfert. Le nom/mime/cid sont résolus côté serveur (meta du
		// message), jamais depuis le client ; la limite totale est vérifiée
		// sur les tailles réelles.
		$attachLimit = (int) $this->app->config()->get('attachments_max_total', 25) * 1024 * 1024;
		$attachTotal = 0;
		$msgCache = [];
		foreach ($in['attachments'] as $att) {
			if (is_string($att)) {
				$this->attachTmpUpload($message, $att, $attachTotal, $attachLimit);
				continue;
			}
			if (!is_array($att)) {
				continue;
			}
			// Même garde que BaseController::noCrlf (key 'attachments') :
			// CR/LF termineraient la commande IMAP en cours sur le socket.
			$folder = (string) ($att['folder'] ?? '');
			if (strpbrk($folder, "\r\n") !== false) {
				throw new UserFacingException(
					$this->t('errors.invalid_value', ['key' => 'attachments']), 400, jsonCode: 'validation');
			}
			$uid = (int) ($att['uid'] ?? 0);
			if (!empty($att['eml'])) {
				$this->attachForwardEml($message, $folder, $uid, $msgCache,
					$attachTotal, $attachLimit);
				continue;
			}
			$this->attachPartRef($message, $folder, $uid,
				(string) ($att['part'] ?? ''), $msgCache, $attachTotal, $attachLimit);
		}
		// <img src="data:…"> réécrites en "cid:hash" par BuildHtml : chaque
		// data-URI devient une PJ inline liée (multipart/related), sinon le
		// cid resterait orphelin chez le destinataire - image cassée.
		$imgIdx = 0;
		foreach ($foundData as $hash => $dataUrl) {
			if (!preg_match('#^data:([^;,]+)((?:;[^;,]*)*),(.*)$#is', (string) $dataUrl, $m)
				|| !str_starts_with(strtolower($m[1]), 'image/')) {
				continue;
			}
			$raw = stripos($m[2], ';base64') !== false
				? base64_decode((string) preg_replace('/\s+/', '', $m[3]), true)
				: rawurldecode($m[3]);
			if (!is_string($raw) || $raw === '') {
				continue;
			}
			$this->attachBudget($attachTotal, strlen($raw), $attachLimit);
			$stream = fopen('php://temp', 'w+b');
			if (!is_resource($stream)) {
				continue;
			}
			fwrite($stream, $raw);
			rewind($stream);
			$ext = strtolower((string) preg_replace('/[^a-z0-9]/i', '',
				substr($m[1], strpos($m[1], '/') + 1))) ?: 'bin';
			$message->Attachments()->append(
				new \MailSo\Mime\Attachment(
					$stream, 'image_' . (++$imgIdx) . '.' . $ext, strlen($raw),
					true, true, '<' . $hash . '>', [], '', strtolower(trim($m[1])))
			);
		}
		return $message;
	}

	/**
	 * Budget PJ total : cumule $total avec $size et jette 400 si la limite
	 * saute (même contrat dans les 4 branches d'attachement de build).
	 */
	private function attachBudget(int &$total, int $size, int $limit): void
	{
		$total += $size;
		if ($total > $limit) {
			throw new UserFacingException($this->t('errors.attachments_too_big',
					['mb' => (int) ($limit / 1048576)]), 400);
		}
	}

	/**
	 * Meta du message source d'une PJ référencée, mise en cache par
	 * folder+uid : un brouillon/transfert peut référencer plusieurs PJ
	 * du même message - un seul fetch IMAP.
	 */
	private function messageCached(array &$cache, string $folder, int $uid): ?array
	{
		$key = $folder . "\0" . $uid;
		if (!array_key_exists($key, $cache)) {
			$cache[$key] = $this->app->mail()->message($folder, $uid);
		}
		return $cache[$key];
	}

	/**
	 * mimeStream copié dans php://temp : le flux IMAP ne survit pas au
	 * fetch et Attachment re-stream depuis le début (rewind exigé).
	 * @return resource
	 */
	private function mimeStreamToTemp(string $folder, int $uid, string $part): mixed
	{
		$stream = null;
		$ok = $this->app->mail()->mimeStream($folder, $uid, $part,
			function ($r) use (&$stream) {
				$stream = fopen('php://temp', 'w+b');
				stream_copy_to_stream($r, $stream);
				rewind($stream);
			});
		if (!$ok || !is_resource($stream)) {
			throw new UserFacingException($this->t('errors.attachment_missing'), 400);
		}
		return $stream;
	}

	/**
	 * PJ d'un token tmp uploadé (entrée string) : le token est vérifié
	 * côté serveur, le fichier budgeté puis attaché.
	 */
	private function attachTmpUpload(\MailSo\Mime\Message $message, string $token,
		int &$total, int $limit): void
	{
		$tmp = $this->app->tmpUploads()->resolve($token);
		// Token inconnu ou fichier purgé (24 h) : refus explicite -
		// un "continue" enverrait le message sans la PJ affichée.
		if (!$tmp || !is_file($tmp['path'])) {
			throw new UserFacingException($this->t('errors.attachment_missing'), 400);
		}
		$size = filesize($tmp['path']);
		$this->attachBudget($total, (int) $size, $limit);
		$mime = \MXWebMailLib\File\MimeType::fromFilename($tmp['name'])
			?? 'application/octet-stream';
		$message->Attachments()->append(new \MailSo\Mime\Attachment(
			fopen($tmp['path'], 'rb'), $tmp['name'], $size, false, false, '',
			[], '', $mime));
	}

	/**
	 * Transfert en pièce jointe (att['eml']) : le message source complet
	 * est attaché en message/rfc822, nom = sujet côté serveur.
	 */
	private function attachForwardEml(\MailSo\Mime\Message $message, string $folder,
		int $uid, array &$msgCache, int &$total, int $limit): void
	{
		if ($folder === '' || $uid <= 0) {
			throw new UserFacingException($this->t('errors.attachment_missing'), 400);
		}
		$src = $this->messageCached($msgCache, $folder, $uid);
		if (!$src) {
			throw new UserFacingException($this->t('errors.attachment_missing'), 400);
		}
		$stream = $this->mimeStreamToTemp($folder, $uid, '');
		$size = fstat($stream)['size'] ?? 0;
		$this->attachBudget($total, (int) $size, $limit);
		$fname = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\:*?"<>|]/', '',
			(string) ($src['subject'] ?? '')));
		$message->Attachments()->append(new \MailSo\Mime\Attachment(
			$stream, ($fname !== '' ? $fname : 'message') . '.eml', $size,
			false, false, '', [], '', 'message/rfc822'));
	}

	/**
	 * PJ référencée dans un message existant (att['part'], ex. brouillon
	 * rouvert) : nom/mime/cid résolus côté serveur depuis la meta du
	 * message, jamais depuis le client.
	 */
	private function attachPartRef(\MailSo\Mime\Message $message, string $folder,
		int $uid, string $partId, array &$msgCache, int &$total, int $limit): void
	{
		// folder vide > message('') lèverait une exception non mappée (500)
		if ($folder === '' || $uid <= 0 || !preg_match('/^\d+(\.\d+)*$/', $partId)) {
			throw new UserFacingException($this->t('errors.attachment_missing'), 400);
		}
		$meta = null;
		foreach ($this->messageCached($msgCache, $folder, $uid)['attachments'] ?? [] as $a) {
			if ($a['mimeIndex'] === $partId) { $meta = $a; break; }
		}
		if (!$meta) {
			throw new UserFacingException($this->t('errors.attachment_missing'), 400);
		}
		$stream = $this->mimeStreamToTemp($folder, $uid, $partId);
		$size = fstat($stream)['size'] ?? 0;
		$this->attachBudget($total, (int) $size, $limit);
		// PJ inline à cid > linked : le multipart/related est recréé à
		// la sérialisation et les <img src="cid:"> du corps restent
		// fonctionnels à la re-sauvegarde.
		$cid = (string) ($meta['cid'] ?? '');
		$message->Attachments()->append(new \MailSo\Mime\Attachment(
			$stream, $meta['name'], $size, (bool) $meta['isInline'],
			$cid !== '', $cid, [], (string) ($meta['location'] ?? ''),
			(string) $meta['mime']));
	}
}
