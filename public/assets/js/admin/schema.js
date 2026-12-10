// Conversion schema <-> champs Knockout - extraction mécanique de AdminVM.

	/**
	 * Schéma -> champs KO (sections admin, réglages utilisateur, configs
	 * plugin/thème) : coercions uniformes - bool strict (1/'1'/true, la
	 * variante !!v affichait "0" coché), enum stringifié, type 'list' =
	 * observableArray d'observables (sinon "value: $data" ne remonte pas).
	 * `nested` : les clés 'a.b' lisent values[a][b]. labelCol/fieldCol :
	 * colonnes Bootstrap du fields-tpl ('col-4/8' en modale,
	 * 'col-md-4/8' en onglets).
	 */
export function schemaFields(fieldsMap, values = {}, { nested = false,
		labelCol = 'col-md-4', fieldCol = 'col-md-8' } = {}) {
		return Object.entries(fieldsMap || {}).map(([key, f]) => {
			const [a, b] = key.split('.');
			let v = nested && b !== undefined ? values?.[a]?.[b] : values?.[key];
			if (v === undefined) { v = f.default; }
			if (f.type === 'bool') { v = v === true || v === 1 || v === '1' || v === 'true'; }
			if (f.type === 'enum' && v !== undefined) { v = String(v); }
			const opts = f.options || {};
			const field = {
				key, type: f.type || 'string', label: f.label || key,
				help: f.help || f.description || '', group: f.group || '',
				labelCol, fieldCol,
				optionsList: Array.isArray(opts)
					? opts.map(o => [o, o]) : Object.entries(opts),
			};
			if (f.type === 'list') {
				const items = String(v ?? '').split(',')
					.map(s => s.trim()).filter(Boolean);
				const arr = ko.observableArray(items.map(s => ko.observable(s)));
				field.value = arr;
				field.addItem    = () => arr.push(ko.observable(''));
				field.removeItem = (item) => arr.remove(item);
			} else {
				field.value = ko.observable(v ?? '');
			}
			return field;
		});
}

	/**
	 * Champs -> valeurs à poster : bool (1/0 pour les configs fichier,
	 * natif JSON sinon), integer parsé, 'list' jointe sur ', '.
	 */
export function collectFields(fields, { boolInt = false, stringify = false } = {}) {
		const values = {};
		for (const f of fields) {
			if (f.type === 'bool') {
				values[f.key] = boolInt ? (f.value() ? 1 : 0) : !!f.value();
			} else if (f.type === 'integer') {
				values[f.key] = parseInt(f.value(), 10) || 0;
			} else if (f.type === 'list') {
				values[f.key] = f.value().map(o => ko.unwrap(o))
					.filter(s => s.trim() !== '').join(', ');
			} else {
				values[f.key] = stringify ? String(f.value() ?? '') : f.value();
			}
		}
		return values;
}
