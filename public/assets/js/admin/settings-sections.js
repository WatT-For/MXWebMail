import { api } from '../api.js';
import { dialog } from '../ui/dialog.js';
import { toast } from '../ui/toast.js';
import { t } from '../i18n.js';

// Sections de réglages et compte admin - extraction mécanique de AdminVM.

export async function testDb() {
		const title = t('admin.test_db_title');
		try { const r = await api.post('/admin/test-db', this.collectSection('database'));
			toast.success(r.message, { title }); }
		catch (e) { await dialog.alert(e.message, { title, variant: 'danger' }); }
}

export function addMyIp() {
		const f = this.formSections.security().find(f => f.key === 'admin_ip_allowlist');
		const ip = this.settings()?.ip;
		if (!f || !ip) { return; }
		const list = f.value() ? f.value().split(',').map(s => s.trim()) : [];
		if (!list.includes(ip)) { f.value([...list, ip].join(', ')); }
}

	// Onglet Compte : "Enregistrer" applique les champs ET le mot de passe
	// si les deux champs sont remplis (validation avant tout envoi).
export async function saveAccount() {
		this.error('');
		if (this.newPass() !== '' || this.newPass2() !== '') {
			if (this.newPass().length < 8) { this.error(t('errors.password_short')); return; }
			if (this.newPass() !== this.newPass2()) { this.error(t('errors.password_mismatch')); return; }
		}
		await this.saveSection('security');
		if (this.error() || this.newPass() === '') { return; }
		try {
			await api.post('/admin/password', { password: this.newPass() });
			this.newPass(''); this.newPass2('');
			this.ok(t('admin.password_changed'));
		} catch (e) { this.error(e.message); }
}
