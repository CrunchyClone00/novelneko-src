<?php
require_once dirname(__DIR__) . '/lib.php';
$user = novelneko_current_user();
if (!$user) {
    novelneko_json(['authenticated' => false]);
}
$avatarUrl = null;
if (!empty($user['avatar'])) {
    $avatarUrl = 'https://cdn.discordapp.com/avatars/' . rawurlencode($user['discord_id']) . '/' . rawurlencode($user['avatar']) . '.png?size=128';
}
$progressCount = 0;
try {
    $stmt = novelneko_pdo()->prepare('SELECT COUNT(*) FROM reading_progress WHERE user_id = ?');
    $stmt->execute([(int)$user['id']]);
    $progressCount = (int)$stmt->fetchColumn();
} catch (Throwable $e) {
    $progressCount = 0;
}
novelneko_json([
    'authenticated' => true,
    'user' => [
        'id' => (int)$user['id'],
        'username' => $user['username'],
        'display_name' => $user['display_name'],
        'avatar_url' => $avatarUrl,
        'created_at' => $user['created_at'] ?? null,
        'progress_count' => $progressCount,
    ],
]);
