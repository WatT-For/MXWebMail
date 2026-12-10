import { api } from '../../api.js';
import { dialog } from '../../ui/dialog.js';
import { t } from '../../i18n.js';

// Comptes secondaires - extraction mécanique de SettingsVM.

	/** Refresh de la liste partagée app.accounts (seedée au boot par /appdata). */
export function loadAccounts() {
		api.get('/accounts').then(a => this.app.accounts(a)).catch(() => {});
}

	/** Ré-édition des identifiants : même flow que l'ajout (update côté serveur). */
export function editAccount(a) {
		this.app.addAccount(a.email);
}

export async function defaultAccount(a) {
		try {
			await api.post(`/accounts/${a.id}/default`);
			this.app.accounts(await api.get('/accounts'));
		} catch (e) { this.error(e.message); }
}

export async function deleteAccount(a) {
		if (!(await dialog.confirmDanger(t('settings.account_delete_confirm', { email: a.email })))) { return; }
		try {
			await api.post(`/accounts/${a.id}/delete`);
			this.app.accounts(await api.get('/accounts'));
		} catch (e) { this.error(e.message); }
}

// Glisser-déposer des comptes secondaires : réordonne app.accounts puis
// POST l'ordre complet - le principal (is_default) reste épingle en tête.

	/** Zone de dépose : 'before' | 'after' selon la moitié de ligne survolée. */
export function _dropZone(e) {
		const r = e.currentTarget.getBoundingClientRect();
		return e.clientY > r.top + r.height / 2 ? 'after' : 'before';
}

export function _accountDragClear(tr) {
		tr.closest('tbody')
			.querySelectorAll('.mx-dragover, .mx-dragover-after')
			.forEach(el => el.classList.remove('mx-dragover', 'mx-dragover-after'));
}

export function accountDragStart(a, e) {
		if (Number(a.is_default)) { return false; }
		this._dragId = Number(a.id);
		// setData requis par Firefox pour que le drag démarre
		e.dataTransfer.setData('text/plain', String(a.id));
		e.dataTransfer.effectAllowed = 'move';
		e.currentTarget.classList.add('mx-dragging');
		return true;
}

export function accountDragOver(a, e) {
		const tr = e.currentTarget;
		this._accountDragClear(tr);
		// Cible non valide (principal ou ligne source) : pas de preventDefault
		// > le navigateur affiche le curseur "interdit" et refuse le drop.
		if (this._dragId === null || Number(a.is_default) || Number(a.id) === this._dragId) {
			return true;
		}
		e.preventDefault();
		tr.classList.add(this._dropZone(e) === 'after' ? 'mx-dragover-after' : 'mx-dragover');
		return true;
}

export function accountDrop(a, e) {
		e.preventDefault();
		this._accountDragClear(e.currentTarget);
		if (this._dragId === null || Number(a.is_default) || Number(a.id) === this._dragId) {
			return true;
		}
		const list = this.app.accounts().slice();
		const from = list.findIndex(x => Number(x.id) === this._dragId);
		if (from < 0) { return true; }
		const [moved] = list.splice(from, 1);
		// indexOf post-retrait : insertion avant/après la ligne cible
		list.splice(list.indexOf(a) + (this._dropZone(e) === 'after' ? 1 : 0), 0, moved);
		if (list.every((x, i) => x === this.app.accounts()[i])) { return true; } // inchangé
		this.app.accounts(list);
		api.post('/accounts/order', {
			ids: list.filter(x => !Number(x.is_default)).map(x => x.id),
		}).catch(err => {
			this.error(err.message);
			this.loadAccounts(); // resync depuis le serveur
		});
		return true;
}

export function accountDragEnd(a, e) {
		this._dragId = null;
		e.currentTarget.classList.remove('mx-dragging');
		this._accountDragClear(e.currentTarget);
		return true;
}
