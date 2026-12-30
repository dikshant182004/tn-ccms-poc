<?php
declare(strict_types=1);

function requireRole(string ...$roles): callable
{
    return function (Request $req) use ($roles): void {
        $role = $req->user['role'] ?? '';
        if (!in_array($role, $roles, true)) {
            Response::error('You do not have permission for this resource.', 403, 'FORBIDDEN');
        }
    };
}
