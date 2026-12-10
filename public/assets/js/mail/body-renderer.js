/**
 * Renderer partagé du corps sanitisé d'un message (lecteur principal et
 * aperçu .eml) : sanitize > rewrite images > scope styles > insertion des
 * childNodes de head puis body dans la boîte cible, ou fallback <pre> pour
 * le texte brut. Extrait de MessageViewVM (lot 4, O6) - showImages est
 * résolu par l'appelant (l'aperçu .eml est async pour cette seule raison).
 * Retourne le nombre de refs d'images distantes neutralisées.
 */
import { sanitizedDoc, scopeStyles } from './html-sanitizer.js';
import { rewriteImageRefs } from './image-refs.js';

export function renderSanitizedBody(box, data, { scope = '#mail-body', showImages = true, urlFor = null } = {}) {
	if (data.bodyHtml) {
		const doc = sanitizedDoc(data.bodyHtml);
		const blocked = rewriteImageRefs(doc, data, showImages, urlFor);
		scopeStyles(doc, scope);
		// <style> du head en premier, puis le contenu (div.mail-body incluse)
		box.replaceChildren(...doc.head.childNodes, ...doc.body.childNodes);
		return blocked;
	}
	const pre = document.createElement('pre');
	pre.style.cssText = 'font:14px/1.5 system-ui,sans-serif;white-space:pre-wrap;margin:0';
	pre.textContent = data.bodyPlain || '';
	box.replaceChildren(pre);
	return 0;
}
