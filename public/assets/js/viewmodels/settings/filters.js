import { api } from '../../api.js';
import { dialog } from '../../ui/dialog.js';
import { t } from '../../i18n.js';
import { parseMarker, ACTIONS, templateRules } from '../../filters.js';

// Filtres Sieve et répondeur d'absence - extraction mécanique de SettingsVM.

export function loadFilters() {
		// Sieve non configuré pour le domaine : notice statique dans le
		// template, pas d'appel voué à un 400.
		if (this.app.features().sieve === false) { return; }
		this.filtersError('');
		const done = this.loadOnce('filters', async () => {
			const r = await api.get('/filters');
			this.filters(r.scripts);
			this.sieveModules(r.modules);
		}, this.filtersError);
		return done.then(() => this.loadVacation());
}

export async function loadVacation() {
		this.loadIdentities(); // mémoïsé - peuple vacationAddressChoices
		try {
			const r = await api.get('/filters/vacation');
			if (r.modules) { this.sieveModules(r.modules); }
			this.vacationManaged(r.managed !== false);
			const v = r.vacation || {};
			this.vacation({
				enabled: ko.observable(!!v.enabled),
				subject: ko.observable(v.subject || ''),
				message: ko.observable(v.message || ''),
				days: ko.observable(v.days ?? 1),
				from: ko.observable(v.from || ''),
				to: ko.observable(v.to || ''),
				addresses: ko.observableArray(v.addresses || []),
			});
		} catch (e) { this.filtersError(e.message); }
}

export async function saveVacation() {
		const v = this.vacation();
		try {
			await api.post('/filters/vacation', {
				enabled: v.enabled(), subject: v.subject(), message: v.message(),
				days: parseInt(v.days(), 10) || 1, from: v.from(), to: v.to(),
				addresses: v.addresses(),
			});
			this.saved(true);
			// Relecture : reflète la normalisation serveur (tout décoché >
			// repli sur l'email du compte, adresses hors whitelist purgées).
			await this.loadVacation();
		} catch (e) { this.filtersError(e.message); }
}

	// Règle KO = observables {match, conditions, actions} ; sérialisée en doc
	// JSON à la sauvegarde (compilation ScriptBuilder côté serveur).
export function _koCond(c) {
		return { field: ko.observable(c.field ?? 'from'),
			op: ko.observable(c.op ?? 'contains'),
			value: ko.observable(c.value ?? ''),
			header: ko.observable(c.header ?? 'X-') };
}

export function _koAction(a) {
		return { type: ko.observable(a.type ?? 'keep'),
			arg: ko.observable(a.arg ?? '') };
}

export function _koRule(r) {
		return { match: ko.observable(r?.match ?? 'all'),
			conditions: ko.observableArray((r?.conditions ?? [{}]).map(c => this._koCond(c))),
			actions: ko.observableArray((r?.actions ?? [{}]).map(a => this._koAction(a))) };
}

export function _filterDoc() {
		return this.editingFilter().rules().map(r => ({
			match: r.match(),
			conditions: r.conditions().map(c => {
				const o = { field: c.field(), op: c.op(), value: c.value() };
				if (o.field === 'header') { o.header = c.header(); }
				return o;
			}),
			actions: r.actions().map(a => {
				const o = { type: a.type() };
				if (['fileinto', 'redirect', 'reject'].includes(o.type)) { o.arg = a.arg(); }
				return o;
			}),
		}));
}

	// Type de paramètre d'une action ('folder'|'email'|'text'|null)
export function filterArgKind(type) {
		return ACTIONS.find(a => a.value === type)?.arg ?? null;
}

export function _junkFolder() {
		return this.app.folderList.junkFolder()?.fullName ?? 'Junk';
}

export function newFilter(tpl = 'empty') {
		this.filtersError('');
		// Gabarit exigeant une extension Sieve non annoncée (ex. fileinto
		// absent du serveur) : erreur explicite plutôt que refus au save.
		const missing = templateRules(tpl, {})
			.flatMap(r => r.actions || [])
			.map(a => ACTIONS.find(x => x.value === a.type)?.module)
			.find(m => m && !this.sieveModules().includes(m));
		if (missing) {
			this.filtersError(t('errors.sieve_module', { module: missing }));
			return;
		}
		this.filterMode('assistant');
		this.compiledSource('');
		this.editingFilter({ name: tpl === 'empty' ? '' : t('settings.filters.tpl_' + tpl),
			source: '', managed: true, originalName: ko.observable(null),
			active: ko.observable(false),
			error: ko.observable(''), // erreur dans la modale (alerte racine masquée par le backdrop)
			rules: ko.observableArray(
				templateRules(tpl, { junk: this._junkFolder() }).map(r => this._koRule(r))) });
		this.filterModal?.show();
}

	/** Filtre pré-rempli depuis un message affiché : condition "from is
	 *  expéditeur", action fileinto sans dossier (choix dans la modale). */
export function newFilterFromMessage(msg) {
		const from = Array.isArray(msg.from) ? msg.from[0] : msg.from;
		const email = typeof from === 'object' ? from?.email : from;
		this.filtersError('');
		this.filterMode('assistant');
		this.compiledSource('');
		this.editingFilter({ name: email || '', source: '', managed: true,
			originalName: ko.observable(null), active: ko.observable(false),
			error: ko.observable(''),
			rules: ko.observableArray([this._koRule({ match: 'all',
				conditions: [{ field: 'from', op: 'is', value: email || '' }],
				actions: [{ type: 'fileinto', arg: '' }] })]) });
		this.filterModal?.show();
}

export async function editFilter(f) {
		this.filtersError('');
		try {
			const r = await api.get('/filters/script?name=' + encodeURIComponent(f.name));
			const doc = parseMarker(r.source);
			this.compiledSource('');
			this.filterMode(doc ? 'assistant' : 'source');
			// Script externe (sans marqueur) : mode source seul, assistant masqué.
			this.editingFilter({ name: r.name, source: r.source, managed: !!doc,
				originalName: ko.observable(r.name), active: ko.observable(!!f.active),
				error: ko.observable(''),
				rules: ko.observableArray(doc ? doc.rules.map(x => this._koRule(x)) : []) });
			this.filterModal?.show();
		} catch (e) { this.filtersError(e.message); }
}

export async function saveFilter() {
		const f = this.editingFilter();
		f.error('');
		try {
			const payload = { name: f.name, old_name: f.originalName() };
			if (this.filterMode() === 'assistant' && f.managed) {
				await api.post('/filters/script', { ...payload, rules: this._filterDoc() });
			} else {
				await api.post('/filters/script', { ...payload, source: f.source });
			}
			this.filterModal?.hide(); // hidden.bs.modal > editingFilter(null)
			this._loaded.filters = false;
			await this.loadFilters();
		} catch (e) { f.error(e.message); }
}

export async function previewFilter() {
		const f = this.editingFilter();
		try {
			const r = await api.post('/filters/compile', { rules: this._filterDoc() });
			this.compiledSource(r.source);
		} catch (e) { f.error(e.message); }
}

export function addFilterRule() { this.editingFilter().rules.push(this._koRule()); }

export function addFilterCond(rule) { rule.conditions.push(this._koCond({})); }

export function addFilterAction(rule) { rule.actions.push(this._koAction({})); }

	// Appelé depuis la ligne du tableau : f = {name, active} (item de filters()).
export async function activateFilter(f) {
		this.filtersError('');
		try {
			await api.post('/filters/activate', { name: f.name });
			this._loaded.filters = false;
			await this.loadFilters();
		} catch (e) { this.filtersError(e.message); }
}

	// SETACTIVE "" côté serveur : désactive le script actif, quel qu'il soit.
export async function deactivateFilter() {
		this.filtersError('');
		try {
			await api.post('/filters/deactivate');
			this._loaded.filters = false;
			await this.loadFilters();
		} catch (e) { this.filtersError(e.message); }
}

	// f = item de ligne {name, active} ou objet d'édition (footer de la modale -
	// originalName y est un observable, absent des items de ligne).
export async function deleteFilter(f) {
		const name = f.originalName?.() ?? f.name;
		if (!(await dialog.confirmDanger(t('settings.delete_filter', { name })))) { return; }
		try {
			await api.post('/filters/delete', { name });
			this.filterModal?.hide(); // hidden.bs.modal > editingFilter(null)
			this._loaded.filters = false;
			await this.loadFilters();
		} catch (e) {
			if (ko.isObservable(f.error)) { f.error(e.message); }
			else { this.filtersError(e.message); }
		}
}
