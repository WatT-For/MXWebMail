<?php
declare(strict_types=1);

namespace MXWebMail\Controller\Api;


/**
 * Helpers du proxy HTTP sortant (images distantes, avatars) : résolution
 * des redirections, allowlist d'hôtes et blocage SSRF. Consommé par
 * ApiController (proxy d'images) et MessagesController (cid: externes) -
 * la classe consommatrice doit exposer $this->app.
 */
trait ProxyGuard
{
	/**
	 * Résout un Location de redirection (RFC 7231 relative-ref) :
	 * absolu http(s), protocol-relative, chemin absolu, query, fragment
	 * ou relatif résolu contre le répertoire de la base (RFC 3986 §5.2.4).
	 * Toute autre forme est refusée. userinfo/pass de la base jamais propagés.
	 */
	protected static function resolveRedirect(string $base, string $location): ?string
	{
		return \MXWebMail\Service\OutboundHttp::resolveRedirect($base, $location);
	}

	/** Allowlist optionnelle + blocage IP privée/réservée. Retourne null si OK. */
	protected function proxyUrlError(string $url, array $allow): ?string
	{
		$host = parse_url($url, PHP_URL_HOST);
		if ($allow && !self::hostAllowed((string) $host, $allow)) {
			$this->app->log('warning', "Proxy image refusé (allowlist) host={$host}");
			return 'allowlist';
		}
		// Garde SSRF commune : resolution A + AAAA, fail-closed sur DNS-KO.
		$reason = $this->app->publicHostBlockReason((string) $host);
		if ($reason !== null) {
			$this->app->log('warning',
				"Proxy image refusé (SSRF) host={$host} reason={$reason}");
			return 'ssrf';
		}
		return null;
	}

	/** Allowlist proxy : match exact ou wildcard '*.domaine'. */
	protected static function hostAllowed(string $host, array $allow): bool
	{
		return \MXWebMail\Service\OutboundHttp::hostAllowed($host, $allow);
	}
}
