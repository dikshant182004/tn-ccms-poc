<?php
declare(strict_types=1);

final class AuthController
{
    public static function captcha(Request $req): void
    {
        $pdo = getPdo();
        $a = random_int(2, 9);
        $b = random_int(1, 9);
        $id = self::uuidV4();
        $hash = hash_hmac('sha256', (string) ($a + $b), envVal('TOKEN_SECRET', 'ccms-captcha'));

        $stmt = $pdo->prepare(<<<'SQL'
            INSERT INTO captcha_challenges (id, answer_hash, expires_at)
            VALUES (:id, :hash, NOW() + make_interval(mins => :mins))
        SQL);
        $stmt->execute([':id' => $id, ':hash' => $hash, ':mins' => AuthService::CAPTCHA_TTL_MINUTES]);

        Response::json([
            'captcha_id' => $id,
            'question' => "What is {$a} + {$b}?",
            'expires_in_seconds' => AuthService::CAPTCHA_TTL_MINUTES * 60,
        ]);
    }

    public static function login(Request $req): void
    {
        $userId = trim((string) ($req->json['user_id'] ?? ''));
        $password = (string) ($req->json['password'] ?? '');
        $captchaId = trim((string) ($req->json['captcha_id'] ?? ''));
        $captchaAnswer = trim((string) ($req->json['captcha_answer'] ?? ''));

        if (!preg_match('/^[A-Za-z0-9_-]{4,64}$/', $userId)) {
            Response::error('User ID must be 4-64 alphanumeric characters (letters, numbers, - or _).', 422, 'INVALID_USER_ID');
        }
        if (strlen($password) < 8) {
            Response::error('Password must be at least 8 characters.', 422, 'INVALID_PASSWORD');
        }
        if ($captchaId === '' || !preg_match('/^[0-9]{1,3}$/', $captchaAnswer)) {
            Response::error('Please enter a valid numeric CAPTCHA sum.', 422, 'INVALID_CAPTCHA_FORMAT');
        }

        $pdo = getPdo();

        // Single-use unexpired CAPTCHA check
        $cStmt = $pdo->prepare('SELECT id, answer_hash FROM captcha_challenges WHERE id = :id AND used_at IS NULL AND expires_at > NOW()');
        $cStmt->execute([':id' => $captchaId]);
        $captcha = $cStmt->fetch();
        $expectedCaptchaHash = hash_hmac('sha256', $captchaAnswer, envVal('TOKEN_SECRET', 'ccms-captcha'));
        if (!$captcha || !hash_equals((string) $captcha['answer_hash'], $expectedCaptchaHash)) {
            Response::error('Invalid or expired CAPTCHA code.', 422, 'INVALID_CAPTCHA');
        }
        $pdo->prepare('UPDATE captcha_challenges SET used_at = NOW() WHERE id = :id')->execute([':id' => $captchaId]);

        $uStmt = $pdo->prepare(<<<'SQL'
            SELECT u.*, r.code AS role_code, r.label AS role_label
            FROM users u
            JOIN roles r ON r.id = u.role_id
            WHERE u.user_id = :uid AND u.is_active = TRUE
        SQL);
        $uStmt->execute([':uid' => $userId]);
        $user = $uStmt->fetch();

        if (!$user) {
            Response::error('Invalid User ID or password.', 401, 'INVALID_CREDENTIALS');
        }

        if ($user['locked_until'] && strtotime((string) $user['locked_until']) > time()) {
            Response::error('Account temporarily locked due to failed attempts.', 429, 'ACCOUNT_LOCKED');
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            $attempts = (int) $user['failed_attempts'] + 1;
            if ($attempts >= AuthService::MAX_FAILED_ATTEMPTS) {
                $pdo->prepare("UPDATE users SET failed_attempts = :a, locked_until = NOW() + make_interval(mins => :m) WHERE id = :id")
                    ->execute([':a' => $attempts, ':m' => AuthService::LOCK_MINUTES, ':id' => $user['id']]);
            } else {
                $pdo->prepare('UPDATE users SET failed_attempts = :a WHERE id = :id')
                    ->execute([':a' => $attempts, ':id' => $user['id']]);
            }
            Response::error('Invalid User ID or password.', 401, 'INVALID_CREDENTIALS');
        }

        // Single active session enforcement: block login if user already has an active refresh token
        $activeStmt = $pdo->prepare('SELECT id FROM refresh_tokens WHERE user_id = :uid AND revoked_at IS NULL AND expires_at > NOW() LIMIT 1');
        $activeStmt->execute([':uid' => (int) $user['id']]);
        if ($activeStmt->fetch()) {
            Response::error(
                'This account is already signed in on another browser or device. Please sign out there first.',
                409,
                'ALREADY_LOGGED_IN'
            );
        }

        $pdo->prepare('UPDATE users SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE id = :id')
            ->execute([':id' => $user['id']]);

        $accessToken = AuthService::signAccessToken($user);
        $refresh = AuthService::issueRefreshToken($pdo, (int) $user['id']);

        Response::json([
            'access_token' => $accessToken,
            'token_type' => 'Bearer',
            'csrf_token' => $refresh['csrf_token'],
            'user' => [
                'id' => (int) $user['id'],
                'user_id' => $user['user_id'],
                'full_name' => $user['full_name'],
                'role' => $user['role_code'],
                'role_label' => $user['role_label'],
                'must_change_password' => (bool) $user['must_change_password'],
            ],
        ]);
    }

    public static function refresh(Request $req): void
    {
        $rawCookie = (string) ($_COOKIE[AuthService::REFRESH_COOKIE] ?? '');
        $csrfHeader = (string) ($req->header('X-CSRF-Token') ?? '');
        if ($rawCookie === '' || $csrfHeader === '') {
            Response::error('Missing refresh token or CSRF token.', 401, 'REFRESH_MISSING');
        }

        $pdo = getPdo();
        $hash = hash('sha256', $rawCookie);
        $stmt = $pdo->prepare('SELECT * FROM refresh_tokens WHERE token_hash = :h AND revoked_at IS NULL AND expires_at > NOW()');
        $stmt->execute([':h' => $hash]);
        $row = $stmt->fetch();

        if (!$row || !hash_equals((string) $row['csrf_token'], $csrfHeader)) {
            Response::error('Invalid refresh token or CSRF mismatch.', 401, 'REFRESH_INVALID');
        }

        $uStmt = $pdo->prepare('SELECT u.*, r.code AS role_code, r.label AS role_label FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id');
        $uStmt->execute([':id' => $row['user_id']]);
        $user = $uStmt->fetch();
        if (!$user) {
            Response::error('User not found.', 401, 'USER_NOT_FOUND');
        }

        // Rotate refresh token atomically
        $pdo->beginTransaction();
        try {
            $newRefresh = AuthService::issueRefreshToken($pdo, (int) $user['id']);
            $pdo->prepare('UPDATE refresh_tokens SET revoked_at = NOW(), replaced_by = :nb WHERE id = :id')
                ->execute([':nb' => $newRefresh['id'], ':id' => $row['id']]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }

        Response::json([
            'access_token' => AuthService::signAccessToken($user),
            'token_type' => 'Bearer',
            'csrf_token' => $newRefresh['csrf_token'],
            'user' => [
                'id' => (int) $user['id'],
                'user_id' => $user['user_id'],
                'full_name' => $user['full_name'],
                'role' => $user['role_code'],
                'role_label' => $user['role_label'],
                'must_change_password' => (bool) $user['must_change_password'],
            ],
        ]);
    }

    public static function changePassword(Request $req): void
    {
        $current = (string) ($req->json['current_password'] ?? '');
        $newPass = (string) ($req->json['new_password'] ?? '');
        if (strlen($newPass) < 10) {
            Response::error('New password must be at least 10 characters.', 422, 'WEAK_PASSWORD');
        }

        $pdo = getPdo();
        $stmt = $pdo->prepare('SELECT u.*, r.code AS role_code, r.label AS role_label FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = :id');
        $stmt->execute([':id' => (int) $req->user['sub']]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($current, (string) $user['password_hash'])) {
            Response::error('Current password is incorrect.', 422, 'INVALID_CURRENT_PASSWORD');
        }

        $newHash = password_hash($newPass, PASSWORD_ARGON2ID);
        $pdo->prepare('UPDATE users SET password_hash = :h, must_change_password = FALSE, password_changed_at = NOW() WHERE id = :id')
            ->execute([':h' => $newHash, ':id' => $user['id']]);

        $user['must_change_password'] = false;
        Response::json([
            'message' => 'Password updated.',
            'access_token' => AuthService::signAccessToken($user),
            'user' => [
                'id' => (int) $user['id'],
                'user_id' => $user['user_id'],
                'full_name' => $user['full_name'],
                'role' => $user['role_code'],
                'role_label' => $user['role_label'],
                'must_change_password' => false,
            ],
        ]);
    }

    public static function logout(Request $req): void
    {
        $pdo = getPdo();
        $revoked = false;

        // 1. Revoke via refresh cookie + matching CSRF header
        $rawCookie = (string) ($_COOKIE[AuthService::REFRESH_COOKIE] ?? '');
        $csrfHeader = (string) ($req->header('X-CSRF-Token') ?? '');

        if ($rawCookie !== '' && $csrfHeader !== '') {
            $hash = hash('sha256', $rawCookie);
            $stmt = $pdo->prepare('SELECT id, user_id, csrf_token FROM refresh_tokens WHERE token_hash = :h AND revoked_at IS NULL');
            $stmt->execute([':h' => $hash]);
            $row = $stmt->fetch();
            if ($row && hash_equals((string) $row['csrf_token'], $csrfHeader)) {
                $pdo->prepare('UPDATE refresh_tokens SET revoked_at = NOW() WHERE user_id = :uid AND revoked_at IS NULL')
                    ->execute([':uid' => $row['user_id']]);
                $revoked = true;
            }
        }

        // 2. Fallback: revoke via valid Bearer access token (guarantees Sign out clears DB rows)
        if (!$revoked) {
            $bearer = $req->bearerToken();
            if ($bearer) {
                $payload = AuthService::verifyAccessToken($bearer);
                if ($payload && !empty($payload['sub'])) {
                    $pdo->prepare('UPDATE refresh_tokens SET revoked_at = NOW() WHERE user_id = :uid AND revoked_at IS NULL')
                        ->execute([':uid' => (int) $payload['sub']]);
                }
            }
        }

        AuthService::clearRefreshCookie();
        Response::json(['message' => 'Signed out.']);
    }

    private static function uuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
