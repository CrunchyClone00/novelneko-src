<?php
function novelneko_config(): array {
    static $config = null;
    if ($config === null) {
        $config = require_once __DIR__ . '/config/bootstrap.php';
    }
    return $config;
}

function novelneko_start_session(): void {
    $config = novelneko_config();
    $session = $config['session'] ?? [];
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name($session['cookie_name'] ?? 'novelneko_session');
    $lifetime = (int)($session['lifetime'] ?? 2592000);
    if ($lifetime > 0) {
        ini_set('session.gc_maxlifetime', (string)$lifetime);
    }
    session_set_cookie_params([
        'lifetime' => $lifetime,
        'path' => '/',
        'domain' => '',
        'secure' => (bool)($session['secure'] ?? (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')),
        'httponly' => true,
        'samesite' => $session['same_site'] ?? 'Lax',
    ]);
    session_start();
}

function novelneko_pdo(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $db = novelneko_config()['db'];
    $pdo = new PDO($db['dsn'], $db['user'], $db['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}

function novelneko_json($data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function novelneko_current_user(): ?array {
    novelneko_start_session();
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    $stmt = novelneko_pdo()->prepare('SELECT id, discord_id, username, display_name, avatar, created_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id']]);
    $user = $stmt->fetch();
    return $user ?: null;
}

function novelneko_require_user(): array {
    $user = novelneko_current_user();
    if (!$user) {
        novelneko_json(['authenticated' => false, 'error' => 'Connexion requise.'], 401);
    }
    return $user;
}

function novelneko_validate_work_type(string $type): string {
    $allowed = ['lightnovel', 'webnovel', 'manga'];
    if (!in_array($type, $allowed, true)) {
        novelneko_json(['error' => 'Type d’œuvre invalide.'], 422);
    }
    return $type;
}

function novelneko_enforce_same_origin(): void {
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host === '') {
        return;
    }
    $source = $_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '';
    if ($source === '') {
        return;
    }
    $sourceHost = parse_url($source, PHP_URL_HOST) ?: '';
    if (!hash_equals(strtolower($host), strtolower($sourceHost))) {
        novelneko_json(['error' => 'Origine invalide.'], 403);
    }
}


function novelneko_public_base_url(): string {
    $config = novelneko_config();
    $redirect = $config['discord']['redirect_uri'] ?? '';
    if ($redirect !== '') {
        $parts = parse_url($redirect);
        if (!empty($parts['scheme']) && !empty($parts['host'])) {
            return $parts['scheme'] . '://' . $parts['host'];
        }
    }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host;
}

function novelneko_redirect(string $path): never {
    $base = rtrim(novelneko_public_base_url(), '/');
    header('Location: ' . $base . '/' . ltrim($path, '/'), true, 302);
    exit;
}

function novelneko_log_auth_event(string $step, array $context = []): void {
    $safe = [];
    foreach ($context as $key => $value) {
        if (preg_match('/secret|token|password|verifier|code/i', (string)$key)) {
            continue;
        }
        if (is_scalar($value) || $value === null) {
            $safe[$key] = $value;
        }
    }
    $line = json_encode([
        'time' => gmdate('c'),
        'step' => $step,
        'context' => $safe,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $dir = __DIR__ . '/log';
    if (is_dir($dir) && is_writable($dir)) {
        @file_put_contents($dir . '/oauth.log', $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }
    error_log('[NovelNeko OAuth] ' . $line);
}
