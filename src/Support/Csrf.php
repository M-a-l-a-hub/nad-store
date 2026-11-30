<?php

declare(strict_types=1);

namespace App\Support;

final class Csrf
{
    private const SESSION_KEY = '_csrf_token';

    public function getToken(): string
    {
        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    public function verify(?string $token): bool
    {
        if ($token === null || $token === '' || empty($_SESSION[self::SESSION_KEY])) {
            return false;
        }
        return hash_equals((string) $_SESSION[self::SESSION_KEY], $token);
    }
}
