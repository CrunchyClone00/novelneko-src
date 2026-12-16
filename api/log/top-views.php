<?php
require_once __DIR__ . '/views-lib.php';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    header('Allow: GET');
    novelneko_json(['error'=>'Methode non supportee.'], 405);
}
try {
    $catalogue = novelneko_views_catalogue();
    $items = novelneko_views_locked(static function ($file) use ($catalogue) {
        $items = [];
        foreach (novelneko_views_read($file) as $key => $entry) {
            if (!isset($catalogue[$key]) || !is_array($entry) || (int)($entry['views'] ?? 0) < 1) continue;
            $items[] = $catalogue[$key] + ['views'=>(int)$entry['views'], 'lastViewed'=>$entry['lastViewed'] ?? null];
        }
        usort($items, static fn($a,$b) => ($b['views'] <=> $a['views']) ?: strcmp($a['id'],$b['id']));
        return array_slice($items, 0, 10);
    });
    novelneko_json(['items'=>$items]);
} catch (Throwable $e) {
    error_log('[NovelNeko top vues] ' . $e->getMessage());
    novelneko_json(['error'=>'Classement temporairement indisponible.'], 503);
}
