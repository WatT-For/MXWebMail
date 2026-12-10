<?php
declare(strict_types=1);

namespace MXWebMail\Service;

use MXWebMail\Application\App;
use MXWebMail\Files;
use MXWebMail\Locale\Translates;
use MXWebMail\Security\CredentialCrypt;
use MXWebMail\UserFacingException;

/**
 * Façade MailSo : ouvre une connexion IMAP à la demande avec les
 * credentials chiffrés de la session, expose les opérations haut niveau.
 */
final class MailService
{
	use Translates;

	public const SPECIAL_ROLES = FolderService::SPECIAL_ROLES;

	private ?\MailSo\Mail\MailClient $client = null;
	private ?FolderService $folderService = null;
	private ?SmtpSender $smtpSender = null;
	private ?SieveService $sieveService = null;

	public function __construct(private App $app) {}

	/**
	 * Credentials de session > réglages MailSo. Compte mot de passe :
	 * passphrase = mot de passe IMAP déchiffré. Compte OAuth2 : passphrase =
	 * access token frais (refresh échangé à la volée) + mécanismes SASL
	 * OAUTHBEARER/XOAUTH2 - les mécanismes par défaut échoueraient le token.
	 */
	private function applyAuth(\MailSo\Net\ConnectSettings $settings): void
	{
		$settings->username = $settings->fixUsername($this->app->sessionEmail());
		if (($this->app->sessionAuthProvider()) !== 'password') {
			$settings->passphrase = $this->app->oauth()->accessToken(
				$this->app->sessionAccountId(), $this->app->sessionUserId());
			$settings->SASLMechanisms = ['OAUTHBEARER', 'XOAUTH2'];
			return;
		}
		$password = CredentialCrypt::decrypt($this->app->sessionImapPass(), $this->app->storageDir());
		if ($password === null) {
			throw new \RuntimeException($this->t('errors.unauthenticated'), 401);
		}
		$settings->passphrase = $password;
	}

	/** MailClient connecté + authentifié (lazy). */
	public function client(): \MailSo\Mail\MailClient
	{
		if ($this->client === null) {
			if ($this->app->sessionEmail() === '' || $this->app->sessionImapPass() === '') {
				throw new \RuntimeException($this->t('errors.unauthenticated'), 401);
			}
			$domain = $this->app->auth()->domainFor(
				$this->app->sessionDomain(), $this->app->isSecondaryAccount());

			$settings = AuthService::imapSettings($domain);
			$this->applyAuth($settings);

			$client = new \MailSo\Mail\MailClient();
			$client->SetLogger(\MXWebMail\API::Logger());

			$imap = $client->ImapClient();
			$imap->Settings = $settings;
			$this->app->hooks()->run('imap.before-connect', $imap, $settings);
			$this->connectClient($imap, $settings, 'errors.imap_unreachable');

			$this->client = $client;
		}
		return $this->client;
	}

	/**
	 * Coupe les connexions et vide les caches par compte. Requis avant un
	 * changement de compte en cours de requête (switchAccount) : client(),
	 * folderRows, specialMap et userFolderSet sont liés à l'identité de la
	 * session au moment de leur construction.
	 */
	public function disconnect(): void
	{
		try { $this->client?->ImapClient()->Disconnect(); } catch (\Throwable) {}
		$this->sieveService?->disconnect();
		$this->client = null;
		$this->folderService()->disconnect();
	}

	// ─── Dossiers ───

	/** Service dossiers - instanciation paresseuse. */
	private function folderService(): FolderService
	{
		return $this->folderService ??= new FolderService(
			$this->app,
			fn() => $this->client(),
		);
	}

	public function folders(): array
	{
		return $this->folderService()->folders();
	}

	public function folderExists(string $fullName): bool
	{
		return $this->folderService()->folderExists($fullName);
	}

	private function invalidateFolderCache(): void
	{
		$this->folderService()->invalidateFolderCache();
	}

	/**
	 * Cache fichier MailSo (UIDs de listes indexés sur l'etag du dossier,
	 * maps THREAD). Les clés embarquent déjà ImapClient::Hash()
	 * (user@host:port) - l'index '_default_' partagé est sans collision.
	 * cache.enabled=false > client sans driver (Get/Set no-op natifs).
	 */
	private function cacher(): \MailSo\Cache\CacheClient
	{
		return \MXWebMail\API::Actions()->Cacher();
	}

	/**
	 * Connect+Login d'un client MailSo (ImapClient ou SieveClient) avec
	 * mapping des erreurs : NO/BAD pendant le login (credentials refusés,
	 * compte suspendu, méthode refusée) > 401 ; réseau, TLS, EOF
	 * mid-handshake ou bannière illisible > 503 $unreachableKey (host dans
	 * le message, détail technique déjà tracé dans mail.log).
	 */
	private function connectClient(object $proto, object $settings,
		string $unreachableKey): void
	{
		try {
			$proto->Connect($settings);
			$proto->Login($settings);
		} catch (\MailSo\Imap\Exceptions\LoginException
			| \MailSo\Sieve\Exceptions\LoginException $e) {
			throw new UserFacingException(
				$this->t('errors.bad_credentials'), 401, $e);
		} catch (\MailSo\Net\Exceptions\ConnectionException
			| \MailSo\Net\Exceptions\SocketReadException
			| \MailSo\Net\Exceptions\SocketReadTimeoutException
			| \MailSo\Net\Exceptions\SocketWriteException
			| \MailSo\Imap\Exceptions\ResponseException
			| \MailSo\Sieve\Exceptions\ResponseException $e) {
			throw new UserFacingException($this->t($unreachableKey,
				['host' => $settings->host]), 503, $e);
		}
	}

	// ─── Messages ───

	/** Paramètres communs des listes IMAP (messages() et searchAllFolders()). */
	private function listParams(string $folder, int $offset, int $limit,
		string $search, string $sort): \MailSo\Mail\MessageListParams
	{
		$params = new \MailSo\Mail\MessageListParams();
		$params->sFolderName = $folder;
		$params->iOffset = $offset;
		$params->iLimit = $limit;
		$params->sSearch = $search;
		$params->sSort = $sort;
		$params->bUseSort = true;
		$params->oCacher = $this->cacher();
		return $params;
	}

	public function messages(string $folder, int $offset, int $limit, string $search = '', string $sort = 'REVERSE DATE', bool $threads = false, int $threadUid = 0): array
	{
		$params = $this->listParams($folder, $offset, $limit, $search, $sort);
		$params->bUseThreads = $threads || $threadUid > 0;
		$params->iThreadUid = $threadUid;

		$collection = $this->client()->MessageList($params);
		$out = [
			'total'    => $collection->totalEmails,
			'folder'   => $collection->FolderName,
			'messages' => [],
			'threadsSupported' => (bool) $this->client()->ImapClient()->CapabilityValue('THREAD'),
			'totalThreads'     => $collection->totalThreads,
		];
		foreach ($collection as $msg) {
			$meta = self::messageMeta($msg);
			$meta = $this->app->hooks()->filter('message.meta', $meta, $msg);
			$out['messages'][] = $meta;
		}
		return $out;
	}

	/**
	 * Recherche sur tous les dossiers sélectionnables+abonnés : même syntaxe
	 * de requête que messages(), résultats fusionnés triés date desc et
	 * paginés (offset/limit sur le jeu fusionné).
	 * Plafonds : 50 dossiers scannés, 50 résultats par dossier.
	 */
	public function searchAllFolders(string $search, int $offset, int $limit): array
	{
		// Mesure pour la décision d'optimisation de la recherche globale
		// (audit PERF1) : inerte en production, une ligne de synthèse par
		// appel seulement si config.debug - ni tri ni détail par dossier.
		$debug = (bool) $this->app->config()->get('debug');
		$t0 = microtime(true);
		$folders = array_values(array_filter($this->folders(),
			fn($f) => !empty($f['isSelectable']) && !empty($f['isSubscribed'])));
		$truncated = count($folders) > 50;
		$all = [];
		$scanned = 0;
		$failed = 0;
		$imapMs = 0.0;
		foreach (array_slice($folders, 0, 50) as $f) {
			$params = $this->listParams($f['fullName'], 0, 50, $search, 'REVERSE DATE');
			$tf = microtime(true);
			try {
				$collection = $this->client()->MessageList($params);
				$imapMs += (microtime(true) - $tf) * 1000;
				$scanned++;
			} catch (\Throwable) {
				$failed++;
				continue; // dossier en échec : les autres restent servis
			}
			foreach ($collection as $msg) {
				$all[] = $this->app->hooks()->filter('message.meta',
					self::messageMeta($msg), $msg);
			}
		}
		usort($all, fn($a, $b) => ($b['date'] ?? 0) <=> ($a['date'] ?? 0));
		$truncated = $truncated || count($all) > $offset + $limit;
		if ($debug) {
			$this->app->log('debug', sprintf(
				'searchAllFolders "%s" : %d dossiers (%d en échec), %.1f ms dont %.1f ms IMAP',
				// CR/LF neutralisés : la recherche est une entrée utilisateur,
				// elle ne doit pas pouvoir forger de fausses lignes de log.
				str_replace(["\r", "\n"], '', $search), $scanned, $failed,
				(microtime(true) - $t0) * 1000, $imapMs));
		}
		return [
			'total' => count($all),
			'folder' => '*',
			'truncated' => $truncated,
			'messages' => array_slice($all, $offset, $limit),
			'threadsSupported' => false,
		];
	}

	public function message(string $folder, int $uid): ?array
	{
		// FolderExamine avant Message() : la re-sélection interne saute
		// (bForceReselect=false) - l'UIDVALIDITY revient quasi gratuitement
		// pour le paramètre &uv= des URLs de PJ (clé de cache P0-3).
		$imap = $this->client()->ImapClient();
		$msg = $this->client()->Message($folder, $uid, true);
		if (!$msg) {
			return null;
		}
		$data = self::messageFull($msg);
		$data['uv'] = $imap->FolderExamine($folder)->UIDVALIDITY;
		$this->app->hooks()->runArgs('message.view', [&$data, $msg]);
		return $data;
	}

	/**
	 * Métadonnées des pièces jointes d'un message : FETCH restreint à
	 * BODYSTRUCTURE + champs minimum exigés par fromFetchResponse
	 * (INTERNALDATE non-nullable, UID). Message() enchaînait un second
	 * FETCH de toutes les parties texte (body_text_limit=0 > corps
	 * entier) pour ne lire que les PJ.
	 * La liste est cachée disque (cache/att/<cle>.list.json) indexée sur
	 * l'UIDVALIDITY lu par le FolderExamine ci-dessous : un mail à N
	 * PJ/images cid ne paie plus qu'UN FETCH BODYSTRUCTURE au lieu d'un
	 * par téléchargement/aperçu (le chemin zip sans ?uv= en profite
	 * aussi). Contenu immuable par construction ; GC 7 j du dossier
	 * att/ (attachmentCacheGc) couvre ces fichiers.
	 */
	public function attachmentList(string $folder, int $uid): ?array
	{
		$imap = $this->client()->ImapClient();
		// EXAMINE comme Message()/MessageMimeStream() : Fetch exige une
		// mailbox sélectionnée - attachmentList court-circuite MailClient
		// qui la fait en interne.
		$info = $imap->FolderExamine($folder);
		$cacheFile = null;
		if ($info->UIDVALIDITY) {
			$cacheFile = $this->app->storageDir() . '/cache/att/'
				. sha1(implode('|', [
					(string) $this->app->sessionAccountId(),
					$this->app->sessionEmail(),
					$folder, $info->UIDVALIDITY, $uid])) . '.list.json';
			if (is_file($cacheFile)) {
				$c = json_decode((string) file_get_contents($cacheFile), true);
				if (is_array($c)) {
					return $c;
				}
			}
		}
		$fetch = $imap->Fetch(
			[
				\MailSo\Imap\Enumerations\FetchType::UID,
				\MailSo\Imap\Enumerations\FetchType::INTERNALDATE,
				\MailSo\Imap\Enumerations\FetchType::BODYSTRUCTURE,
			],
			(string) $uid, true);
		$resp = $fetch[0] ?? null;
		$bs = $resp?->GetFetchBodyStructure();
		if (!$resp || !$bs) {
			return null;
		}
		$list = self::attachmentsOf(
			\MailSo\Mail\Message::fromFetchResponse($folder, $resp, $bs));
		if ($cacheFile !== null) {
			@mxwm_atomic_write($cacheFile, json_encode($list));
		}
		return $list;
	}

	/** Dernier message ARRIVÉ d'un dossier (UID le plus haut - détection
	 *  "nouveau mail" du poll, une seule enveloppe par round-trip). */
	public function latestMessage(string $folder): ?array
	{
		$info = $this->client()->ImapClient()->FolderExamine($folder);
		if (!$info->UIDNEXT || $info->UIDNEXT < 2) { return null; }
		// x:* = x jusqu'au plus haut UID : couvre le cas UIDNEXT-1 expungé.
		$col = $this->client()->MessageListByUids($folder,
			new \MailSo\Imap\SequenceSet(($info->UIDNEXT - 1) . ':*'));
		$msg = $col[0] ?? null;
		return $msg ? $this->app->hooks()->filter('message.meta',
			self::messageMeta($msg), $msg) : null;
	}

	public function flags(string $folder, int $uid, string $flag, bool $set): void
	{
		$range = new \MailSo\Imap\SequenceSet((string) $uid);
		$this->client()->MessageSetFlag($folder, $range, $flag, $set);
	}

	/** Variante multi-UIDs : un seul STORE sur la sequence "1,5,9". */
	public function flagsMany(string $folder, array $uids, string $flag, bool $set): void
	{
		$this->client()->MessageSetFlag($folder,
			new \MailSo\Imap\SequenceSet(array_map('intval', $uids)), $flag, $set);
	}

	public function move(string $from, string $to, int|array $uids): void
	{
		$this->client()->MessageMove($from, $to, new \MailSo\Imap\SequenceSet($uids));
	}

	public function copy(string $from, string $to, int|array $uids): void
	{
		$this->client()->MessageCopy($from, $to, new \MailSo\Imap\SequenceSet($uids));
	}

	/**
	 * Déplacement vers un dossier de rôle ('junk'|'trash') issu du cache
	 * session : si la cible a disparu (renommée/supprimée par un autre
	 * client), invalide le cache, re-résout et retente une fois. Retourne
	 * la cible effectivement utilisée.
	 */
	private function moveToRole(string $from, string $role, string $target, int|array $uid): string
	{
		try {
			$this->move($from, $target, $uid);
			return $target;
		} catch (\Throwable $e) {
			$this->invalidateFolderCache();
			$fresh = $role === 'junk' ? $this->junkFolder() : $this->trashFolder();
			if ($fresh !== null && $fresh !== $target) {
				$this->move($from, $fresh, $uid);
				return $fresh;
			}
			throw $e;
		}
	}

	/**
	 * "Supprimer" déplace vers la corbeille ; suppression définitive
	 * (flag \Deleted + expunge) uniquement depuis la corbeille ou sans
	 * dossier corbeille détecté.
	 */
	public function delete(string $folder, int|array $uids): array
	{
		// Trash absente > créée au premier usage, sinon repli expunge.
		$trash = $this->trashFolder() ?? $this->ensureSpecialFolder('trash');
		if ($trash !== null && $folder !== $trash) {
			return ['strategy' => 'move',
				'folder' => $this->moveToRole($folder, 'trash', $trash, $uids)];
		}
		$this->client()->MessageDelete($folder, new \MailSo\Imap\SequenceSet($uids));
		return ['strategy' => 'expunge', 'folder' => null];
	}

	/**
	 * Le dossier permet-il de persister ce flag/keyword (PERMANENTFLAGS) ?
	 */
	public function supportsKeyword(string $folder, string $keyword): bool
	{
		return $this->client()->ImapClient()->FolderSelect($folder)
			->IsFlagSupported($keyword);
	}

	/**
	 * Le serveur supporte-t-il le keyword perso $Junk (PERMANENTFLAGS \*) ?
	 */
	public function supportsJunkKeyword(string $folder): bool
	{
		return $this->supportsKeyword($folder, \MailSo\Imap\Enumerations\MessageFlag::JUNK);
	}

	/**
	 * Marque/unmarque un message comme spam.
	 * Stratégie 1 : déplacement vers/depuis le dossier Junk.
	 * Stratégie 2 (fallback) : keyword IMAP $Junk si aucun dossier Junk.
	 */
	public function markSpam(string $folder, int $uid, bool $spam): array
	{
		// Hook : apprentissage antispam (plugin spam-learn) - émis avant le
		// move : le nouvel UID n'est pas remonté, le FETCH doit viser la
		// source. Tire aussi si l'action échoue ensuite (409) - accepté.
		$this->app->hooks()->run('message.spam', $folder, $uid, $spam);

		// Junk absente > créée au premier marquage (un move échouerait pareil
		// et le keyword $Junk laisserait le message en place).
		$junk = $this->junkFolder() ?? ($spam ? $this->ensureSpecialFolder('junk') : null);

		if ($spam) {
			if ($junk !== null && $folder === $junk) {
				return ['spam' => true, 'strategy' => 'move', 'folder' => $junk];
			}
			if ($junk !== null) {
				return ['spam' => true, 'strategy' => 'move',
					'folder' => $this->moveToRole($folder, 'junk', $junk, $uid)];
			}
			if ($this->supportsJunkKeyword($folder)) {
				$this->flags($folder, $uid, \MailSo\Imap\Enumerations\MessageFlag::JUNK, true);
				return ['spam' => true, 'strategy' => 'keyword', 'folder' => null];
			}
		} else {
			if ($junk !== null && $folder === $junk) {
				$this->move($folder, 'INBOX', $uid);
				return ['spam' => false, 'strategy' => 'move', 'folder' => 'INBOX'];
			}
			if ($this->supportsJunkKeyword($folder)) {
				$this->flags($folder, $uid, \MailSo\Imap\Enumerations\MessageFlag::JUNK, false);
				return ['spam' => false, 'strategy' => 'keyword', 'folder' => null];
			}
		}

		throw new \RuntimeException($this->t('errors.spam_unsupported'), 409);
	}

	// ─── Dossiers (actions) ───

	public function folderCreate(string $name, string $parent = ''): void
	{
		$this->folderService()->folderCreate($name, $parent);
	}

	public function folderDelete(string $name): void
	{
		$this->folderService()->folderDelete($name);
	}

	public function folderRename(string $from, string $to): void
	{
		$this->folderService()->folderRename($from, $to);
	}

	public function folderSubscribe(string $name, bool $subscribe): void
	{
		$this->folderService()->folderSubscribe($name, $subscribe);
	}

	public function folderClear(string $name): void
	{
		$this->folderService()->folderClear($name);
	}

	public function folderMarkRead(string $name): void
	{
		$this->folderService()->folderMarkRead($name);
	}

	public function quota(): ?array
	{
		return $this->folderService()->quota();
	}

	// ─── Dossiers spéciaux ───

	public function specialFolderMap(): array
	{
		return $this->folderService()->specialFolderMap();
	}

	public function setSpecialFolderMap(array $map): void
	{
		$this->folderService()->setSpecialFolderMap($map);
	}

	public function userFolderSet(): array
	{
		return $this->folderService()->userFolderSet();
	}

	public function setCollapsedFolders(array $names): void
	{
		$this->folderService()->setCollapsedFolders($names);
	}

	public function setHiddenFolders(array $names): void
	{
		$this->folderService()->setHiddenFolders($names);
	}

	public function lastFolder(): ?string
	{
		return $this->folderService()->lastFolder();
	}

	public function setLastFolder(string $name): void
	{
		$this->folderService()->setLastFolder($name);
	}

	public function markUserFolders(array $fullNames): void
	{
		$this->folderService()->markUserFolders($fullNames);
	}

	public function pruneUserFolders(): void
	{
		$this->folderService()->pruneUserFolders();
	}

	public function renameUserFolder(string $from, string $to, string $delimiter): void
	{
		$this->folderService()->renameUserFolder($from, $to, $delimiter);
	}

	public function notifyFolderList(): array
	{
		return $this->folderService()->notifyFolderList();
	}

	public function setNotifyFolderList(array $names): void
	{
		$this->folderService()->setNotifyFolderList($names);
	}

	public function specialFolder(string $role): ?string
	{
		return $this->folderService()->specialFolder($role);
	}

	public function detectedSpecialFolder(string $role, ?array $folders = null): ?string
	{
		return $this->folderService()->detectedSpecialFolder($role, $folders);
	}

	public function junkFolder(): ?string
	{
		return $this->folderService()->junkFolder();
	}

	public function trashFolder(): ?string
	{
		return $this->folderService()->trashFolder();
	}

	public function folderFlags(string $name): array
	{
		return $this->folderService()->folderFlags($name);
	}

	private function ensureSpecialFolder(string $role): ?string
	{
		return $this->folderService()->ensureSpecialFolder($role);
	}

	/**
	 * Écrit $rawMessage dans un fichier temporaire passé à $fn, supprimé
	 * ensuite quoi qu'il arrive (APPEND exige un chemin ou un stream).
	 */
	private function withTempMessage(string $rawMessage, callable $fn): mixed
	{
		$tmpDir = $this->app->storageDir() . '/tmp';
		Files::ensureDir($tmpDir);
		$tmp = tempnam($tmpDir, 'append_');
		file_put_contents($tmp, $rawMessage);
		try {
			return $fn($tmp);
		} finally {
			@unlink($tmp);
		}
	}

	/** Ajoute un message brut (EML) dans un dossier via IMAP APPEND. Retourne l'UID. */
	public function appendMessage(string $rawMessage, string $folder, array $flags = ['\\Seen'], int $internalDate = 0): int
	{
		return $this->withTempMessage($rawMessage, fn(string $tmp) =>
			$this->appendRetryCreate($folder,
				fn() => $this->client()->MessageAppendFile($tmp, $folder, $flags, $internalDate)));
	}

	/**
	 * APPEND sur un dossier potentiellement deviné (rôle sans dossier réel) :
	 * sur réponse TRYCREATE/NONEXISTENT (le SELECT préalable de certains
	 * chemins renvoie NONEXISTENT), le dossier est créé puis l'opération
	 * rejouée UNE fois. L'échec de création (ALREADYEXISTS en cas de course)
	 * est ignoré - c'est la retentative qui tranche.
	 */
	private function appendRetryCreate(string $folder, callable $append): mixed
	{
		try {
			return $append();
		} catch (\MailSo\Imap\Exceptions\ResponseException $e) {
			$m = strtoupper($e->getMessage());
			if (!str_contains($m, 'TRYCREATE') && !str_contains($m, 'NONEXISTENT')) {
				throw $e;
			}
			try {
				$this->client()->FolderCreate($folder);
			} catch (\Throwable) {}
			$this->invalidateFolderCache();
			return $append();
		}
	}


	/**
	 * Remplace le message $uid par $rawMessage dans $folder (RFC 8508
	 * UID REPLACE ; sinon append + expunge ciblé - MessageReplaceStream
	 * gère le fallback). $uid < 1 > simple APPEND. Retourne l'UID du
	 * message résultant, ou null si le serveur ne le publie pas (pas de
	 * UIDPLUS sur le chemin append).
	 */
	public function replaceMessage(string $rawMessage, string $folder, int $uid, array $flags = ['\\Seen']): ?int
	{
		return $this->withTempMessage($rawMessage,
			function (string $tmp) use ($folder, $uid, $flags) {
			$fp = fopen($tmp, 'rb');
			try {
				$imap = $this->client()->ImapClient();
				$new = $this->appendRetryCreate($folder, function () use ($imap, $folder, $uid, $fp, $tmp, $flags) {
					rewind($fp); // stream consommé par la tentative précédente
					return $imap->MessageReplaceStream($folder, $uid, $fp, filesize($tmp), $flags);
				});
				// REPLACE conserve l'UID ; fallback append > nouvel UID (ou
				// null sans UIDPLUS > la réf client n'est juste pas mise à jour).
				return $new ?? ($uid > 0 && $imap->hasCapability('REPLACE') ? $uid : null);
			} finally {
				is_resource($fp) && fclose($fp);
			}
		});
	}

	/**
	 * Suppression définitive sans sémantique corbeille (contrairement à
	 * delete()) : flag \Deleted + UID EXPUNGE ciblé. Pour les brouillons
	 * consommés par un envoi - une copie en corbeille serait du bruit.
	 */
	public function deletePermanent(string $folder, int $uid): void
	{
		$this->client()->MessageDelete($folder, new \MailSo\Imap\SequenceSet((string) $uid));
	}

	// ─── Filtres Sieve ───

	/** Service ManageSieve - instanciation paresseuse. */
	private function sieveService(): SieveService
	{
		return $this->sieveService ??= new SieveService(
			$this->app,
			fn(\MailSo\Net\ConnectSettings $settings) => $this->applyAuth($settings),
			fn(object $proto, object $settings, string $unreachableKey)
				=> $this->connectClient($proto, $settings, $unreachableKey),
		);
	}

	/** SieveClient connecté + authentifié (mêmes credentials IMAP). */
	public function sieve(): \MailSo\Sieve\SieveClient
	{
		return $this->sieveService()->sieve();
	}

	public function filtersList(): array
	{
		return $this->sieveService()->filtersList();
	}

	public function filterGet(string $name): string
	{
		return $this->sieveService()->filterGet($name);
	}

	public function filterCheck(string $source): void
	{
		$this->sieveService()->filterCheck($source);
	}

	public function filterSave(string $name, string $source, ?string $oldName = null): void
	{
		$this->sieveService()->filterSave($name, $source, $oldName);
	}

	public function filterActivate(string $name): void
	{
		$this->sieveService()->filterActivate($name);
	}

	public function filterDeactivate(): void
	{
		$this->sieveService()->filterDeactivate();
	}

	public function filterDelete(string $name): void
	{
		$this->sieveService()->filterDelete($name);
	}

	public function vacationGet(): array
	{
		return $this->sieveService()->vacationGet();
	}

	public function vacationSave(array $vacation): void
	{
		$this->sieveService()->vacationSave($vacation);
	}

	// ─── ACL dossiers ───

	public function capabilities(): array
	{
		return $this->folderService()->capabilities();
	}

	public function folderAcl(string $name): array
	{
		return $this->folderService()->folderAcl($name);
	}

	public function folderSetAcl(string $name, string $identifier, string $rights): void
	{
		$this->folderService()->folderSetAcl($name, $identifier, $rights);
	}

	public function folderDeleteAcl(string $name, string $identifier): void
	{
		$this->folderService()->folderDeleteAcl($name, $identifier);
	}

	// ─── Streaming ───

	/**
	 * Stream d'une partie MIME (pièce jointe, ou message entier si mimeIndex='').
	 * Le callback reçoit une ressource PHP ouverte.
	 * $meta (sortie d'attachmentList) permet à MessageMimeStream de sauter
	 * le FETCH d'en-têtes MIME quand les champs sont déjà connus.
	 */
	/**
	 * Contenu décodé d'une pièce jointe ($mimeIndex '' = message complet),
	 * capé à $maxBytes. null si paramètres invalides (uid, CRLF injecté
	 * dans le nom de dossier) ou PJ absente/illisible - l'appelant garde
	 * sa propre erreur localisée (plugins ics/vcf/report).
	 */
	public function attachmentContent(string $folder, int $uid,
		string $mimeIndex, int $maxBytes): ?string
	{
		if ($uid <= 0 || strpbrk($folder, "\r\n") !== false) {
			return null;
		}
		$raw = null;
		$ok = $this->mimeStream($folder, $uid, $mimeIndex,
			function ($r) use (&$raw, $maxBytes) {
				$raw = stream_get_contents($r, $maxBytes);
			});
		return ($ok && is_string($raw) && $raw !== '') ? $raw : null;
	}

	public function mimeStream(string $folder, int $uid, string $mimeIndex, callable $cb, ?array $meta = null): bool
	{
		return $this->client()->MessageMimeStream(
			function ($resource) use ($cb) {
				if (is_resource($resource)) {
					$cb($resource);
				}
			},
			$folder,
			$uid,
			$mimeIndex,
			$meta
		);
	}

	// ─── SMTP ───

	/** Expéditeur SMTP - instanciation paresseuse. */
	private function smtpSender(): SmtpSender
	{
		return $this->smtpSender ??= new SmtpSender(
			$this->app,
			fn(\MailSo\Net\ConnectSettings $settings) => $this->applyAuth($settings),
			fn(string $folder, int $uid, string $mimeIndex, callable $cb, ?array $meta = null)
				=> $this->mimeStream($folder, $uid, $mimeIndex, $cb, $meta),
			fn(string $rawMessage, string $folder, array $flags)
				=> $this->appendMessage($rawMessage, $folder, $flags),
			fn(string $role) => $this->specialFolder($role),
		);
	}

	public function send(\MailSo\Mime\Message $message): void
	{
		$this->smtpSender()->send($message);
	}

	/** "Renvoyer tel quel" (bounce) : le source brut est re-expédié préfixé
	 *  des champs Resent-* (RFC 5322 §3.6.6 - prepended comme les champs
	 *  trace). MAIL FROM = utilisateur de session, RCPT TO = destinataire
	 *  saisi. Pas de copie Sent (ce n'est pas un nouveau message) et pas de
	 *  hook message.before-send (pas d'objet Mime\Message). */
	public function bounce(string $folder, int $uid, string $to): void
	{
		$this->smtpSender()->bounce($folder, $uid, $to);
	}

	// ─── Sérialisation ───

	private static function flagsOf(\MailSo\Mail\Message $msg): array
	{
		return MessagePresenter::flagsOf($msg);
	}

	private static function messageMeta(\MailSo\Mail\Message $msg): array
	{
		return MessagePresenter::messageMeta($msg);
	}

	private static function parseUnsubscribe(?\MailSo\Mime\HeaderCollection $h): ?array
	{
		return MessagePresenter::parseUnsubscribe($h);
	}

	private static function attachmentsOf(\MailSo\Mail\Message $msg): array
	{
		return MessagePresenter::attachmentsOf($msg);
	}

	private static function messageFull(\MailSo\Mail\Message $msg): array
	{
		return MessagePresenter::messageFull($msg);
	}

}
