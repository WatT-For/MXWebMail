<?php
declare(strict_types=1);

namespace MXWebMail\Repository;

/**
 * Bascule unique : contacts de la base globale > fichiers par utilisateur.
 * Extrait de App (lot 5, S1c) - déclenché au premier accès userDb(). Le flag
 * meta est posé après succès - un échec est retenté à la requête suivante
 * (auto-réparant). Fonctionne sous SQLite et MariaDB.
 */
final class LegacyContactsMigrator
{
	public function __construct(
		private readonly Database $db,
		private readonly UserDatabase $userDb,
	) {
	}

	public function run(): void
	{
		$db = $this->db;
		if ($db->meta('contacts_moved') === '1') {
			return;
	}

	$isSqlite = str_starts_with($db->pdo()->getAttribute(\PDO::ATTR_DRIVER_NAME), 'sqlite');
	$has = $isSqlite
		? (bool) $db->pdo()->query(
			"SELECT 1 FROM sqlite_master WHERE type='table' AND name='contacts'"
		)->fetchColumn()
		: (bool) $db->pdo()->query("SHOW TABLES LIKE 'contacts'")->fetchColumn();

	if ($has) {
		// Seuls les utilisateurs existants sont copiés - les orphelins
		// éventuels sont purgés par le DROP final.
		$uids = $db->pdo()->query(
			'SELECT DISTINCT c.user_id FROM contacts c JOIN users u ON u.id = c.user_id'
		)->fetchAll(\PDO::FETCH_COLUMN);

		$sel = $db->pdo()->prepare('SELECT * FROM contacts WHERE user_id = :u');
		foreach ($uids as $uid) {
			$sel->execute(['u' => $uid]);
			$rows = $sel->fetchAll();
			if (!$rows) {
				continue;
			}
			$target = $this->userDb->for((int) $uid)->pdo();
			$target->beginTransaction();
			try {
				// INSERT OR IGNORE : un retry après échec partiel ne doit pas
				// violer les PK ni écraser des données plus récentes.
				$insC = $target->prepare(
					'INSERT OR IGNORE INTO contacts
					 (id, user_id, name, frequency, properties, source, source_uid)
					 VALUES (:id, :u, :n, :f, :p, :s, :su)'
				);
				$ids = [];
				foreach ($rows as $r) {
					$insC->execute([
						'id' => $r['id'], 'u' => $r['user_id'], 'n' => $r['name'],
						'f'  => $r['frequency'], 'p' => $r['properties'],
						's'  => $r['source'] ?? '', 'su' => $r['source_uid'] ?? null,
					]);
					$ids[] = (int) $r['id'];
				}
				$in = implode(',', $ids);
				$src = $db->pdo()->query(
					"SELECT * FROM contact_emails WHERE contact_id IN ($in)"
				);
				$insE = $target->prepare(
					'INSERT OR IGNORE INTO contact_emails (id, contact_id, email, type)
					 VALUES (:id, :c, :e, :t)'
				);
				foreach ($src->fetchAll() as $r) {
					$insE->execute([
						'id' => $r['id'], 'c' => $r['contact_id'],
						'e'  => $r['email'], 't' => $r['type'],
					]);
				}
				$target->commit();
			} catch (\Throwable $e) {
				$target->rollBack();
				throw $e;
			}
		}
		// Enfant avant parent (FK enforcement)
		$db->pdo()->exec('DROP TABLE IF EXISTS contact_emails');
		$db->pdo()->exec('DROP TABLE IF EXISTS contacts');
	}
	$db->setMeta('contacts_moved', '1');
	}
}
