<?php

declare(strict_types=1);

use App\Support\Database;

require dirname(__DIR__) . '/vendor/autoload.php';
if (is_file(dirname(__DIR__) . '/.env')) Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

[$script, $name, $email, $phone] = array_pad($argv, 4, null);
$email = $email && $email !== '-' ? trim((string) $email) : null;
$phone = $phone && $phone !== '-' ? trim((string) $phone) : null;
$password = getenv('ADMIN_INITIAL_PASSWORD') ?: '';

if ($password === '' && function_exists('fgets') && defined('STDIN')) {
    fwrite(STDOUT, 'Mot de passe initial (12 caractères minimum) : ');
    if (function_exists('shell_exec')) @shell_exec('stty -echo');
    $password = trim((string) fgets(STDIN));
    if (function_exists('shell_exec')) @shell_exec('stty echo');
    fwrite(STDOUT, PHP_EOL);
}
if (!$name || (!$email && !$phone) || strlen($password) < 12) {
    fwrite(STDERR, "Usage: php bin/create-admin.php \"Nom complet\" email@example.com +243XXXXXXXXX\n");
    fwrite(STDERR, "Transmettre - pour un contact absent. Le mot de passe est demandé sans affichage.\n");
    exit(1);
}
if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Adresse e-mail invalide.\n");
    exit(1);
}
if ($phone !== null && !preg_match('/^\+?[0-9]{9,15}$/', $phone)) {
    fwrite(STDERR, "Numéro de téléphone invalide.\n");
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
    'email' => $email,
    'phone' => $phone,
    'hash' => password_hash($password, PASSWORD_ARGON2ID),
]);
fwrite(STDOUT, "Compte propriétaire créé (ID " . $stmt->fetchColumn() . ").\n");
