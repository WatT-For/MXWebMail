<?php
declare(strict_types=1);

namespace MXWebMail\Validation;

/**
 * Validation des valeurs de config decrites par un config.schema.json
 * (format plat {cle: {type, options?, default?}}) - partagee entre les
 * plugins (PluginsController) et les templates (ThemeManager), qui
 * l'utilisaient en deux copies divergentes.
 *
 * Deux politiques, sans uniformisation des comportements herites (toute
 * uniformisation serait un changement de comportement a decider separement) :
 * - 'plugin' : bool normalise en int 0/1 via filter_var ; integer borne par
 *   Rule::intRange ; enum accepte la cle OU la valeur des options, normalise
 *   en string ; type 'list' (tableau implode en csv) ; string plafonne a
 *   4096/8192 (list) via Rule::str.
 * - 'theme'  : bool/integer/number par cast PHP direct ; enum strict sur les
 *   cles des options, valeur originale conservee sans cast ; pas de type
 *   'list' ; string par cast sans plafond, null accepte.
 *
 * Style non fatal calque sur Rule::check : coerce() retourne
 * [accepte, valeur normalisee] ; c'est l'appelant qui decide de l'exception.
 */
final class SchemaValue
{
	/**
	 * Valide $v contre la definition de champ $def selon la politique.
	 * @return array{0: bool, 1: mixed} [accepte, valeur normalisee]
	 */
	public static function coerce(string $policy, mixed $v, array $def): array
	{
		return $policy === 'theme'
			? self::coerceTheme($v, $def)
			: self::coercePlugin($v, $def);
	}

	private static function coercePlugin(mixed $v, array $def): array
	{
		$type = $def['type'] ?? 'string';
		if ($type === 'enum') {
			if (!is_scalar($v)) { return [false, null]; }
			$opts = (array) ($def['options'] ?? []);
			return array_key_exists((string) $v, $opts) || in_array((string) $v, $opts, true)
				? [true, (string) $v] : [false, null];
		}
		switch ($type) {
			case 'bool':
				return is_scalar($v)
					? [true, (int) filter_var($v, FILTER_VALIDATE_BOOL)] : [false, null];
			case 'color':
				return ($c = Rule::hexColor($v)) !== null ? [true, $c] : [false, null];
			case 'integer':
				return ($i = Rule::intRange($v, PHP_INT_MIN, PHP_INT_MAX)) !== null
					? [true, $i] : [false, null];
			case 'number':
				return is_numeric($v) ? [true, (float) $v] : [false, null];
			case 'list':
				if (is_array($v)) {
					return [true, implode(', ', array_filter(array_map('trim', array_map('strval', $v))))];
				}
				return ($s = Rule::str($v, 8192)) !== null ? [true, $s] : [false, null];
			default:
				return ($s = Rule::str($v, 4096)) !== null ? [true, $s] : [false, null];
		}
	}

	private static function coerceTheme(mixed $v, array $def): array
	{
		switch ($def['type'] ?? 'string') {
			case 'bool':
				return is_scalar($v) ? [true, (bool) $v] : [false, null];
			case 'integer':
				return is_scalar($v) ? [true, (int) $v] : [false, null];
			case 'number':
				return is_scalar($v) ? [true, (float) $v] : [false, null];
			case 'color':
				return ($c = Rule::hexColor($v)) !== null ? [true, $c] : [false, null];
			case 'enum':
				return in_array($v, array_keys((array) ($def['options'] ?? [])), true)
					? [true, $v] : [false, null];
			default:
				return is_scalar($v) || $v === null ? [true, (string) $v] : [false, null];
		}
	}
}
