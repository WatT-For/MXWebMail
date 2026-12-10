<?php
declare(strict_types=1);

namespace MXWebMail\Service;

use MXWebMail\Config\Config;
use MXWebMail\Files;

/**
 * Journaux applicatifs (app.log) et d'authentification (auth.log, lu par
 * fail2ban) avec rotation par taille. Extrait de App (lot 5, S1a) - App
 * conserve des délégations log()/logAuth() pour les plugins, et la méthode
 * statique App::rotateLog() (API du driver vendored MailSo\Log\Drivers\File)
 * que ce service réutilise.
 */
final class Logger
{
	private \DateTimeZone|false|null $tzCache = null;

	/**
	 * $clientIp : callable renvoyant l'IP courante (App::clientIp) - injecté
	 * pour ne pas dépendre de l'état requête d'App.
	 */
	public function __construct(
		private readonly string $storageDir,
		private readonly Config $config,
		private readonly \Closure $clientIp,
	) {
	}

	public function log(string $level, string $message): void
	{
		$dir = $this->storageDir . '/logs';
		if (!is_dir($dir)) {
			mkdir($dir, 0700, true);
		}
		\MXWebMail\Application\App::rotateLog($dir . '/app.log', $this->logMaxSize(), $this->logKeep());
		$line = sprintf("[%s] [%s] %s\n",
			(new \DateTime('now', $this->logTimeZone()))->format('Y-m-d H:i:s'),
			strtoupper($level), $message);
		file_put_contents($dir . '/app.log', $line, FILE_APPEND | LOCK_EX);
	}

	/**
	 * Journal d'authentification dédié (ex. pour fail2ban).
	 * Placeholders : {date:FORMAT} {request:ip} {imap:login} {result}
	 */
	public function logAuth(string $login, string $result): void
	{
		if (!$this->config->get('auth_logging', false)) {
			return;
		}
		$dir = $this->storageDir . '/logs';
		Files::ensureDir($dir);
		$format = (string) $this->config->get('auth_logging_format',
			'{date:Y-m-d H:i:s} [{request:ip}] {imap:login} {result}');
		$now = new \DateTime('now', $this->logTimeZone());
		$line = (string) preg_replace_callback(
			'/\{date:([^}]*)\}/',
			fn(array $m) => $now->format($m[1] !== '' ? $m[1] : 'c'),
			$format
		);
		$line = strtr($line, [
			'{request:ip}' => ($this->clientIp)(),
			// CR/LF neutralisés : un login forgé pourrait injecter de fausses
			// lignes AUTH dans le fichier lu par fail2ban.
			'{imap:login}' => str_replace(["\r", "\n"], '', $login),
			'{result}'     => str_replace(["\r", "\n"], '', $result),
		]);
		$filename = basename((string) $this->config->get('auth_logging_filename', 'auth.log')) ?: 'auth.log';
		\MXWebMail\Application\App::rotateLog($dir . '/' . $filename, $this->logMaxSize(), $this->logKeep());
		file_put_contents($dir . '/' . $filename, rtrim($line) . "\n", FILE_APPEND | LOCK_EX);
	}

	/** logs.max_size (Mio) > octets ; défaut 5 Mio, minimum 1. */
	private function logMaxSize(): int
	{
		$logs = $this->config->get('logs');
		return max(1, (int) (is_array($logs) ? ($logs['max_size'] ?? 5) : 5)) * 1048576;
	}

	/** logs.keep : rotations conservées ; défaut 3, plafond 20. */
	private function logKeep(): int
	{
		$logs = $this->config->get('logs');
		return min(20, max(0, (int) (is_array($logs) ? ($logs['keep'] ?? 3) : 3)));
	}

	/** Fuseau des horodatages de log (logs.time_zone) ; null = défaut serveur. */
	private function logTimeZone(): ?\DateTimeZone
	{
		if ($this->tzCache === null) {
			$logs = $this->config->get('logs');
			try {
				$this->tzCache = is_array($logs) && ($logs['time_zone'] ?? '') !== ''
					? new \DateTimeZone((string) $logs['time_zone']) : false;
			} catch (\Throwable) {
				$this->tzCache = false;
			}
		}
		return $this->tzCache ?: null;
	}
}
