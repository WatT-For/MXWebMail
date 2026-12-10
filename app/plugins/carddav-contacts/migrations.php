<?php
declare(strict_types=1);

/**
 * Renommage des clés user_settings vers la forme canonique
 * plugin.carddav-contacts.* (lot 3, D4) : copie SQL brute puis suppression,
 * INSERT [OR] IGNORE (en conflit la nouvelle valeur gagne), second run
 * sans effet. Rollback - option A : retour au code précédent =
 * restauration de la sauvegarde DB ; sans elle la config CardDAV des
 * utilisateurs est inaccessible (re-saisie nécessaire).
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
			...$rename('plugin.carddav.url', 'plugin.carddav-contacts.url'),
			...$rename('plugin.carddav.user', 'plugin.carddav-contacts.user'),
			...$rename('plugin.carddav.pass', 'plugin.carddav-contacts.pass'),
			...$rename('plugin.carddav.last_sync', 'plugin.carddav-contacts.last_sync'),
		],
	];
};
