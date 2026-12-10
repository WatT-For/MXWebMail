import { api } from '../api.js';
import { dialog } from '../ui/dialog.js';
import { toast } from '../ui/toast.js';
import { t } from '../i18n.js';

// Thèmes - extraction mécanique de AdminVM.

export function mapThemes(items) {
		return (items || []).map(t => ({ ...t, allowed: ko.observable(!!t.selectable) }));
}

	// Resync complet : changer le défaut change aussi le "selectable" forcé
	// de l'ancien/nouveau défaut - les observables seuls ne suffisent pas.
export async function loadThemes() {
		const r = await api.get('/admin/themes');
		this.themeDefault(r.default || 'default');
		this.themes(this.mapThemes(r.items));
}

export async function setThemeDefault(theme) {
		try {
			await api.post(`/admin/themes/${theme.name}/default`);
			await this.loadThemes();
			this.ok(t('settings.saved'));
		} catch (e) { this.error(e.message); }
}

export async function toggleThemeAllowed(theme) {
		await this.togglePost(`/admin/themes/${theme.name}/allowed`, theme.allowed, 'allowed');
}
