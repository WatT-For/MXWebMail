<?php
declare(strict_types=1);

namespace MXWebMail\Controller\Admin;
use MXWebMail\Files;
use MXWebMail\Http\JsonResponse;
use MXWebMail\Http\Request;
use MXWebMail\Http\Response;
use MXWebMail\UserFacingException;
use MXWebMail\Validation\Rule;




final class SystemController extends BaseController
{
	/**
	 * Données initiales du panneau en une seule requête : évite la rafale
	 * d'appels sérialisés (verrou de session FPM, serveur dev mono-thread).
	 * aboutData(false) : la répartition storage/ (scan récursif croissant
	 * avec les caches) n'est plus calculée ici - elle est chargée à la
	 * demande via GET /api/admin/about à l'ouverture de l'onglet.
	 */
	public function bootstrap(Request $request): JsonResponse
	{
		$this->requireAdmin();
		$t0 = microtime(true);
		$out = [
			'settings' => $this->settingsData(),
			'domains'  => $this->app->domains()->all(),
			'users'    => $this->app->users()->all(),
			'plugins'  => $this->app->plugins()->available(),
			'themes'   => [
				'default' => $this->app->themes()->defaultTheme(),
				'items'   => $this->app->themes()->details(),
			],
			'about'    => $this->aboutData(false),
			'update'   => $this->app->updater()->status(),
			// Blocs UI déclarés par les plugins activés (hook admin.mounts)
			'adminMounts' => $this->app->hooks()->collect('admin.mounts'),
		];
		if ($this->app->config()->get('debug')) {
			$this->app->log('debug', sprintf(
				'admin bootstrap : %.1f ms', (microtime(true) - $t0) * 1000));
		}
		return JsonResponse::ok($out);
	}

	public function testConnexion(Request $request): JsonResponse
	{
		$this->requireAdminWrite();
		$type = (string) $request->input('type', 'imap');
		$data = (array) $request->json();
		try {
			if ($type === 'imap') {
				$settings = \MXWebMail\Service\AuthService::imapSettings($data);
				$client = new \MailSo\Imap\ImapClient();
				$client->Connect($settings);
				$client->Disconnect();
			} elseif ($type === 'smtp') {
				$settings = \MXWebMail\Service\AuthService::smtpSettings($data);
				$client = new \MailSo\Smtp\SmtpClient();
				$client->Connect($settings);
				$client->Disconnect();
			} elseif ($type === 'sieve') {
				$settings = \MXWebMail\Service\AuthService::sieveSettings([
					'sieve_host' => (string) ($data['sieve_host'] ?? $data['host'] ?? ''),
					'sieve_port' => (int) ($data['sieve_port'] ?? $data['port'] ?? 4190),
					'options'    => $data['options'] ?? [],
				]);
				$client = new \MailSo\Sieve\SieveClient();
				$client->Connect($settings);
				$client->Disconnect();
			} else {
				throw new UserFacingException($this->t('errors.bad_type'), jsonCode: 'bad_type');
			}
			return JsonResponse::ok(['message' => $this->t('admin.conn_success')]);
		} catch (\Throwable $e) {
			throw new UserFacingException($this->t('errors.failed', ['msg' => $e->getMessage()]), jsonCode: 'connect_failed');
		}
	}

	public function testDb(Request $request): JsonResponse
	{
		$this->requireAdminWrite();
		try {
			// Test = vérification de connexion uniquement : pas de
			// CREATE DATABASE - un bouton "tester" ne doit rien écrire.
			$this->validatedDbConfig((array) $request->json(), false);
			return JsonResponse::ok(['message' => $this->t('admin.conn_success')]);
		} catch (\Throwable $e) {
			throw new UserFacingException($this->t('errors.failed', ['msg' => $e->getMessage()]), jsonCode: 'db_failed');
		}
	}

	public function logs(Request $request): JsonResponse
	{
		$this->requireAdmin();
		$map = $this->logFilesMap();
		$name = $map[$request->input('file', 'app')] ?? 'app.log';
		$file = $this->app->storageDir() . '/logs/' . $name;
		$lines = is_file($file) ? $this->tail($file, 200) : [];
		return JsonResponse::ok($lines);
	}

	public function logsClear(Request $request): JsonResponse
	{
		$this->requireAdminWrite();
		$map = $this->logFilesMap();
		$key = (string) $request->input('file', '');
		// Action destructive : pas de fallback silencieux sur app.log -
		// une clé hors whitelist est refusée.
		if (!isset($map[$key])) {
			throw new UserFacingException($this->t('errors.forbidden'), 400, jsonCode: 'bad_file');
		}
		$file = $this->app->storageDir() . '/logs/' . $map[$key];
		if (is_file($file)) {
			file_put_contents($file, '', LOCK_EX);
		}
		return JsonResponse::ok();
	}

	public function settingsGet(Request $request): JsonResponse
	{
		$this->requireAdmin();
		return JsonResponse::ok($this->settingsData());
	}

	public function settingsSet(Request $request): JsonResponse
	{
		$this->requireAdminWrite();
		$input = (array) $request->json();
		$out = [];

		foreach (\MXWebMail\Config\AdminSettings::editable() as $key => $rule) {
			if (!array_key_exists($key, $input)) {
				continue;
			}
			try {
				// 'language' : 'auto' ou un fichier Locale/<lang>.php existant ;
				// 'default_domain' : '', 'auto' ou un nom de domaine valide.
				$out[$key] = match ($key) {
					'language' => $this->validLanguage($input[$key]),
					'default_domain' => self::validDefaultDomain($input[$key]),
					default => $this->validate($key, $input[$key], $rule),
				};
			} catch (\RuntimeException) {
				throw new UserFacingException($this->t('errors.invalid_value', ['key' => $key]), 400, jsonCode: 'validation');
			}
		}
		// admin_path : les chemins publics/API réservés sont interdits
		if (isset($out['admin_path'])
			&& in_array($out['admin_path'], ['api', 'assets', 'setup'], true)) {
			throw new UserFacingException($this->t('errors.invalid_value', ['key' => 'admin_path']), 400, jsonCode: 'validation');
		}

		// Cohérence PJ : la limite par fichier ne peut excéder le total par
		// message - au-delà elle serait sans effet (l'upload borne déjà à
		// min() des deux). Le repli sur la valeur stockée couvre les
		// soumissions partielles (hors UI, qui envoie toute la section).
		if (isset($out['attachment_max_size']) || isset($out['attachments_max_total'])) {
			$perFile = $out['attachment_max_size']
				?? (int) $this->app->config()->get('attachment_max_size', 25);
			$total = $out['attachments_max_total']
				?? (int) $this->app->config()->get('attachments_max_total', 25);
			if ($perFile > $total) {
				throw new UserFacingException($this->t('errors.attach_max_gt_total'), 400, jsonCode: 'validation');
			}
		}

		foreach (\MXWebMail\Config\AdminSettings::configSections() + ['user_defaults' => $this->app->userSettingRules()]
			as $section => $rules) {
			$sub = [];
			foreach ($rules as $key => $rule) {
				$full = "$section.$key";
				if (array_key_exists($full, $input)) {
					// Défaut global du template : existence + autorisation,
					// pas seulement le format de la règle 'key'.
					if ($section === 'user_defaults' && $key === 'theme'
						&& !$this->app->themes()->isSelectable((string) $input[$full])) {
						throw new UserFacingException($this->t('errors.invalid_value', ['key' => $full]), 400, jsonCode: 'validation');
					}
					try {
						$sub[$key] = $this->validate($full, $input[$full], $rule);
					} catch (\RuntimeException) {
						throw new UserFacingException($this->t('errors.invalid_value', ['key' => $full]), 400, jsonCode: 'validation');
					}
				}
			}
			if ($sub) {
				$out[$section] = $sub;
			}
		}

		// Base de données : re-test PDO serveur obligatoire avant écriture
		if (isset($input['db_driver'])) {
			try {
				$out += $this->validatedDbConfig($input);
			} catch (\Throwable $e) {
				throw new UserFacingException($this->t('errors.db_connect', ['msg' => $e->getMessage()]), jsonCode: 'db_failed');
			}
		}

		$writer = $this->writeConfig($out);
		return JsonResponse::ok(['writable' => $writer->writable()]);
	}

	public function passwordSet(Request $request): JsonResponse
	{
		$this->requireAdminWrite();
		$pass = (string) $request->input('password', '');
		if (strlen($pass) < 8) {
			throw new UserFacingException($this->t('errors.password_short'), jsonCode: 'validation');
		}
		$w = $this->writeConfig(['admin_password_hash' => password_hash($pass, PASSWORD_DEFAULT)]);
		return JsonResponse::ok();
	}

	public function faviconUpload(Request $request): JsonResponse
	{
		$this->requireAdminWrite();
		$f = $this->requireUpload($request, 'file');
		if ((int) $f['size'] > self::FAVICON_MAX) {
			throw new UserFacingException($this->t('errors.favicon_too_big'), 400, jsonCode: 'too_big');
		}
		$ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
		if (!in_array($ext, self::FAVICON_TYPES, true)
			|| !self::faviconContentOk((string) $f['tmp_name'], $ext)) {
			throw new UserFacingException($this->t('errors.favicon_invalid'), 400, jsonCode: 'validation');
		}
		$dir = $this->app->storageDir() . '/branding';
		Files::ensureDir($dir);
		$name = 'favicon.' . $ext;
		if (!move_uploaded_file($f['tmp_name'], $dir . '/' . $name)) {
			throw new UserFacingException($this->t('errors.bad_upload'), jsonCode: 'bad_upload');
		}
		try {
			$this->writeConfig(['favicon' => $name]);
		} catch (\Throwable $e) {
			@unlink($dir . '/' . $name);
			throw $e;
		}
		// Purge les anciennes versions d'une extension différente
		foreach (glob($dir . '/favicon.*') ?: [] as $old) {
			if (basename($old) !== $name) {
				@unlink($old);
			}
		}
		return JsonResponse::ok(['favicon' => $name]);
	}

	public function faviconDelete(Request $request): JsonResponse
	{
		$this->requireAdminWrite();
		foreach (glob($this->app->storageDir() . '/branding/favicon.*') ?: [] as $old) {
			@unlink($old);
		}
		$w = $this->writeConfig(['favicon' => '']);
		return JsonResponse::ok();
	}

	/**
	 * Sauvegarde zip streamée : config.php, app.key, bases SQLite,
	 * branding. SENSIBLE (credentials + cle de chiffrement) - admin seul,
	 * GET = lecture seule (meme convention que les autres GET admin).
	 * Une base MariaDB n'est PAS couverte : mysqldump cote serveur.
	 */
	public function backup(Request $request): Response
	{
		$this->requireAdmin();
		$root = MXWM_APP_DIR;
		$storage = $this->app->storageDir();
		$zip = new \MXWebMailLib\Stream\ZIP();
		$zip->pushHttpHeaders('mxwebmail-backup-' . date('Ymd-His'));
		$zip->addFile($root . '/config/config.php', 'config/config.php');
		$zip->addFile($storage . '/app.key', 'storage/app.key');
		$zip->addFile($storage . '/INSTALLED', 'storage/INSTALLED');
		foreach ((array) glob($storage . '/db/*.sqlite') as $f) {
			$zip->addFile($f, 'storage/db/' . basename($f));
		}
		// Carnets d'adresses (une base SQLite par utilisateur).
		foreach ($this->app->userDb()->allFiles() as $f) {
			$zip->addFile($f, 'storage/db/users/' . basename($f));
		}
		foreach ((array) glob($storage . '/branding/*') as $f) {
			is_file($f) && $zip->addFile($f, 'storage/branding/' . basename($f));
		}
		$zip->addFromString('LISEZMOI.txt',
			"Sauvegarde MXWebMail - " . date('c') . "\r\n"
			. "Contenu : config.php, cle de chiffrement app.key, bases SQLite,\r\n"
			. "assets de marque (branding/).\r\n"
			. "Non couvert : base MariaDB (mysqldump cote serveur), boites IMAP,\r\n"
			. "logs, cache, fichiers temporaires, avatars caches.\r\n"
			. "SENSIBLE : contient la cle de chiffrement et les identifiants de\r\n"
			. "config.php - conserver en lieu sur.\r\n");
		$zip->close();
		return new Response('', 200);
	}

	public function about(Request $request): JsonResponse
	{
		$this->requireAdmin();
		return JsonResponse::ok($this->aboutData());
	}

	public function updateCheck(Request $request): JsonResponse
	{
		$this->requireAdmin();
		$force = (bool) $request->input('force', false);
		return $this->serviceApi(fn() => $this->app->updater()->check($force));
	}

	public function updateStatus(Request $request): JsonResponse
	{
		$this->requireAdmin();
		return $this->serviceApi(fn() => $this->app->updater()->status());
	}

	public function updateDownload(Request $request): JsonResponse
	{
		$this->requireAdminWrite();
		return $this->serviceApi(fn() => $this->app->updater()->download());
	}

	public function updateApply(Request $request): JsonResponse
	{
		$this->requireAdminWrite();
		return $this->serviceApi(fn() => $this->app->updater()->apply());
	}

	/** Migrations post-update : requête nouvelle > nouveau code chargé. */
	public function updateFinalize(Request $request): JsonResponse
	{
		$this->requireAdminWrite();
		return $this->serviceApi(fn() => $this->app->updater()->finalize());
	}

	public function updateRollback(Request $request): JsonResponse
	{
		$this->requireAdminWrite();
		$force = (bool) $request->input('force', false);
		return $this->serviceApi(fn() => $this->app->updater()->rollback($force));
	}

	public function updateReset(Request $request): JsonResponse
	{
		$this->requireAdminWrite();
		return $this->serviceApi(fn() => $this->app->updater()->reset());
	}

	/** Valide + teste la config DB du POST ; retourne les clés db_* à écrire.
	 *  $create : réservé au save - la base est créée puis sélectionnée. */
	private function validatedDbConfig(array $input, bool $create = true): array
	{
		$driver = (string) ($input['db_driver'] ?? 'sqlite');
		if ($driver !== 'mysql') {
			return ['db_dsn' => 'sqlite', 'db_user' => '', 'db_pass' => ''];
		}
		$host = trim((string) ($input['db_host'] ?? 'localhost'));
		if (!\MXWebMail\Config\Dsn::validHost($host)) {
			throw new UserFacingException($this->t('errors.invalid_value', ['key' => 'db_host']), 400, jsonCode: 'validation');
		}
		$port = (int) ($input['db_port'] ?? 3306);
		$name = preg_replace('/[^a-zA-Z0-9_]/', '', (string) ($input['db_name'] ?? 'mxwebmail'));
		$user = (string) ($input['db_user'] ?? '');
		$pass = (string) ($input['db_pass'] ?? '');
		if ($pass === '') {
			$pass = (string) $this->app->config()->get('db_pass', ''); // vide = inchangé
		}
		$pdo = new \PDO(\MXWebMail\Config\Dsn::mysql($host, $port), $user, $pass,
			[\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
		if ($create) {
			$pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
			$pdo->exec("USE `$name`");
		} else {
			// Test sans écriture : si la base existe déjà, USE vérifie que
			// l'utilisateur a bien le droit d'y accéder ; sinon la connexion
			// suffit (le save la créera).
			$exists = $pdo->prepare(
				'SELECT SCHEMA_NAME FROM INFORMATION_SCHEMA.SCHEMATA WHERE SCHEMA_NAME = ?');
			$exists->execute([$name]);
			if ($exists->fetchColumn()) {
				$pdo->exec("USE `$name`");
			}
		}
		return [
			'db_dsn' => \MXWebMail\Config\Dsn::mysql($host, $port, $name),
			'db_user' => $user,
			'db_pass' => $pass,
		];
	}

	/** Lit les $max dernières lignes sans charger tout le fichier en mémoire. */
	private function tail(string $file, int $max): array
	{
		$fh = fopen($file, 'rb');
		if (!$fh) {
			return [];
		}
		$size = fstat($fh)['size'] ?? 0;
		$offset = max(0, $size - 512 * 1024);
		fseek($fh, $offset);
		$lines = explode("\n", (string) stream_get_contents($fh));
		fclose($fh);
		if ($offset > 0) {
			array_shift($lines); // première ligne potentiellement tronquée
		}
		$lines = array_values(array_filter($lines, static fn($l) => $l !== ''));
		return array_slice($lines, -$max);
	}

	/** Whitelist clé > nom de fichier (basename : anti-traversée). */
	private function logFilesMap(): array
	{
		return ['app' => 'app.log', 'mail' => 'mail.log',
			'auth' => basename((string) $this->app->config()->get('auth_logging_filename', 'auth.log'))];
	}

	private function settingsData(): array
	{
		$v = $this->app->config()->all();
		unset($v['admin_password_hash']);
		$v['db_pass'] = '';
		$v['admin_totp_secret'] = ''; // secret non renvoyé ; vide = inchangé à l'enregistrement
		if (isset($v['update']) && is_array($v['update'])) {
			// config()->all() est renvoyé tel quel : jamais le token dans le bootstrap
			$v['update']['token'] = '';
		}
		// Apps OAuth2 = par utilisateur (table oauth_apps) : la section oauth
		// d'un éventuel config.php hérité n'est plus ni lue ni exposée.
		unset($v['oauth']);
		// Champs dérivés du DSN pour le formulaire Base
		$dsn = (string) ($v['db_dsn'] ?? 'sqlite');
		$v['db_driver'] = str_starts_with($dsn, 'mysql') ? 'mysql' : 'sqlite';
		$v['db_host'] = 'localhost'; $v['db_port'] = 3306; $v['db_name'] = 'mxwebmail';
		if ($v['db_driver'] === 'mysql') {
			$p = \MXWebMail\Config\Dsn::parseMysql($dsn);
			$v['db_host'] = $p['host'] ?? $v['db_host'];
			$v['db_port'] = $p['port'] ?? $v['db_port'];
			$v['db_name'] = $p['dbname'] ?? $v['db_name'];
		}
		return [
			'values' => $v,
			'schema' => $this->settingsSchema(),
			'writable' => (new \MXWebMail\Config\ConfigWriter($this->app->rootDir()))->writable(),
			'ip' => $this->app->clientIp(),
		];
	}

	/**
	 * Schéma des réglages (méthode d'instance : le champ 'language' liste
	 * les fichiers Locale/*.php présents). Les label/help sont des CLÉS de
	 * traduction résolues côté client via t() - pass-through si inconnues.
	 */
	private function settingsSchema(): array
	{
		$langs = ['auto' => 'admin.lang_auto'];
		foreach ($this->app->languages() as $l) {
			$langs[$l] = 'admin.lang.' . $l;
		}
		// Champs "Valeurs par défaut" : clés plates du schéma utilisateur
		// préfixées en user_defaults.* pour l'écriture config. Le template par
		// défaut se gère dans l'onglet Templates, pas ici.
		$defaultFields = [];
		foreach ($this->userSettingsSchema() as $key => $f) {
			if ($key === 'theme') {
				continue;
			}
			$defaultFields['user_defaults.' . $key] = $f + ['group' => 'defaults'];
		}
		// Projection de la déclaration unique Config\AdminSettings : les clés
		// '_' portent la règle et la section, le reste passe verbatim - dans
		// l'ordre exact déclaré, qui est celui du rendu (contrat de fixture).
		$schema = [];
		foreach (\MXWebMail\Config\AdminSettings::uiSections() as $sec => $meta) {
			$schema[$sec] = $meta + ['fields' => []];
		}
		foreach (\MXWebMail\Config\AdminSettings::fields() as $path => $def) {
			$sec = $def['_section'];
			if ($path === 'user_defaults.*') {
				foreach ($defaultFields as $k => $f) {
					$schema[$sec]['fields'][$k] = $f;
				}
				continue;
			}
			unset($def['_rule'], $def['_section']);
			if (($def['options'] ?? null) === '@languages') {
				$def['options'] = $langs;
			}
			$schema[$sec]['fields'][$path] = $def;
		}
		return $schema;
	}

	/**
	 * $withStorage false : 'storage' vide et aucun scan disque - le bootstrap
	 * reste borné quel que soit le volume des caches ; la répartition réelle
	 * n'est calculée que pour GET /api/admin/about (ouverture de l'onglet).
	 */
	private function aboutData(bool $withStorage = true): array
	{
		$extensions = [];
		foreach (['pdo','pdo_sqlite','pdo_mysql','sodium','intl','mbstring','openssl',
			'ldap','curl','zip','dom','xml','iconv','zlib','json','ctype'] as $e) {
			$extensions[$e] = extension_loaded($e);
		}
		$driver = '';
		$dbSize = null;
		try {
			$pdo = $this->app->db()->pdo();
			$driver = (string) $pdo->getAttribute(\PDO::ATTR_DRIVER_NAME);
			if ($driver === 'sqlite') {
				$f = $pdo->query("SELECT file FROM pragma_database_list WHERE name = 'main'")->fetchColumn();
				$dbSize = is_string($f) && $f !== '' ? self::sqliteFileSize($f) : null;
			} elseif ($driver === 'mysql') {
				$dbSize = (int) $pdo->query(
					'SELECT COALESCE(SUM(data_length + index_length), 0)
					   FROM information_schema.tables WHERE table_schema = DATABASE()'
				)->fetchColumn();
			}
			// Bases contacts par utilisateur : toujours des fichiers SQLite.
			foreach ($this->app->userDb()->allFiles() as $f) {
				$dbSize = ($dbSize ?? 0) + self::sqliteFileSize($f);
			}
		} catch (\Throwable) {}
		return [
			'app_name' => $this->app->config()->get('app_name'),
			'version' => defined('APP_VERSION') ? APP_VERSION : '?',
			'php' => PHP_VERSION,
			'php_sapi' => PHP_SAPI,
			'memory_limit' => (string) ini_get('memory_limit'),
			'upload_max_filesize' => (string) ini_get('upload_max_filesize'),
			'post_max_size' => (string) ini_get('post_max_size'),
			'db_driver' => $driver,
			'db_size' => $dbSize,
			'config_writable' => (new \MXWebMail\Config\ConfigWriter($this->app->rootDir()))->writable(),
			'paths' => [
				'root' => $this->app->rootDir(),
				'install' => $this->app->installDir(),
				'storage' => $this->app->storageDir(),
			],
			'storage' => $withStorage ? $this->storageBreakdown() : [],
			'extensions' => $extensions,
		];
	}

	/**
	 * Taille récursive par sous-dossier de storage/ (octets), tri décroissant.
	 * Files::dirSize ne compte que les fichiers : les tailles propres des
	 * entrées répertoires, additionnées avant sur certains OS, ne sont plus
	 * incluses - métrique exacte et portable, écart négligeable (qques Ko).
	 */
	private function storageBreakdown(): array
	{
		$out = [];
		foreach (glob($this->app->storageDir() . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
			$out[] = ['name' => basename($dir), 'bytes' => Files::dirSize($dir)];
		}
		usort($out, fn($a, $b) => $b['bytes'] <=> $a['bytes']);
		return $out;
	}

	/** 'language' : 'auto' ou un dictionnaire Locale/<lang>.php existant. */
	private function validLanguage(mixed $v): string
	{
		$v = strtolower(trim((string) $v));
		if (!in_array($v, ['auto', ...$this->app->languages()], true)) {
			throw new UserFacingException($this->t('errors.invalid_value', ['key' => 'language']), 400, jsonCode: 'validation');
		}
		return $v;
	}

	private const FAVICON_MAX = 524288; // 512 Ko

	private const FAVICON_TYPES = ['ico', 'png', 'svg', 'jpg', 'jpeg', 'webp'];

	/** Contenu attendu : raster via getimagesize, .ico via magic bytes, svg sans script. */
	private static function faviconContentOk(string $tmp, string $ext): bool
	{
		if ($ext === 'ico') {
			return (string) file_get_contents($tmp, false, null, 0, 4) === "\x00\x00\x01\x00";
		}
		if ($ext === 'svg') {
			$xml = (string) file_get_contents($tmp);
			return str_contains($xml, '<svg')
				&& !preg_match('/<script|<foreignObject|on\w+\s*=/i', $xml);
		}
		return @getimagesize($tmp) !== false;
	}

	/** Taille d'une base SQLite : fichier principal + journal WAL non fusionné. */
	private static function sqliteFileSize(string $file): int
	{
		return (int) @filesize($file) + (int) @filesize($file . '-wal');
	}

	/**
	 * 'default_domain' : '' (aucun suffixe), 'auto' (hôte HTTP) ou un
	 * nom de domaine valide. 'auto' passe la regex (label unique) mais
	 * conserve sa sémantique de sentinelle côté AuthService.
	 */
	private static function validDefaultDomain(mixed $v): string
	{
		$s = strtolower(trim((string) $v));
		if ($s === '' || Rule::domain($s)) {
			return $s;
		}
		// Le catch appelant re-ecrit errors.invalid_value - pas de t() ici
		// (la methode est static : $this->t() serait un fatal).
		throw new UserFacingException('default_domain', 400);
	}
}
