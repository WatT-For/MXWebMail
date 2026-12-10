import { api } from '../api.js';
import { dialog } from '../ui/dialog.js';
import { t } from '../i18n.js';

// Visionneuse de journaux - extraction mécanique de AdminVM.

export async function loadLogs() {
		const file = this.logFile();
		const seq = ++this.logsSeq;
		try {
			const lines = await api.get('/admin/logs?file=' + file);
			// Une réponse tardive d'un chargement périmé est ignorée.
			if (seq === this.logsSeq) { this.logs(lines); }
		} catch (e) {
			if (seq === this.logsSeq) { this.error(e.message); }
		}
}

export async function clearLog() {
		const file = this.logFile();
		if (!(await dialog.confirmDanger(
			t('admin.log_clear_confirm', { file: t('admin.log_' + file) }),
			{ variant: 'danger', okLabel: t('admin.log_clear') }))) { return; }
		try {
			await api.post('/admin/logs/clear', { file });
			// Recharge l'état réel (vide + nouvelles lignes éventuelles) :
			// le bump seq invalide les GET en vol - le contenu vidé ne
			// ressuscite pas - et si la sélection a changé pendant la
			// modale c'est le bon fichier qui est affiché.
			await this.loadLogs();
			this.ok(t('admin.log_cleared'));
		} catch (e) { this.error(e.message); }
}
