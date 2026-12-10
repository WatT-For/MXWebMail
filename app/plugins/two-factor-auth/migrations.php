<?php
declare(strict_types=1);

/**
 * Renommage des clés user_settings vers la forme canonique
 * plugin.two-factor-auth.* (lot 3, D4) : copie SQL brute (valeurs déjà
 * encodées JSON en base - la copie contourne la mémoïsation de
 * SettingRepository, sans danger puisque la migration précède toute
 * lecture) puis suppression de l'ancienne clé. INSERT [OR] IGNORE :
 * en conflit (ancienne + nouvelle présentes) la nouvelle valeur gagne ;
 * la PK (user_id, key) garantit l'IGNORE ; second run sans effet.
 * Rollback - option A : retour au code précédent = restauration de la
 * sauvegarde DB ; sans elle, les utilisateurs 2FA apparaîtraient SANS
 * second facteur (dégradation de sécurité au rollback, pas à l'aller).
 */
return function (\MXWebMail\Repository\Database $db): array {
	$ins = $db->isSqlite() ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
	$rename = fn(string $old, string $new): array => [
		"$ins INTO user_settings (user_id, `key`, value)
			SELECT user_id, '$new', value FROM user_settings WHERE `key` = '$old'",
		"DELETE FROM user_settings WHERE `key` = '$old'",
	];
	return [
		1 => [
			...$rename('plugin.2fa.secret', 'plugin.two-factor-auth.secret'),
			...$rename('plugin.2fa.pending', 'plugin.two-factor-auth.pending'),
			...$rename('plugin.2fa.recovery', 'plugin.two-factor-auth.recovery'),
		],
	];
};
