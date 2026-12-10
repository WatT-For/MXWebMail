import { api } from '../../api.js';
import { dialog } from '../../ui/dialog.js';
import { t } from '../../i18n.js';

// Réponses types - extraction mécanique de SettingsVM.

export function loadResponses() {
		return this.loadOnce('responses',
			async () => this.responses(await api.get('/responses')));
}

export function editResponse(r) {
		this.editingResponse(r
			? { id: r.id, name: ko.observable(r.name), body: ko.observable(r.body) }
			: { id: 0, name: ko.observable(''), body: ko.observable('') });
}

export async function saveResponse() {
		const r = this.editingResponse();
		await api.post('/responses', { id: r.id, name: r.name(), body: r.body() });
		this.editingResponse(null);
		this._loaded.responses = false;
		this.loadResponses();
		this.saved(true);
}

export async function deleteResponse(r) {
		if (!(await dialog.confirmDanger(t('settings.responses_delete', { name: r.name })))) { return; }
		await api.post(`/responses/${r.id}/delete`);
		this._loaded.responses = false;
		this.loadResponses();
}
