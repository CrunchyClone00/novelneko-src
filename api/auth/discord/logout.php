<?php
require_once dirname(__DIR__, 2) . '/lib.php';
novelneko_start_session();
$returnTo = $_GET['return'] ?? '/';
if (!is_string($returnTo) || !str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//')) {
    $returnTo = '/';
}
$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();
novelneko_redirect($returnTo);