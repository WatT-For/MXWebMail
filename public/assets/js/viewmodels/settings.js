import { api } from '../api.js';
import { bindModal } from '../ui/modal.js';
import { notify } from '../ui/notify.js';
import { bindAll } from '../ui/bind-all.js';
import { t } from '../i18n.js';
import { FIELDS, OPS, ACTIONS, TEMPLATES } from '../filters.js';

import { fmtTs, loadSessions, agentInfo, showSession, deleteSession, revokeOtherSessions } from './settings/sessions.js';
import { loadResponses, editResponse, saveResponse, deleteResponse } from './settings/responses.js';
import { loadPgpKeys, savePgpKey, deletePgpKey } from './settings/pgp.js';
import { loadOauthApps, oauthProviderLabel, addOauthApp, editOauthApp, deleteOauthApp } from './settings/oauth.js';
import { loadAccounts, editAccount, defaultAccount, deleteAccount, _dropZone, _accountDragClear, accountDragStart, accountDragOver, accountDrop, accountDragEnd } from './settings/accounts.js';
import { saveIdentitySize, loadIdentities, editIdentity, saveIdentity, deleteIdentity, defaultIdentity, _syncComposeIdentities } from './settings/identities.js';
import { loadContacts, contactsPrevPage, contactsNextPage, editContact, saveContact, deleteContact, composeToContact, importContacts, exportContacts } from './settings/contacts.js';
import { roleOptions, loadFolderRoles, saveFolderRoles, loadNotifyFolders, importEmlFiles, saveNotifyFolders, persistFolderVisibility } from './settings/folders.js';
import { loadFilters, loadVacation, saveVacation, _koCond, _koAction, _koRule, _filterDoc, filterArgKind, _junkFolder, newFilter, newFilterFromMessage, editFilter, saveFilter, previewFilter, addFilterRule, addFilterCond, addFilterAction, activateFilter, deactivateFilter, deleteFilter } from './settings/filters.js';

/**
 * ViewModel : page paramètres (hash #/@settings/<onglet>).
 * Onglets : général, identités, contacts, extensions (hooks plugins).
 */
export class SettingsVM {
	constructor(app) {
		this.app = app;
		this.tab = ko.observable('general');
		this.error = ko.observable('');
		this.saved = ko.observable(false);

		// Général
		this.values = ko.observable({});
		this.pluginTabs = ko.observableArray([]); // onglets settings.tabs.* injectés par plugins

		// Identités
		this.identities = ko.observableArray([]);
		this.editingIdentity = ko.observable(null);
		this.identitiesLoading = ko.observable(false);
		this._identitiesReq = null; // promesse mémoïsée : flag + dédup + refetch

		// Contacts
		this.contacts = ko.observableArray([]);
		this.editingContact = ko.observable(null);
		this.contactsLoading = ko.observable(false);
		this._contactsReq = null;
		// Pagination côté client : le carnet est déjà chargé en entier
		// (GET /contacts > all()), inutile de requêter par page.
		this.contactsPage = ko.observable(1);
		this.contactsPerPage = 25;
		// Recherche locale : le carnet est deja charge en entier (all()) -
		// filtre synchrone, aucun appel reseau (l'endpoint ?q= renvoie une
		// forme autocomplete/groupe incompatible avec le tableau).
		this.contactSearch = ko.observable('');
		this.filteredContacts = ko.pureComputed(() => {
			const q = this.contactSearch().trim().toLowerCase();
			const all = this.contacts();
			if (!q) { return all; }
			return all.filter(c =>
				(c.name || '').toLowerCase().includes(q)
				|| (c.emails || '').toLowerCase().includes(q)
				|| ((c.properties?.categories || []).join(' ')).toLowerCase().includes(q));
		});
		this.contactSearch.subscribe(() => this.contactsPage(1));
		this.contactsTotalPages = ko.pureComputed(() =>
			Math.max(1, Math.ceil(this.filteredContacts().length / this.contactsPerPage)));
		// Page bornée : suppression du dernier contact d'une page, carnet
		// rechargé plus court > la page courante se replie sans reset brutal.
		this.contactsPageEff = ko.pureComputed(() =>
			Math.min(this.contactsPage(), this.contactsTotalPages()));
		this.pagedContacts = ko.pureComputed(() => this.filteredContacts().slice(
			(this.contactsPageEff() - 1) * this.contactsPerPage,
			this.contactsPageEff() * this.contactsPerPage));

		// Comptes : id du compte en cours de glisser-déposer
		this._dragId = null;

		// Sessions "se souvenir de moi" (jetons persistants)
		this.sessions = ko.observableArray([]);
		// Flags de lazy-load des onglets (loadOnce) : remplacent les booléens
		// *Loaded - un échec ne pose pas le flag, la tentative est rejouée.
		this._loaded = {};
		this.sessionDetail = ko.observable(null); // session affichée dans la modale

		// Dossiers système (assignation par compte : auto | none | fullName ;
		// /folders/special renvoie {assigned, detected} par rôle)
		this.foldersTab = ko.observable('manage'); // sous-onglet : manage | roles | import
		// Import .eml (sous-onglet "Importer" de l'onglet Dossiers)
		this.importFolder = ko.observable('INBOX');
		this.importProgress = ko.observable(null);
		this.importBusy = ko.observable(false);
		// Options du select cible : hierarchie indentee par espaces insecables
		// (espace ordinaire = stripte du label rendu des <option>).
		this.importFolderOptions = ko.pureComputed(() =>
			this.app.folderList.selectOptions());
		this.folderRoles = ko.observableArray([]);

		// Dossiers surveillés (notifications) - abonnement par compte, INBOX
		// toujours incluse côté serveur > cochée + désactivée ici.
		this._notifySel = {};              // fullName => observable bool
		// Valeurs en chaînes comme messages_per_page : évite le mismatch
		// number/string du binding value (user_defaults renvoie un int).
		this.refreshOptions = [
			{ value: '0', label: t('settings.list_refresh.off') },
			...[1, 2, 5, 10, 15, 30, 60].map(m => ({ value: String(m), label: m + ' min' })),
		];
		this.notifyChecks = ko.pureComputed(() =>
			this.app.folderList.folders().map(f => ({
				fullName: f.fullName,
				name: f.name,
				label: f.label,
				depth: f.depth,
				isInbox: f.isInbox,
				isSystem: f.isSystem,
				folder: f,
				checked: this._notifySel[f.fullName] ??= ko.observable(!!f.isInbox),
			})));
		// Colonne "Taille" masquée si le serveur ne remonte aucune taille
		// (STATUS=SIZE non annoncé, RFC 8438).
		this.hasFolderSize = ko.pureComputed(() =>
			this.app.folderList.folders().some(f => f.size() != null));

		// Filtres Sieve
		this.filtersTab = ko.observable('list'); // sous-onglet : list | vacation
		this.filters = ko.observableArray([]);
		this.sieveModules = ko.observableArray([]); // extensions SIEVE annoncées
		this.editingFilter = ko.observable(null);
		this.filterMode = ko.observable('assistant'); // assistant | source
		this.compiledSource = ko.observable('');      // prévisualisation assistant
		this.filtersError = ko.observable('');
		this.filterTemplates = TEMPLATES;
		this.filterFields = FIELDS;
		// Ops/actions masqués quand le serveur n'annonce pas l'extension
		this.filterOps = ko.pureComputed(() =>
			OPS.filter(o => !o.module || this.sieveModules().includes(o.module)));
		this.filterActions = ko.pureComputed(() =>
			ACTIONS.filter(a => !a.module || this.sieveModules().includes(a.module)));
		this.filterFolders = ko.pureComputed(() =>
			this.app.folderList.selectOptions());

		// Modale d'édition : l'observable est reset à la fermeture (Échap,
		// backdrop, boutons) > état propre à la réouverture.
		this.filterModal = bindModal('filter-modal', { onHidden: () => {
			this.editingFilter(null);
			this.compiledSource('');
		} });

		// Modales identité / contact / détails session : même pattern.
		this.identityModal = bindModal('identity-modal',
			{ onHidden: () => this.editingIdentity(null) });
		this.contactModal = bindModal('contact-modal',
			{ onHidden: () => this.editingContact(null) });
		this.sessionModal = bindModal('session-modal',
			{ onHidden: () => this.sessionDetail(null) });
		// Taille de la modale en px (0 = défaut Bootstrap, pas d'inline)
		this.identW = ko.observable(0);
		this.identH = ko.observable(0);

		// Réponses types
		this.responses = ko.observableArray([]);
		this.editingResponse = ko.observable(null);

		// Répondeur d'absence (Sieve vacation)
		this.vacation = ko.observable(null);
		this.vacationManaged = ko.observable(true);
		// Choix ":addresses" : email du compte actif + ses identités (le
		// serveur n'accepte de toute façon que ce sous-ensemble).
		this.vacationAddressChoices = ko.pureComputed(() => {
			const acct = this.app.accounts().find(a => a.active);
			const acctId = acct ? Number(acct.id) : null;
			const emails = acct ? [String(acct.email)] : [];
			for (const i of this.identities()) {
				const e = String(i.email || '');
				if (e && !emails.includes(e)
					&& (acctId === null || Number(i.account_id) === acctId)) {
					emails.push(e);
				}
			}
			return emails;
		});

		// OpenPGP
		this.pgpKeys = ko.observableArray([]);
		this.pgpEmail = ko.observable('');
		this.pgpArmored = ko.observable('');
		this.pgpPrivate = ko.observable(false);
		this.pgpTab = ko.observable('keys');

		// Applications OAuth2 (identifiants d'app par utilisateur)
		this.oauthApps = ko.observableArray([]);
		this.oauthProviders = ko.observableArray([]); // autorisés par les domaines
		this.oauthProviderLabels = ko.observable({}); // servis par /oauth/apps
		this.oauthRedirectUri = ko.observable('');

		// Knockout invoque les handlers avec this = $data du contexte courant
		// (item dans un foreach / objet dans un with) : on force le binding sur le VM.
		bindAll(this, SettingsVM.prototype);
	}

	/**
	 * Lazy-load d'un onglet : le flag _loaded[key] n'est posé qu'au succès
	 * de fetcher - un échec rapporte l'erreur (errorObs, par défaut
	 * l'alerte racine) et la tentative est rejouée à la prochaine visite.
	 */
	async loadOnce(key, fetcher, errorObs = null) {
		if (this._loaded[key]) { return; }
		try {
			await fetcher();
			this._loaded[key] = true;
		} catch (e) { (errorObs || this.error)(e.message); }
	}

	/**
	 * Entrée dans la vue : seed depuis les données du boot (/appdata) - les
	 * requêtes /settings et /appdata étaient des doublons qui se sérialisaient
	 * (verrou de session FPM / php -S mono-thread) et vidaient la vue pendant
	 * leur attente. Identités/contacts : lazy-load par onglet (activate()).
	 */
	async init() {
		this.saved(false);
		this.error('');
		// Copie : les bindings "value: values().x" écrivent dans l'objet -
		// sans spread, on muterait app.userSettings avant tout save.
		this.values({ ...this.app.userSettings });
		this.pluginTabs(this.app.pluginTabs || []);
		// Taille persistée de la modale identité (px ; 0 = défaut Bootstrap)
		// - bornes = minW/minH du binding modalResize du template.
		const iw = parseInt(this.app.userSettings.identity_modal_width, 10) || 0;
		const ih = parseInt(this.app.userSettings.identity_modal_height, 10) || 0;
		this.identW(iw >= 480 ? iw : 0);
		this.identH(ih >= 400 ? ih : 0);
		// popup_identity : identité par défaut sans nom > édition forcée.
		// await AVANT le hash : sinon (fetch lent) hashchange > activate('identities')
		// puis le .then du routeFromHash initial ferait activate('general').
		if (this.app.popupIdentityPending) {
			this.app.popupIdentityPending = false;
			const ids = await this.loadIdentities();
			location.hash = '#/@settings/identities';
			const def = ids.find(i => Number(i.is_default)) || ids[0];
			if (def) { this.editIdentity(def); }
		}
	}

	/**
	 * Routeur : active un onglet depuis le hash (#/@settings/<tab>[/<sous-onglet>]).
	 * Whitelist = onglets cœur + ids pluginTabs ; lazy-load par onglet.
	 */
	activate(name, detail) {
		if (name === 'contacts' && this.app.features().contacts === false) {
			name = 'general';
		}
		// Comptes secondaires désactivés : les deux onglets liés retombent sur
		// Général (couvre aussi le deep-link #/@settings/oauthapps).
		if (['accounts', 'oauthapps'].includes(name)
			&& this.app.features().accounts === false) {
			name = 'general';
		}
		const known = ['general', 'identities', 'contacts', 'folders', 'filters', 'pgp',
			'sessions', 'oauthapps', 'accounts', 'responses', ...this.pluginTabs().map(t => t.id)];
		this.tab(known.includes(name) ? name : 'general');
		if (this.tab() !== 'filters') { this.filterModal?.hide(); }
		if (this.tab() !== 'identities') { this.identityModal?.hide(); }
		if (this.tab() !== 'contacts') {
			this.contactModal?.hide();
			this.contactSearch('');
		}
		if (this.tab() === 'identities') { this.loadIdentities(); }
		if (this.tab() === 'contacts') { this.loadContacts(); }
		if (this.tab() === 'sessions') { this.loadSessions(); }
		if (this.tab() === 'folders') {
			this.foldersTab(['manage', 'roles', 'import'].includes(detail) ? detail : 'manage');
			if (this.foldersTab() === 'roles') { this.loadFolderRoles(); }
			else if (this.foldersTab() === 'manage') { this.loadNotifyFolders(); }
		}
		if (this.tab() === 'filters') {
			this.filtersTab(detail === 'vacation' ? 'vacation' : 'list');
			this.loadFilters();
		}
		if (this.tab() === 'pgp') {
			this.pgpTab(detail === 'import' ? 'import' : 'keys');
			if (this.pgpTab() === 'keys') { this.loadPgpKeys(); }
		}
		if (this.tab() === 'oauthapps') { this.loadOauthApps(); }
		if (this.tab() === 'accounts') { this.loadAccounts(); }
		if (this.tab() === 'responses') { this.loadResponses(); }
	}

	async saveSettings() {
		this.saved(false);
		await api.post('/settings', this.values());
		this.saved(true);
		// Réglages appliqués immédiatement (pas de rechargement nécessaire)
		this.app.userSettings = { ...this.app.userSettings, ...this.values() };
		this.app.theme(this.values().theme || 'default');
		this.app.layout(this.values().layout === 'vertical' ? 'vertical' : 'horizontal');
		// resynchronise aussi la hauteur (persistée par drag, jamais éditée ici)
		const mh = parseInt(this.values().message_pane_height, 10);
		if (mh >= 120 && mh <= 1200) { this.app.messagePaneHeight(mh); }
		// Réactualisation + notifications appliquées à chaud
		this.app.armAutoRefresh(Math.min(60, Math.max(0,
			parseInt(this.values().list_refresh, 10) || 0)));
		this.app.notifyEnabled(!!this.values().notify_new_mail);
		const threads = !!this.values().list_threads;
		if (threads !== this.app.messageList.useThreads()) {
			this.app.messageList.useThreads(threads);
			this.app.messageList.page(1);
			this.app.messageList.load();
		}
		// Pagination : limite + rechargement immédiat de la liste
		const mpp = parseInt(this.values().messages_per_page, 10);
		if (mpp > 0 && mpp !== this.app.messageList.limit) {
			this.app.messageList.limit = mpp;
			this.app.messageList.page(1);
			this.app.messageList.load();
		}
		// Déconnexion après inactivité : ré-armement (0 = désarmé)
		this.app.armAutologout(parseInt(this.values().autologout, 10) || 0);
	}

	// ─── Notifications ───

	/** La permission navigateur se demande au geste du checkbox. */
	async toggleNotify() {
		await notify.request();
		return true; // laisser le binding checked écrire la valeur
	}

}

// Façade stable : les modules extraits exposent leurs fonctions sur le même
// prototype, donc les templates et $root.settings.* restent strictement inchangés.
Object.assign(SettingsVM.prototype, {
	fmtTs, loadSessions, agentInfo, showSession,
	deleteSession, revokeOtherSessions, loadResponses, editResponse,
	saveResponse, deleteResponse, loadPgpKeys, savePgpKey,
	deletePgpKey, loadOauthApps, oauthProviderLabel, addOauthApp,
	editOauthApp, deleteOauthApp, loadAccounts, editAccount,
	defaultAccount, deleteAccount, _dropZone, _accountDragClear,
	accountDragStart, accountDragOver, accountDrop, accountDragEnd,
	saveIdentitySize, loadIdentities, editIdentity, saveIdentity,
	deleteIdentity, defaultIdentity, _syncComposeIdentities, loadContacts,
	contactsPrevPage, contactsNextPage, editContact, saveContact,
	deleteContact, composeToContact, importContacts, exportContacts,
	roleOptions, loadFolderRoles, saveFolderRoles, loadNotifyFolders,
	importEmlFiles, saveNotifyFolders, persistFolderVisibility, loadFilters,
	loadVacation, saveVacation, _koCond, _koAction,
	_koRule, _filterDoc, filterArgKind, _junkFolder,
	newFilter, newFilterFromMessage, editFilter, saveFilter,
	previewFilter, addFilterRule, addFilterCond, addFilterAction,
	activateFilter, deactivateFilter, deleteFilter,
});
