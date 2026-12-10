<?php
declare(strict_types=1);

namespace MXWebMail\Config;

/**
 * Déclaration unique des réglages admin (lot 3, O1) : chaque clé porte sa
 * règle de validation ET ses métadonnées UI - la whitelist d'écriture
 * (editable/configSections) et le schéma JSON consommé par admin.js en
 * dérivent, au lieu des doubles déclarations EDITABLE/SECTIONS et
 * settingsSchema() qu'il fallait maintenir synchrones à la main.
 *
 * Entrées, ordonnées comme le rendu du panneau (ordre contractuel) :
 * clé = chemin config ('app_name' ou 'ssl.verify_certificate').
 *  '_rule'    : règle Rule::check - absent = non éditable par la voie
 *               standard (les db_* passent par validatedDbConfig, re-test
 *               PDO obligatoire avant écriture).
 *  '_section' : section UI de rendu - indépendante de la section config :
 *               update.channel est rendu dans general, labs.* dans logs.
 * Les autres clés sont les métadonnées UI verbatim, DANS L'ORDRE EXACT du
 * schéma servi (la comparaison des fixtures est une égalité de chaînes) -
 * la projection les passe telles quelles après suppression des clés '_'.
 * Sentinelle '@languages' : options de 'language' injectées à la projection
 * (fichiers Locale/*.php présents, données d'instance). La sentinelle
 * 'user_defaults.*' marque la position d'expansion des réglages utilisateur
 * par défaut - leur source unique reste App::userSettingDefs().
 */
final class AdminSettings
{
	public static function fields(): array
	{
		return [
		'app_name' => ['_section' => 'general', '_rule' => 'str', 'label' => 'admin.f.app_name', 'type' => 'string'],
		'admin_path' => ['_section' => 'general', '_rule' => 'key', 'label' => 'admin.f.admin_path', 'type' => 'string', 'help' => 'admin.f.admin_path_help'],
		'language' => ['_section' => 'general', '_rule' => 'str', 'label' => 'admin.f.language', 'type' => 'enum', 'options' => '@languages', 'help' => 'admin.f.language_help'],
		'session_lifetime' => ['_section' => 'general', '_rule' => 'int:0:720', 'label' => 'admin.f.session_lifetime', 'type' => 'integer'],
		'remember_days' => ['_section' => 'general', '_rule' => 'int:1:365', 'label' => 'admin.f.remember_days', 'type' => 'integer'],
		'maintenance' => ['_section' => 'general', '_rule' => 'bool', 'label' => 'admin.f.maintenance', 'type' => 'bool', 'help' => 'admin.f.maintenance_help'],
		'update.channel' => ['_section' => 'general', '_rule' => 'enum:stable,beta', 'label' => 'admin.f.update_channel', 'type' => 'enum', 'options' => [
				'stable' => 'admin.channel_stable',
				'beta' => 'admin.channel_beta'
			], 'help' => 'admin.f.update_channel_help'],
		'default_domain' => ['_section' => 'domains', '_rule' => 'str', 'label' => 'admin.f.default_domain', 'type' => 'enum', 'options' => [], 'help' => 'admin.f.default_domain_help'],
		'restrict_domains' => ['_section' => 'domains', '_rule' => 'bool', 'label' => 'admin.f.restrict_domains', 'type' => 'bool', 'help' => 'admin.f.restrict_domains_help'],
		'autodetect.enabled' => ['_section' => 'domains', '_rule' => 'bool', 'label' => 'admin.f.autodetect_enabled', 'type' => 'bool', 'help' => 'admin.f.autodetect_enabled_help'],
		'autodetect.use_ispdb' => ['_section' => 'domains', '_rule' => 'bool', 'label' => 'admin.f.autodetect_use_ispdb', 'type' => 'bool', 'help' => 'admin.f.autodetect_use_ispdb_help'],
		'autodetect.probe' => ['_section' => 'domains', '_rule' => 'bool', 'label' => 'admin.f.autodetect_probe', 'type' => 'bool', 'help' => 'admin.f.autodetect_probe_help'],
		'db_driver' => ['_section' => 'database', 'label' => 'admin.f.db_driver', 'type' => 'enum', 'options' => [
				'sqlite' => 'SQLite',
				'mysql' => 'MariaDB / MySQL'
			]],
		'db_host' => ['_section' => 'database', 'label' => 'admin.f.db_host', 'type' => 'string', 'help' => 'admin.f.db_host_help'],
		'db_port' => ['_section' => 'database', 'label' => 'admin.f.db_port', 'type' => 'integer'],
		'db_name' => ['_section' => 'database', 'label' => 'admin.f.db_name', 'type' => 'string'],
		'db_user' => ['_section' => 'database', 'label' => 'admin.f.db_user', 'type' => 'string'],
		'db_pass' => ['_section' => 'database', 'label' => 'admin.f.db_pass', 'type' => 'password'],
		'image_proxy' => ['_section' => 'features', '_rule' => 'bool', 'label' => 'admin.f.image_proxy', 'type' => 'bool', 'help' => 'admin.f.image_proxy_help', 'group' => 'features'],
		'image_proxy_allowlist' => ['_section' => 'features', '_rule' => 'csv_domain', 'label' => 'admin.f.image_proxy_allowlist', 'type' => 'string', 'help' => 'admin.f.image_proxy_allowlist_help', 'group' => 'features'],
		'attachment_max_size' => ['_section' => 'features', '_rule' => 'int:1:100', 'label' => 'admin.f.attachment_max_size', 'type' => 'integer', 'help' => 'admin.f.attachment_max_size_help', 'group' => 'features'],
		'attachments_max_total' => ['_section' => 'features', '_rule' => 'int:1:1024', 'label' => 'admin.f.attachments_max_total', 'type' => 'integer', 'help' => 'admin.f.attachments_max_total_help', 'group' => 'features'],
		'contacts_enable' => ['_section' => 'features', '_rule' => 'bool', 'label' => 'admin.f.contacts_enable', 'type' => 'bool', 'group' => 'features'],
		'contacts_suggestions_limit' => ['_section' => 'features', '_rule' => 'int:1:100', 'label' => 'admin.f.contacts_suggestions_limit', 'type' => 'integer', 'group' => 'features'],
		'allow_additional_accounts' => ['_section' => 'features', '_rule' => 'bool', 'label' => 'admin.f.allow_additional_accounts', 'type' => 'bool', 'group' => 'features'],
		'allow_additional_identities' => ['_section' => 'features', '_rule' => 'bool', 'label' => 'admin.f.allow_additional_identities', 'type' => 'bool', 'group' => 'features'],
		'popup_identity' => ['_section' => 'features', '_rule' => 'bool', 'label' => 'admin.f.popup_identity', 'type' => 'bool', 'help' => 'admin.f.popup_identity_help', 'group' => 'features'],
		'dangerous_actions' => ['_section' => 'features', '_rule' => 'bool', 'label' => 'admin.f.dangerous_actions', 'type' => 'bool', 'help' => 'admin.f.dangerous_actions_help', 'group' => 'features'],
		'user_defaults.*' => ['_section' => 'features'],
		'admin_user' => ['_section' => 'security', '_rule' => 'str', 'label' => 'admin.f.admin_user', 'type' => 'string', 'group' => 'account'],
		'admin_ip_allowlist' => ['_section' => 'security', '_rule' => 'csv_ip', 'label' => 'admin.f.admin_ip_allowlist', 'type' => 'string', 'help' => 'admin.f.admin_ip_allowlist_help', 'group' => 'access'],
		'login_max_attempts' => ['_section' => 'security', '_rule' => 'int:1:50', 'label' => 'admin.f.login_max_attempts', 'type' => 'integer', 'group' => 'access'],
		'login_lock_seconds' => ['_section' => 'security', '_rule' => 'int:30:86400', 'label' => 'admin.f.login_lock_seconds', 'type' => 'integer', 'group' => 'access'],
		'trusted_proxies' => ['_section' => 'security', '_rule' => 'csv_ip', 'label' => 'admin.f.trusted_proxies', 'type' => 'string', 'help' => 'admin.f.trusted_proxies_help', 'group' => 'access'],
		'force_https' => ['_section' => 'security', '_rule' => 'bool', 'label' => 'admin.f.force_https', 'type' => 'bool', 'group' => 'headers'],
		'hsts' => ['_section' => 'security', '_rule' => 'bool', 'label' => 'admin.f.hsts', 'type' => 'bool', 'help' => 'admin.f.hsts_help', 'group' => 'headers'],
		'cookie_samesite' => ['_section' => 'security', '_rule' => 'enum:Strict,Lax,None', 'label' => 'admin.f.cookie_samesite', 'type' => 'enum', 'group' => 'headers', 'options' => [
				'Strict' => 'Strict',
				'Lax' => 'Lax',
				'None' => 'admin.samesite_https'
			], 'help' => 'admin.f.cookie_samesite_help'],
		'csp_extra' => ['_section' => 'security', '_rule' => 'str', 'label' => 'admin.f.csp_extra', 'type' => 'string', 'help' => 'admin.f.csp_extra_help', 'group' => 'headers'],
		'secfetch_allow' => ['_section' => 'security', '_rule' => 'str', 'label' => 'admin.f.secfetch_allow', 'type' => 'string', 'help' => 'admin.f.secfetch_allow_help', 'group' => 'headers'],
		'ssl.verify_certificate' => ['_section' => 'security', '_rule' => 'bool', 'label' => 'admin.f.ssl.verify_certificate', 'type' => 'bool', 'help' => 'admin.f.ssl.verify_certificate_help', 'group' => 'tls'],
		'ssl.allow_self_signed' => ['_section' => 'security', '_rule' => 'bool', 'label' => 'admin.f.ssl.allow_self_signed', 'type' => 'bool', 'help' => 'admin.f.ssl.allow_self_signed_help', 'group' => 'tls'],
		'ssl.cafile' => ['_section' => 'security', '_rule' => 'str', 'label' => 'admin.f.ssl.cafile', 'type' => 'string', 'help' => 'admin.f.ssl.cafile_help', 'group' => 'tls'],
		'ssl.capath' => ['_section' => 'security', '_rule' => 'str', 'label' => 'admin.f.ssl.capath', 'type' => 'string', 'help' => 'admin.f.ssl.capath_help', 'group' => 'tls'],
		'ssl.security_level' => ['_section' => 'security', '_rule' => 'int:0:5', 'label' => 'admin.f.ssl.security_level', 'type' => 'integer', 'help' => 'admin.f.ssl.security_level_help', 'group' => 'tls'],
		'ssl.local_cert' => ['_section' => 'security', '_rule' => 'str', 'label' => 'admin.f.ssl.local_cert', 'type' => 'string', 'help' => 'admin.f.ssl.local_cert_help', 'group' => 'tls'],
		'ssl.disable_compression' => ['_section' => 'security', '_rule' => 'bool', 'label' => 'admin.f.ssl.disable_compression', 'type' => 'bool', 'help' => 'admin.f.ssl.disable_compression_help', 'group' => 'tls'],
		'debug' => ['_section' => 'logs', '_rule' => 'bool', 'label' => 'admin.f.debug', 'type' => 'bool', 'help' => 'admin.f.debug_help'],
		'logs.enabled' => ['_section' => 'logs', '_rule' => 'bool', 'label' => 'admin.f.logs.enabled', 'type' => 'bool'],
		'logs.level' => ['_section' => 'logs', '_rule' => 'int:0:7', 'label' => 'admin.f.logs.level', 'type' => 'enum', 'options' => [
				'7' => 'DEBUG',
				'6' => 'INFO',
				'5' => 'NOTICE',
				'4' => 'WARNING',
				'3' => 'ERROR',
				'2' => 'CRITICAL'
			]],
		'logs.syslog' => ['_section' => 'logs', '_rule' => 'bool', 'label' => 'admin.f.logs.syslog', 'type' => 'bool', 'help' => 'admin.f.logs.syslog_help'],
		'logs.time_zone' => ['_section' => 'logs', '_rule' => 'tz', 'label' => 'admin.f.logs.time_zone', 'type' => 'string', 'help' => 'admin.f.logs.time_zone_help'],
		'auth_logging' => ['_section' => 'logs', '_rule' => 'bool', 'label' => 'admin.f.auth_logging', 'type' => 'bool', 'help' => 'admin.f.auth_logging_help'],
		'auth_logging_filename' => ['_section' => 'logs', '_rule' => 'filename', 'label' => 'admin.f.auth_logging_filename', 'type' => 'string', 'help' => 'admin.f.auth_logging_filename_help'],
		'auth_logging_format' => ['_section' => 'logs', '_rule' => 'str', 'label' => 'admin.f.auth_logging_format', 'type' => 'string', 'help' => 'admin.f.auth_logging_format_help'],
		'labs.smtp_show_server_errors' => ['_section' => 'logs', '_rule' => 'bool', 'label' => 'admin.f.labs.smtp_show_server_errors', 'type' => 'bool', 'help' => 'admin.f.labs.smtp_show_server_errors_help'],
		'http.gzip' => ['_section' => 'performance', '_rule' => 'bool', 'label' => 'admin.f.http.gzip', 'type' => 'bool', 'help' => 'admin.f.http.gzip_help', 'group' => 'http'],
		'http.gzip_level' => ['_section' => 'performance', '_rule' => 'int:1:9', 'label' => 'admin.f.http.gzip_level', 'type' => 'integer', 'help' => 'admin.f.http.gzip_level_help', 'group' => 'http'],
		'http.gzip_min_size' => ['_section' => 'performance', '_rule' => 'int:0:1048576', 'label' => 'admin.f.http.gzip_min_size', 'type' => 'integer', 'help' => 'admin.f.http.gzip_min_size_help', 'group' => 'http'],
		'http.etag' => ['_section' => 'performance', '_rule' => 'bool', 'label' => 'admin.f.http.etag', 'type' => 'bool', 'help' => 'admin.f.http.etag_help', 'group' => 'http'],
		'http.assets_ttl' => ['_section' => 'performance', '_rule' => 'int:0:31536000', 'label' => 'admin.f.http.assets_ttl', 'type' => 'integer', 'help' => 'admin.f.http.assets_ttl_help', 'group' => 'http'],
		'http.favicon_ttl' => ['_section' => 'performance', '_rule' => 'int:0:31536000', 'label' => 'admin.f.http.favicon_ttl', 'type' => 'integer', 'help' => 'admin.f.http.favicon_ttl_help', 'group' => 'http'],
		'http.proxy_ttl' => ['_section' => 'performance', '_rule' => 'int:0:604800', 'label' => 'admin.f.http.proxy_ttl', 'type' => 'integer', 'help' => 'admin.f.http.proxy_ttl_help', 'group' => 'http'],
		'cache.enabled' => ['_section' => 'performance', '_rule' => 'bool', 'label' => 'admin.f.cache.enabled', 'type' => 'bool', 'help' => 'admin.f.cache.enabled_help', 'group' => 'cache'],
		'cache.domain_detect_ttl' => ['_section' => 'performance', '_rule' => 'int:60:604800', 'label' => 'admin.f.cache.domain_detect_ttl', 'type' => 'integer', 'help' => 'admin.f.cache.domain_detect_ttl_help', 'group' => 'cache'],
		'cache.update_ttl' => ['_section' => 'performance', '_rule' => 'int:60:86400', 'label' => 'admin.f.cache.update_ttl', 'type' => 'integer', 'help' => 'admin.f.cache.update_ttl_help', 'group' => 'cache'],
		'cache.gc_hours' => ['_section' => 'performance', '_rule' => 'int:0:720', 'label' => 'admin.f.cache.gc_hours', 'type' => 'integer', 'help' => 'admin.f.cache.gc_hours_help', 'group' => 'cache'],
		];
	}

	/** Métadonnées des sections UI (title/help), dans l'ordre du rendu. */
	public static function uiSections(): array
	{
		return [
		'general' => ['title' => 'common.general'],
		'domains' => ['title' => 'admin.domains', 'help' => 'admin.domains_help'],
		'database' => ['title' => 'admin.db_title', 'help' => 'admin.db_help'],
		'features' => ['title' => 'admin.features'],
		'security' => ['title' => 'admin.security'],
		'logs' => ['title' => 'admin.logs'],
		'performance' => ['title' => 'admin.performance'],
		];
	}

	/**
	 * Whitelist des clés plates éditables (chemin sans point, avec règle) -
	 * reproduit l'ancien EDITABLE de Admin\BaseController.
	 */
	public static function editable(): array
	{
		$out = [];
		foreach (self::fields() as $path => $def) {
			if (!str_contains($path, '.') && isset($def['_rule'])) {
				$out[$path] = $def['_rule'];
			}
		}
		return $out;
	}

	/**
	 * Règles des sections config imbriquées groupées par préfixe
	 * ('ssl.verify_certificate' > ['ssl']['verify_certificate']) - reproduit
	 * l'ancien SECTIONS de Admin\BaseController.
	 */
	public static function configSections(): array
	{
		$out = [];
		foreach (self::fields() as $path => $def) {
			if (str_contains($path, '.') && isset($def['_rule'])) {
				[$sec, $key] = explode('.', $path, 2);
				$out[$sec][$key] = $def['_rule'];
			}
		}
		return $out;
	}
}
