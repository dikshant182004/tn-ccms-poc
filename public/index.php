<?php
declare(strict_types=1);

$baseDir = dirname(__DIR__);
require $baseDir . '/server/config/env.php';
require $baseDir . '/server/config/database.php';
require $baseDir . '/server/core/Response.php';
require $baseDir . '/server/core/Request.php';
require $baseDir . '/server/core/Router.php';
require $baseDir . '/server/services/AuthService.php';
require $baseDir . '/server/services/AlertService.php';
require $baseDir . '/server/services/CaseService.php';
require $baseDir . '/server/middleware/AuthMiddleware.php';
require $baseDir . '/server/middleware/RoleMiddleware.php';
require $baseDir . '/server/middleware/ChecksumMiddleware.php';
require $baseDir . '/server/controllers/AuthController.php';
require $baseDir . '/server/controllers/DashboardController.php';
require $baseDir . '/server/controllers/FeedbackController.php';

loadEnv($baseDir . '/.env');

$req = new Request();

// 1. Route /api/* requests to raw PHP REST router
if (str_starts_with($req->path, '/api/')) {
    try {
        $router = new Router();

        $router->add('POST', '/api/feedback', [FeedbackController::class, 'store'], ['verifyChecksum']);

        $router->add('GET', '/api/auth/captcha', [AuthController::class, 'captcha']);
        $router->add('POST', '/api/auth/login', [AuthController::class, 'login'], ['verifyChecksum']);
        $router->add('POST', '/api/auth/refresh', [AuthController::class, 'refresh']);
        $router->add('POST', '/api/auth/logout', [AuthController::class, 'logout']);
        $router->add('POST', '/api/auth/change-password', [AuthController::class, 'changePassword'], ['requireAuth', 'verifyChecksum']);

        $router->add('GET', '/api/dashboard/overview', [DashboardController::class, 'overview'], ['requireAuth', 'requirePasswordChanged']);
        $router->add('GET', '/api/dashboard/cases', [DashboardController::class, 'cases'], ['requireAuth', 'requirePasswordChanged']);
        $router->add('GET', '/api/dashboard/cases/export', [DashboardController::class, 'exportCsv'], ['requireAuth', 'requirePasswordChanged']);
        $router->add('GET', '/api/dashboard/alerts', [DashboardController::class, 'alerts'], ['requireAuth', 'requirePasswordChanged']);
        $router->add('POST', '/api/dashboard/alerts/run', [DashboardController::class, 'runAlerts'], ['requireAuth', 'requirePasswordChanged', requireRole('admin'), 'verifyChecksum']);
        $router->add('GET', '/api/dashboard/missing-items', [DashboardController::class, 'missingItems'], ['requireAuth', 'requirePasswordChanged']);
        $router->add('GET', '/api/dashboard/analytics', [DashboardController::class, 'analytics'], ['requireAuth', 'requirePasswordChanged']);
        $router->add('GET', '/api/dashboard/registers', [DashboardController::class, 'registers'], ['requireAuth', 'requirePasswordChanged']);
        $router->add('POST', '/api/dealing/cases/{id}/return', [DashboardController::class, 'returnCase'], ['requireAuth', 'requirePasswordChanged', requireRole('dealing_hand'), 'verifyChecksum']);
        $router->add('POST', '/api/admin/cases/{id}/{action}', [DashboardController::class, 'adminAction'], ['requireAuth', 'requirePasswordChanged', requireRole('admin'), 'verifyChecksum']);

        $router->dispatch($req);
    } catch (Throwable $e) {
        error_log($e->getMessage());
        Response::error('An internal server error occurred.', 500, 'SERVER_ERROR');
    }
    exit;
}

// 2. Safely serve allowed static client assets from ../client/
$clientRoot = realpath($baseDir . '/client');
$relPath = $req->path === '/' ? '/index.html' : $req->path;
$candidate = realpath($baseDir . '/client' . $relPath);

if ($clientRoot && $candidate && str_starts_with($candidate, $clientRoot) && is_file($candidate)) {
    $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
    $mimes = [
        'html' => 'text/html; charset=utf-8',
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'svg' => 'image/svg+xml',
    ];
    if (isset($mimes[$ext])) {
        header('Content-Type: ' . $mimes[$ext]);
        header('X-Content-Type-Options: nosniff');
        readfile($candidate);
        exit;
    }
}

http_response_code(404);
header('Content-Type: text/plain; charset=utf-8');
echo 'Not Found';
