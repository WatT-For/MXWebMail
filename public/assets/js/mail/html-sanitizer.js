/**
 * Pipeline pur d'assainissement du HTML des mails pour le rendu inline
 * (pas d'iframe sandboxée) : allowlist stricte de balises/attributs +
 * namespacing des <style> du mail. Extrait de MessageViewVM (lot 4, O6) -
 * fonctions pures testables sous jsdom, sans état ni réseau.
 * Approche allowlist portée de SnappyMail cleanHtml()/parseCSS.
 */
/**
 * Assainit le HTML d'un mail pour un rendu inline dans #mail-body (pas de
 * frame sandboxée) : allowlist stricte de balises et d'attributs - tout ce
 * qui n'y figure pas est supprimé (on*, id, srcdoc, autofocus, data-*…).
 * Seconde couche : CSP script-src 'self'+nonce bloque toute exécution
 * inline survivante. DOMParser n'exécute rien : parsing sûr.
 * Approche allowlist portée de SnappyMail cleanHtml().
 * Retourne le document (refs images + styles réécrits ensuite).
 */
export function sanitizedDoc(html) {
	// <body> > div.mail-body : ses attributs (bgcolor, style, margins…)
	// restent sur la div, qui sera insérée dans #mail-body.
	html = html.replace(/<(\/?)body(\s[^>]*)?>/gi, '<$1div class="mail-body"$2>');
	const doc = new DOMParser().parseFromString(html, 'text/html');

	// Commentaires (dont les conditionnels IE) : inutiles au rendu
	const it = doc.createNodeIterator(doc, NodeFilter.SHOW_COMMENT);
	for (let c; (c = it.nextNode());) { c.remove(); }

	// Conteneurs inertes : le contenu est conservé, pas le conteneur
	for (const el of doc.querySelectorAll('form, button, data')) {
		el.replaceWith(...el.childNodes);
	}
	// xmp : texte brut historique > pre échappé (textContent = pas de HTML)
	for (const el of doc.querySelectorAll('xmp')) {
		const pre = doc.createElement('pre');
		pre.textContent = el.textContent;
		el.replaceWith(pre);
	}

	// Balises autorisées. Exclus : script, svg, math, template, iframe et
	// sous-documents, object, embed, applet, meta, link, base, médias
	// (video/audio/source/track), champs de formulaire (input/select/
	// textarea), frame/frameset, plaintext, bgsound, keygen…
	const allowed = 'a,abbr,acronym,address,article,aside,b,bdi,bdo,big,blockquote,br,'
		+ 'caption,center,cite,code,col,colgroup,dd,del,details,dfn,dir,div,dl,dt,'
		+ 'em,figcaption,figure,font,footer,h1,h2,h3,h4,h5,h6,header,hgroup,hr,i,img,'
		+ 'ins,kbd,li,main,mark,marquee,nav,nobr,ol,p,pre,q,rb,rp,rt,rtc,ruby,s,'
		+ 'samp,section,small,span,strike,strong,style,sub,summary,sup,table,tbody,'
		+ 'td,tfoot,th,thead,time,tr,tt,u,ul,var,wbr';
	// head/body ne sont jamais insérés - seuls leurs descendants sont
	// nettoyés puis déplacés (sinon l'allowlist tuerait tout le contenu).
	for (const root of [doc.head, doc.body]) {
		for (const el of root.querySelectorAll(':not(' + allowed + ')')) {
			// Balise inconnue ("<style=...>" malformé, <o:p>) ou élément
			// custom (nom avec tiret : jamais défini dans un document
			// DOMParser) : conteneur inerte pour le navigateur - on jette
			// le conteneur, on garde le contenu (sanitisé indépendamment).
			if (el instanceof HTMLUnknownElement
				|| (el instanceof HTMLElement && el.localName.includes('-'))) {
				el.replaceWith(...el.childNodes);
			} else {
				el.remove();
			}
		}
	}

	// Attributs autorisés. Exclus notamment : id (DOM clobbering), on*,
	// srcdoc, autofocus, data-*, formaction, usemap, ping, srcset exotiques.
	const allowedAttrs = new Set([
		'abbr','align','alt','background','bgcolor','border','bordercolor',
		'cellpadding','cellspacing','charset','class','color','cols','colspan',
		'dir','direction','download','face','frame','headers','height','high',
		'href','hreflang','hspace','lang','low','name','noshade','optimum',
		'reversed','rows','rowspan','rules','scope','size','sizes','src',
		'srcset','start','style','summary','target','title','valign','value',
		'vspace','width',
	]);
	for (const root of [doc.head, doc.body]) {
		for (const el of root.querySelectorAll('*')) {
			// Contenu masqué inline = tracker ou leurre (SnappyMail idem)
			if (el.style && (el.style.display === 'none'
				|| el.style.visibility === 'hidden')) {
				el.remove();
				continue;
			}
			for (const attr of [...el.attributes]) {
				const name = attr.name.toLowerCase();
				if (!allowedAttrs.has(name)) {
					el.removeAttribute(attr.name);
					continue;
				}
				const v = attr.value.replace(/[\x00-\x20]+/g, '');
				if (['href','src','background'].includes(name)
					&& /^(?:javascript|vbscript|data):/i.test(v)
					&& !(name === 'src' && /^data:image\//i.test(v))) {
					el.removeAttribute(attr.name);
					continue;
				}
				if (name === 'style') {
					// position:fixed/absolute = overlay possible sur l'app
					if (/fixed|absolute|sticky/i.test(el.style.position)) {
						el.style.removeProperty('position');
					}
					for (const p of ['behavior','-moz-binding']) {
						el.style.removeProperty(p);
					}
					if (/expression\s*\(|(?:javascript|vbscript):/i
						.test(el.getAttribute('style'))) {
						el.removeAttribute('style');
					}
				}
			}
			// class > msg-cls : le <style> du mail ne peut cibler les
			// classes de l'app, et la sienne ne reçoit pas nos styles.
			if (el.className && el.className !== 'mail-body') {
				el.className = el.className.replace(/(^|\s+)(\S)/g, '$1msg-$2');
			}
			if (el.tagName === 'A') {
				const href = el.getAttribute('href');
				if (href !== null) {
					if (/^\s*(?:https?:|mailto:|tel:)/i.test(href)) {
						el.setAttribute('target', '_blank');
						el.setAttribute('rel', 'noopener noreferrer');
					} else {
						el.setAttribute('data-x-href-broken', href);
						el.removeAttribute('href');
					}
				}
			}
			// Largeurs fixes attribut > CSS + responsive (newsletters
			// à layout table débordaient du panneau sinon)
			if (['IMG','TABLE'].includes(el.tagName)) {
				for (const key of ['width','height']) {
					const v = el.getAttribute(key);
					if (v && !el.style[key]) {
						el.style[key] = v.includes('%') ? v : v + 'px';
						el.removeAttribute(key);
					}
				}
				const w = el.style.width;
				if (100 < parseInt(w, 10) && !el.style.maxWidth) {
					el.style.maxWidth = w;
					el.style.width = '100%';
				}
			}
		}
	}
	return doc;
}

/**
 * Namespacing des <style> du mail : chaque sélecteur est préfixé
 * "#mail-body" (et .cls > .msg-cls, en miroir du préfixage d'attributs)
 * pour qu'ils ne ciblent que le corps du mail. @media est récursé, les
 * autres @règles (@import, @font-face, @keyframes…) sont ignorées.
 * parseCSS porté de SnappyMail (textuel - .sheet n'est pas garanti sur
 * un document DOMParser). scope = conteneur cible ("#mail-body" pour le
 * lecteur, "#eml-preview-body" pour l'aperçu .eml).
 */
export function scopeStyles(doc, scope = '#mail-body') {
	const cleanRules = rules => rules
		// position:fixed/absolute survivrait au namespace (viewport)
		.replace(/(^|;)\s*position\s*:\s*(?:fixed|absolute|sticky)[^;{}]*/gi, '$1')
		.replace(/(^|;)\s*(?:behavior|-moz-binding)\s*:[^;{}]*/gi, '$1')
		// déclaration contenant un token dangereux > supprimée entièrement
		.replace(/(^|;)[^;{}]*?(?:expression\s*\(|javascript:|vbscript:)[^;{}]*/gi, '$1');
	const parse = source => {
		let out = '';
		source = source
			.replace(/\/\*[\s\S]*?\*\//g, '')   // commentaires CSS
			.replace(/<!--[\s\S]*?-->/g, '')    // commentaires MS Word
			.replace(/<[\s\S]*/g, '');          // balises dans le CSS
		const re = /(?:(\s*?@(?:media)[\s\S]*?){([\s\S]*?)}\s*?})|(?:([\s\S]*?){([\s\S]*?)})/gi;
		let m;
		while ((m = re.exec(source)) !== null) {
			const selector = (m[2] === undefined ? m[3] : m[1])
				.split('\r\n').join('\n').trim()
				.split(/\s+/g)
				.map(item => item.replace(/^(:root|html)$/, ''))
				.join(' ').trim();
			if (selector.includes('@media')) {
				out += selector + '{' + parse(m[2] + '\n}') + '}';
			} else if (selector && !selector.includes('@')) {
				const rules = cleanRules(m[4]);
				if (rules.trim()) {
					out += selector.split(',').map(s =>
						(scope + ' ' + s.trim().replace(/\.([\w-]+)/g, '.msg-$1'))
							.replace(/\sbody/gi, '')
					).join(',') + '{' + rules + '}';
				}
			}
		}
		return out;
	};
	for (const el of doc.querySelectorAll('style')) {
		const css = parse(el.textContent);
		if (css.trim()) { el.textContent = css; } else { el.remove(); }
	}
}
