<?php
declare(strict_types=1);

namespace MXWebMail\Service;
use MXWebMail\Application\App;
use MXWebMail\Files;
use MXWebMail\Locale\Translates;
use MXWebMail\UserFacingException;

/**
 * Stockage des PJ temporaires de composition (storage/tmp/attach_*).
 * Chaque upload est un fichier attach_<token hex 32> + un sidecar .meta
 * JSON {name, user} - le token ne devient utilisable que pour son
 * propriétaire (contrôle dans resolve). Purge opportuniste à 24 h au
 * prochain upload, nettoyage explicite après envoi réussi ou suppression
 * par le client. Extrait de ComposeController (O3) : port exact, contrat
 * inchangé - le hook attachment.upload reçoit les mêmes arguments au même
 * point du flux (après le move, avant l'écriture du .meta).
 */
final class TmpUploads
{
	use Translates;

	public function __construct(private App $app) {}

	/**
	 * Enregistre un upload tmp : nom assaini (basename + caractères de
	 * contrôle - il part tel quel dans le paramètre filename= des en-têtes
	 * MIME), move_uploaded_file, hook attachment.upload (scan AV - un
	 * listener qui jette annule l'upload et nettoie le fichier), puis
	 * sidecar .meta associant le fichier au user pour le cleanup.
	 * Retour : ['token', 'name'].
	 */
	public function create(string $tmpName, string $clientName): array
	{
		$dir = $this->app->storageDir() . '/tmp';
		Files::ensureDir($dir);
		// Purge opportuniste des PJ abandonnées : attach_* + .meta > 24 h
		Files::gcGlob($dir . '/attach_*', 86400);
		$name = basename(str_replace('\\', '/', $clientName));
		$name = trim((string) preg_replace('/[\x00-\x1F\x7F]/', '', $name));
		if ($name === '') {
			$name = 'attachment';
		}
		$token = bin2hex(random_bytes(16));
		$dest = $dir . '/attach_' . $token;
		if (!move_uploaded_file($tmpName, $dest)) {
			throw new UserFacingException($this->t('errors.bad_upload'), jsonCode: 'bad_upload');
		}
		try {
			$this->app->hooks()->run('attachment.upload',
				$dest, $name, $this->app->sessionUserId());
		} catch (\Throwable $e) {
			@unlink($dest);
			throw $e;
		}
		file_put_contents($dest . '.meta', json_encode(['name' => $name, 'user' => $this->app->sessionUserId()]));
		return ['token' => $token, 'name' => $name];
	}

	/**
	 * Résout un token en ['path', 'name'] si le fichier appartient au
	 * user de session (regexp stricte + meta), null sinon - sans controle
	 * de proprietaire, un token devine ou reutilise permettrait d'attacher
	 * le fichier tmp d'un autre compte.
	 */
	public function resolve(string $token): ?array
	{
		if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
			return null;
		}
		$path = $this->app->storageDir() . '/tmp/attach_' . $token;
		$meta = is_file($path . '.meta') ? json_decode((string) file_get_contents($path . '.meta'), true) : null;
		if (!$meta || $meta['user'] !== (($this->app->sessionUserId() ?: null))) {
			return null;
		}
		return ['path' => $path, 'name' => $meta['name'] ?? 'attachment'];
	}

	/**
	 * Supprime une PJ temporaire. Idempotent : token absent/inconnu >
	 * rien, le client enchaîne des deletes de fichiers déjà partis.
	 */
	public function delete(string $token): void
	{
		$tmp = $this->resolve($token);
		if ($tmp) {
			@unlink($tmp['path']);
			@unlink($tmp['path'] . '.meta');
		}
	}

	/** Supprime les tmp des PJ après envoi réussi (tokens string uniquement). */
	public function cleanup(array $tokens): void
	{
		foreach ($tokens as $token) {
			if (!is_string($token)) {
				continue; // msgref : rien à purger côté tmp
			}
			$this->delete($token);
		}
	}
}
