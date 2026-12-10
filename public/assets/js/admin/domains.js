import { api } from '../api.js';
import { dialog } from '../ui/dialog.js';
import { toast } from '../ui/toast.js';
import { t } from '../i18n.js';

// Domaines mail - extraction mécanique de AdminVM.

	// options JSON de la ligne > flags dérivés pour les badges.
export function mapDomain(d) {
		let o = d.options;
		if (typeof o === 'string') {
			try { o = JSON.parse(o || '{}'); } catch { o = {}; } // options malformées > aucun flag
		}
		o = o || {};
		return { ...d, detected: !!o.detected, secondary_only: !!o.secondary_only };
}

export async function loadDomains() { this.domains((await api.get('/admin/domains')).map(this.mapDomain)); }

export function newDomain() {
		this.editingDomain({ id:0, name:'', imap_host:'', imap_port:993, imap_encryption:'ssl',
			smtp_host:'', smtp_port:465, smtp_encryption:'ssl', sieve_host:'', sieve_port:4190, active:1,
			opt_whitelist:'', opt_secondary_only:false, opt_oauth:'',
			opt_imap_timeout:'', opt_smtp_timeout:'',
			opt_imap_disabled_capabilities:'', opt_imap_shortLogin:false, opt_imap_lowerLogin:true,
			opt_smtp_useAuth:true, opt_sieve_encryption:'',
			error: ko.observable('') }); // erreur dans la modale (alerte racine masquée par le backdrop)
		this.domainModalTab('general');
		this.domainModal?.show();
}

export function editDomain(d) {
		const o = typeof d.options === 'string' ? (JSON.parse(d.options || '{}')) : (d.options || {});
		this.editingDomain({ ...d,
			active: !!Number(d.active), // MariaDB renvoie les INT en chaînes ("0" truthy)
			opt_whitelist: o.whitelist || '',
			opt_secondary_only: !!o.secondary_only,
			opt_oauth: o.oauth || '',
			opt_imap_timeout: o.imap?.timeout ?? '',
			opt_smtp_timeout: o.smtp?.timeout ?? '',
			opt_imap_disabled_capabilities: (o.imap?.disabled_capabilities || []).join(', '),
			opt_imap_shortLogin: !!o.imap?.shortLogin,
			opt_imap_lowerLogin: o.imap?.lowerLogin ?? true,
			opt_smtp_useAuth: o.smtp?.useAuth ?? true,
			opt_sieve_encryption: o.sieve?.encryption || '',
			error: ko.observable(''),
		});
		this.domainModalTab('general');
		this.domainModal?.show();
}

	// Options avancées du formulaire domaine > JSON {imap, smtp, sieve,
	// whitelist, secondary_only, oauth}. Fusionné avec les options stockées :
	// les clés hors formulaire (imap.sasl, spam_headers…) doivent survivre à
	// une sauvegarde ; vider un champ du formulaire retire sa clé. Le marqueur
	// "detected" est retiré : une sauvegarde manuelle = domaine administré.
export function buildDomainOptions(d) {
		let stored = d.options;
		if (typeof stored === 'string') {
			try { stored = JSON.parse(stored || '{}'); } catch { stored = {}; }
		}
		const opt = { ...(stored || {}) };
		delete opt.detected;
		const set = (k, v) => { (v !== undefined && v !== '' && v !== false) ? opt[k] = v : delete opt[k]; };
		set('whitelist', (d.opt_whitelist || '').trim());
		set('secondary_only', !!d.opt_secondary_only);
		set('oauth', d.opt_oauth);
		opt.imap = { ...(opt.imap || {}), shortLogin: !!d.opt_imap_shortLogin, lowerLogin: !!d.opt_imap_lowerLogin };
		const caps = (d.opt_imap_disabled_capabilities || '').split(',').map(s => s.trim()).filter(Boolean);
		caps.length ? opt.imap.disabled_capabilities = caps : delete opt.imap.disabled_capabilities;
		+d.opt_imap_timeout > 0 ? opt.imap.timeout = +d.opt_imap_timeout : delete opt.imap.timeout;
		opt.smtp = { ...(opt.smtp || {}), useAuth: !!d.opt_smtp_useAuth };
		+d.opt_smtp_timeout > 0 ? opt.smtp.timeout = +d.opt_smtp_timeout : delete opt.smtp.timeout;
		opt.sieve = { ...(opt.sieve || {}) };
		d.opt_sieve_encryption ? opt.sieve.encryption = d.opt_sieve_encryption : delete opt.sieve.encryption;
		if (!Object.keys(opt.sieve).length) { delete opt.sieve; }
		return opt;
}

export async function saveDomain() {
		const ed = this.editingDomain();
		ed.error('');
		const d = { ...ed, options: this.buildDomainOptions(ed) };
		delete d.error; // observable UI, pas une donnée du domaine
		try { await api.post('/admin/domains', d); this.domainModal?.hide(); this.loadDomains(); }
		catch(e) { ed.error(e.message); }
}

export async function testDomain() {
		// Protocole testé = onglet actif de la modale (imap|smtp|sieve) ;
		// onglets général/avancé > imap par défaut.
		const proto = ['imap', 'smtp', 'sieve'].includes(this.domainModalTab())
			? this.domainModalTab() : 'imap';
		const title = t('admin.test_domain_title') + ' - ' + proto.toUpperCase();
		// options en dernier : écrase le JSON stocké présent dans editingDomain
		const d = { ...this.editingDomain(), options: this.buildDomainOptions(this.editingDomain()) };
		try { const r = await api.post('/admin/test-connexion', { type: proto, ...d });
			toast.success(r.message, { title }); }
		catch(e) { await dialog.alert(e.message, { title, variant: 'danger' }); }
}

	// Détection explicite depuis le formulaire domaine (indépendante de
	// autodetect.enabled) : remplit les champs sans enregistrer.
export async function detectDomain() {
		const d = this.editingDomain();
		const name = (d?.name || '').trim();
		if (!name || name === '*') { return; }
		const title = t('admin.detect');
		d.error?.('');
		try {
			const r = await api.post('/admin/domains/detect', { name });
			const o = r.options || {};
			this.editingDomain({ ...d, name,
				imap_host: r.imap_host ?? d.imap_host,
				imap_port: r.imap_port ?? d.imap_port,
				imap_encryption: r.imap_encryption ?? d.imap_encryption,
				smtp_host: r.smtp_host ?? d.smtp_host,
				smtp_port: r.smtp_port ?? d.smtp_port,
				smtp_encryption: r.smtp_encryption ?? d.smtp_encryption,
				sieve_host: r.sieve_host ?? d.sieve_host,
				sieve_port: r.sieve_port ?? d.sieve_port,
				opt_imap_shortLogin: !!o.imap?.shortLogin,
				opt_sieve_encryption: o.sieve?.encryption || '',
			});
			toast.success(t('admin.detect_ok'), { title });
		} catch (e) { await dialog.alert(e.message, { title, variant: 'danger' }); }
}

export async function deleteDomain(d) {
		if (!(await dialog.confirmDanger(t('admin.delete_domain', { name: d.name })))) { return; }
		try { await api.post('/admin/domains/delete', { id: d.id }); this.loadDomains(); }
		catch(e) { this.error(e.message); }
}
