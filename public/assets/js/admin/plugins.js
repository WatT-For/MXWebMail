import { api } from '../api.js';
import { dialog } from '../ui/dialog.js';
import { toast } from '../ui/toast.js';
import { t } from '../i18n.js';

// Plugins et catalogue - extraction mécanique de AdminVM.

export function mapPlugin(p) {
		return { ...p,
			enabled: ko.observable(!!p.enabled),
			user_allowed: ko.observable(!!p.user_allowed),
			admin_only: !!p.admin_only };
}

	// Nom d'affichage : label du manifeste traduit ; nom technique si la clé
	// n'est pas résolue (plugin du catalogue non installé - langs absentes)
	// ou absente. Un littéral sans point est affiché tel quel.
export function pluginLabel(p) {
		const l = ko.unwrap(p.label) || '';
		if (l === '') { return p.name; }
		const r = t(l);
		return (r !== l || !l.includes('.')) ? r : p.name;
}

	// Entrée catalogue d'un plugin installé (latest/update_available/compatible)
export function catalogFor(name) {
		return (this.pluginCatalog()?.plugins || []).find(p => p.name === name) || null;
}

export async function ensurePluginsCatalog() {
		if (this.catalogLoaded() || this.catalogBusy()) { return; }
		this.catalogLoaded(true); this.catalogBusy(true);
		// KO ne re-notifie pas une primitive identique : le reset permet de
		// re-toaster un échec répété (même logique que notice('') de ok()).
		this.pluginsErr('');
		try {
			this.pluginCatalog(await api.get('/admin/plugins/catalog'));
		} catch (e) {
			this.catalogLoaded(false); // retenter à la prochaine ouverture de l'onglet
			this.pluginsErr(e.message); // toast (binding admin.php)
		}
		finally { this.catalogBusy(false); }
}

export async function checkPluginsCatalog(force = false) {
		this.pluginsErr(''); this.catalogBusy(true);
		try {
			this.pluginCatalog(await api.get('/admin/plugins/catalog' + (force ? '?force=1' : '')));
			this.catalogLoaded(true);
		} catch (e) { this.pluginsErr(e.message); }
		finally { this.catalogBusy(false); }
}

export async function refreshPlugins() {
		try {
			this.plugins((await api.get('/admin/plugins')).map(this.mapPlugin));
		} catch (e) { this.pluginsErr(e.message); }
}

export async function installPlugin(p) {
		await this.pluginOp(p.name, async () => {
			await api.post(`/admin/plugins/${p.name}/install`);
			await this.refreshPlugins();
			await this.checkPluginsCatalog();
			this.ok(t('admin.plugins.installed_ok', { name: p.name }));
		});
}

export async function updatePlugin(p) {
		const c = this.catalogFor(p.name);
		if (!(await dialog.confirm(t('admin.plugins.confirm_update', { name: p.name, ver: c?.latest || '' }),
			{ okLabel: t('admin.plugins.update') }))) { return; }
		const wasEnabled = !!ko.unwrap(p.enabled);
		await this.pluginOp(p.name, async () => {
			await api.post(`/admin/plugins/${p.name}/install`);
			if (wasEnabled) {
				location.reload(); // code + assets du plugin changés
				return;
			}
			await this.refreshPlugins();
			await this.checkPluginsCatalog();
			this.ok(t('admin.plugins.updated_ok', { name: p.name }));
		});
}

	// Désinstallation définitive : dossier supprimé + config purgée.
export async function removePlugin(p) {
		if (!(await dialog.confirmDanger(t('admin.plugins.confirm_remove', { name: p.name }), { okLabel: t('admin.plugins.remove') }))) { return; }
		const wasEnabled = !!ko.unwrap(p.enabled);
		await this.pluginOp(p.name, async () => {
			await api.post(`/admin/plugins/${p.name}/remove`);
			if (wasEnabled) {
				location.reload(); // hooks admin.mounts du plugin disparus
				return;
			}
			await this.refreshPlugins();
			await this.checkPluginsCatalog();
			this.ok(t('admin.plugins.removed_ok', { name: p.name }));
		});
}

export async function togglePlugin(p, e) {
		await this.togglePost(`/admin/plugins/${p.name}/toggle`, p.enabled, 'enabled');
}

export async function togglePluginAllowed(p) {
		await this.togglePost(`/admin/plugins/${p.name}/allowed`, p.user_allowed, 'allowed');
}
