import { api } from '../../api.js';
import { dialog } from '../../ui/dialog.js';
import { t } from '../../i18n.js';
import { textToHtml } from '../../ui/format.js';

// Identités d'expédition - extraction mécanique de SettingsVM.

	/** Persiste la taille de la modale d'identité dans les réglages
	 *  utilisateur (miroir de ComposeVM.saveComposeSize). */
export async function saveIdentitySize() {
		await this.app.saveSettings({
			identity_modal_width: this.identW(),
			identity_modal_height: this.identH(),
		});
}

	/** Lazy-load onglet identités. Promesse mémoïsée : appels concurrents
	 *  dédupliqués, erreur > reset pour retry à la prochaine visite. */
export function loadIdentities() {
		if (!this._identitiesReq) {
			this.identitiesLoading(true);
			this._identitiesReq = api.get('/identities')
				.then(d => { this.identities(d); return d; })
				.catch(() => { this._identitiesReq = null; return this.identities(); })
				.finally(() => this.identitiesLoading(false));
		}
		return this._identitiesReq;
}

export function editIdentity(i) {
		const s = i || {};
		// Signature legacy texte brut > HTML (sinon affichée sur une ligne)
		let sig = s.signature || '';
		if (sig && !/<[a-z!][^>]*>/i.test(sig)) {
			sig = textToHtml(sig);
		}
		// Le binding signatureEditor exige des observables pour réécrire les champs
		this.editingIdentity({
			id: s.id, account_id: s.account_id, is_default: s.is_default,
			name: ko.observable(s.name || ''),
			email: ko.observable(s.email || ''),
			reply_to: ko.observable(s.reply_to || ''),
			bcc: ko.observable(s.bcc || ''),
			signature: ko.observable(sig),
		});
		this.identityModal?.show();
		// Focus du champ nom une fois la modale affichée (pattern search-modal)
		document.getElementById('identity-modal')?.addEventListener('shown.bs.modal',
			() => document.getElementById('identity-name')?.focus(), { once: true });
}

export async function saveIdentity() {
		const i = this.editingIdentity();
		await api.post('/identities', ko.toJS(i));
		this.identityModal?.hide(); // hidden.bs.modal > editingIdentity(null)
		this._identitiesReq = null;
		await this.loadIdentities();
		this._syncComposeIdentities();
}

export async function deleteIdentity(i) {
		if (!(await dialog.confirmDanger(t('settings.delete_identity', { email: i.email })))) { return; }
		await api.post('/identities/delete', { id: i.id });
		this._identitiesReq = null;
		await this.loadIdentities();
		this._syncComposeIdentities();
}

export async function defaultIdentity(i) {
		await api.post(`/identities/${i.id}/default`);
		this._identitiesReq = null;
		await this.loadIdentities();
		this._syncComposeIdentities();
}

	/** Après toute mutation d'identité : resynchronise la liste du compose
	 *  (sinon signature/expéditeur périmés jusqu'au prochain rechargement). */
export function _syncComposeIdentities() {
		this.app.compose.setIdentities(this.identities());
}
