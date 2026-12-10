import { api } from '../api.js';
import { dialog } from '../ui/dialog.js';
import { toast } from '../ui/toast.js';
import { t } from '../i18n.js';

// Page À propos - extraction mécanique de AdminVM.

	// Chargement paresseux à la première ouverture de l'onglet Extensions -
	// le cache release est partagé avec le check cœur (gratuit si récent).
	// Données complètes de l'onglet À propos (incl. la répartition storage/
	// absente du bootstrap) - rechargées à chaque activation de l'onglet,
	// une erreur est retentée à l'ouverture suivante (pas de verrou d'échec).
export async function loadAbout() {
		if (this.aboutLoading()) { return; }
		this.aboutLoading(true);
		try {
			this.about(await api.get('/admin/about'));
		} catch (e) {
			this.error(e.message);
		}
		finally { this.aboutLoading(false); }
}
