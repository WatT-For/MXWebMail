import { api } from '../api.js';
import { dialog } from '../ui/dialog.js';
import { t } from '../i18n.js';

// Mises à jour du cœur - extraction mécanique de AdminVM.

export async function refreshUpdateStatus() {
		try { this.updateInfo(await api.get('/admin/update/status')); } catch (e) { /* silencieux */ }
}

	/**
	 * Enveloppes busy+err des opérations update/plugins : erreur effacée,
	 * busy posé, fn exécutée, erreur rapportée, busy libéré (finally).
	 * Les confirmations dialog restent AVANT l'appel (pas de busy pendant
	 * l'attente utilisateur).
	 */
export async function updateOp(step, fn) {
		this.updateErr(''); this.updateBusy(step);
		try { await fn(); }
		catch (e) { this.updateErr(e.message); }
		finally { this.updateBusy(''); }
}

export async function checkUpdate() {
		await this.updateOp('check', async () => {
			const r = await api.get('/admin/update/check?force=1');
			if (r.configured === false) {
				this.updateInfo({ ...(this.updateInfo() || {}), configured: false });
				this.updateResult(null);
				return;
			}
			this.updateResult(r);
		});
}

export async function downloadUpdate() {
		await this.updateOp('download', async () => {
			await api.post('/admin/update/download');
			// Le résultat du check est consommé par l'état (step downloaded/
			// extracted) - sinon le badge v{latest} + le bouton Télécharger
			// resteraient affichés à côté du paquet en attente.
			this.updateResult(null);
			await this.refreshUpdateStatus();
		});
}

export async function applyUpdate() {
		this.updateErr('');
		const st = this.updateInfo()?.state || {};
		const ver = st.version || '';
		let msg = t('admin.update.confirm_apply', { ver });
		if (this.about()?.db_driver === 'mysql') {
			msg += ' ' + t('admin.update.confirm_apply_db');
		}
		if (st.modified?.length) {
			msg += ' ' + t('admin.update.confirm_apply_modified', { count: st.modified.length });
		}
		if (!(await dialog.confirmDanger(msg, { okLabel: t('admin.update.apply') }))) { return; }
		await this.updateOp('apply', async () => {
			const r = await api.post('/admin/update/apply');
			// Finalize = migrations du nouveau code (requête fraîche).
			let done = t('admin.update.applied', { ver: r.version });
			try {
				const f = await api.post('/admin/update/finalize');
				done = t('admin.update.applied_migrated',
					{ ver: r.version, schema: f.schema_version ?? '?' });
			} catch (e) {
				done += ' ' + t('admin.update.migrations_failed', { msg: e.message });
			}
			await this.refreshUpdateStatus();
			await dialog.alert(done, { variant: 'success' });
			location.reload(); // le code vient de changer : recharger le panneau
		});
}

export async function finalizeUpdate() {
		await this.updateOp('apply', async () => {
			const f = await api.post('/admin/update/finalize');
			this.ok(t('admin.update.finalized', { schema: f.schema_version ?? '?' }));
			await this.refreshUpdateStatus();
		});
}

export async function rollbackUpdate() {
		this.updateErr('');
		const rb = this.updateInfo()?.rollback || {};
		if (!(await dialog.confirmDanger(t('admin.update.confirm_rollback',
			{ from: rb.from || '', to: rb.to || '' }), { okLabel: t('admin.update.rollback') }))) { return; }
		await this.updateOp('apply', async () => {
			let r;
			try {
				r = await api.post('/admin/update/rollback');
			} catch (e) {
				// 409 = schéma MariaDB plus récent que le backup : l'admin doit
				// restaurer son dump puis confirmer le rollback forcé.
				if (e.status !== 409
					|| !(await dialog.confirmDanger(e.message + ' ' + t('admin.update.rollback_forcedb'), { okLabel: t('admin.update.rollback') }))) {
					throw e;
				}
				r = await api.post('/admin/update/rollback', { force: 1 });
			}
			await dialog.alert(t('admin.update.rolled_back', { ver: r.version }),
				{ variant: 'success' });
			location.reload();
		});
}

export async function resetUpdate() {
		this.updateErr('');
		try {
			await api.post('/admin/update/reset');
			this.updateResult(null);
			await this.refreshUpdateStatus();
		} catch (e) { this.updateErr(e.message); }
}
