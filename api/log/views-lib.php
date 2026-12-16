<?php
require_once dirname(__DIR__) . '/lib.php';


function novelneko_views_base(): string {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/api/log/view.php');
    $position = strpos($script, '/api/log/');
    return $position === false ? '' : substr($script, 0, $position);
}

function novelneko_views_catalogue(): array {
    $root = dirname(__DIR__, 2);
    $base = novelneko_views_base();
    $types = ['light-novel'=>['lightnovels','lightnovel.json'], 'web-novel'=>['webnovels','webnovel.json'], 'manga'=>['manga','manga.json']];
    $works = [];
    foreach ($types as $type => [$folder, $filename]) {
        $items = json_decode(file_get_contents($root . '/' . $folder . '/' . $filename), true, 512, JSON_THROW_ON_ERROR);
        foreach ($items as $item) {
            $slug = trim($item['link'] ?? '', '/');
            if (!preg_match('/^[\p{L}\p{N}][\p{L}\p{N}._-]*$/u', $slug) || str_contains($slug, '..')) continue;
            if (!is_file($root . '/' . $folder . '/' . $slug . '/index.html')) continue;
            $image = $item['image'] ?? '';
            if (!str_starts_with($image, $slug . '/') || str_contains($image, '..') || str_contains($image, '\\')) continue;
            $key = $type . ':' . $slug;
            $works[$key] = ['id'=>$key, 'title'=>$item['title'], 'image'=>$base . '/' . $folder . '/' . implode('/', array_map('rawurlencode', explode('/', $image))), 'link'=>$base . '/' . $folder . '/' . rawurlencode($slug) . '/', 'type'=>$type];
        }
    }
    return $works;
}

function novelneko_views_read(string $file): array {
    if (!is_file($file)) return [];
    $raw = file_get_contents($file);
    if ($raw === false) throw new RuntimeException('Lecture des vues impossible.');
    $data = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($data) || !str_starts_with(ltrim($raw), '{')) throw new RuntimeException('Format des vues invalide.');
    return $data;
}

function novelneko_views_write(string $file, array $data): void {
    $json = json_encode((object)$data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $temp = tempnam(dirname($file), '.views-');
    if ($temp === false) throw new RuntimeException('Stockage des vues indisponible.');
    try {
        if (file_put_contents($temp, $json) !== strlen($json)) throw new RuntimeException('Ecriture incomplete des vues.');
        if (!rename($temp, $file)) throw new RuntimeException('Enregistrement des vues impossible.');
    } finally {
        if (is_file($temp)) unlink($temp);
    }
}

function novelneko_views_locked(callable $callback) {
    $directory = dirname(__DIR__) . '/data';
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) throw new RuntimeException('Dossier des vues inaccessible.');
    if (!is_file($directory . '/.htaccess') && file_put_contents($directory . '/.htaccess', "Require all denied\n", LOCK_EX) === false) throw new RuntimeException('Protection du stockage impossible.');
    // A separate lock stays valid when JSON files are replaced atomically.
    $lock = fopen($directory . '/.views.lock', 'c');
    if ($lock === false) throw new RuntimeException('Verrou des vues inaccessible.');
    try {
        if (!flock($lock, LOCK_EX)) throw new RuntimeException('Verrouillage des vues impossible.');
        $file = $directory . '/views.json';
        if (!is_file($file)) novelneko_views_write($file, []);
        return $callback($file, $directory . '/view-cache.json');
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}

function novelneko_views_same_origin(): void {
    if (($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '') === 'cross-site') novelneko_json(['error'=>'Origine invalide.'], 403);
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin === '') return;
    $actual = parse_url($origin);
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
    $expected = parse_url(($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? ''));
    $port = static fn($url) => $url['port'] ?? (($url['scheme'] ?? '') === 'https' ? 443 : 80);
    if (!$actual || !$expected || strtolower($actual['host'] ?? '') !== strtolower($expected['host'] ?? '') || ($actual['scheme'] ?? '') !== $expected['scheme'] || $port($actual) !== $port($expected)) novelneko_json(['error'=>'Origine invalide.'], 403);
}

