import { api } from '../api.js';
import { t } from '../i18n.js';
import { formatSize as formatSizeBytes } from '../ui/format.js';

// Favicon et formatage de taille - extraction mécanique de AdminVM.

	// Favicon : upload multipart (champ 'file') > storage/branding + config.
export async function uploadFavicon() {
		const f = this.faviconFile();
		if (!f) { return; }
		const fd = new FormData();
		fd.append('file', f);
		try {
			const r = await api.upload('/admin/favicon', fd);
			this.favicon(r.favicon || '');
			this.faviconFile(null);
			this.faviconV(Date.now());
			const input = document.getElementById('favicon-input');
			if (input) { input.value = ''; }
			this.ok(t('settings.saved'));
		} catch (e) { this.error(e.message); }
}

export async function deleteFavicon() {
		try {
			await api.post('/admin/favicon/delete');
			this.favicon('');
			this.faviconV(Date.now());
			this.ok(t('settings.saved'));
		} catch (e) { this.error(e.message); }
}

	// Taille lisible (octets > o/Ko/Mo/Go, unités binaires ; '' si inconnue).
export function formatSize(bytes) {
		return formatSizeBytes(bytes, '');
}
