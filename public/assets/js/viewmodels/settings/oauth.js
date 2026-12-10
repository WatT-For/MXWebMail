import { api } from '../../api.js';
import { dialog } from '../../ui/dialog.js';
import { t } from '../../i18n.js';
import { oauthAppFields } from '../../ui/oauth.js';

// Applications OAuth2 - extraction mécanique de SettingsVM.

export function loadOauthApps() {
		return this.loadOnce('oauthApps', async () => {
			const d = await api.get('/oauth/apps');
			this.oauthApps(d.apps || []);
			this.oauthProviders(d.providers || []);
			this.oauthProviderLabels(d.labels || {});
			this.oauthRedirectUri(d.redirect_uri || '');
		});
}

export function oauthProviderLabel(p) {
		return this.oauthProviderLabels()[p] || p;
}

export async function addOauthApp() {
		const taken = new Set(this.oauthApps().map(a => a.provider));
		const items = this.oauthProviders().filter(p => !taken.has(p))
			.map(p => ({ label: this.oauthProviderLabel(p), value: p }));
		if (!items.length) { return; }
		const provider = await dialog.pick(items, { title: t('settings.oauth_apps') });
		if (!provider) { return; }
		await this.editOauthApp({ provider, client_id: '', tenant: '' });
}

export async function editOauthApp(a) {
		const v = await dialog.form({
			title: this.oauthProviderLabel(a.provider),
			message: t('settings.oauth_redirect_uri') + ' : ' + this.oauthRedirectUri(),
			fields: oauthAppFields(a.provider, a), okLabel: t('common.save'),
		});
		if (v === null) { return; }
		await api.post('/oauth/apps', { provider: a.provider, ...v });
		this._loaded.oauthApps = false;
		this.loadOauthApps();
}

export async function deleteOauthApp(a) {
		if (!(await dialog.confirmDanger(t('settings.oauth_delete_confirm',
				{ provider: this.oauthProviderLabel(a.provider), n: a.accounts })))) { return; }
		await api.post('/oauth/apps/delete', { provider: a.provider });
		this._loaded.oauthApps = false;
		this.loadOauthApps();
}
