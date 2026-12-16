<?php
require_once dirname(__DIR__) . '/lib.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    novelneko_json(['error' => 'Methode non supportee.'], 405);
}
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    novelneko_json(['error' => 'JSON invalide.'], 400);
}
$config = novelneko_config();
$webhook = $config['webhooks']['connection_log'] ?? '';
if ($webhook === '') {
    novelneko_json(['ok' => false, 'disabled' => true]);
}
$os = substr(trim((string)($input['os'] ?? 'Inconnu')), 0, 80);
$browser = substr(trim((string)($input['browser'] ?? 'Inconnu')), 0, 80);
$language = substr(trim((string)($input['language'] ?? 'Inconnue')), 0, 40);
$ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? 'IP inconnue';
if (str_contains($ip, ',')) {
    $ip = trim(explode(',', $ip)[0]);
}
$now = new DateTimeImmutable('now', new DateTimeZone('Europe/Paris'));
$message = "Connection d'un utilisateur sur **NovelNeko**\n\n"
    . '**Date** : ' . $now->format('d/m/Y') . "\n"
    . '**Heure** : ' . $now->format('H:i:s') . "\n"
    . '**Systeme** : ' . $os . "\n"
    . '**Navigateur** : ' . $browser . "\n"
    . '**Langue** : ' . $language . "\n"
    . '**Adresse IP** : ' . $ip . "\n";
$ch = curl_init($webhook);
curl_setopt_array($ch, [
    CURLOPT_POST => true,
    CURLOPT_POSTFIELDS => json_encode(['content' => $message], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
    CURLOPT_TIMEOUT => 5,
]);
curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
curl_close($ch);
novelneko_json(['ok' => $status >= 200 && $status < 300]);

