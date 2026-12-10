import { api } from '../../api.js';
import { dialog } from '../../ui/dialog.js';
import { t } from '../../i18n.js';

// OpenPGP - extraction mécanique de SettingsVM.

export function loadPgpKeys() {
		return this.loadOnce('pgp', async () => {
			this.pgpKeys(await api.get('/pgp/keys').catch(() => []));
		});
}

export async function savePgpKey() {
		await api.post('/pgp/keys', {
			email: this.pgpEmail(),
			armored: this.pgpArmored(),
			private: this.pgpPrivate(),
		});
		this.pgpArmored('');
		this._loaded.pgp = false;
		await this.loadPgpKeys();
		location.hash = '#/@settings/pgp/keys';
}

export async function deletePgpKey(k) {
		if (!(await dialog.confirmDanger(t('settings.delete_pgp_key', { email: k.email })))) { return; }
		await api.post(`/pgp/keys/${k.id}/delete`);
		this._loaded.pgp = false;
		await this.loadPgpKeys();
}
