<?php
declare(strict_types=1);

/**
 * Renommage des clés dynamiques user_settings plugin.wkd.ac.<email> vers
 * la forme canonique plugin.wkd-keys.ac.<email> (lot 3, D4) : copie SQL
 * brute avec reconstruction du suffixe puis suppression.
 * - préfixe 'plugin.wkd.ac.' = 14 caractères > email = substr(`key`, 15)
 *   (1-indexé dans les deux drivers) ;
 * - la nouvelle clé grandit de 5 caractères et la colonne est
 *   VARCHAR(128) : le filtre LENGTH(`key`) <= 123 est commun au SELECT
 *   de copie et au DELETE - une ligne hors norme n'est ni copiée ni
 *   supprimée, jamais perdue (n'existe pas en pratique : email <= 109) ;
 * - divergence mesurée et assumée : LENGTH() compte des octets sous
 *   MySQL ('é' = 2) mais des caractères sous SQLite ('é' = 1) - pour un
 *   email unicode c'est la direction conservative (des lignes borderline
 *   restent orphelines plutôt qu'un dépassement), jamais de perte ;
 * - INSERT [OR] IGNORE : en conflit la nouvelle valeur gagne ; second
 *   run sans effet.
 * Rollback - option A : retour au code précédent = restauration de la
 * sauvegarde DB ; sans elle les clés Autocrypt récoltées sont invisibles
 * (simple re-récolte à la réception des messages, sans secret).
 */
return function (\MXWebMail\Repository\Database $db): array {
	$ins = $db->isSqlite() ? 'INSERT OR IGNORE' : 'INSERT IGNORE';
	$concat = $db->isSqlite()
		? "'plugin.wkd-keys.ac.' || substr(`key`, 15)"
		: "CONCAT('plugin.wkd-keys.ac.', SUBSTR(`key`, 15))";
	$filter = "`key` LIKE 'plugin.wkd.ac.%' AND LENGTH(`key`) <= 123";
	return [
		1 => [
			"$ins INTO user_settings (user_id, `key`, value)
				SELECT user_id, $concat, value FROM user_settings WHERE $filter",
			"DELETE FROM user_settings WHERE $filter",
		],
	];
};
