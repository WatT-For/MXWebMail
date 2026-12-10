import { api } from '../api.js';
import { dialog } from '../ui/dialog.js';
import { toast } from '../ui/toast.js';
import { t } from '../i18n.js';

// Utilisateurs, leurs réglages, comptes et identités - extraction mécanique de AdminVM.

export async function loadUsers() {
		this.usersBusy(true);
		try { this.users(await api.get('/admin/users')); }
		catch (e) { this.error(e.message); }
		finally { this.usersBusy(false); }
}

	// Ouvre la page détail : le hashchange déclenche syncFromHash > loadUserDetail.
export function editUser(u) { location.hash = '#/users/' + u.id; }

	/** Détail d'un compte : GET /admin/users/{id} > editingUser. reload=true
	 *  force le re-fetch (post-mutation) ; sinon on saute si l'id est déjà
	 *  affiché ou en cours de chargement (changement d'onglet, double sync). */
export async function loadUserDetail(id, reload = false) {
		if (!reload && (this.editingUser()?.id === id || this.userLoading === id)) { return; }
		this.userLoading = id;
		try {
			const r = await api.get(`/admin/users/${id}`);
			if (this.userDetailId() !== id) { return; } // navigation entre-temps
			const vals = r.settings?.values || {};
			const fields = this.schemaFields(r.settings?.schema, vals);
			this.editingUser({
				id: Number(r.user.id),
				username: r.user.username,
				created_at: r.user.created_at,
				last_login_at: r.user.last_login_at,
				display_name: ko.observable(r.user.display_name || ''),
				is_admin: ko.observable(!!Number(r.user.is_admin)),
				was_admin: !!Number(r.user.is_admin),
				disabled: ko.observable(!!Number(r.user.disabled)),
				error: ko.observable(''), // erreur inline dans la page détail
				settingsFields: ko.observableArray(fields),
				accounts: r.accounts || [],
				identities: r.identities || [],
			});
			this.editingUserIdentity(null);
			this.userSessions([]);
		} catch (e) {
			if (this.userDetailId() !== id) { return; }
			const eu = this.editingUser();
			if (eu && eu.id === id) { eu.error(e.message); } // reload > on reste
			else { this.error(e.message); location.hash = '#/users'; } // id inexistant > liste
		} finally {
			if (this.userLoading === id) { this.userLoading = null; }
		}
}

	/** Sessions "Rester connecte" du compte édité (onglet Sessions). */
export async function loadUserSessions() {
		const eu = this.editingUser();
		if (!eu) { return; }
		this.userSessions(
			await api.get(`/admin/users/${eu.id}/sessions`).catch(() => []));
}

export async function deleteUserSession(s) {
		const eu = this.editingUser();
		if (!eu) { return; }
		await api.post(`/admin/users/${eu.id}/sessions/${s.id}/delete`)
			.catch(e => toast.error(e.message));
		await this.loadUserSessions();
}

	/** Jetons remember-me + sessions PHP vivantes (bump epoch cote serveur). */
export async function revokeUserSessions() {
		const eu = this.editingUser();
		if (!eu || !(await dialog.confirmDanger(t('admin.session_revoke_all_confirm'), { okLabel: t('admin.session_revoke_all') }))) { return; }
		await api.post(`/admin/users/${eu.id}/sessions/revoke`)
			.catch(e => toast.error(e.message));
		await this.loadUserSessions();
}

	// Identités d'un compte (listes plates côté VM > filtre par account_id)
export function identitiesFor(account) {
		const eu = this.editingUser();
		return eu ? eu.identities.filter(i => Number(i.account_id) === Number(account.id)) : [];
}

export async function saveUser() {
		const eu = this.editingUser();
		eu.error('');
		if (eu.is_admin() && !eu.was_admin
			&& !(await dialog.confirm(t('admin.grant_admin', { user: eu.username }),
				{ variant: 'warning', okLabel: t('common.confirm') }))) { return; }
		try {
			await api.post(`/admin/users/${eu.id}`, {
				display_name: eu.display_name(),
				is_admin: eu.is_admin(),
				disabled: eu.disabled(),
			});
			eu.was_admin = eu.is_admin();
			this.loadUsers();
			this.ok(t('settings.saved'));
		} catch (e) { eu.error(e.message); }
}

export async function deleteUser(u) {
		if (!(await dialog.confirmDanger(t('admin.user_delete_confirm', { user: u.username })))) { return; }
		try {
			await api.post(`/admin/users/${u.id}/delete`);
			if (this.userDetailId()) { location.hash = '#/users'; } // détail ouvert > retour liste
			this.loadUsers();
		} catch (e) {
			const eu = this.editingUser();
			eu ? eu.error(e.message) : this.error(e.message);
		}
}

export async function saveUserSettings() {
		const eu = this.editingUser();
		eu.error('');
		// Types natifs JSON (user_settings est (dé)sérialisé en JSON) -
		// pas la conversion bool>1/0 des configs plugin.
		const values = this.collectFields(eu.settingsFields());
		try {
			await api.post(`/admin/users/${eu.id}/settings`, values);
			this.ok(t('settings.saved'));
		} catch (e) { eu.error(e.message); }
}

export async function resetUserSettings() {
		const eu = this.editingUser();
		if (!(await dialog.confirm(t('admin.user_settings_reset_confirm', { user: eu.username }),
			{ variant: 'warning', okLabel: t('common.confirm') }))) { return; }
		try {
			await api.post(`/admin/users/${eu.id}/settings/reset`);
			await this.loadUserDetail(eu.id, true); // recharge les valeurs effectives
		} catch (e) { eu.error(e.message); }
}

export async function deleteUserAccount(a) {
		const eu = this.editingUser();
		if (!(await dialog.confirmDanger(t('admin.user_account_delete', { email: a.email })))) { return; }
		try {
			await api.post(`/admin/users/${eu.id}/accounts/delete`, { account_id: a.id });
			await this.loadUserDetail(eu.id, true);
		} catch (e) { eu.error(e.message); }
}

export function editUserIdentity(account, i) {
		const s = i || {};
		this.editingUserIdentity({
			account_id: account.id,
			id: s.id || 0,
			name: ko.observable(s.name || ''),
			email: ko.observable(s.email || ''),
			reply_to: ko.observable(s.reply_to || ''),
			bcc: ko.observable(s.bcc || ''),
			signature: ko.observable(s.signature || ''),
		});
}

export async function saveUserIdentity() {
		const eu = this.editingUser();
		eu.error('');
		try {
			await api.post(`/admin/users/${eu.id}/identities`, ko.toJS(this.editingUserIdentity()));
			this.editingUserIdentity(null);
			await this.loadUserDetail(eu.id, true);
		} catch (e) { eu.error(e.message); }
}

export async function deleteUserIdentity(i) {
		const eu = this.editingUser();
		if (!(await dialog.confirmDanger(t('settings.delete_identity', { email: i.email })))) { return; }
		try {
			await api.post(`/admin/users/${eu.id}/identities/delete`, { identity_id: i.id });
			await this.loadUserDetail(eu.id, true);
		} catch (e) { eu.error(e.message); }
}

export async function defaultUserIdentity(i) {
		const eu = this.editingUser();
		try {
			await api.post(`/admin/users/${eu.id}/identities/default`, { identity_id: i.id });
			await this.loadUserDetail(eu.id, true);
		} catch (e) { eu.error(e.message); }
}
