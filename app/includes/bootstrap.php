<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';

date_default_timezone_set('UTC');

final class MiawTipRequestError extends RuntimeException
{
    public function __construct(
        public readonly int $status,
        string $message
    ) {
        parent::__construct($message);
    }
}

function miawtip_base_path(): string
{
    $scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
    $basePath = preg_replace('#/api/index\.php$#', '', $scriptName);
    if ($basePath === $scriptName) {
        $basePath = dirname($scriptName);
    }

    return rtrim($basePath, '/');
}

function miawtip_now(): string
{
    return gmdate('Y-m-d H:i:s');
}

function miawtip_is_legacy_password(string $storedHash): bool
{
    return str_starts_with($storedHash, '$miawtip_pbkdf2_sha256$');
}

function miawtip_password_matches(string $password, string $storedHash): bool
{
    if (!miawtip_is_legacy_password($storedHash)) {
        return password_verify($password, $storedHash);
    }

    $parts = explode('$', $storedHash);
    if (count($parts) !== 5
        || $parts[1] !== 'miawtip_pbkdf2_sha256'
        || $parts[2] !== '600000') {
        return false;
    }

    $salt = base64_decode($parts[3], true);
    $expectedHash = base64_decode($parts[4], true);
    if ($salt === false || strlen($salt) !== 16
        || $expectedHash === false || strlen($expectedHash) !== 32) {
        return false;
    }

    $actualHash = hash_pbkdf2('sha256', $password, $salt, 600000, 32, true);
    return hash_equals($expectedHash, $actualHash);
}

function miawtip_json(int $status, array $payload, array $headers = []): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
    foreach ($headers as $name => $value) {
        header($name . ': ' . $value);
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function miawtip_fail(int $status, string $message): never
{
    throw new MiawTipRequestError($status, $message);
}

function miawtip_check_same_origin(): void
{
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') {
        return;
    }

    $originHost = parse_url($origin, PHP_URL_HOST);
    $originPort = parse_url($origin, PHP_URL_PORT);
    $requestHost = strtolower($_SERVER['HTTP_HOST'] ?? '');
    $expectedHost = strtolower((string) $originHost);
    if ($originPort !== null) {
        $expectedHost .= ':' . $originPort;
    }

    if (!in_array(parse_url($origin, PHP_URL_SCHEME), ['http', 'https'], true)
        || $requestHost !== $expectedHost) {
        miawtip_fail(403, 'Permintaan lintas situs ditolak.');
    }
}

function miawtip_json_body(): array
{
    $contentType = strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0]));
    if ($contentType !== 'application/json') {
        miawtip_fail(415, 'Gunakan format JSON.');
    }

    $length = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if ($length < 1 || $length > 65536) {
        miawtip_fail(413, 'Ukuran permintaan tidak valid.');
    }

    $body = file_get_contents('php://input');
    $payload = json_decode($body === false ? '' : $body, true);
    if (!is_array($payload)) {
        miawtip_fail(400, 'Data yang dikirim tidak valid.');
    }
    if (array_is_list($payload)) {
        miawtip_fail(400, 'Format data tidak valid.');
    }

    return $payload;
}

function miawtip_required_text(array $payload, string $key, string $label, int $min, int $max): string
{
    $value = $payload[$key] ?? null;
    if (!is_string($value)) {
        miawtip_fail(400, "{$label} wajib diisi.");
    }
    $value = trim($value);
    $length = mb_strlen($value, 'UTF-8');
    if ($length < $min || $length > $max) {
        miawtip_fail(400, "{$label} harus berisi {$min}-{$max} karakter.");
    }

    return $value;
}

function miawtip_optional_text(array $payload, string $key, int $max): string
{
    $value = $payload[$key] ?? '';
    if (!is_string($value)) {
        miawtip_fail(400, 'Format data tidak valid.');
    }
    $value = trim($value);
    if (mb_strlen($value, 'UTF-8') > $max) {
        miawtip_fail(400, "Data tidak boleh lebih dari {$max} karakter.");
    }

    return $value;
}

function miawtip_integer(mixed $value, int $min, int $max, string $message): int
{
    if (!is_int($value) && !(is_string($value) && preg_match('/^[0-9]+$/', $value))) {
        miawtip_fail(400, $message);
    }
    $number = (int) $value;
    if ($number < $min || $number > $max) {
        miawtip_fail(400, $message);
    }

    return $number;
}

function miawtip_session_token(): string
{
    $token = $_COOKIE['miawtip_session'] ?? '';
    if (!is_string($token) || strlen($token) > 128 || !preg_match('/^[A-Za-z0-9_-]+$/', $token)) {
        return '';
    }

    return $token;
}

function miawtip_current_user(): ?array
{
    $token = miawtip_session_token();
    if ($token === '') {
        return null;
    }

    $statement = miawtip_database()->prepare(
        'SELECT users.* FROM sessions
         JOIN users ON users.id = sessions.user_id
         WHERE sessions.token_hash = ? AND sessions.expires_at > ?'
    );
    $statement->execute([hash('sha256', $token), miawtip_now()]);
    $user = $statement->fetch();
    if ($user === false) {
        $delete = miawtip_database()->prepare('DELETE FROM sessions WHERE token_hash = ?');
        $delete->execute([hash('sha256', $token)]);
        return null;
    }

    return $user;
}

function miawtip_require_user(): array
{
    $user = miawtip_current_user();
    if ($user === null) {
        miawtip_fail(401, 'Silakan login untuk melanjutkan.');
    }

    return $user;
}

function miawtip_set_session_cookie(string $token, bool $remember): void
{
    $lifetime = $remember ? 30 * 24 * 60 * 60 : 12 * 60 * 60;
    setcookie('miawtip_session', $token, [
        'expires' => time() + $lifetime,
        'path' => (miawtip_base_path() ?: '') . '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function miawtip_expire_session_cookie(): void
{
    setcookie('miawtip_session', '', [
        'expires' => time() - 3600,
        'path' => (miawtip_base_path() ?: '') . '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function miawtip_create_session(PDO $connection, int $userId, bool $remember): void
{
    $token = bin2hex(random_bytes(32));
    $hours = $remember ? 30 * 24 : 12;
    $createdAt = miawtip_now();
    $expiresAt = gmdate('Y-m-d H:i:s', time() + ($hours * 60 * 60));
    $statement = $connection->prepare(
        'INSERT INTO sessions (token_hash, user_id, expires_at, created_at) VALUES (?, ?, ?, ?)'
    );
    $statement->execute([hash('sha256', $token), $userId, $expiresAt, $createdAt]);
    miawtip_set_session_cookie($token, $remember);
}

function miawtip_safe_profile(array $user): array
{
    return [
        'id' => (int) $user['id'],
        'fullName' => $user['full_name'],
        'username' => $user['username'],
        'email' => $user['email'],
        'bio' => $user['bio'],
    ];
}

function miawtip_safe_settings(array $user): array
{
    return [
        'notifications' => (bool) $user['notifications'],
        'bank' => $user['bank'],
        'accountName' => $user['account_name'],
        'accountNumber' => $user['account_number'],
        'goalAmount' => (int) $user['goal_amount'],
        'theme' => $user['profile_theme'],
    ];
}

function miawtip_normalize_name(string $name): string
{
    return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
}

function miawtip_badges(string $name, int $donationCount, string $topName, string $firstName): array
{
    $normalized = miawtip_normalize_name($name);
    $badges = [];
    if ($normalized === $firstName && $firstName !== '') {
        $badges[] = 'Supporter Pertama';
    }
    if ($donationCount >= 3) {
        $badges[] = 'Supporter Setia';
    }
    if ($normalized === $topName && $topName !== '') {
        $badges[] = 'Top Supporter';
    }

    return $badges;
}
