import { api } from '../api.js';
import { dialog } from '../ui/dialog.js';
import { toast } from '../ui/toast.js';
import { t } from '../i18n.js';

// Configuration schématisée des plugins et thèmes - extraction mécanique de AdminVM.

	// Édition/sauvegarde de la config schéma d'un plugin ou d'un thème :
	// même GET/POST /admin/<kind>/<name>/config, mêmes champs - seuls
	// l'observable d'édition et la modale diffèrent.
export function _schemaCfg(kind) {
		return kind === 'plugins'
			? { obs: 'editingPlugin', modal: 'pluginConfigModal' }
			: { obs: 'editingTheme', modal: 'themeConfigModal' };
}

export async function editSchemaConfig(kind, name, extra = {}) {
		const cfg = this._schemaCfg(kind);
		const r = await api.get(`/admin/${kind}/${name}/config`)
			.catch(e => { this.error(e.message); return null; });
		if (!r) { this[cfg.obs](null); return; }
		this[cfg.obs]({
			name, ...extra,
			error: ko.observable(''), // erreur affichée dans la modale (alerte racine masquée par le backdrop)
			fields: ko.observableArray(this.schemaFields(r.schema, r.values,
				{ labelCol: 'col-4', fieldCol: 'col-8' })),
		});
		this[cfg.modal]?.show();
}

export async function saveSchemaConfig(kind) {
		const cfg = this._schemaCfg(kind);
		const p = this[cfg.obs]();
		const values = this.collectFields(p.fields(),
			{ boolInt: true, stringify: true });
		try {
			await api.post(`/admin/${kind}/${p.name}/config`, values);
			this[cfg.modal]?.hide(); // hidden.bs.modal > observable null
			this.ok(t('settings.saved'));
		} catch (e) { p.error(e.message); }
}

export async function editPluginConfig(p) {
		if (!p.has_schema) { return; }
		await this.editSchemaConfig('plugins', p.name, { label: p.label });
}

export async function savePluginConfig() { await this.saveSchemaConfig('plugins'); }

export async function editThemeConfig(t) { await this.editSchemaConfig('themes', t.name); }

export async function saveThemeConfig() { await this.saveSchemaConfig('themes'); }
