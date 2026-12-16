<?php
require_once __DIR__ . '/views-lib.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    header('Allow: POST');
    novelneko_json(['error'=>'Methode non supportee.'], 405);
}
novelneko_views_same_origin();
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') novelneko_json(['error'=>'JSON requis.'], 415);
$raw = file_get_contents('php://input', false, null, 0, 8193);
if ($raw === false || strlen($raw) > 8192) novelneko_json(['error'=>'Requete trop volumineuse.'], 413);
$input = json_decode($raw, true);
if (!is_array($input) || !is_string($input['id'] ?? null) || !is_string($input['type'] ?? null)) novelneko_json(['error'=>'Oeuvre invalide.'], 400);
try {
    $type = $input['type'];
    $id = $input['id'];
    $key = str_starts_with($id, $type . ':') ? $id : $type . ':' . $id;
    $catalogue = novelneko_views_catalogue();
    if (!isset($catalogue[$key]) || $catalogue[$key]['type'] !== $type) novelneko_json(['error'=>'Oeuvre inconnue.'], 404);
    $work = $catalogue[$key];
    $result = novelneko_views_locked(static function ($file, $_cacheFile) use ($key, $work) {
    $views = novelneko_views_read($file);
    $count = max(0, (int)($views[$key]['views'] ?? 0)) + 1;

    $views[$key] = $work + [
        'views' => $count,
        'lastViewed' => (new DateTimeImmutable(
            'now',
            new DateTimeZone('Europe/Paris')
        ))->format('Y-m-d'),
    ];

    unset($views[$key]['id']);
    novelneko_views_write($file, $views);

    return [
        'ok' => true,
        'counted' => true,
        'views' => $count,
        'retryAfter' => 0,
    ];
    });
    novelneko_json($result);
} catch (Throwable $e) {
    error_log('[NovelNeko vues] ' . $e->getMessage());
    novelneko_json(['error'=>'Comptage des vues temporairement indisponible.'], 503);
}
