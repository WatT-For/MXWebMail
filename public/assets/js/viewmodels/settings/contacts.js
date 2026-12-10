import { api, base } from '../../api.js';
import { dialog } from '../../ui/dialog.js';
import { toast } from '../../ui/toast.js';
import { t } from '../../i18n.js';

// Carnet de contacts - extraction mécanique de SettingsVM.

	/** Lazy-load onglet contacts (contacts_enable = garde côté client, 403 sinon). */
export function loadContacts() {
		if (!this._contactsReq && this.app.features().contacts !== false) {
			this.contactsLoading(true);
			this._contactsReq = api.get('/contacts')
				.then(d => { this.contacts(d); return d; })
				.catch(() => { this._contactsReq = null; return this.contacts(); })
				.finally(() => this.contactsLoading(false));
		}
		return this._contactsReq || Promise.resolve(this.contacts());
}

export function contactsPrevPage() {
		this.contactsPage(Math.max(1, this.contactsPageEff() - 1));
}

export function contactsNextPage() {
		this.contactsPage(Math.min(this.contactsTotalPages(), this.contactsPageEff() + 1));
}

export function editContact(c) {
		const p = c?.properties || {};
		const cats = (p.categories || []).join(', ');
		// id toujours présent (null à la création) : le titre de la modale
		// teste "id ? contact_edit : contact_new" - clé absente > ReferenceError KO.
		// Champs riches aplaties depuis properties (cles vCard conservees
		// par l'import/export : tel, org, url, nick, bday, note).
		this.editingContact({ ...(c || { id: null, name: '', emails: '' }),
			categories: cats,
			tel: p.tel || '', org: p.org || '', url: p.url || '',
			nick: p.nick || '', bday: p.bday || '', note: p.note || '' });
		this.contactModal?.show();
		// Focus du champ nom une fois la modale affichée (pattern identity-modal)
		document.getElementById('contact-modal')?.addEventListener('shown.bs.modal',
			() => document.getElementById('contact-name')?.focus(), { once: true });
}

export async function saveContact() {
		const c = this.editingContact();
		// Champs plats > properties ; les autres cles de properties
		// (importees, inconnues) sont preservees. Champ vide > cle retiree.
		const cats = (c.categories || '').split(',').map(s => s.trim()).filter(Boolean);
		const props = { ...(c.properties || {}) };
		if (cats.length) { props.categories = cats; } else { delete props.categories; }
		for (const k of ['tel', 'org', 'url', 'nick', 'bday', 'note']) {
			const v = String(c[k] || '').trim();
			if (v) { props[k] = v; } else { delete props[k]; }
			delete c[k];
		}
		c.properties = props;
		delete c.categories;
		await api.post('/contacts', c);
		this.contactModal?.hide(); // hidden.bs.modal > editingContact(null)
		this._contactsReq = null;
		await this.loadContacts();
}

export async function deleteContact(c) {
		if (!(await dialog.confirmDanger(t('settings.delete_contact', { name: c.name || c.emails })))) { return; }
		await api.post('/contacts/delete', { id: c.id });
		this._contactsReq = null;
		await this.loadContacts();
}

	/** "Ecrire" : composition pre-remplie vers le premier email du contact
	 *  (emails = CSV issu du GROUP_CONCAT serveur). */
export function composeToContact(c) {
		const first = (c.emails || '').split(',').map(s => s.trim()).filter(Boolean)[0];
		if (first) { this.app.compose.openMailto('mailto:' + encodeURIComponent(first)); }
}

	/** Import .vcf/.csv/.sqlite (carnet RainLoop/SnappyMail) - dédup serveur. */
export async function importContacts(vm, e) {
		const input = e.target;
		const file = input.files && input.files[0];
		input.value = ''; // re-sélection du même fichier = nouvel import
		if (!file) { return; }
		const fd = new FormData();
		fd.append('file', file);
		try {
			const r = await api.upload('/contacts/import', fd);
			toast.success(t('settings.contacts_import_done', r),
				{ title: t('settings.import') });
			this._contactsReq = null;
			await this.loadContacts();
		} catch (err) {
			await dialog.alert(err.message,
				{ title: t('settings.import'), variant: 'danger' });
		}
}

	/** Export du carnet en .vcf - navigation GET, téléchargement direct. */
export function exportContacts() {
		location.href = base() + '/api/contacts/export';
}
