<?php
declare(strict_types=1);

/**
 * Renommage de la clé user_settings vers la forme canonique
 * plugin.mailbox-detect.done (lot 3, D4) : copie SQL brute puis suppression,
 * INSERT [OR] IGNORE (en conflit la nouvelle valeur gagne), second run
 * sans effet. Rollback - option A : retour au code précédent =
 * restauration de la sauvegarde DB ; sans elle le flag d'autocreation
 * est perdu et les dossiers systèmes seraient re-vérifiés une fois
 * par utilisateur (inoffensif - la creation est idempotente).
 */
return function (\MXWebMail\Repository\Database $db): array {
	$ins = $db->isSqlite() ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
	return [
		1 => [
			"$ins INTO user_settings (user_id, `key`, value)
				SELECT user_id, 'plugin.mailbox-detect.done', value
				FROM user_settings WHERE `key` = 'plugin.mailbox_detect.done'",
			"DELETE FROM user_settings WHERE `key` = 'plugin.mailbox_detect.done'",
		],
	];
};
