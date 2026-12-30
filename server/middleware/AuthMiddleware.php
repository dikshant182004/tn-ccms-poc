<?php
declare(strict_types=1);

function requireAuth(Request $req): void
{
    $token = $req->bearerToken();
    if (!$token) {
        Response::error('Authentication token missing.', 401, 'TOKEN_MISSING');
    }
    $payload = AuthService::verifyAccessToken($token);
    if (!$payload) {
        Response::error('Invalid or expired access token.', 401, 'TOKEN_INVALID');
    }
    $req->user = $payload;
}

function requirePasswordChanged(Request $req): void
{
    if (!empty($req->user['must_change_password'])) {
        Response::error('You must change your default password before continuing.', 403, 'PASSWORD_CHANGE_REQUIRED');
    }
}
