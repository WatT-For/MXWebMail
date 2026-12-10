<?php
declare(strict_types=1);

namespace MXWebMail\Service;

use MXWebMail\Application\App;
use MXWebMail\Locale\Translates;
use MXWebMail\UserFacingException;

/**
 * Expédition SMTP : envoi composé, bounce Resent-*, dialogue MAIL FROM/
 * RCPT TO/DATA, canonicalisation des en-têtes exigée par certains hôtes.
 * Extrait de MailService (lot 6, sous-lot 2). Les opérations IMAP et
 * l'authentification partagée restent dans MailService et sont injectées
 * en closures pour ne pas dupliquer leur logique ni créer de dépendance
 * circulaire directe.
 */
final class SmtpSender
{
	use Translates;

	/**
	 * $applyAuth : fn(\MailSo\Net\ConnectSettings): void - applique les
	 * credentials de session aux settings SMTP.
	 * $mimeStream : fn(string, int, string, callable, ?array): bool.
	 * $appendMessage : fn(string, string, array): int.
	 * $specialFolder : fn(string): ?string.
	 */
	public function __construct(
		private App $app,
		private readonly \Closure $applyAuth,
		private readonly \Closure $mimeStream,
		private readonly \Closure $appendMessage,
		private readonly \Closure $specialFolder,
	) {
	}

	public function send(\MailSo\Mime\Message $message): void
	{
		$this->app->hooks()->run('message.before-send', $message);
		// Bcc retiré du DATA : l'en-tête ne doit pas fuiter vers les destinataires.
		$stream = $message->ToStream(true);
		$from = $message->GetFrom();
		$this->smtpSendRaw(
			$from?->GetEmail(),
			array_map(static fn ($r) => $r->GetEmail(),
				iterator_to_array($message->GetRcpt())),
			$stream,
			fstat($stream)['size'] ?? 0
		);

		// Copie dans le dossier Éléments envoyés (l'échec ne doit pas faire
		// échouer l'envoi). Bcc conservé ici - ToString(false) : l'expéditeur
		// doit retrouver ses destinataires Cci dans sa copie.
		try {
			$sent = ($this->specialFolder)('sent');
			if ($sent !== null) {
				($this->appendMessage)($message->ToString(false), $sent, ['\\Seen']);
			}
		} catch (\Throwable $e) {
			$this->app->log('warning', 'Append Sent échoué: ' . $e->getMessage());
		}
	}

	/** "Renvoyer tel quel" (bounce) : le source brut est re-expédié préfixé
	 *  des champs Resent-* (RFC 5322 §3.6.6 - prepended comme les champs
	 *  trace). MAIL FROM = utilisateur de session, RCPT TO = destinataire
	 *  saisi. Pas de copie Sent (ce n'est pas un nouveau message) et pas de
	 *  hook message.before-send (pas d'objet Mime\Message). */
	public function bounce(string $folder, int $uid, string $to): void
	{
		$raw = null;
		if (!($this->mimeStream)($folder, $uid, '', function ($r) use (&$raw) {
			$raw = fopen('php://temp', 'w+b');
			stream_copy_to_stream($r, $raw);
		}) || !is_resource($raw)) {
			throw new \RuntimeException($this->t('errors.not_found'), 404);
		}
		$out = fopen('php://temp', 'w+b');
		fwrite($out,
			'Resent-Date: ' . date(\DateTimeInterface::RFC2822) . "\r\n"
			. 'Resent-From: <' . $this->app->sessionEmail() . ">\r\n"
			. 'Resent-To: <' . $to . ">\r\n"
			. 'Resent-Message-ID: <' . bin2hex(random_bytes(16))
				. '@' . \MailSo\Smtp\SmtpClient::EhloHelper() . ">\r\n");
		rewind($raw); // le callback mimeStream l'a laissé en fin de flux
		stream_copy_to_stream($raw, $out);
		fclose($raw);
		rewind($out);
		$this->smtpSendRaw(($this->app->sessionEmail() ?: null), [$to],
			$out, fstat($out)['size'] ?? 0);
	}

	/** Hôtes SMTP exigeant des en-têtes en ordre canonique (Free : 550 Spam
	 *  Detected sinon - l'ordre technique-en-tête de MailSo est un fingerprint
	 *  de bot pour leur filtre, constaté par bissection openssl). */
	private const SMTP_CANONICAL_HEADERS = ['smtp.free.fr'];

	/** Corps SMTP partagé send/bounce : résolution domaine + auth + dialogue
	 *  (MailFrom/Rcpt/DATA). $mailFrom null > username des settings. */
	private function smtpSendRaw(?string $mailFrom, array $rcpts, $stream, int $size): void
	{
		$domain = $this->app->auth()->domainFor(
			$this->app->sessionDomain(), $this->app->isSecondaryAccount());
		$settings = AuthService::smtpSettings($domain);
		($this->applyAuth)($settings);

		if (\in_array(\strtolower($settings->host), self::SMTP_CANONICAL_HEADERS, true)) {
			$stream = self::canonicalizeHeaders($stream);
			$size = fstat($stream)['size'] ?? $size;
		}

		$smtp = new \MailSo\Smtp\SmtpClient();
		$smtp->SetLogger(\MXWebMail\API::Logger());
		$smtp->Settings = $settings;
		$this->app->hooks()->run('smtp.before-connect', $smtp, $settings);
		try {
			$smtp->Connect($settings);
			// useAuth=false (option du domaine) : pas de commande AUTH -
			// relais interne ou serveur SMTP sans authentification.
			if ($settings->useAuth) {
				$smtp->Login($settings);
			}

			$smtp->MailFrom($mailFrom ?: $settings->username, $size);
			foreach ($rcpts as $rcpt) {
				$smtp->Rcpt($rcpt);
			}
			$smtp->DataWithStream($stream);
		} catch (\MailSo\Smtp\Exceptions\ResponseException $e) {
			// Réponse brute du serveur utile au diagnostic (quota, adresse
			// refusée) - n'affichée que si labs.smtp_show_server_errors l'active.
			$msg = $this->t('errors.send_failed');
			if ($settings->viewErrors) {
				$msg .= ' : ' . $e->getMessage();
			} else {
				$this->app->log('error', 'Envoi SMTP refusé : ' . $e->getMessage());
			}
			throw new UserFacingException($msg, 502, $e);
		} catch (\MailSo\Net\Exceptions\ConnectionException
			| \MailSo\Net\Exceptions\SocketReadException
			| \MailSo\Net\Exceptions\SocketReadTimeoutException
			| \MailSo\Net\Exceptions\SocketWriteException $e) {
			// Panne amont : remonter brut - le dispatcher mappe en 503 +
			// message "serveur injoignable / connexion interrompue".
			$this->app->log('error', 'Envoi SMTP impossible : ' . $e->getMessage());
			throw $e;
		} catch (\Throwable $e) {
			// Refus protocolaire inattendu ou bug : pas de détail technique.
			$this->app->log('error', 'Envoi SMTP échoué : ' . $e->getMessage());
			throw new UserFacingException($this->t('errors.send_failed'), 502, $e);
		} finally {
			// En cas d'exception mid-dialogue la socket resterait ouverte.
			try { $smtp->Disconnect(); } catch (\Throwable) {}
		}
	}

	/** En-têtes que Free rejette quelle que soit leur position (prouvé par
	 *  rejeu) : retirés du DATA. Disposition-Notification-To dégrade l'accusé
	 *  de réception en envoi simple, X-Originating-IP concerne le plugin
	 *  optionnel éponyme. */
	private const SMTP_OMIT_HEADERS = [
		'Disposition-Notification-To:', 'X-Originating-IP:'];

	/** En-têtes placés en tête du bloc canonique, dans cet ordre. */
	private const LEADING_HEADERS = [
		'Resent-', 'From:', 'Reply-To:', 'To:', 'Cc:', 'Subject:', 'Date:',
		'Message-ID:', 'In-Reply-To:', 'References:'];

	/** En-têtes MIME relégués en fin de bloc canonique, dans cet ordre. */
	private const TRAILING_HEADERS = [
		'MIME-Version:', 'Content-Type:', 'Content-Transfer-Encoding:'];

	/** Réordonne le bloc d'en-têtes du flux RFC822 : Resent-* d'abord (champs
	 *  prepended, RFC 5322 §3.6.6), puis identité From/Reply-To/To/Cc/Subject/
	 *  Date, puis Message-ID/In-Reply-To/References (threading, exigé avant le
	 *  bloc MIME par Free), puis le reste dans l'ordre d'origine, puis
	 *  MIME-Version/Content-Type/CTE en fin. Les en-têtes SMTP_OMIT_HEADERS
	 *  sont supprimés. MailSo fige l'ordre dans ToStream() (défauts ajoutés
	 *  en tête) d'où la réécriture post-sérialisation. Corps et pliures
	 *  d'en-têtes préservés. */
	private static function canonicalizeHeaders($stream)
	{
		$raw = stream_get_contents($stream);
		fclose($stream);
		$pos = strpos($raw, "\r\n\r\n");
		$head = false === $pos ? $raw : substr($raw, 0, $pos);
		$rest = false === $pos ? '' : substr($raw, $pos);
		// Rattache les lignes pliées (continuation espace/tab) à leur en-tête.
		$headers = [];
		foreach (explode("\r\n", $head) as $line) {
			if ('' !== $line && ' ' !== $line[0] && "\t" !== $line[0]) {
				$headers[] = $line;
			} elseif ($headers) {
				$headers[count($headers) - 1] .= "\r\n" . $line;
			}
		}
		// Un passage : chaque en-tête reçoit son rang canonique (LEADING
		// < reste < TRAILING) ; le tri stable préserve l'ordre d'origine
		// au sein du "reste". Les en-têtes omis sont supprimés.
		$ranked = [];
		foreach ($headers as $h) {
			$rank = self::headerOrderRank($h);
			if ($rank !== null) {
				$ranked[] = [$rank, $h];
			}
		}
		usort($ranked, fn($a, $b) => $a[0] <=> $b[0]); // stable depuis PHP 8.0
		$out = array_column($ranked, 1);
		$outStream = fopen('php://temp', 'w+b');
		fwrite($outStream, implode("\r\n", $out) . $rest);
		rewind($outStream);
		return $outStream;
	}

	/**
	 * Rang canonique d'un en-tête : LEADING_HEADERS (0..n) < reste < TRAILING
	 * (+1 décalage pour rester après le rang "reste"). null = en-tête omis.
	 */
	private static function headerOrderRank(string $h): ?int
	{
		foreach (self::SMTP_OMIT_HEADERS as $p) {
			if (0 === stripos($h, $p)) {
				return null;
			}
		}
		foreach (self::LEADING_HEADERS as $i => $p) {
			if (0 === stripos($h, $p)) {
				return $i;
			}
		}
		foreach (self::TRAILING_HEADERS as $i => $p) {
			if (0 === stripos($h, $p)) {
				return count(self::LEADING_HEADERS) + 1 + $i;
			}
		}
		return count(self::LEADING_HEADERS);
	}
}
