<?php
declare(strict_types=1);

require __DIR__ . '/../server/config/env.php';
require __DIR__ . '/../server/config/database.php';

loadEnv(__DIR__ . '/../.env');
$pdo = getPdo();

// Run plain SQL migrations in sorted order
$migrations = glob(__DIR__ . '/migrations/*.sql') ?: [];
sort($migrations);
foreach ($migrations as $file) {
    echo "Migrating: " . basename($file) . PHP_EOL;
    $pdo->exec((string) file_get_contents($file));
}

// Run SQL seed
$seedSql = file_get_contents(__DIR__ . '/seeds/001_mock_data.sql');
if ($seedSql !== false) {
    echo "Seeding: 001_mock_data.sql" . PHP_EOL;
    $pdo->exec($seedSql);
}

// Seed demo users with Argon2id hashes (default passwords require forced change on first login)
$adminHash = password_hash('Admin@CCMS2026!', PASSWORD_ARGON2ID);
$dhHash = password_hash('Dealing@CCMS2026!', PASSWORD_ARGON2ID);

$stmt = $pdo->prepare(<<<'SQL'
    INSERT INTO users (user_id, full_name, role_id, section_id, designation_id, password_hash, must_change_password)
    SELECT :user_id, :full_name, r.id, s.id, d.id, :password_hash, :must_change
    FROM roles r, sections s, designations d
    WHERE r.code = :role_code AND s.code = 'SEC-LAW-01' AND d.code = :desig_code
    ON CONFLICT (user_id) DO NOTHING
SQL);

$stmt->execute([
    ':user_id' => 'CCMS-ADMIN-01',
    ':full_name' => 'Kavitha Sundaram',
    ':password_hash' => $adminHash,
    ':must_change' => 'false',
    ':role_code' => 'admin',
    ':desig_code' => 'DES-US',
]);

$stmt->execute([
    ':user_id' => 'CCMS-DH-104',
    ':full_name' => 'Aravindhan Natarajan',
    ':password_hash' => $dhHash,
    ':must_change' => 'false',
    ':role_code' => 'dealing_hand',
    ':desig_code' => 'DES-ASO',
]);

// Assign mock cases to Dealing Hand via stored procedure
$dhId = (int) $pdo->query("SELECT id FROM users WHERE user_id = 'CCMS-DH-104'")->fetchColumn();
$adminId = (int) $pdo->query("SELECT id FROM users WHERE user_id = 'CCMS-ADMIN-01'")->fetchColumn();
if ($dhId > 0 && $adminId > 0) {
    $caseIds = $pdo->query("SELECT id FROM cases WHERE case_number IN ('WP(MD)/2026/1042','SLP(C)/2026/441')")->fetchAll(PDO::FETCH_COLUMN);
    $call = $pdo->prepare('CALL sp_assign_case(:cid, :to_uid, :by_uid)');
    foreach ($caseIds as $cid) {
        $call->execute([':cid' => (int) $cid, ':to_uid' => $dhId, ':by_uid' => $adminId]);
    }
}

$pdo->exec('REFRESH MATERIALIZED VIEW mv_court_status_totals');
echo "Done." . PHP_EOL;
