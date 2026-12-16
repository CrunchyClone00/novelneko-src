<?php
require_once dirname(__DIR__, 2) . '/lib.php';
novelneko_start_session();
$config = novelneko_config()['discord'];

if (isset($_GET['error'])) {
    novelneko_log_auth_event('discord_authorize_error', [
        'error' => $_GET['error'],
        'description' => $_GET['error_description'] ?? '',
    ]);
    novelneko_redirect('/connexion.html?error=cancelled');
}

$code = $_GET['code'] ?? '';
$state = $_GET['state'] ?? '';
if (!$code || !$state || !hash_equals($_SESSION['discord_oauth_state'] ?? '', $state)) {
    novelneko_log_auth_event('invalid_state', [
        'has_code' => $code !== '',
        'has_state' => $state !== '',
        'has_session_state' => !empty($_SESSION['discord_oauth_state']),
    ]);
    novelneko_redirect('/connexion.html?error=session');
}
$verifier = $_SESSION['discord_pkce_verifier'] ?? '';
$returnTo = $_SESSION['discord_oauth_return'] ?? '/';
unset($_SESSION['discord_oauth_state'], $_SESSION['discord_pkce_verifier'], $_SESSION['discord_oauth_return']);

if ($verifier === '') {
    novelneko_log_auth_event('missing_pkce_verifier');
    novelneko_redirect('/connexion.html?error=session');
}
if (!function_exists('curl_init')) {
    novelneko_log_auth_event('curl_missing');
    novelneko_redirect('/connexion.html?error=discord');
}

$payload = http_build_query([
    'client_id' => $config['client_id'],
    'client_secret' => $config['client_secret'],
    'grant_type' => 'authorization_code',
    'code' => $code,
    'redirect_uri' => $config['redirect_uri'],
    'code_verifier' => $verifier,
]);
$ch = curl_init('https://discord.com/api/oauth2/token');
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => $payload,
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
    CURLOPT_TIMEOUT => 15,
]);
$tokenResponse = curl_exec($ch);
$tokenCurlError = curl_error($ch);
$tokenStatus = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);
$token = json_decode((string)$tokenResponse, true);
if ($tokenStatus < 200 || $tokenStatus >= 300 || empty($token['access_token'])) {
    novelneko_log_auth_event('token_exchange_failed', [
        'http_status' => $tokenStatus,
        'curl_error' => $tokenCurlError,
        'discord_error' => is_array($token) ? ($token['error'] ?? '') : '',
        'discord_error_description' => is_array($token) ? ($token['error_description'] ?? '') : '',
        'redirect_uri' => $config['redirect_uri'],
    ]);
    novelneko_redirect('/connexion.html?error=discord');
}

$ch = curl_init('https://discord.com/api/users/@me');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token['access_token']],
    CURLOPT_TIMEOUT => 15,
]);
$userResponse = curl_exec($ch);
$userCurlError = curl_error($ch);
$userStatus = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);
$discord = json_decode((string)$userResponse, true);
if ($userStatus < 200 || $userStatus >= 300 || empty($discord['id'])) {
    novelneko_log_auth_event('discord_profile_failed', [
        'http_status' => $userStatus,
        'curl_error' => $userCurlError,
        'discord_error' => is_array($discord) ? ($discord['message'] ?? '') : '',
    ]);
    novelneko_redirect('/connexion.html?error=discord');
}

$guildId = trim((string)($config['guild_id'] ?? ''));
$botToken = trim((string)($config['bot_token'] ?? ''));
if ($guildId !== '' && $botToken !== '') {
    $joinPayload = json_encode([
        'access_token' => $token['access_token'],
    ], JSON_UNESCAPED_SLASHES);
    $ch = curl_init('https://discord.com/api/v10/guilds/' . rawurlencode($guildId) . '/members/' . rawurlencode($discord['id']));
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => 'PUT',
        CURLOPT_POSTFIELDS => $joinPayload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bot ' . $botToken,
            'Content-Type: application/json',
        ],
        CURLOPT_TIMEOUT => 15,
    ]);
    $joinResponse = curl_exec($ch);
    $joinCurlError = curl_error($ch);
    $joinStatus = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $join = json_decode((string)$joinResponse, true);
    if ($joinStatus === 201 || $joinStatus === 204) {
        novelneko_log_auth_event('guild_join_success', [
            'discord_id' => $discord['id'],
            'status' => $joinStatus,
        ]);
    } else {
        novelneko_log_auth_event('guild_join_failed', [
            'discord_id' => $discord['id'],
            'http_status' => $joinStatus,
            'curl_error' => $joinCurlError,
            'discord_error' => is_array($join) ? ($join['message'] ?? '') : '',
            'discord_code' => is_array($join) ? ($join['code'] ?? '') : '',
        ]);
    }
} else {
    novelneko_log_auth_event('guild_join_skipped', [
        'missing_guild_id' => $guildId === '',
        'missing_bot_token' => $botToken === '',
    ]);
}

try {
    $pdo = novelneko_pdo();
    $stmt = $pdo->prepare('SELECT id FROM users WHERE discord_id = ? LIMIT 1');
    $stmt->execute([$discord['id']]);
    $existing = $stmt->fetchColumn();
    $avatar = $discord['avatar'] ?? null;
    $username = $discord['username'] ?? '';
    $displayName = $discord['global_name'] ?? $username;
    if ($existing) {
        $stmt = $pdo->prepare('UPDATE users SET username = ?, display_name = ?, avatar = ?, updated_at = NOW() WHERE id = ?');
        $stmt->execute([$username, $displayName, $avatar, $existing]);
        $_SESSION['user_id'] = (int)$existing;
    } else {
        $stmt = $pdo->prepare('INSERT INTO users (discord_id, username, display_name, avatar, created_at, updated_at) VALUES (?, ?, ?, ?, NOW(), NOW())');
        $stmt->execute([$discord['id'], $username, $displayName, $avatar]);
        $_SESSION['user_id'] = (int)$pdo->lastInsertId();
    }
} catch (Throwable $e) {
    novelneko_log_auth_event('mysql_user_upsert_failed', [
        'message' => $e->getMessage(),
    ]);
    novelneko_redirect('/connexion.html?error=discord');
}

session_regenerate_id(true);
novelneko_log_auth_event('login_success', ['discord_id' => $discord['id']]);
if (!is_string($returnTo) || !str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//')) {
    $returnTo = '/';
}
novelneko_redirect($returnTo);
