import { api } from '../../api.js';
import { dialog } from '../../ui/dialog.js';
import { t } from '../../i18n.js';
import { formatTs } from '../../ui/format.js';

// Sessions "se souvenir de moi" - extraction mécanique de SettingsVM.
// Les fonctions sont greffées au prototype : la façade et les bindings sont inchangés.

export function fmtTs(ts) {
		return formatTs(ts, this.app.lang);
}

export function loadSessions() {
		return this.loadOnce('sessions', async () => {
			this.sessions(await api.get('/sessions').catch(() => []));
		});
}

	/** Résumé "Navigateur · OS" d'un User-Agent (parse léger, affichage). */
export function agentInfo(ua) {
		ua = String(ua || '');
		if (!ua) { return '-'; }
		const has = (re) => re.test(ua);
		// Ordre significatif : les UA Chrome/Edge/Opera contiennent aussi "Safari".
		const browser = has(/Edg(e|A|iOS)?\//) ? 'Edge'
			: has(/OPR\/|Opera/) ? 'Opera'
			: has(/Firefox\//) ? 'Firefox'
			: has(/Chrom(e|ium)\//) ? 'Chrome'
			: has(/Safari\//) ? 'Safari'
			: has(/MSIE |Trident\//) ? 'IE' : '';
		const os = has(/Windows NT/) ? 'Windows'
			: has(/Android/) ? 'Android'
			: has(/iPhone|iPad|CPU OS/) ? 'iOS'
			: has(/Mac OS X/) ? 'macOS'
			: has(/CrOS/) ? 'ChromeOS'
			: has(/Linux/) ? 'Linux' : '';
		const label = [browser, os].filter(Boolean).join(' · ');
		return label || (ua.length > 60 ? ua.slice(0, 57) + '…' : ua);
}

export function showSession(s) {
		this.sessionDetail(s);
		this.sessionModal?.show();
}

export async function deleteSession(s) {
		if (!(await dialog.confirmDanger(t('settings.session_delete_confirm')))) { return; }
		await api.post(`/sessions/${s.id}/delete`);
		this.sessions.remove(s);
		if (this.sessionDetail() === s) { this.sessionModal?.hide(); }
}

export async function revokeOtherSessions() {
		if (!(await dialog.confirmDanger(t('settings.sessions_revoke_confirm')))) { return; }
		await api.post('/sessions/revoke-others');
		this._loaded.sessions = false;
		await this.loadSessions();
}
