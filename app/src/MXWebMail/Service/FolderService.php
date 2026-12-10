<?php
declare(strict_types=1);

namespace MXWebMail\Service;

use MXWebMail\Application\App;
use MXWebMail\Cache\FileCache;
use MXWebMail\Files;

/**
 * Dossiers IMAP : liste et cache par compte, actions, rôles spéciaux,
 * préférences utilisateur par compte et ACL. Extrait de MailService
 * (lot 6, sous-lot 4). La connexion IMAP reste détenue par MailService
 * et est injectée en closure pour conserver une connexion unique par requête.
 */
final class FolderService
{
	public const SPECIAL_ROLES = ['sent', 'drafts', 'trash', 'junk', 'archive'];

	private ?array $specialMap = null;
	private ?array $userFolderSet = null;
	private ?array $folderRows = null;
	private ?FileCache $fc = null;

	/** $mailClient : fn(): \MailSo\Mail\MailClient. */
	public function __construct(
		private App $app,
		private readonly \Closure $mailClient,
	) {
	}

	/**
	 * Vide les caches mémoire liés au compte et les fichiers folders-*.json
	 * de l'utilisateur (tous comptes, comportement historique de disconnect).
	 */
	public function disconnect(): void
	{
		$this->specialMap = $this->userFolderSet = $this->folderRows = null;
		Files::gcGlob($this->app->storageDir() . '/cache/folders-'
			. $this->app->sessionUserId() . '-*.json');
	}

	public function folders(): array
	{
		if ($this->folderRows !== null) {
			return $this->folderRows;
		}
		$collection = ($this->mailClient)()->Folders('', '*', true);
		$out = [];
		$exists = [];
		foreach ($collection ?? [] as $folder) {
			$out[] = [
				'fullName'     => $folder->FullName,
				'name'         => $folder->Name(),
				'delimiter'    => $folder->Delimiter(),
				'isSubscribed' => $folder->IsSubscribed(),
				'isSelectable' => $folder->Selectable(),
				'role'         => $folder->Role(),
				'total'        => $folder->MESSAGES,
				'unread'       => $folder->UNSEEN,
				// RFC 8438 - null si le serveur n'annonce pas STATUS=SIZE
				'size'         => $folder->SIZE,
			];
			$exists[$folder->FullName] = true;
		}
		// 2e passe : rôle effectif (assignation > special-use IMAP)
		$claimed = [];
		foreach ($out as &$f) {
			$f['special'] = $this->effectiveRole($f, $exists);
			if ($f['special'] !== null) {
				$claimed[$f['special']] = true;
			}
		}
		unset($f);
		// 3e passe : repli sur les noms usuels pour les rôles non résolus - ces
		// dossiers sont déjà utilisés fonctionnellement (specialFolder()/
		// junkFolder()), le classement suit. Exemptés : les dossiers créés via
		// l'interface (un "Archives" fait main reste un dossier personnel)
		// et les conteneurs non sélectionnables.
		$map = $this->specialFolderMap();
		$userCreated = $this->userFolderSet();
		foreach (self::FOLDER_FALLBACKS as $role => $names) {
			// 'none' = rôle désactivé ; un rôle assigné à un dossier existant est
			// déjà dans $claimed ; un override périmé retombe en détection.
			if (isset($claimed[$role]) || ($map[$role] ?? null) === 'none') {
				continue;
			}
			foreach ($names as $candidate) {
				$c = mb_strtolower($candidate);
				$hit = false;
				foreach ($out as $i => $f) {
					if ($f['special'] === null && $f['isSelectable'] !== false
						&& !isset($userCreated[$f['fullName']])
						&& self::isRoleCandidate($f)
						&& mb_strtolower((string) $f['name']) === $c) {
						$out[$i]['special'] = $role;
						$hit = true;
						break;
					}
				}
				if ($hit) {
					break;
				}
			}
		}
		$collapsed = $this->collapsedFolderSet();
		$hidden = $this->hiddenFolderSet();
		foreach ($out as &$f) {
			$f['system'] = strcasecmp((string) $f['fullName'], 'INBOX') === 0
				|| $f['special'] !== null;
			$f['collapsed'] = isset($collapsed[(string) $f['fullName']]);
			// !$f['system'] : un dossier devenu natif (assignation de rôle)
			// ne peut rester masqué même si une entrée obsolète subsiste.
			$f['hidden'] = !$f['system'] && isset($hidden[(string) $f['fullName']]);
		}
		unset($f);
		// Lignes mises en cache fichier (par compte) : cachedFolders() sert la
		// résolution des rôles (junkFolder(), trashFolder(), specialFolder(),
		// folderFlags()) sans repayer un LIST+STATUS à chaque action (spam,
		// corbeille, append Sent…). Les compteurs total/unread qu'elle
		// contient peuvent être périmés - ces consommateurs ne les lisent pas.
		// Fichier et non session : les GET ferment la session avant le handler
		// (requireReadOnly), une écriture $_SESSION serait perdue.
		// Écriture évitée si identique : le JSON est déterministe - un tick de
		// poll sans changement ne doit pas réécrire le fichier.
		if (($f = $this->folderCacheName())) {
			$json = (string) json_encode($out);
			if ($this->fileCache()->get($f) !== $json) {
				// Purge des caches d'autres comptes/sessions mortes (> 30 j).
				Files::gcGlob($this->app->storageDir() . '/cache/folders-*.json', 2592000);
				$this->fileCache()->set($f, $json);
			}
		}
		return $this->folderRows = $out;
	}

	/** Le dossier existe-t-il côté serveur (fullName exact). */
	public function folderExists(string $fullName): bool
	{
		return in_array($fullName,
			array_column($this->folders(), 'fullName'), true);
	}

	/** Cache storage/cache/ non gouverné par cache.enabled (fast-path appdata). */
	private function fileCache(): FileCache
	{
		return $this->fc ??= new FileCache($this->app->storageDir() . '/cache');
	}

	/** Nom du cache fichier par (utilisateur, compte) - survit à la session fermée. */
	private function folderCacheName(): ?string
	{
		$uid = $this->app->sessionUserId();
		$acct = $this->app->sessionAccountId();
		return $uid > 0 ? "folders-$uid-$acct.json" : null;
	}

	/**
	 * Contenu du cache fichier de dossiers (écrit à chaque folders()) -
	 * null quand absent ou illisible. Jamais de calcul : les consommateurs
	 * qui ne doivent pas payer une connexion IMAP (appdata) l'utilisent.
	 */
	private function folderCacheRead(): ?array
	{
		$f = $this->folderCacheName();
		return $f !== null ? $this->fileCache()->getJson($f) : null;
	}

	/**
	 * Lignes folders() depuis le cache fichier écrit à chaque calcul réel
	 * (GET /api/folders, donc rafraîchi par le poll list_refresh) ; absent >
	 * folders() le peuple. Pour la résolution de rôles uniquement.
	 */
	private function cachedFolders(): array
	{
		$c = $this->folderCacheRead();
		if ($c !== null) {
			return $c;
		}
		$this->folders(); // calcule et peuple le cache fichier
		return $this->folderRows ?? [];
	}

	/** Invalide la liste des dossiers et son cache fichier. */
	public function invalidateFolderCache(): void
	{
		$this->folderRows = null;
		($f = $this->folderCacheName()) !== null && $this->fileCache()->delete($f);
	}

	// ─── Dossiers (actions) ───

	public function folderCreate(string $name, string $parent = ''): void
	{
		($this->mailClient)()->FolderCreate($name, $parent);
		$this->invalidateFolderCache();
	}

	public function folderDelete(string $name): void
	{
		($this->mailClient)()->FolderDelete($name);
		$this->invalidateFolderCache();
	}

	public function folderRename(string $from, string $to): void
	{
		($this->mailClient)()->FolderRename($from, $to);
		$this->invalidateFolderCache();
	}

	public function folderSubscribe(string $name, bool $subscribe): void
	{
		$subscribe
			? ($this->mailClient)()->FolderSubscribe($name)
			: ($this->mailClient)()->FolderUnsubscribe($name);
		$this->invalidateFolderCache();
	}

	public function folderClear(string $name): void
	{
		($this->mailClient)()->FolderClear($name);
		$this->invalidateFolderCache(); // compteurs total/unread périmés
	}

	/** Marque tous les messages du dossier comme lus (UID STORE 1:* +FLAGS \Seen). */
	public function folderMarkRead(string $name): void
	{
		($this->mailClient)()->MessageSetFlag($name,
			new \MailSo\Imap\SequenceSet('1:*'), '\\Seen', true);
		$this->invalidateFolderCache(); // unread du dossier remis à zéro
	}

	public function quota(): ?array
	{
		// GETQUOTAROOT INBOX : forme compatible Dovecot (GETQUOTA "" reçoit
		// souvent "NO Quota root doesn't exist"). Un NO = quota absent >
		// silencieux, la barre est masquée côté UI.
		try {
			return ($this->mailClient)()->ImapClient()->QuotaRoot('INBOX');
		} catch (\MailSo\Imap\Exceptions\NegativeResponseException) {
			return null;
		}
	}

	// ─── Dossiers spéciaux ───

	private const FOLDER_FALLBACKS = [
		'drafts'  => ['Drafts', 'Brouillons', 'Draft'],
		'sent'    => ['Sent', 'Sent Items', 'Envoyés', 'Courrier envoyé', 'Envoyé', 'Éléments envoyés', 'Éléments envoyes'],
		'trash'   => ['Trash', 'Deleted', 'Corbeille', 'Deleted Items', 'Éléments supprimés', 'Éléments supprimes'],
		'junk'    => ['Junk', 'Spam', 'Courrier indésirable'],
		'archive' => ['Archive', 'Archives', 'All Mail'],
	];

	/**
	 * Position "racine ou enfant direct de INBOX" - seules ces places
	 * peuvent prétendre à un rôle par nom usuel (un "Foo/Trash" personnel
	 * n'est pas la corbeille ; "INBOX.Trash" des préfixes Courier/Dovecot
	 * l'est). Le préfixe inclut le délimiteur : "INBOXES.Trash" ne matche
	 * pas ; la casse du nom INBOX est ignorée (RFC 3501).
	 */
	private static function isRoleCandidate(array $f): bool
	{
		$delim = (string) ($f['delimiter'] ?? '');
		$full  = (string) $f['fullName'];
		if ($delim === '' || !str_contains($full, $delim)) {
			return true; // racine
		}
		$prefix = 'INBOX' . $delim;
		return stripos($full, $prefix) === 0
			&& !str_contains(substr($full, strlen($prefix)), $delim);
	}

	/**
	 * Assignations des dossiers système du compte actif :
	 * role => 'none'|fullName ('auto' n'est jamais stocké).
	 */
	public function specialFolderMap(): array
	{
		if ($this->specialMap === null) {
			$this->specialMap = (array) $this->accountFolderEntry('special_folders');
		}
		return $this->specialMap;
	}

	public function setSpecialFolderMap(array $map): void
	{
		// Ne stocker que les overrides : 'auto' = pas d'assignation, filtré pour
		// que isset($map[$role]) signifie "override explicite".
		$map = array_filter($map,
			fn($v) => is_string($v) && $v !== '' && $v !== 'auto');
		$this->updateAccountPref('special_folders', fn() => $map, true);
		$this->specialMap = $map;
	}

	/**
	 * Set des fullName des dossiers créés via l'interface (compte actif) :
	 * exemptés du repli par nom usuel dans folders() - un "Archives" créé
	 * à la main reste un dossier personnel, pas un dossier de base.
	 */
	public function userFolderSet(): array
	{
		return $this->userFolderSet ??= $this->accountFolderSet('user_folders');
	}

	/**
	 * Réglages dossiers de l'utilisateur en une seule requête (getMany) -
	 * mutualisé entre specialFolderMap() et userFolderSet() qui lisaient
	 * chacun leur clé (2 SELECT avant). Mémoïsé par requête, invalidé sur
	 * écriture (setSpecialFolderMap, updateUserFolders).
	 */
	private ?array $folderPrefs = null;

	private function folderPrefs(): array
	{
		return $this->folderPrefs ??= $this->app->settings()->getMany(
			$this->app->sessionUserId(),
			['special_folders', 'user_folders', 'collapsed_folders', 'hidden_folders',
				'notify_folders', 'last_folder']);
	}

	/** Réglage JSON stocké > tableau (accepte tableau natif ou chaîne). */
	private function decodeSetting(mixed $raw): array
	{
		return is_array($raw) ? $raw : (json_decode((string) $raw, true) ?: []);
	}

	/**
	 * Entrée du compte actif dans une préférence dossier stockée en carte
	 * JSON {account_id: valeur} (null si absente).
	 */
	private function accountFolderEntry(string $setting): mixed
	{
		$all = $this->decodeSetting($this->folderPrefs()[$setting] ?? null);
		return $all[(string) $this->app->sessionAccountId()] ?? null;
	}

	/** Set fullName => true de l'entrée "liste de noms" du compte actif. */
	private function accountFolderSet(string $setting): array
	{
		$names = array_map('strval', (array) $this->accountFolderEntry($setting));
		return array_fill_keys($names, true);
	}

	/**
	 * Préférence dossier par compte (carte JSON {account_id: valeur}) :
	 * $mutate reçoit l'entrée du compte actif et retourne la nouvelle -
	 * retour vide (null/[]/'') = entrée retirée ; carte vide = réglage
	 * supprimé. folderPrefs est invalidé dans tous les cas et le cache
	 * fichier des dossiers si $invalidateFolders (rôles/flags recalculés).
	 */
	private function updateAccountPref(string $setting, callable $mutate,
		bool $invalidateFolders = false): void
	{
		$all = $this->decodeSetting($this->folderPrefs()[$setting] ?? null);
		$key = (string) $this->app->sessionAccountId();
		$new = $mutate($all[$key] ?? null);
		if ($new === null || $new === [] || $new === '') {
			unset($all[$key]);
		} else {
			$all[$key] = $new;
		}
		$this->app->settings()->set($this->app->sessionUserId(), $setting,
			array_filter($all) === [] ? null : $all);
		$this->folderPrefs = null;
		if ($invalidateFolders) {
			$this->invalidateFolderCache();
		}
	}

	/**
	 * Set des fullName des dossiers repliés dans la colonne latérale
	 * (compte actif) - état UI persisté par compte, même stockage que
	 * special_folders / notify_folders.
	 */
	private function collapsedFolderSet(): array
	{
		return $this->accountFolderSet('collapsed_folders');
	}

	/**
	 * Dossiers repliés du compte actif : intersectés avec l'existant (purge
	 * des dossiers disparus) ; vide pour le compte = clé supprimée.
	 */
	public function setCollapsedFolders(array $names): void
	{
		$existing = array_fill_keys(
			array_column($this->cachedFolders(), 'fullName'), true);
		$names = array_values(array_filter(array_map('strval', $names),
			fn($n) => isset($existing[$n])));
		$this->updateAccountPref('collapsed_folders', fn() => $names, true);
	}

	/**
	 * Set des fullName des dossiers masqués de la colonne latérale
	 * (compte actif) - état UI persisté par compte, même stockage que
	 * collapsed_folders.
	 */
	private function hiddenFolderSet(): array
	{
		return $this->accountFolderSet('hidden_folders');
	}

	/**
	 * Dossiers masqués du compte actif : intersectés avec les dossiers
	 * personnels existants (dossiers natifs exclus, purge des disparus) ;
	 * vide pour le compte = clé supprimée.
	 */
	public function setHiddenFolders(array $names): void
	{
		$allowed = array_fill_keys(array_map('strval',
			array_column(array_filter($this->cachedFolders(),
				fn($f) => empty($f['system'])), 'fullName')), true);
		$names = array_values(array_filter(array_map('strval', $names),
			fn($n) => isset($allowed[$n])));
		$this->updateAccountPref('hidden_folders', fn() => $names, true);
	}

	/**
	 * Dernier dossier consulté du compte actif - restauré à l'ouverture du
	 * webmail. Validation sur le cache fichier UNIQUEMENT (jamais folders()
	 * : appdata ne doit pas payer une connexion IMAP) ; cache absent ou
	 * périmé > nom brut, le client intersecte avec la liste reçue au boot.
	 */
	public function lastFolder(): ?string
	{
		$name = (string) ($this->accountFolderEntry('last_folder') ?? '');
		if ($name === '') {
			return null;
		}
		$cached = $this->folderCacheRead();
		if ($cached === null) {
			return $name;
		}
		foreach ($cached as $row) {
			if (($row['fullName'] ?? '') === $name) {
				return $name;
			}
		}
		return null;
	}

	/**
	 * Dernier dossier consulté du compte actif : intersecté avec l'existant
	 * (cache fichier ou LIST à froid, comme setCollapsedFolders) ; nom vide
	 * ou disparu > clé du compte retirée, carte vide > réglage supprimé.
	 */
	public function setLastFolder(string $name): void
	{
		$exists = array_fill_keys(
			array_column($this->cachedFolders(), 'fullName'), true);
		$this->updateAccountPref('last_folder',
			fn() => $name !== '' && isset($exists[$name]) ? $name : null);
	}

	/** Trace des dossiers créés via l'interface (une écriture pour le lot). */
	public function markUserFolders(array $fullNames): void
	{
		if ($fullNames === []) {
			return;
		}
		$this->updateUserFolders(
			fn(array $names) => array_merge($names, $fullNames));
	}

	/** Purge les trackés absents du serveur (suppression, entrées obsolètes). */
	public function pruneUserFolders(): void
	{
		if ($this->userFolderSet() === []) {
			return;
		}
		$existing = array_fill_keys(
			array_column($this->folders(), 'fullName'), true);
		$this->updateUserFolders(fn(array $names)
			=> array_values(array_filter($names, fn($n) => isset($existing[$n]))));
	}

	/** Provenance conservée au renommage : $from et ses descendants > $to. */
	public function renameUserFolder(string $from, string $to, string $delimiter): void
	{
		if ($this->userFolderSet() === []) {
			return;
		}
		$prefix = $delimiter !== '' ? $from . $delimiter : null;
		$this->updateUserFolders(fn(array $names) => array_map(
			fn($n) => $n === $from ? $to
				: ($prefix !== null && str_starts_with($n, $prefix)
					? $to . substr($n, strlen($from)) : $n),
			$names));
	}

	private function updateUserFolders(callable $fn): void
	{
		$this->updateAccountPref('user_folders', fn($names)
			=> array_values(array_unique(array_map('strval',
				$fn(array_map('strval', (array) ($names ?? [])))))), true);
		$this->userFolderSet = null;
	}

	/**
	 * Dossiers surveillés pour les notifications, compte actif :
	 * INBOX en tête + abonnements stockés. Pas de validation sur l'existant
	 * ici (évite un LIST IMAP) : le frontend intersecte avec la liste live et
	 * les noms obsolètes sont purgés à la prochaine sauvegarde.
	 */
	public function notifyFolderList(): array
	{
		$names = array_values(array_filter(array_map('strval',
			(array) $this->accountFolderEntry('notify_folders')),
			fn($n) => $n !== '' && strcasecmp($n, 'INBOX') !== 0));
		return array_values(array_unique(array_merge(['INBOX'], $names)));
	}

	public function setNotifyFolderList(array $names): void
	{
		$existing = array_column($this->folders(), 'fullName');
		$names = array_values(array_filter(array_unique(array_map('strval', $names)),
			fn($n) => in_array($n, $existing, true) && strcasecmp($n, 'INBOX') !== 0));
		$this->updateAccountPref('notify_folders', fn() => $names);
	}

	/**
	 * Rôle effectif d'un dossier : assignation > special-use IMAP.
	 * $exists = set des fullName présents : un override dont la cible a
	 * disparu est ignoré (le rôle IMAP est conservé).
	 */
	private function effectiveRole(array $folder, array $exists): ?string
	{
		$map = $this->specialFolderMap();
		foreach ($map as $role => $target) {
			if ($target === $folder['fullName']) {
				return $role;
			}
		}
		$role = strtolower(ltrim((string) $folder['role'], '\\'));
		if ($role === '') {
			return null;
		}
		if (in_array($role, self::SPECIAL_ROLES, true)) {
			$override = $map[$role] ?? null;
			if ($override === 'none' || ($override !== null && isset($exists[$override]))) {
				return null;
			}
		}
		return $role;
	}

	/**
	 * Résout le dossier d'un rôle special-use (\drafts, \sent, \trash, \junk, \archive)
	 * via l'assignation utilisateur, les métadonnées du serveur, puis les noms
	 * usuels. null si le rôle est explicitement désactivé ('none').
	 */
	public function specialFolder(string $role): ?string
	{
		$role = strtolower(ltrim($role, '\\'));
		$folders = $this->cachedFolders();
		$override = $this->specialFolderMap()[$role] ?? null;
		if ($override === 'none') {
			return null;
		}
		if ($override !== null) {
			foreach ($folders as $f) {
				if ($f['fullName'] === $override) {
					return $f['fullName'];
				}
			}
			// Dossier assigné disparu : retombe sur la détection auto
		}
		return $this->detectedSpecialFolder($role, $folders);
	}

	/**
	 * Dossier du rôle résolu par la seule détection (special-use puis noms
	 * usuels), en ignorant toute assignation utilisateur - ce que "auto"
	 * utiliserait. Retourne un nom deviné si rien n'existe encore. $folders
	 * = lignes à scanner (défaut : folders() live).
	 */
	public function detectedSpecialFolder(string $role, ?array $folders = null): ?string
	{
		$role = strtolower(ltrim($role, '\\'));
		$folders ??= $this->folders();
		foreach ($folders as $f) {
			if (strtolower(ltrim((string) $f['role'], '\\')) === $role) {
				return $f['fullName'];
			}
		}
		foreach (self::FOLDER_FALLBACKS[$role] ?? [] as $candidate) {
			$c = mb_strtolower($candidate);
			foreach ($folders as $f) {
				if (($f['isSelectable'] ?? true) !== false
					&& self::isRoleCandidate($f)
					&& mb_strtolower((string) $f['name']) === $c) {
					return $f['fullName'];
				}
			}
		}
		return self::FOLDER_FALLBACKS[$role][0] ?? 'INBOX';
	}

	/**
	 * Dossier Junk réellement existant (assignation, special-use \junk ou nom
	 * usuel), sinon null. Contrairement à specialFolder(), ne renvoie pas de
	 * nom deviné.
	 */
	public function junkFolder(): ?string
	{
		return $this->existingSpecialFolder('junk');
	}

	/**
	 * Dossier Corbeille réellement existant (assignation, special-use \trash
	 * ou nom usuel), sinon null - jamais de nom deviné.
	 */
	public function trashFolder(): ?string
	{
		return $this->existingSpecialFolder('trash');
	}

	/**
	 * Résolution d'un rôle réellement existant : 'none' assigné > null,
	 * special-use en priorité puis noms usuels - jamais de nom deviné.
	 */
	private function existingSpecialFolder(string $role): ?string
	{
		if (($this->specialFolderMap()[$role] ?? null) === 'none') {
			return null;
		}
		$folders = $this->cachedFolders();
		foreach ($folders as $f) {
			if ($f['special'] === $role) {
				return $f['fullName'];
			}
		}
		$names = array_map('mb_strtolower', self::FOLDER_FALLBACKS[$role]);
		foreach ($folders as $f) {
			if (($f['isSelectable'] ?? true) !== false && self::isRoleCandidate($f)
				&& in_array(mb_strtolower((string) $f['name']), $names, true)) {
				return $f['fullName'];
			}
		}
		return null;
	}

	/**
	 * 'inbox'  > le nom désigne la boîte de réception ;
	 * 'system' > dossier "par défaut" (INBOX, rôle effectif ou assigné)
	 * sur lequel renommage, ACL et suppression sont interdits.
	 */
	public function folderFlags(string $name): array
	{
		$inbox = strcasecmp($name, 'INBOX') === 0;
		$system = $inbox;
		if (!$system) {
			foreach ($this->cachedFolders() as $f) {
				if ($f['fullName'] === $name) {
					$system = !empty($f['special']);
					break;
				}
			}
		}
		return ['inbox' => $inbox, 'system' => $system];
	}

	/**
	 * Dossier d'un rôle garanti existant : détection puis création du nom
	 * deviné si absent (un move vers un dossier inexistant échoue pareil).
	 * null si le rôle est désactivé ('none') ou si la création échoue.
	 */
	public function ensureSpecialFolder(string $role): ?string
	{
		if (($this->specialFolderMap()[$role] ?? null) === 'none') {
			return null;
		}
		$name = $this->detectedSpecialFolder($role);
		foreach ($this->cachedFolders() as $f) {
			if ($f['fullName'] === $name) {
				return $name;
			}
		}
		try {
			($this->mailClient)()->FolderCreate($name);
			$this->invalidateFolderCache();
			return $name;
		} catch (\Throwable) {
			return null;
		}
	}

	// ─── ACL dossiers ───

	/** Capabilities IMAP du compte actif exposables à l'UI (connexion déjà
	 *  ouverte : simple lecture du tableau de caps actives). */
	public function capabilities(): array
	{
		return ['acl' => ($this->mailClient)()->ImapClient()->hasCapability('ACL')];
	}

	/** 400 explicite si le serveur n'a pas la capacité ACL (sinon réponse vide
	 *  indistinguable de "aucun droit"). */
	private function requireAcl(): void
	{
		if (!($this->mailClient)()->ImapClient()->hasCapability('ACL')) {
			throw new \RuntimeException(
				$this->app->locale()->t('folders.acl_unsupported', ['msg' => 'capability ACL absente']), 400);
		}
	}

	public function folderAcl(string $name): array
	{
		$this->requireAcl();
		return ($this->mailClient)()->FolderGetACL($name);
	}

	public function folderSetAcl(string $name, string $identifier, string $rights): void
	{
		$this->requireAcl();
		($this->mailClient)()->FolderSetACL($name, $identifier, $rights);
	}

	public function folderDeleteAcl(string $name, string $identifier): void
	{
		$this->requireAcl();
		($this->mailClient)()->FolderDeleteACL($name, $identifier);
	}
}
