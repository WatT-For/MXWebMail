/**
 * Réécriture des références d'images du corps sanitisé vers les endpoints
 * authentifiés (cid: > attachment, https: > proxy ou neutralisation).
 * Extrait de MessageViewVM (lot 4, O6) - opère sur le DOM, jamais par regex
 * sur du HTML sérialisé.
 */
import { base } from '../api.js';

/** Normalise un Content-ID ("<a@b>", "a%40b") pour la correspondance cid:. */
export function normCid(cid) {
	let v = String(cid).trim();
	try { v = decodeURIComponent(v); } catch { /* encodage malformé */ }
	return v.replace(/^<|>$/g, '').toLowerCase();
}

/**
 * Réécrit les références d'images du corps sanitisé vers les endpoints
 * authentifiés : cid: > /api/messages/{uid}/attachment/{mimeIndex},
 * https: > /api/proxy (ou neutralisées si images distantes bloquées).
 * Content-Location d'une PJ > attachment direct (aucun fetch externe).
 *
 * Opère sur le DOM, jamais par regex sur du HTML sérialisé - une regex
 * pourrait matcher *dans* une valeur d'attribut (alt="logo src=cid:x").
 * Couvre src, srcset, background, url() dans style et dans <style>.
 */
export function rewriteImageRefs(doc, data, showImages, urlFor = null) {
	const cidMap = new Map(), locMap = new Map();
	for (const a of data.attachments || []) {
		if (!a.mimeIndex && !urlFor) { continue; }
		const url = urlFor ? urlFor(a)
			: `${base()}/api/messages/${data.uid}/attachment/` +
				`${encodeURIComponent(a.mimeIndex)}` +
				`?folder=${encodeURIComponent(data.folder)}&download=0`;
		if (a.cid) { cidMap.set(normCid(a.cid), url); }
		if (a.location) { locMap.set(String(a.location).trim(), url); }
	}
	const px = 'data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==';
	const missing = new Set();
	let blocked = 0; // refs distantes neutralisées (bandeau "Afficher")
	// null > référence à supprimer (distante bloquée, relative, exotique)
	const resolve = v => {
		v = String(v).trim();
		if (/^cid:/i.test(v)) {
			const cid = normCid(v.slice(4));
			const u = cidMap.get(cid);
			if (u) { return u; }
			missing.add(cid);
			return px; // cid sans PJ : pixel transparent (pas d'image cassée)
		}
		if (/^data:image\//i.test(v)) { return v; }
		if (v.startsWith('//')) { v = 'https:' + v; } // URL protocole-relative
		if (/^https?:/i.test(v)) {
			const loc = locMap.get(v);
			if (loc) { return loc; }
			if (showImages) {
				return `${base()}/api/proxy?url=${encodeURIComponent(v)}`;
			}
			blocked++;
			return null;
		}
		return null;
	};
	const cssUrl = (m, q, u) => {
		const r = resolve(u);
		if (r === u.trim()) { return m; } // inchangé (data:) : ne pas toucher
		return r === null ? 'none' : `url("${r}")`;
	};
	for (const el of doc.querySelectorAll('[src], [background], [srcset], [style]')) {
		for (const name of ['src', 'background']) {
			const v = el.getAttribute(name);
			if (v === null || !v.trim()) { continue; }
			const r = resolve(v);
			if (r === null) {
				el.removeAttribute(name);
				// mémorise l'URL distante bloquée (debug / "Afficher les images")
				if (/^(?:https?:)?\/\//i.test(v.trim())) {
					el.setAttribute('data-src-blocked', v);
				}
			} else {
				el.setAttribute(name, r);
			}
		}
		const ss = el.getAttribute('srcset');
		if (ss !== null) {
			// Entrées "url [descripteur]" séparées par des virgules. Une URI
			// data: en contient une (mediatype,payload) : si le fragment
			// commence par data: sans virgule, la virgule suivante appartient
			// à l'URI > on recolle avant de traiter l'entrée.
			const chunks = [];
			let pending = '';
			for (const piece of ss.split(',')) {
				pending = pending ? pending + ',' + piece : piece;
				if (/^\s*data:/i.test(pending) && !pending.includes(',')) {
					continue;
				}
				chunks.push(pending);
				pending = '';
			}
			if (pending) { chunks.push(pending); }
			const entries = chunks.map(e => {
				e = e.trim();
				const i = e.search(/\s/);
				const url = i < 0 ? e : e.slice(0, i);
				const r = resolve(url);
				return r === null ? '' : (i < 0 ? r : r + e.slice(i));
			}).filter(Boolean).join(', ');
			if (entries) { el.setAttribute('srcset', entries); }
			else { el.removeAttribute('srcset'); }
		}
		const st = el.getAttribute('style');
		if (st !== null && /url\(/i.test(st)) {
			el.setAttribute('style',
				st.replace(/url\(\s*(["']?)([^"')\s]+)\1\s*\)/gi, cssUrl));
		}
	}
	for (const el of doc.querySelectorAll('style')) {
		el.textContent = el.textContent
			.replace(/url\(\s*(["']?)([^"')\s]+)\1\s*\)/gi, cssUrl);
	}
	if (missing.size) {
		console.warn('[mxwm] cid: no matching attachment:',
			[...missing], '- available cids:', [...cidMap.keys()]);
	}
	return blocked;
}
