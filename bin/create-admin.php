<?php

declare(strict_types=1);

use App\Support\Database;

require dirname(__DIR__) . '/vendor/autoload.php';
if (is_file(dirname(__DIR__) . '/.env')) Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
[$script, $name, $email, $phone, $password] = array_pad($argv, 5, null);
if (!$name || (!$email && !$phone) || !$password || strlen((string) $password) < 12) {
    fwrite(STDERR, "Usage: php bin/create-admin.php \"Nom complet\" email@example.com +243... MotDePasseLong\nMot de passe : 12 caractères minimum.\n");
    exit(1);
}
$pdo = Database::createPdo((string) ($_ENV['DATABASE_URL'] ?? getenv('DATABASE_URL') ?: ''));
$stmt = $pdo->prepare(<<<'SQL'
INSERT INTO users (full_name, email, phone, password_hash, role, is_active)
VALUES (:name, :email, :phone, :hash, 'owner', TRUE)
RETURNING id
SQL);
$stmt->execute([
    'name' => $name,
    'email' => $email !== '-' ? $email : null,
    'phone' => $phone !== '-' ? $phone : null,
    'hash' => password_hash((string) $password, PASSWORD_ARGON2ID),
]);
fwrite(STDOUT, "Compte propriétaire créé (ID " . $stmt->fetchColumn() . ").\n");
