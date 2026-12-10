<?php
declare(strict_types=1);

namespace MXWebMail\Controller\Api;
use MXWebMail\Files;
use MXWebMail\Http\JsonResponse;
use MXWebMail\Http\Request;
use MXWebMail\Http\Response;
use MXWebMail\Service\EmlParser;
use MXWebMail\UserFacingException;




final class AttachmentsController extends BaseController
{
	public function attachment(Request $request): Response
	{
		$this->requireReadOnly();
		[$folder, $uid] = $this->messageRef($request);
		$mimeIndex = (string) $request->params['id'];
		$found = $this->attachmentFile($folder, $uid, $mimeIndex,
			(string) $request->input('uv', ''));
		if ($found === null) {
			return Response::notFound();
		}
		// Sans uv le corps vit dans un tmp jetable - supprimé après envoi.
		if (!empty($found['deleteAfter'])) {
			$tmp = $found['path'];
			register_shutdown_function(static function () use ($tmp) {
				@unlink($tmp);
			});
		}
		return $this->attachmentFileResponse($found['meta'], $found['path'],
			(bool) $request->input('download', true), $found['immutable']);
	}

	/**
	 * Aperçu JSON d'une PJ .eml (message/rfc822) : en-têtes + corps
	 * texte/html décodés + méta des PJ imbriquées. ?sub=a[.b] descend dans
	 * un .eml imbriqué (chaque indice pointe une PJ rfc822 du niveau courant).
	 */
	public function attachmentEml(Request $request): JsonResponse
	{
		$this->requireReadOnly();
		[$folder, $uid] = $this->messageRef($request);
		$mimeIndex = (string) $request->params['id'];
		$sub = (string) $request->input('sub', '');
		if ($sub !== '' && !preg_match('/^\d+(\.\d+)*$/', $sub)) {
			throw new UserFacingException($this->t('errors.invalid_value', ['key' => 'sub']), 400, jsonCode: 'invalid_value');
		}
		$found = $this->attachmentBody($folder, $uid, $mimeIndex,
			(string) $request->input('uv', ''), self::EML_PREVIEW_MAX);
		if (!$found) {
			throw new UserFacingException($this->t('errors.attachment_missing'), 404, jsonCode: 'not_found');
		}
		$meta = $found['meta'];
		if (strtolower((string) ($meta['mime'] ?? '')) !== 'message/rfc822'
			&& !preg_match('/\.eml$/i', (string) ($meta['name'] ?? ''))) {
			throw new UserFacingException($this->t('errors.invalid_value', ['key' => 'mime']), 400, jsonCode: 'invalid_value');
		}
		if (strlen($found['body']) > self::EML_PREVIEW_MAX) {
			throw new UserFacingException($this->t('errors.attachments_too_big',
					['mb' => (int) (self::EML_PREVIEW_MAX / 1048576)]), 413, jsonCode: 'too_big');
		}
		try {
			$root = \MailSo\Mime\Part::FromString($found['body']);
		} catch (\Throwable) {
			$root = null;
		}
		if (!$root) {
			throw new UserFacingException($this->t('errors.preview_failed'), 422, jsonCode: 'eml_parse');
		}
		$node = EmlParser::descend($root, $sub);
		if (!$node) {
			throw new UserFacingException($this->t('errors.invalid_value', ['key' => 'sub']), 400, jsonCode: 'invalid_value');
		}
		return JsonResponse::ok(EmlParser::toArray($node, $sub));
	}

	/**
	 * Stream d'une PJ imbriquée dans un .eml (n° {part} du noeud ?sub=) -
	 * téléchargement (download=1) ou image cid: (download=0). Mêmes en-têtes
	 * sandboxés que la PJ de premier niveau.
	 */
	public function attachmentEmlPart(Request $request): Response
	{
		$this->requireReadOnly();
		[$folder, $uid] = $this->messageRef($request);
		$mimeIndex = (string) $request->params['id'];
		$partIdx = (string) $request->params['part'];
		$sub = (string) $request->input('sub', '');
		if (!preg_match('/^\d+$/', $partIdx)
			|| ($sub !== '' && !preg_match('/^\d+(\.\d+)*$/', $sub))) {
			return Response::notFound();
		}
		$found = $this->attachmentBody($folder, $uid, $mimeIndex,
			(string) $request->input('uv', ''), self::EML_PREVIEW_MAX);
		if (!$found || strlen($found['body']) > self::EML_PREVIEW_MAX) {
			return Response::notFound();
		}
		try {
			$root = \MailSo\Mime\Part::FromString($found['body']);
			$node = $root ? EmlParser::descend($root, $sub) : null;
		} catch (\Throwable) {
			$node = null;
		}
		if (!$node) {
			return Response::notFound();
		}
		$atts = $_texts = [];
		EmlParser::walk($node, $atts, $_texts);
		$p = $atts[(int) $partIdx] ?? null;
		if (!$p) {
			return Response::notFound();
		}
		$ct = $p->ContentType();
		$name = \MailSo\Base\Utils::SecureFileName($p->FileName());
		if ($name === '') {
			$name = ($ct === 'message/rfc822' ? "message-{$partIdx}.eml" : "part-{$partIdx}");
		}
		return $this->attachmentResponse([
				'mime' => $ct !== '' ? $ct : 'application/octet-stream',
				'name' => $name,
			], EmlParser::partBody($p),
			(bool) $request->input('download', true), $found['immutable']);
	}

	/**
	 * Prologue commun du cache disque PJ : [dir, cacheKey, meta?, body?].
	 * meta/body remplis uniquement sur hit complet ; body lu si $withBody.
	 * Sur miss le GC opportuniste a déjà tourné (un seul appel par requête).
	 * @return array{0: ?string, 1: ?string, 2: ?array, 3: ?string}
	 */
	private function attachmentCacheProbe(string $folder, int $uid,
		string $mimeIndex, string $uv, bool $withBody): array
	{
		[$dir, $cacheKey] = $this->attachmentCacheKey($folder, $uid, $mimeIndex, $uv);
		if ($cacheKey !== null) {
			$path = $dir . '/' . $cacheKey;
			if (is_file($path) && is_file($path . '.json')) {
				$meta = json_decode((string) file_get_contents($path . '.json'), true);
				if (is_array($meta) && isset($meta['mime'], $meta['name'])) {
					$body = $withBody ? file_get_contents($path) : null;
					if (!$withBody || is_string($body)) {
						return [$dir, $cacheKey, $meta, $body];
					}
				}
			}
			$this->attachmentCacheGc($dir);
		}
		return [$dir, $cacheKey, null, null];
	}

	/** Écrit la meta .json du cache PJ (mime+name) - écriture atomique. */
	private function attachmentCachePutMeta(string $dir, string $cacheKey, array $meta): void
	{
		mxwm_atomic_write($dir . '/' . $cacheKey . '.json',
			json_encode(['mime' => $meta['mime'], 'name' => $meta['name']]));
	}

	/**
	 * [dir, clé] du cache disque PJ (cache/att) - [null, null] sans uv.
	 * La clé inclut compte+email+folder+uv+uid+mimeIndex : le contenu d'une
	 * PJ d'un tel tuple est immuable (cache + immutable navigateur sûrs).
	 */
	private function attachmentCacheKey(string $folder, int $uid, string $mimeIndex, string $uv): array
	{
		if ($uv === '') {
			return [null, null];
		}
		return [
			$this->app->storageDir() . '/cache/att',
			sha1(implode('|', [
				(string) $this->app->sessionAccountId(),
				$this->app->sessionEmail(),
				$folder, $uv, $uid, $mimeIndex])),
		];
	}

	/**
	 * Purge opportuniste (sur miss uniquement) : corps de PJ expirés (7 j).
	 * cache/att est écrit inconditionnellement > GC propre requis ; le GC
	 * cache.gc_hours ne couvre att/ que si cache.enabled = true.
	 */
	private function attachmentCacheGc(string $dir): void
	{
		Files::gcGlob($dir . '/*', 604800);
	}

	/**
	 * Meta d'une PJ via BODYSTRUCTURE : message() fetchait aussi toutes les
	 * parties texte (body_text_limit=0 > corps entier) pour lire
	 * mimeIndex/mime/nom. null si le mimeIndex est absent (404).
	 */
	private function attachmentMeta(string $folder, int $uid, string $mimeIndex): ?array
	{
		$atts = $this->app->mail()->attachmentList($folder, $uid);
		foreach ($atts ?? [] as $att) {
			if ($att['mimeIndex'] === $mimeIndex) {
				return $att;
			}
		}
		$this->app->log('warning', "Attachment 404 uid={$uid} folder={$folder} "
			. "mimeIndex={$mimeIndex} dispo=["
			. implode(',', array_column($atts ?? [], 'mimeIndex')) . ']');
		return null;
	}

	/**
	 * Corps d'une PJ matérialisé en FICHIER (cache disque uv ou tmp jetable) -
	 * jamais en mémoire : le fetch IMAP écrit par chunks de 8 Ko vers le disque
	 * plutôt que vers la sortie, donc la 404 reste propre (rien n'est émis
	 * vers le client tant que le fetch n'a pas réussi).
	 * Retour : ['meta','path','immutable','deleteAfter'?] ou null (absent/échec).
	 */
	private function attachmentFile(string $folder, int $uid, string $mimeIndex, string $uv): ?array
	{
		// uv = UIDVALIDITY exposée par message() : cache disque + immutable
		// navigateur sûrs. Sans uv (liens anciens/clients externes) : tmp jetable.
		[$dir, $cacheKey, $meta] = $this->attachmentCacheProbe($folder, $uid, $mimeIndex, $uv, false);
		if ($meta !== null) {
			return ['meta' => $meta, 'path' => $dir . '/' . $cacheKey, 'immutable' => true];
		}
		$meta = $this->attachmentMeta($folder, $uid, $mimeIndex);
		if ($meta === null) {
			return null;
		}
		$tmpDir = $dir ?? ($this->app->storageDir() . '/tmp');
		is_dir($tmpDir) || @mkdir($tmpDir, 0700, true);
		$tmp = @tempnam($tmpDir, 'att_');
		$fp = $tmp === false ? false : fopen($tmp, 'wb');
		if (!is_resource($fp)) {
			$tmp === false || @unlink($tmp);
			return null;
		}
		$ok = $this->app->mail()->mimeStream($folder, $uid, $mimeIndex,
			function ($r) use ($fp) {
				while (!feof($r)) {
					fwrite($fp, fread($r, 8192));
					// gros corps : même logique que FpassthruWithTimeLimitReset
					set_time_limit(30);
				}
			}, $meta);
		fclose($fp);
		if (!$ok) {
			@unlink($tmp);
			$this->app->log('warning',
				"Attachment mimeStream échoué uid={$uid} folder={$folder} mimeIndex={$mimeIndex}");
			return null;
		}
		if ($cacheKey === null) {
			return ['meta' => $meta, 'path' => $tmp, 'immutable' => false, 'deleteAfter' => true];
		}
		// tmp+rename : un hit concurrent ne lit jamais un corps tronqué (le
		// contenu est immuable > écrasement idempotent). rename() sous Windows
		// n'écrase pas une cible existante > unlink préalable en repli.
		if (!@rename($tmp, $dir . '/' . $cacheKey)) {
			@unlink($dir . '/' . $cacheKey);
			@rename($tmp, $dir . '/' . $cacheKey);
		}
		$this->attachmentCachePutMeta($dir, $cacheKey, $meta);
		return ['meta' => $meta, 'path' => $dir . '/' . $cacheKey, 'immutable' => true];
	}

	/**
	 * Corps d'une PJ (+ meta) : cache disque uv si possible, sinon liste
	 * BODYSTRUCTURE + fetch IMAP. Partagé par attachment(), attachmentEml()
	 * et attachmentEmlPart() - un .eml prévisualisé n'est fetché qu'une fois
	 * (le JSON, les images cid: et les PJ imbriquées tapent le même cache).
	 * $maxLength borne la lecture pour le chemin aperçu : lecture tronquée à
	 * $maxLength+1 puis retour sans écriture de cache (le corps tronqué ne
	 * doit pas corrompre le cache partagé avec le téléchargement).
	 * Retour : ['meta','body','immutable'] ou null (absent).
	 */
	private function attachmentBody(string $folder, int $uid, string $mimeIndex, string $uv, ?int $maxLength = null): ?array
	{
		// Même convention qu'attachmentFile : cache disque uv, sinon fetch IMAP
		// - mais retourne le corps EN MÉMOIRE (requis par le parse MIME .eml).
		[$dir, $cacheKey, $meta, $body] = $this->attachmentCacheProbe($folder, $uid, $mimeIndex, $uv, true);
		if ($meta !== null) {
			return ['meta' => $meta, 'body' => $body, 'immutable' => true];
		}
		$meta = $this->attachmentMeta($folder, $uid, $mimeIndex);
		if (!$meta) {
			return null;
		}
		$body = null;
		$ok = $this->app->mail()->mimeStream($folder, $uid, $mimeIndex,
			function ($r) use (&$body, $maxLength) {
				$body = $maxLength === null
					? stream_get_contents($r)
					: stream_get_contents($r, $maxLength + 1);
			}, $meta);
		if (!$ok || !is_string($body)) {
			$this->app->log('warning',
				"Attachment mimeStream échoué uid={$uid} folder={$folder} mimeIndex={$mimeIndex}");
			return null;
		}
		// Corps tronqué (lecture bornée) : ne pas cacher - le cache partagé
		// sert aussi le téléchargement, un corps tronqué le corromprait.
		$tooBig = $maxLength !== null && strlen($body) > $maxLength;
		if ($cacheKey !== null && !$tooBig) {
			// tmp+rename : un hit concurrent ne lit jamais un corps tronqué.
			mxwm_atomic_write($dir . '/' . $cacheKey, $body);
			$this->attachmentCachePutMeta($dir, $cacheKey, $meta);
		}
		return ['meta' => $meta, 'body' => $body, 'immutable' => $cacheKey !== null && !$tooBig];
	}

	/**
	 * En-têtes communs de livraison d'une PJ : mime, disposition, nosniff,
	 * cache immutable si uv (contenu figé), CSP sandbox sauf PDF.
	 * Contenu utilisateur servi sous notre origine (images cid inline) :
	 * la sandbox CSP interdit tout script même si la PJ est du HTML ouvert
	 * en direct. Exception PDF : les viewers natifs (pdfium) n'exécutent
	 * pas le JS embarqué mais sont neutralisés par la sandbox - sans elle,
	 * l'aperçu en iframe fonctionne (le type bitmap reste inerte).
	 * $length > Content-Length, réservé aux chemins fichier : un corps
	 * bufferisé pourrait être raccourci par gzip() après calcul.
	 */
	private function attachmentHeaders(array $meta, bool $download, bool $immutable, ?int $length = null): array
	{
		$filename = (string) preg_replace('/[\x00-\x1F\x7F]/', '', (string) $meta['name']);
		$headers = [
			'Content-Type'           => (string) $meta['mime'],
			'Content-Disposition'    => ($download ? 'attachment' : 'inline')
				. '; filename="' . addslashes($filename) . '"',
			'X-Content-Type-Options' => 'nosniff',
			// immutable n'est émis que si l'URL portait uv (contenu figé) -
			// sinon pas de cache navigateur : le même uid peut changer de
			// contenu si le dossier est recréé (uidvalidity roulé).
			'Cache-Control'          => $immutable
				? 'private, max-age=31536000, immutable' : 'private, max-age=0',
		];
		if ($length !== null) {
			$headers['Content-Length'] = (string) $length;
		}
		if (strtolower((string) $meta['mime']) !== 'application/pdf') {
			$headers['Content-Security-Policy'] = 'sandbox';
		}
		return $headers;
	}

	/** Réponse PJ streamée depuis un fichier (cache ou tmp) - mémoire constante. */
	private function attachmentFileResponse(array $meta, string $path, bool $download, bool $immutable): Response
	{
		$len = @filesize($path);
		return Response::file($path, 200,
			$this->attachmentHeaders($meta, $download, $immutable,
				$len === false ? null : $len));
	}

	private function attachmentResponse(array $meta, string $body, bool $download, bool $immutable): Response
	{
		return new Response($body, 200, $this->attachmentHeaders($meta, $download, $immutable));
	}

	public function attachmentsZip(Request $request): Response
	{
		$this->requireReadOnly();
		[$folder, $uid] = $this->messageRef($request);
		$mail = $this->app->mail();
		// BODYSTRUCTURE seul : pas de fetch des corps texte pour les métas PJ.
		$atts = $mail->attachmentList($folder, $uid);
		if (!$atts) {
			return Response::notFound();
		}
		$maxTotal = 4 * (int) $this->app->config()->get('attachments_max_total', 25) * 1024 * 1024;
		$names = [];
		$total = 0;
		foreach ($atts as $att) {
			$total += (int) ($att['size'] ?? 0);
			$n = (string) preg_replace('/[\x00-\x1F\x7F\/\\\\]/', '_', (string) $att['name']);
			$names[] = $n !== '' ? $n : 'piece-jointe'; // jamais d'entrée zip au nom vide
		}
		if ($total > $maxTotal) {
			throw new UserFacingException($this->t('errors.attachments_too_big', ['mb' => (int) ($maxTotal / 1048576)]), 413, jsonCode: 'too_big');
		}
		// Déduplique les noms : "name (2).ext" - le nom produit est aussi
		// enregistré : une PJ déjà nommée "a (2).txt" n'entre pas en
		// collision avec le doublon généré.
		$seen = [];
		$names = array_map(function ($n) use (&$seen) {
			if (!isset($seen[$n])) { $seen[$n] = 1; return $n; }
			$dot = strrpos($n, '.');
			$base = $dot === false ? $n : substr($n, 0, $dot);
			$ext  = $dot === false ? '' : substr($n, $dot);
			do {
				$c = "{$base} (" . ++$seen[$n] . "){$ext}";
			} while (isset($seen[$c]));
			$seen[$c] = 1;
			return $c;
		}, $names);
		$entries = [];
		foreach ($atts as $i => $att) {
			$entries[$names[$i]] = fn(callable $add) => $mail->mimeStream(
				$folder, $uid, (string) $att['mimeIndex'], $add);
		}
		return \MXWebMail\Http\ZipStreamer::send("attachments-{$uid}",
			$entries, 'Pièces jointes introuvables ou illisibles');
	}

	/** Taille max d'une PJ .eml prévisualisée (fetch + parse en mémoire). */
	private const EML_PREVIEW_MAX = 25 * 1024 * 1024;
}
