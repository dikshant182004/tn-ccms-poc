<?php
declare(strict_types=1);

final class AuthService
{
    public const REFRESH_COOKIE = 'ccms_refresh';
    public const CSRF_COOKIE = 'ccms_csrf';
    public const MAX_FAILED_ATTEMPTS = 5;
    public const LOCK_MINUTES = 5;
    public const CAPTCHA_TTL_MINUTES = 5;

    public static function signAccessToken(array $user): string
    {
        $ttl = (int) envVal('ACCESS_TOKEN_TTL_SECONDS', '900');
        $payload = [
            'sub' => (int) $user['id'],
            'user_id' => $user['user_id'],
            'role' => $user['role_code'],
            'name' => $user['full_name'],
            'must_change_password' => (bool) $user['must_change_password'],
            'iat' => time(),
            'exp' => time() + $ttl,
        ];
        $body = rtrim(strtr(base64_encode(json_encode($payload)), '+/', '-_'), '=');
        $sig = hash_hmac('sha256', $body, self::secret(), true);
        $sigEnc = rtrim(strtr(base64_encode($sig), '+/', '-_'), '=');
        return $body . '.' . $sigEnc;
    }

    public static function verifyAccessToken(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        [$body, $sigEnc] = $parts;
        $expected = rtrim(strtr(base64_encode(hash_hmac('sha256', $body, self::secret(), true)), '+/', '-_'), '=');
        if (!hash_equals($expected, $sigEnc)) {
            return null;
        }
        $payload = json_decode(base64_decode(strtr($body, '-_', '+/')), true);
        if (!is_array($payload) || ($payload['exp'] ?? 0) < time()) {
            return null;
        }
        return $payload;
    }

    public static function issueRefreshToken(PDO $pdo, int $userId): array
    {
        $raw = bin2hex(random_bytes(32));
        $hash = hash('sha256', $raw);
        $csrf = bin2hex(random_bytes(32));
        $ttl = (int) envVal('REFRESH_TOKEN_TTL_SECONDS', '604800');

        $stmt = $pdo->prepare(<<<'SQL'
            INSERT INTO refresh_tokens (user_id, token_hash, csrf_token, expires_at)
            VALUES (:uid, :hash, :csrf, NOW() + make_interval(secs => :ttl))
            RETURNING id
        SQL);
        $stmt->execute([':uid' => $userId, ':hash' => $hash, ':csrf' => $csrf, ':ttl' => $ttl]);
        $id = (int) $stmt->fetchColumn();

        self::setRefreshCookie($raw, time() + $ttl);
        self::setCsrfCookie($csrf, time() + $ttl);
        return ['id' => $id, 'csrf_token' => $csrf];
    }

    public static function setRefreshCookie(string $value, int $expires): void
    {
        $secure = envVal('APP_HTTPS', 'false') === 'true';
        setcookie(self::REFRESH_COOKIE, $value, [
            'expires' => $expires,
            'path' => '/api/auth',
            'secure' => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    public static function setCsrfCookie(string $value, int $expires): void
    {
        $secure = envVal('APP_HTTPS', 'false') === 'true';
        setcookie(self::CSRF_COOKIE, $value, [
            'expires' => $expires,
            'path' => '/',
            'secure' => $secure,
            'httponly' => false,
            'samesite' => 'Lax',
        ]);
    }

    public static function clearRefreshCookie(): void
    {
        self::setRefreshCookie('', time() - 3600);
        self::setCsrfCookie('', time() - 3600);
    }

    private static function secret(): string
    {
        $s = envVal('TOKEN_SECRET', '');
        if ($s === '') {
            throw new RuntimeException('TOKEN_SECRET is not configured.');
        }
        return $s;
    }
}
