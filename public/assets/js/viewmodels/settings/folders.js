import { api, b64url } from '../../api.js';
import { toast } from '../../ui/toast.js';
import { debounce } from '../../ui/debounce.js';
import { t } from '../../i18n.js';

// Dossiers système, surveillance et import - extraction mécanique de SettingsVM.

// Rôles de dossiers système assignables par l'utilisateur (INBOX exclu :
// nom réservé par le protocole IMAP, toujours la boîte de réception).
export const SPECIAL_ROLES = ['sent', 'drafts', 'trash', 'junk', 'archive'];

	/**
	 * Options du select d'un rôle : "Automatique (<détecté>)" +
	 * "Désactivé" + dossiers existants. Une assignation hors liste
	 * (dossier disparu) est ajoutée pour afficher la valeur courante.
	 */
export function roleOptions(r) {
		const opts = [
			{ label: t('settings.folders.auto')
				+ (r.detected ? ` (${r.detected})` : ''), value: 'auto' },
			{ label: t('settings.folders.none'), value: 'none' },
			...this.app.folderList.selectOptions(),
		];
		const v = r.value();
		if (v && v !== 'auto' && v !== 'none' && !opts.some(o => o.value === v)) {
			opts.push({ label: v, value: v });
		}
		return opts;
}

export function loadFolderRoles() {
		this.loadOnce('folderRoles', async () => {
			const map = await api.get('/folders/special');
			this.folderRoles(SPECIAL_ROLES.map(role => ({
				role, label: `folders.${role}`,
				detected: map[role]?.detected || '',
				value: ko.observable(map[role]?.assigned || 'auto'),
			})));
		});
}

export async function saveFolderRoles() {
		const map = {};
		for (const item of this.folderRoles()) { map[item.role] = item.value(); }
		await api.post('/folders/special', map);
		this.saved(true);
		await this.app.folderList.load();
}

export function loadNotifyFolders() {
		this.loadOnce('notifyFolders', async () => {
			const list = await api.get('/folders/notify');
			for (const name of list) {
				(this._notifySel[name] ??= ko.observable(false))(true);
			}
		});
}

	/** Import de fichiers .eml/.mbox dans le dossier choisi (IMAP APPEND
	 *  serveur, un fichier par requête - progression n/N affichée ; la
	 *  réponse d'un .mbox compte ses messages : {imported, failed}). */
export async function importEmlFiles(d, e) {
		const files = [...e.target.files];
		e.target.value = '';
		if (!files.length || this.importBusy()) { return; }
		this.importBusy(true);
		let done = 0; let msgs = 0; let failed = 0; let skipped = 0;
		for (const file of files) {
			this.importProgress(t('settings.import_running', { n: done + 1, total: files.length }));
			const fd = new FormData();
			fd.append('file', file);
			try {
				const r = await api.upload(`/folders/${b64url(this.importFolder())}/import`, fd);
				msgs += r?.imported ?? 1; // .eml > {uid}, pas de compteur ; 0 réel = échec total mbox
				failed += r?.failed ?? 0;
				skipped += r?.skipped ?? 0; // plafonnés côté serveur (non importés, non échoués)
				done++;
			} catch (err) { this.error(err.message); break; }
		}
		this.importBusy(false);
		this.importProgress(null);
		if (done) {
			toast.success(t('app.import_done', { n: msgs })
				+ (failed ? ' - ' + t('app.import_failed', { n: failed }) : '')
				+ (skipped ? ' - ' + t('app.import_skipped', { n: skipped }) : ''));
			this.app.folderList.load();
			if (this.app.messageList.folder() === this.importFolder()) {
				this.app.messageList.load();
			}
		}
}

export async function saveNotifyFolders() {
		const names = this.notifyChecks()
			.filter(r => !r.isInbox && r.checked())
			.map(r => r.fullName);
		await api.post('/folders/notify', { folders: names });
		this.saved(true);
		// Synchronise le polling sans recharger (INBOX toujours côté serveur)
		this.app.notifyFolders(['INBOX', ...names]);
}

	/**
	 * Persiste les dossiers masqués (colonne "Affichage") - debounce : le
	 * POST lit les observables après le dernier clic, indifférent à l'ordre
	 * d'exécution des bindings checked/event. Échec > toast + resync des
	 * toggles sur l'état serveur.
	 */
export function persistFolderVisibility() {
		this._visDebounced ??= debounce(() => {
			api.post('/folders/hidden', {
				folders: this.app.folderList.folders()
					.filter(f => f.userHidden()).map(f => f.fullName),
			}).catch(async e => {
				this.error(e.message);
				await this.app.folderList.load();
			});
		}, 400);
		this._visDebounced();
}
