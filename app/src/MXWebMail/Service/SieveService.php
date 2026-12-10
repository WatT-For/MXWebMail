<?php
declare(strict_types=1);

namespace MXWebMail\Service;

use MXWebMail\Application\App;
use MXWebMail\Locale\Translates;
use MXWebMail\UserFacingException;

/**
 * Filtres ManageSieve : connexion, mapping des erreurs NO/BAD, scripts
 * et répondeur d'absence. Extrait de MailService (lot 6, sous-lot 3).
 * L'authentification et la mécanique Connect/Login partagées avec IMAP
 * restent dans MailService et sont injectées en closures.
 */
final class SieveService
{
	use Translates;

	private ?\MailSo\Sieve\SieveClient $client = null;

	/**
	 * $applyAuth : fn(\MailSo\Net\ConnectSettings): void.
	 * $connectClient : fn(object, object, string): void - Connect+Login et
	 * mapping commun des erreurs réseau/auth.
	 */
	public function __construct(
		private App $app,
		private readonly \Closure $applyAuth,
		private readonly \Closure $connectClient,
	) {
	}

	/** Coupe la connexion ManageSieve si elle existe. */
	public function disconnect(): void
	{
		try { $this->client?->Disconnect(); } catch (\Throwable) {}
		$this->client = null;
	}

	/** SieveClient connecté + authentifié (mêmes credentials IMAP). */
	public function sieve(): \MailSo\Sieve\SieveClient
	{
		if ($this->client === null) {
			$domain = $this->app->auth()->domainFor(
				$this->app->sessionDomain(), $this->app->isSecondaryAccount());
			if (empty($domain['sieve_host'])) {
				throw new \RuntimeException(
					$this->t('errors.sieve_not_configured', ['domain' => $domain['name'] ?? '']), 400);
			}
			$settings = AuthService::sieveSettings($domain);
			($this->applyAuth)($settings);

			$client = new \MailSo\Sieve\SieveClient();
			$client->SetLogger(\MXWebMail\API::Logger());
			$this->app->hooks()->run('sieve.before-connect', $client, $settings);
			($this->connectClient)($client, $settings, 'errors.sieve_unreachable');
			$this->client = $client;
		}
		return $this->client;
	}

	/**
	 * Exécute une commande ManageSieve avec mapping des erreurs : sans lui,
	 * tout NO/BAD remonte en NegativeResponseException (code 0) > 500
	 * "Erreur interne" opaque. (NONEXISTENT) > 404, autre refus > 400
	 * avec le motif serveur nettoyé, login > 401.
	 */
	private function sieveRun(callable $fn): mixed
	{
		try {
			return $fn($this->sieve());
		} catch (\MailSo\Sieve\Exceptions\LoginException $e) {
			throw new UserFacingException($this->t('errors.bad_credentials'), 401, $e);
		} catch (\MailSo\Sieve\Exceptions\NegativeResponseException $e) {
			if (str_contains($e->getMessage(), '(NONEXISTENT)')) {
				throw new UserFacingException(
					$this->t('errors.filter_not_found'), 404, $e);
			}
			throw new UserFacingException(
				$this->t('errors.sieve_rejected',
					['detail' => self::sieveErrorDetail($e->getMessage())]), 400, $e);
		}
	}

	/**
	 * Dernière ligne d'un NO/BAD ManageSieve > texte affichable : CRLF
	 * aplaties, préfixes "NO "/"BAD " et noms de fichier temporaires
	 * Dovecot ("<epoch>.M..P...<host>.tmp:" - qui fuiterait l'hostname)
	 * retirés.
	 */
	private static function sieveErrorDetail(string $message): string
	{
		$detail = (string) preg_replace('/\s*\r?\n\s*/', ' ', trim($message));
		$detail = (string) preg_replace('/^(NO|BAD)\s+/i', '', $detail);
		$detail = trim((string) preg_replace('/[0-9]+\.\S*\.tmp:\s*/', '', $detail));
		return $detail !== '' ? $detail : 'NO';
	}

	/** Scripts + modules Sieve annoncés par le serveur (l'assistant les
	 *  utilise pour masquer les actions/opérateurs non supportés). */
	public function filtersList(): array
	{
		$out = [];
		foreach ($this->sieveRun(fn($s) => $s->ListScripts()) as $name => $active) {
			$out[] = ['name' => $name, 'active' => (bool) $active];
		}
		return ['scripts' => $out, 'modules' => $this->sieve()->Modules()];
	}

	public function filterGet(string $name): string
	{
		return $this->sieveRun(fn($s) => $s->GetScript($name));
	}

	public function filterCheck(string $source): void
	{
		// Pré-contrôle local des extensions "require" : refus immédiat et
		// lisible, indépendant du support CHECKSCRIPT (sauté si le serveur
		// n'annonce pas sa capacité SIEVE).
		$modules = $this->sieve()->Modules();
		if ($modules
			&& preg_match_all('/^\s*require\s+(\[[^\]]*\]|"[^"]+")\s*;/im',
				$source, $m)) {
			$missing = [];
			foreach ($m[1] as $capList) {
				foreach ((array) (json_decode($capList, true) ?? []) as $cap) {
					if (!in_array(strtolower((string) $cap), $modules, true)) {
						$missing[] = (string) $cap;
					}
				}
			}
			if ($missing) {
				throw new UserFacingException(
					$this->t('errors.sieve_module',
						['module' => implode(', ', $missing)]), 400);
			}
		}
		try {
			$this->sieve()->CheckScript($source);
		} catch (\MailSo\Sieve\Exceptions\NegativeResponseException $e) {
			// BAD = commande inconnue du serveur (CHECKSCRIPT optionnelle,
			// RFC 5804) : PUTSCRIPT rejouera la validation - ne pas bloquer.
			if (str_starts_with($e->getMessage(), 'BAD')) {
				$this->app->log('warning',
					'CHECKSCRIPT non supporte : ' . $e->getMessage());
				return;
			}
			throw new UserFacingException(
				$this->t('errors.sieve_rejected',
					['detail' => self::sieveErrorDetail($e->getMessage())]), 400, $e);
		}
	}

	/** $oldName non null ≠ $name : renommage (PUT nouveau + DELETE ancien -
	 *  ne dépend pas de la capacité RENAMESCRIPT, optionnelle). SETACTIVE
	 *  avant DELETE si l'ancien était actif : DELETESCRIPT refuse un script
	 *  actif et l'état actif est ainsi conservé. */
	public function filterSave(string $name, string $source, ?string $oldName = null): void
	{
		$this->sieveRun(fn($s) => $s->PutScript($name, $source));
		if ($oldName !== null && $oldName !== $name
			&& array_key_exists($oldName,
				$scripts = $this->sieveRun(fn($s) => $s->ListScripts()))) {
			if ($scripts[$oldName]) {
				$this->sieveRun(fn($s) => $s->SetActiveScript($name));
			}
			try {
				$this->sieveRun(fn($s) => $s->DeleteScript($oldName));
			} catch (UserFacingException $e) {
				// Ancien nom déjà supprimé entre LISTSCRIPTS et DELETE :
				// NONEXISTENT est l'état attendu > on continue.
				if ($e->getCode() !== 404) { throw $e; }
			}
		}
	}

	public function filterActivate(string $name): void
	{
		$this->sieveRun(fn($s) => $s->SetActiveScript($name));
	}

	/** SETACTIVE "" : désactive le script actif (RFC 5804). */
	public function filterDeactivate(): void
	{
		$this->sieveRun(fn($s) => $s->SetActiveScript(''));
	}

	public function filterDelete(string $name): void
	{
		$this->sieveRun(fn($s) => $s->DeleteScript($name));
	}

	/** GetScript tolérant : script disparu entre LISTSCRIPTS et GETSCRIPT > null. */
	private function sieveGetOrNull(string $name): ?string
	{
		try {
			return $this->sieveRun(fn($s) => $s->GetScript($name));
		} catch (UserFacingException $e) {
			if ($e->getCode() !== 404) { throw $e; }
			return null;
		}
	}

	/**
	 * Scripts ManageSieve classés en un passage : [nom du script actif
	 * (null si aucun), {nom: doc marqueur parsé|null}]. Un seul GetScript
	 * par script (N+1 round-trips sinon) - le doc de l'actif est réutilisé
	 * par l'appelant au lieu d'être re-fetché.
	 */
	private function sieveScriptDocs(): array
	{
		$scripts = $this->sieveRun(fn($s) => $s->ListScripts());
		$active = null;
		$docs = [];
		foreach (array_keys($scripts) as $name) {
			$src = $this->sieveGetOrNull((string) $name);
			$docs[$name] = $src === null
				? null
				: \MXWebMail\Sieve\ScriptBuilder::parseMarker($src);
			if ($scripts[$name]) {
				$active = (string) $name;
			}
		}
		return [$active, $docs];
	}

	/**
	 * Configuration du répondeur d'absence (Sieve vacation) : lue dans le
	 * doc géré (marqueur MXWM-RULES) du script actif. 'managed' indique si
	 * le script actif est géré par l'assistant - un script externe n'est
	 * jamais réécrit silencieusement.
	 */
	public function vacationGet(): array
	{
		$sieve = $this->sieve();
		[$active, $docs] = $this->sieveScriptDocs();
		$managed = array_map('strval', array_keys(array_filter($docs)));
		$vacation = $active !== null && in_array($active, $managed, true)
			? ($docs[$active]['vacation'] ?? null) : null;
		return [
			'script'  => $active,
			'managed' => $active !== null && in_array($active, $managed, true),
			'vacation'=> $vacation,
			'modules' => $sieve->Modules(),
		];
	}

	/**
	 * Écrit la config vacation dans le document géré : script actif géré
	 * s'il existe, sinon premier script géré activé, sinon nouveau script
	 * 'mxwebmail' activé. Script actif non géré > refus (409).
	 */
	public function vacationSave(array $vacation): void
	{
		$sieve = $this->sieve();
		if (!in_array('vacation', $sieve->Modules(), true)) {
			throw new \RuntimeException(
				$this->t('errors.sieve_module', ['module' => 'vacation']), 400);
		}
		[$active, $docs] = $this->sieveScriptDocs();
		$managed = array_filter($docs);
		if ($active !== null) {
			if (!isset($managed[$active])) {
				throw new \RuntimeException($this->t('errors.sieve_unmanaged'), 409);
			}
			$target = $active;
		} else {
			$target = $managed ? (string) array_key_first($managed) : 'mxwebmail';
			$managed[$target] ??= ['rules' => []];
		}
		$doc = $managed[$target];
		$doc['vacation'] = $vacation;
		$source = \MXWebMail\Sieve\ScriptBuilder::compile($doc, $this->app->locale());
		$this->filterCheck($source);
		$this->sieveRun(fn($s) => $s->PutScript($target, $source));
		// Activation uniquement si le répondeur est actif et le script ne l'est pas
		if (!empty($vacation['enabled']) && $active !== $target) {
			$this->sieveRun(fn($s) => $s->SetActiveScript($target));
		}
	}
}
