<?php
/**
 * Local development account seeder (CLI only).
 *
 * Creates or resets a System Administrator account so a developer can sign in
 * against the Docker MySQL database. It is intentionally NOT a web endpoint:
 * running it over HTTP returns 404.
 *
 * Usage (from the repository root):
 *
 *   podman exec incubator-os-container php /var/www/html/tools/seed-dev-admin.php
 *   podman exec incubator-os-container php /var/www/html/tools/seed-dev-admin.php \
 *       --username=coach@example.test --password='Coach!2026' --role=Coordinator
 *
 * See docs/development/local-environment.md for the full runbook.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';

$opts = getopt('', ['username:', 'password:', 'name:', 'role:', 'company:']);

$username = (string) ($opts['username'] ?? 'admin@incubator-os.local');
$password = (string) ($opts['password'] ?? 'DevAdmin!2026');
$name     = (string) ($opts['name'] ?? 'Dev System Administrator');
$role     = (string) ($opts['role'] ?? 'System Administrator');
$company  = (int) ($opts['company'] ?? 1);

if ($username === '' || $password === '') {
    fwrite(STDERR, "username and password are required\n");
    exit(1);
}

$database = new Database();
$db = $database->connect();

if (!$db instanceof PDO) {
    fwrite(STDERR, "Could not connect to the database. Is the Docker stack running?\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_BCRYPT);

$existing = $db->prepare('SELECT id FROM users WHERE username = :u LIMIT 1');
$existing->execute([':u' => $username]);
$row = $existing->fetch(PDO::FETCH_ASSOC);

if ($row) {
    $update = $db->prepare(
        'UPDATE users
            SET password_hash = :h,
                full_name = :n,
                role = :r,
                company_id = :c,
                status = :s
          WHERE id = :id'
    );
    $update->execute([
        ':h' => $hash,
        ':n' => $name,
        ':r' => $role,
        ':c' => $company,
        ':s' => 'active',
        ':id' => (int) $row['id'],
    ]);

    fwrite(STDOUT, "Reset existing account #{$row['id']}\n");
} else {
    $insert = $db->prepare(
        'INSERT INTO users
            (id_type, id_number, company_id, full_name, email, phone, username, role, status, password_hash)
         VALUES
            (:id_type, :id_number, :company_id, :full_name, :email, :phone, :username, :role, :status, :password_hash)'
    );
    $insert->execute([
        ':id_type' => '',
        ':id_number' => '',
        ':company_id' => $company,
        ':full_name' => $name,
        ':email' => $username,
        ':phone' => '',
        ':username' => $username,
        ':role' => $role,
        ':status' => 'active',
        ':password_hash' => $hash,
    ]);

    fwrite(STDOUT, 'Created account #' . $db->lastInsertId() . "\n");
}

fwrite(STDOUT, "Username: {$username}\n");
fwrite(STDOUT, "Password: {$password}\n");
fwrite(STDOUT, "Role:     {$role}\n");
fwrite(STDOUT, "Company:  {$company}\n");
