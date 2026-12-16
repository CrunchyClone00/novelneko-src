<?php
require_once dirname(__DIR__, 2) . '/lib.php';
novelneko_start_session();
$config = novelneko_config()['discord'];

$returnTo = $_GET['return'] ?? '/';
if (!is_string($returnTo) || !str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//')) {
    $returnTo = '/';
}

$state = bin2hex(random_bytes(24));
$verifier = rtrim(strtr(base64_encode(random_bytes(64)), '+/', '-_'), '=');
$challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
$_SESSION['discord_oauth_state'] = $state;
$_SESSION['discord_pkce_verifier'] = $verifier;
$_SESSION['discord_oauth_return'] = $returnTo;
$scope = trim($config['scope'] ?? 'identify guilds.join');

$params = http_build_query([
    'client_id' => $config['client_id'],
    'redirect_uri' => $config['redirect_uri'],
    'response_type' => 'code',
    'scope' => $scope,
    'state' => $state,
    'code_challenge' => $challenge,
    'code_challenge_method' => 'S256',
]);
novelneko_log_auth_event('start_redirect', [
    'client_id' => $config['client_id'],
    'redirect_uri' => $config['redirect_uri'],
    'scope' => $scope,
]);
header('Location: https://discord.com/oauth2/authorize?' . $params, true, 302);
exit;
