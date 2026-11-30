<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\UserRepository;
use PDO;

final class AuthService
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly PDO $pdo,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function currentUser(): ?array
    {
        $userId = $_SESSION['user_id'] ?? null;
        $lastActivity = (int) ($_SESSION['last_activity'] ?? 0);
        if ($lastActivity > 0 && time() - $lastActivity > 1800) {
            unset($_SESSION['user_id'], $_SESSION['last_activity']);
            if (session_status() === PHP_SESSION_ACTIVE) session_regenerate_id(true);
            return null;
        }
        if (!is_int($userId) && !ctype_digit((string) $userId)) {
            return null;
        }
        $user = $this->users->findById((int) $userId);
        if (!$user || !$user['is_active']) {
            unset($_SESSION['user_id'], $_SESSION['last_activity']);
            return null;
        }
        $_SESSION['last_activity'] = time();
        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    public function register(string $fullName, ?string $email, ?string $phone, string $password): array
    {
        $fullName = trim($fullName);
        $email = $email !== null && trim($email) !== '' ? trim(strtolower($email)) : null;
        $phone = $phone !== null && trim($phone) !== '' ? preg_replace('/\s+/', '', trim($phone)) : null;

        if ($fullName === '' || ($email === null && $phone === null)) {
            throw new \InvalidArgumentException('Veuillez renseigner votre nom et au moins un email ou téléphone.');
        }

        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Adresse e-mail invalide.');
        }
        if ($phone !== null && !preg_match('/^\+?[0-9]{9,15}$/', $phone)) {
            throw new \InvalidArgumentException('Numéro de téléphone invalide.');
        }

        if (mb_strlen($password) < 8) {
            throw new \InvalidArgumentException('Le mot de passe doit contenir au moins 8 caractères.');
        }

        if ($email !== null && $this->users->findByEmailOrPhone($email) !== null) {
            throw new \InvalidArgumentException('Un compte existe déjà avec cette adresse email.');
        }

        if ($phone !== null && $this->users->findByEmailOrPhone($phone) !== null) {
            throw new \InvalidArgumentException('Un compte existe déjà avec ce numéro de téléphone.');
        }

        $hash = password_hash($password, PASSWORD_ARGON2ID);
        $userId = $this->users->create([
            'full_name' => $fullName,
            'email' => $email,
            'phone' => $phone,
            'password_hash' => $hash,
            'role' => 'customer',
        ]);

        $user = $this->users->findById($userId);
        $this->loginUserSession($userId);
        return $user ?? [];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function attemptLogin(string $identifier, string $password): ?array
    {
        $clean = trim($identifier);
        if ($clean === '' || $password === '') {
            return null;
        }

        $user = $this->users->findByEmailOrPhone($clean);
        if (!$user || !$user['is_active']) {
            return null;
        }

        if (!password_verify($password, (string) $user['password_hash'])) {
            return null;
        }

        $this->loginUserSession((int) $user['id']);
        return $user;
    }

    public function logout(): void
    {
        unset($_SESSION['user_id']);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public function requestPasswordReset(string $identifier): ?string
    {
        $user = $this->users->findByEmailOrPhone(trim($identifier));
        if (!$user || !$user['is_active']) {
            return null;
        }

        $rawToken = bin2hex(random_bytes(24));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = (new \DateTimeImmutable('+1 hour'))->format('c');
        $this->users->setResetToken((int) $user['id'], $tokenHash, $expiresAt);

        return $rawToken;
    }

    public function resetPassword(string $rawToken, string $newPassword): bool
    {
        if (mb_strlen($newPassword) < 8) {
            throw new \InvalidArgumentException('Le mot de passe doit contenir au moins 8 caractères.');
        }
        $tokenHash = hash('sha256', trim($rawToken));
        $user = $this->users->findByValidResetToken($tokenHash);
        if (!$user) {
            return false;
        }
        $hash = password_hash($newPassword, PASSWORD_ARGON2ID);
        $this->users->updatePassword((int) $user['id'], $hash);
        return true;
    }

    private function loginUserSession(int $userId): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $userId;
        $_SESSION['last_activity'] = time();

        // Associate current anonymous cart with user if present
        if (!empty($_COOKIE['nad_cart_token'])) {
            $stmt = $this->pdo->prepare('UPDATE carts SET user_id = :uid WHERE token = :token AND user_id IS NULL');
            $stmt->execute(['uid' => $userId, 'token' => (string) $_COOKIE['nad_cart_token']]);
        }
    }
}
