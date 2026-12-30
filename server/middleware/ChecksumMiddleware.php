<?php
declare(strict_types=1);

/**
 * Verifies X-Request-Checksum (SHA-256 hex digest of raw JSON body).
 * Limit: A client-computed plain SHA-256 checksum only detects accidental
 * payload corruption in transit; it does NOT prove sender identity or stop
 * an attacker who intercepts and modifies the request (HTTPS/TLS + signed
 * tokens are required for transport confidentiality and authentication).
 */
function verifyChecksum(Request $req): void
{
    if (!in_array($req->method, ['POST', 'PUT', 'PATCH'], true)) {
        return;
    }
    $provided = strtolower((string) ($req->header('X-Request-Checksum') ?? ''));
    if ($provided === '') {
        Response::error('Missing X-Request-Checksum header.', 400, 'CHECKSUM_MISSING');
    }
    $expected = hash('sha256', $req->rawBody);
    if (!hash_equals($expected, $provided)) {
        Response::error('Request checksum mismatch.', 400, 'CHECKSUM_MISMATCH');
    }
}
