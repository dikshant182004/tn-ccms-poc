<?php
declare(strict_types=1);

// Cron entry point: php server/cron/generate_alerts.php
$baseDir = dirname(__DIR__, 2);
require $baseDir . '/server/config/env.php';
require $baseDir . '/server/config/database.php';
require $baseDir . '/server/services/AlertService.php';

loadEnv($baseDir . '/.env');
$pdo = getPdo();
$adminId = (int) ($pdo->query("SELECT u.id FROM users u JOIN roles r ON r.id = u.role_id WHERE r.code = 'admin' LIMIT 1")->fetchColumn() ?: 0);

$result = AlertService::run($pdo, $adminId > 0 ? $adminId : null);
echo sprintf("Alert cron finished: scanned=%d created=%d\n", $result['scanned'], $result['created']);
