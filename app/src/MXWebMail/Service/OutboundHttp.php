<?php
declare(strict_types=1);

namespace MXWebMail\Service;

use MXWebMail\Config\Config;

/**
 * Client HTTP sortant orienté service (lot 5, D2) : politique par appel,
 * validation SSRF de chaque hôte et de CHAQUE redirection (sinon une 302
 * vers une IP interne contournerait le filtre), allowlist éventuelle,
 * limite de taille, timeout, règle de méthode 301/302/303 vs 307/308 et
 * transports en cascade explicitement choisis. Ne remplace ni GitHubClient
 * ni App::httpGet() (pas de redirections suivies) - les deux boucles de
 * redirection historiques (proxy d'images, désabonnement one-click)
 * délèguent ici.
 *
 * La validation d'hôte est injectée en closure (App::publicHostBlockReason)
 * - le service ne dépend pas du conteneur et reste testable hors réseau
 * public (le test injecte un validateur simulé).
 */
final class OutboundHttp
{
	/**
	 * $hostBlockReason : fn(string $host): ?string - null = hôte public,
	 * sinon 'dns'|'literal'|'private'. $requestFactory : fn(string $type,
	 * array $opts): \MXWebMailLib\HTTP\Request - préconfigurée TLS par App
	 * (CA bundle système ou ssl.cafile), injectée pour la testabilité.
	 */
	public function __construct(
		private readonly \Closure $hostBlockReason,
		private readonly \Closure $requestFactory,
	) {
	}

	/**
	 * Requête sortante avec revalidation à chaque hop. Politique :
	 * - method, url (requis) ; body, headers (tableau de lignes)
	 * - allowlist : hôtes exacts ou '*.domaine' ([] = pas de filtre)
	 * - maxHops : redirections max suivies (défaut 3) ; redirectSchemes :
	 *   motifs acceptés pour une cible de redirection (défaut '#^https?://#i')
	 * - redirectMethod : 'rfc' (301/302/303 > GET, 307/308 conservent) ou 'keep'
	 * - timeout (s), maxKb (corps capé), userAgent
	 * - transports : cascade ordonnée parmi 'curl', 'socket', 'stream'
	 * - onBlocked : fn(url, 'allowlist'|'ssrf', subreason) avant abandon
	 * Retour : ['status', 'headers', 'body', 'url' effective, 'transport',
	 * 'blocked' => ?[type, subreason, url], 'error' => ?string] - blocked et
	 * error sont exclusifs d'un résultat HTTP.
	 */
	public function fetch(array $policy): array
	{
		$method = strtoupper((string) ($policy['method'] ?? 'GET'));
		$url = (string) ($policy['url'] ?? '');
		$body = $policy['body'] ?? null;
		$headers = (array) ($policy['headers'] ?? []);
		$allow = (array) ($policy['allowlist'] ?? []);
		$maxHops = (int) ($policy['maxHops'] ?? 3);
		$schemes = (string) ($policy['redirectSchemes'] ?? '#^https?://#i');
		$methodRule = (string) ($policy['redirectMethod'] ?? 'rfc');
		$timeout = (int) ($policy['timeout'] ?? 8);
		$maxKb = (int) ($policy['maxKb'] ?? 1024);
		$ua = (string) ($policy['userAgent'] ?? '');
		$transports = (array) ($policy['transports'] ?? ['curl', 'socket']);
		$onBlocked = $policy['onBlocked'] ?? null;

		for ($hop = 0; $hop <= $maxHops; $hop++) {
			// Validation de l'hôte courant (premier hop et chaque redirection).
			$host = (string) parse_url($url, PHP_URL_HOST);
			if ($allow && !self::hostAllowed($host, $allow)) {
				if ($onBlocked !== null) {
					$onBlocked($url, 'allowlist', '');
				}
				return ['blocked' => ['allowlist', '', $url], 'error' => null];
			}
			$reason = ($this->hostBlockReason)($host);
			if ($reason !== null) {
				if ($onBlocked !== null) {
					$onBlocked($url, 'ssrf', $reason);
				}
				return ['blocked' => ['ssrf', $reason, $url], 'error' => null];
			}

			// Transports en cascade : le premier qui produit une réponse
			// gagne, les erreurs sont concaténées pour le log de l'appelant.
			$result = null;
			$err = '';
			foreach ($transports as $type) {
				try {
					$result = 'stream' === $type
						? $this->fetchStream($method, $url,
							'POST' === $method ? $body : null, $headers,
							$timeout, $maxKb, $ua)
						: $this->fetchLib($type, $method, $url,
							'POST' === $method ? $body : null, $headers,
							$timeout, $maxKb, $ua);
					break;
				} catch (\Throwable $e) {
					$err .= ($err !== '' ? ' | ' : '') . "[{$type}] " . $e->getMessage();
				}
			}
			if ($result === null) {
				return ['blocked' => null, 'error' => $err !== '' ? $err : 'transport',
					'url' => $url];
			}

			$status = (int) $result['status'];
			$hopLimit = false;
			if ($status >= 300 && $status < 400) {
				$loc = '';
				foreach ((array) ($result['headers']['location'] ?? []) as $l) {
					$loc = (string) $l;
					break;
				}
				$next = $loc !== '' ? self::resolveRedirect($url, $loc) : null;
				$followable = $next !== null && preg_match($schemes, $next);
				if ($followable && $hop < $maxHops) {
					$url = $next;
					if ('rfc' === $methodRule
						&& in_array($status, [301, 302, 303], true)) {
						$method = 'GET';
						$body = null;
					}
					continue; // revalidation au prochain tour
				}
				// Redirection non suivie : hopLimit distingue "chaîne trop
				// longue" (cible valide, limite atteinte) de "non suivable"
				// (cible non résolvable ou scheme refusé) - l'appelant décide.
				$hopLimit = (bool) $followable;
			}
			return [
				'status' => $status,
				'headers' => $result['headers'],
				'body' => $result['body'],
				'url' => $url,
				'transport' => $result['transport'],
				'hopLimit' => $hopLimit,
				'blocked' => null,
				'error' => null,
			];
		}
		return ['blocked' => null, 'error' => 'max_hops'];
	}

	/** Transport MXWebMailLib\HTTP\Request (curl ou socket), redirects OFF. */
	private function fetchLib(string $type, string $method, string $url,
		mixed $body, array $headers, int $timeout, int $maxKb, string $ua): array
	{
		$opts = ['timeout' => $timeout, 'max_response_kb' => $maxKb, 'max_redirects' => 0];
		if ($ua !== '') {
			$opts['user_agent'] = $ua;
		}
		$http = ($this->requestFactory)($type, $opts);
		// GET : body null (doRequest l'ajouterait à l'URL).
		$res = $http->doRequest($method, $url, 'GET' === $method ? null : $body, $headers);
		if (!$res) {
			throw new \RuntimeException('pas de réponse (timeout)');
		}
		$hdrs = [];
		foreach ($res->getHeaders() as $name => $values) {
			$hdrs[strtolower((string) $name)] = (array) $values;
		}
		return ['status' => (int) $res->status, 'headers' => $hdrs,
			'body' => $res->body, 'transport' => $type];
	}

	/**
	 * Transport streams (file_get_contents) : indépendant de curl et capable
	 * de lire exactement maxKb via le paramètre length. max_redirects=0 et
	 * ignore_errors pour piloter la boucle de redirection soi-même.
	 */
	private function fetchStream(string $method, string $url, mixed $body,
		array $headers, int $timeout, int $maxKb, string $ua): array
	{
		$opts = [
			'method' => $method,
			'timeout' => $timeout,
			'max_redirects' => 0,
			'ignore_errors' => true,
			'user_agent' => $ua !== '' ? $ua : 'MXWebMail',
		];
		if ($headers) {
			$opts['header'] = implode("\r\n", $headers);
		}
		if ($body !== null && 'GET' !== $method) {
			$opts['content'] = $body;
		}
		$ctx = stream_context_create(['http' => $opts]);
		$out = @file_get_contents($url, false, $ctx, 0, $maxKb * 1024);
		$status = 0;
		$hdrs = [];
		foreach ($http_response_header ?? [] as $i => $h) {
			if ($i === 0 && preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) {
				$status = (int) $m[1];
			} elseif (strpos($h, ':') !== false) {
				[$n, $v] = explode(':', $h, 2);
				$hdrs[strtolower(trim($n))][] = trim($v);
			}
		}
		if ($out === false && $status === 0) {
			throw new \RuntimeException(error_get_last()['message'] ?? 'échec stream');
		}
		return ['status' => $status, 'headers' => $hdrs,
			'body' => $out === false ? null : $out, 'transport' => 'stream'];
	}

	/**
	 * Résout un Location de redirection (RFC 7231 relative-ref) : absolu
	 * http(s), protocol-relative, chemin absolu, query, fragment ou relatif
	 * résolu contre le répertoire de la base (RFC 3986 §5.2.4). Toute autre
	 * forme est refusée. userinfo/pass de la base jamais propagés.
	 * Copie canonique - ProxyGuard y délègue.
	 */
	public static function resolveRedirect(string $base, string $location): ?string
	{
		// Le fragment n'est jamais envoyé au serveur.
		$location = (string) preg_replace('/#.*$/', '', $location);
		if (preg_match('#^https?://#i', $location)) {
			return $location;
		}
		$p = parse_url($base);
		if (!$p || empty($p['scheme']) || empty($p['host'])) {
			return null;
		}
		$origin = $p['scheme'] . '://' . $p['host']
			. (isset($p['port']) ? ':' . $p['port'] : '');
		if (str_starts_with($location, '//')) {
			return $p['scheme'] . ':' . $location;
		}
		if (str_starts_with($location, '/')) {
			return $origin . $location;
		}
		$basePath = (string) ($p['path'] ?? '/');
		if (str_starts_with($location, '?')) {
			return $origin . ($basePath !== '' ? $basePath : '/') . $location;
		}
		if ('' === $location) {
			return $origin . ($basePath !== '' ? $basePath : '/')
				. (isset($p['query']) ? '?' . $p['query'] : '');
		}
		// Relatif : tout préfixe scheme non-http(s) est refusé (javascript:, data:…)
		if (preg_match('/^[a-z][a-z0-9+.\-]*:/i', $location)) {
			return null;
		}
		$query = '';
		if (false !== ($q = strpos($location, '?'))) {
			$query = substr($location, $q);
			$location = substr($location, 0, $q);
		}
		// Répertoire de la base sans dirname() - sous Windows dirname('/') = '\'.
		$path = substr($basePath, 0, (int) strrpos($basePath, '/') + 1) . $location;
		$segments = [];
		foreach (explode('/', $path) as $seg) {
			if ('..' === $seg) {
				array_pop($segments);
			} elseif ('.' !== $seg && '' !== $seg) {
				$segments[] = $seg;
			}
		}
		return $origin . '/' . implode('/', $segments) . $query;
	}

	/** Allowlist : match exact ou wildcard '*.domaine'. */
	public static function hostAllowed(string $host, array $allow): bool
	{
		$host = strtolower($host);
		foreach ($allow as $entry) {
			$entry = strtolower($entry);
			if ($entry === $host
				|| (str_starts_with($entry, '*.') && str_ends_with($host, substr($entry, 1)))) {
				return true;
			}
		}
		return false;
	}
}
