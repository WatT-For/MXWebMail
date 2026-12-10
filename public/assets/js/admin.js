/**
 * MXWebMail - panneau d'administration (/admin).
 * Données initiales : une seule requête /admin/bootstrap - évite la rafale
 * d'appels sérialisés (verrou de session FPM / serveur dev mono-thread).
 */
import { api, base } from './api.js';
import { dialog } from './ui/dialog.js';
import { bindModal } from './ui/modal.js';
import { toast } from './ui/toast.js';
import { formatTs, formatDate } from './ui/format.js';
import { bindAll } from './ui/bind-all.js';
import { t, lang } from './i18n.js';
import './bindings/tooltip.js';
import './bindings/plugin-mount.js';
import './bindings/toast.js';

import { schemaFields, collectFields } from './admin/schema.js';
import { uploadFavicon, deleteFavicon, formatSize } from './admin/branding.js';
import { loadLogs, clearLog } from './admin/logs.js';
import { refreshUpdateStatus, updateOp, checkUpdate, downloadUpdate, applyUpdate, finalizeUpdate, rollbackUpdate, resetUpdate } from './admin/updates.js';
import { testDb, addMyIp, saveAccount } from './admin/settings-sections.js';
import { mapDomain, loadDomains, newDomain, editDomain, buildDomainOptions, saveDomain, testDomain, detectDomain, deleteDomain } from './admin/domains.js';
import { loadUsers, editUser, loadUserDetail, loadUserSessions, deleteUserSession, revokeUserSessions, identitiesFor, saveUser, deleteUser, saveUserSettings, resetUserSettings, deleteUserAccount, editUserIdentity, saveUserIdentity, deleteUserIdentity, defaultUserIdentity } from './admin/users.js';
import { loadAbout } from './admin/about.js';
import { mapPlugin, pluginLabel, catalogFor, ensurePluginsCatalog, checkPluginsCatalog, refreshPlugins, installPlugin, updatePlugin, removePlugin, togglePlugin, togglePluginAllowed } from './admin/plugins.js';
import { _schemaCfg, editSchemaConfig, saveSchemaConfig, editPluginConfig, savePluginConfig, editThemeConfig, saveThemeConfig } from './admin/schema-config.js';
import { mapThemes, loadThemes, setThemeDefault, toggleThemeAllowed } from './admin/themes.js';

class AdminVM {
	constructor() {
		this.t = t;       // bindings : $root.t('cle')
		this.lang = lang; // locale courante (toLocaleString…)
		// Formats exposés aux bindings : $root.fmtTs(ts) / $root.fmtDate(ts)
		this.fmtTs = ts => formatTs(ts, this.lang);
		this.fmtDate = ts => formatDate(ts, this.lang);
		this.tab = ko.observable('general');
		this.error = ko.observable('');
		this.notice = ko.observable('');
		this.maintenance = ko.observable(false);
		this.domains = ko.observableArray([]);
		this.users = ko.observableArray([]);
		this.plugins = ko.observableArray([]);
		// Catalogue GitHub (PluginPackageService) : install/update/remove
		this.pluginsErr = ko.observable('');
		this.pluginCatalog = ko.observable(null); // {configured, plugins:[…]}
		this.catalogLoaded = ko.observable(false);
		this.catalogBusy = ko.observable(false);
		this.pluginBusy = ko.observable('');      // nom du plugin en cours d'opération
		this.catalogAvailable = ko.pureComputed(() =>
			(this.pluginCatalog()?.plugins || []).filter(p => !p.installed));
		// Blocs UI déclarés par les plugins (hook admin.mounts > bootstrap)
		this.adminMounts = ko.observableArray([]);
		this.logs = ko.observableArray([]);
		this.logFile = ko.observable('app');
		// Dernier rédacteur gagne : une réponse tardive d'un chargement
		// périmé ne peut pas écraser l'état courant (cf. loadLogs/clearLog).
		this.logsSeq = 0;
		this.editingDomain = ko.observable(null);
		this.editingPlugin = ko.observable(null);
		this.editingTheme = ko.observable(null);
		this.editingUser = ko.observable(null);
		this.userSessions = ko.observableArray([]);
		this.editingUserIdentity = ko.observable(null);
		this.userSearch = ko.observable('');
		this.usersBusy = ko.observable(false);
		// Page détail utilisateur : #/users/<id>[/<tab>] (cf. syncFromHash).
		this.userDetailId = ko.observable(null);
		this.userDetailTab = ko.observable('profile');
		this.userLoading = null; // id en cours de fetch (anti double-GET)
		this.domainModalTab = ko.observable('general');
		this.filteredUsers = ko.pureComputed(() => {
			const q = this.userSearch().trim().toLowerCase();
			return q
				? this.users().filter(u =>
					(u.username || '').toLowerCase().includes(q)
					|| (u.display_name || '').toLowerCase().includes(q))
				: this.users();
		});
		this.userStats = ko.pureComputed(() => {
			const cut = Date.now() / 1000 - 30 * 86400, list = this.users();
			return {
				total: list.length,
				active: list.filter(u => u.last_login_at && u.last_login_at > cut).length,
				disabled: list.filter(u => Number(u.disabled)).length,
			};
		});
		this.themes = ko.observableArray([]);
		this.themeDefault = ko.observable('default');
		this.settings = ko.observable(null);
		this.about = ko.observable(null);
		// Répartition storage/ chargée à la demande (scan disque potentiellement
		// coûteux sorti du bootstrap) : busy guard + état du spinner de la carte.
		this.aboutLoading = ko.observable(false);
		this.updateInfo = ko.observable(null);   // statut local (bootstrap)
		this.updateResult = ko.observable(null); // résultat du dernier check
		this.updateBusy = ko.observable('');     // 'check' | 'download' | 'apply' | ''
		this.updateErr = ko.observable('');
		this.updateStep = ko.pureComputed(() => this.updateInfo()?.state?.step || '');
		this.updatePending = ko.pureComputed(() => ['downloaded', 'extracted'].includes(this.updateStep()));
		this.aboutExtensions = ko.pureComputed(() =>
			Object.entries(this.about()?.extensions || {}).map(([name, ok]) => ({ name, ok: !!ok })));
		this.aboutMissingCount = ko.pureComputed(() =>
			this.aboutExtensions().filter(e => !e.ok).length);
		this.newPass = ko.observable('');
		this.newPass2 = ko.observable('');
		this.favicon = ko.observable('');      // nom du fichier dans storage/branding ('' = défaut)
		this.faviconFile = ko.observable(null); // File sélectionné, en attente d'envoi
		this.faviconV = ko.observable(Date.now()); // cache-buster du preview
		this.faviconUrl = ko.pureComputed(() => base() + '/favicon.ico?v=' + this.faviconV());
		this.formSections = {};
		for (const sec of ['general', 'domains', 'database', 'features', 'security', 'logs', 'performance']) {
			this.formSections[sec] = ko.observableArray([]);
		}
		this.subtabs = {
			security: ko.observable('account'),
			logs: ko.observable('viewer'),
			features: ko.observable('features'),
			domains: ko.observable('list'),
			performance: ko.observable('http'),
		};
		// Knockout invoque les handlers avec this = $data du contexte courant
		// (item dans un foreach) : on force le binding sur le VM.
		bindAll(this, AdminVM.prototype);
		// Modales de config plugin / thème / domaine : l'observable est reset à
		// la fermeture (Échap, backdrop, boutons) > état propre à la réouverture.
		this.pluginConfigModal = bindModal('plugin-config-modal',
			{ onHidden: () => this.editingPlugin(null) });
		this.themeConfigModal = bindModal('theme-config-modal',
			{ onHidden: () => this.editingTheme(null) });
		this.domainModal = bindModal('domain-modal',
			{ onHidden: () => this.editingDomain(null) });
		// Navigation pilotée par l'URL : #/<page>[/<sous-onglet>] ; la page
		// Utilisateurs ajoute un 3e segment : #/users/<id>[/<tab>].
		window.addEventListener('hashchange', this.syncFromHash);
		this.syncFromHash();
		// Catalogue plugins chargé à la première ouverture de l'onglet Extensions
		this.tab.subscribe(v => { if (v === 'plugins') { this.ensurePluginsCatalog(); } });
		// Répartition disque rechargée à chaque ouverture de l'onglet À propos :
		// la métrique reste fraîche, le scan n'a lieu que sur demande explicite.
		this.tab.subscribe(v => { if (v === 'about') { this.loadAbout(); } });
		// Rechargement piloté par l'observable (écritures programmatiques
		// incluses) plutôt que par l'évènement DOM du <select>.
		this.logFile.subscribe(() => { this.loadLogs(); });
	}
	async init() {
		const b = await api.get('/admin/bootstrap').catch(e => { this.error(e.message); return null; });
		if (!b) { return; }
		const s = b.settings || null;
		this.settings(s);
		this.maintenance(!!s?.values?.maintenance);
		this.favicon(s?.values?.favicon || '');
		for (const sec of Object.keys(this.formSections)) {
			this.formSections[sec](this.buildFields(sec, s || {}));
		}
		this.domains((b.domains || []).map(this.mapDomain));
		this.users(b.users || []);
		this.plugins((b.plugins || []).map(this.mapPlugin));
		if (this.tab() === 'plugins') { this.ensurePluginsCatalog(); }
		if (this.tab() === 'about') { this.loadAbout(); }
		this.adminMounts(b.adminMounts || []);
		// Les sous-onglets de plugins n'étaient pas connus au syncFromHash()
		// du constructeur - re-sync pour les deep-links (#/security/2fa…).
		this.syncFromHash();
		this.themeDefault(b.themes?.default || 'default');
		this.themes(this.mapThemes(b.themes?.items));
		this.about(b.about || null);
		this.updateInfo(b.update || null);
		this.loadLogs();
	}
	// notice('') puis notice(msg) : le binding toast n'est re-notifié que
	// sur changement - deux succès identiques consécutifs doivent re-toaster.
	ok(msg) { this.notice(''); this.notice(msg); }

	buildFields(sec, r) {
		return this.schemaFields(r.schema?.[sec]?.fields, r.values, { nested: true })
			.map(field => {
				if (sec === 'domains' && field.key === 'default_domain') {
					// Select alimenté par les domaines de la table ; la valeur
					// courante est conservée si le domaine n'y figure plus.
					// peek() : ne pas dépendre de value - sinon chaque sélection
					// recrée les options et KO réécrit le modèle (childrenComplete).
					field.optionsList = ko.pureComputed(() => {
						const cur = field.value.peek();
						const names = this.domains().map(d => d.name);
						const list = [['', 'admin.domain_none'], ['auto', 'admin.domain_from_host'], ...names.map(n => [n, n])];
						if (cur !== '' && !names.includes(cur)) { list.push([cur, cur]); }
						return list;
					});
				}
				return field;
			});
	}
	fieldsIn(sec, group) {
		return this.formSections[sec]().filter(f => f.group === group);
	}
	adminMountsIn(section) {
		return this.adminMounts().filter(m => m.section === section);
	}
	// Sous-onglets déclarés par les plugins (mounts avec "tab") - filtrés aux
	// plugins activés pour que le hash routing rejette les onglets disparus.
	adminTabsIn(page) {
		return this.adminMounts().filter(m =>
			m.section === page && m.tab && this.pluginEnabled(m.plugin));
	}
	pluginEnabled(name) {
		return this.plugins().some(p => p.name === name && ko.unwrap(p.enabled));
	}
	async syncFromHash() {
		const pages = ['general','database','features','security','logs',
			'performance','domains','users','plugins','themes','about',
			// Pages de niveau supérieur déclarées par les plugins (admin.mounts)
			...this.adminTabsIn('page').map(m => m.tab)];
		const subs = {
			security: ['account', 'access', 'headers', 'tls',
				...this.adminTabsIn('security').map(m => m.tab)],
			logs: ['viewer', 'params'],
			features: ['features', 'defaults'],
			domains: ['list', 'params'],
			performance: ['http', 'cache'],
		};
		const [page, sub, sub2] = location.hash.replace(/^#\/?/, '').split('/');
		// Tips orphelins : purgés au hashchange par le binding tooltip lui-même
		// (un trigger masqué ne reçoit plus de mouseleave > tip body restant).
		this.tab(pages.includes(page) ? page : 'general');
		if (subs[this.tab()]) {
			this.subtabs[this.tab()](subs[this.tab()].includes(sub) ? sub : subs[this.tab()][0]);
		}
		// Détail utilisateur : #/users/<id>[/<tab>] - id non numérique > liste.
		const uid = this.tab() === 'users' && /^\d+$/.test(sub || '') ? Number(sub) : 0;
		this.userDetailId(uid || null);
		if (uid) {
			const tabs = ['profile', 'settings', 'accounts', 'sessions'];
			const tab = tabs.includes(sub2) ? sub2 : 'profile';
			this.userDetailTab(tab);
			await this.loadUserDetail(uid);
			// Sessions chargées à la demande, seulement si ce détail est
			// toujours courant (le fetch a pu échouer > retour liste).
			if (this.userDetailId() === uid && tab === 'sessions') {
				this.loadUserSessions();
			}
		} else {
			this.editingUser(null);
			this.editingUserIdentity(null);
		}
	}
	collectSection(sec) {
		const data = {};
		for (const f of this.formSections[sec]()) { data[f.key] = f.value(); }
		return data;
	}
	async saveSection(sec) {
		this.error('');
		try {
			const data = this.collectSection(sec);
			const r = await api.post('/admin/settings', data);
			if (data.maintenance !== undefined) { this.maintenance(!!data.maintenance); }
			this.ok(t(r.writable ? 'admin.saved_writable' : 'admin.saved_readonly'));
		} catch (e) { this.error(e.message); }
	}

	async pluginOp(name, fn) {
		this.pluginsErr(''); this.pluginBusy(name);
		try { await fn(); }
		catch (e) { this.pluginsErr(e.message); }
		finally { this.pluginBusy(''); }
	}
	/** POST optimiste d'un toggle admin : revert de l'observable si refus
	 *  (la case recoche d'elle-même). */
	async togglePost(url, obs, key) {
		try {
			await api.post(url, { [key]: obs() });
		} catch (e) {
			obs(!obs());
			this.error(e.message);
		}
	}

	async logout() { await api.post('/admin/logout'); location.reload(); }
}
// Façade stable : les modules extraits exposent leurs fonctions sur le même
// prototype, donc les templates et les bindings admin restent strictement inchangés.
Object.assign(AdminVM.prototype, {
	schemaFields, collectFields, uploadFavicon, deleteFavicon,
	formatSize, loadLogs, clearLog, refreshUpdateStatus,
	updateOp, checkUpdate, downloadUpdate, applyUpdate,
	finalizeUpdate, rollbackUpdate, resetUpdate, testDb,
	addMyIp, saveAccount, mapDomain, loadDomains,
	newDomain, editDomain, buildDomainOptions, saveDomain,
	testDomain, detectDomain, deleteDomain, loadUsers,
	editUser, loadUserDetail, loadUserSessions, deleteUserSession,
	revokeUserSessions, identitiesFor, saveUser, deleteUser,
	saveUserSettings, resetUserSettings, deleteUserAccount, editUserIdentity,
	saveUserIdentity, deleteUserIdentity, defaultUserIdentity, loadAbout,
	mapPlugin, pluginLabel, catalogFor, ensurePluginsCatalog,
	checkPluginsCatalog, refreshPlugins, installPlugin, updatePlugin,
	removePlugin, togglePlugin, togglePluginAllowed, _schemaCfg,
	editSchemaConfig, saveSchemaConfig, editPluginConfig, savePluginConfig,
	editThemeConfig, saveThemeConfig, mapThemes, loadThemes,
	setThemeDefault, toggleThemeAllowed,
});

const vm = new AdminVM();
ko.applyBindings(vm);
vm.init().catch(e => vm.error(e.message));
