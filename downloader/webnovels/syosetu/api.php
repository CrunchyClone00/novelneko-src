<?php
set_time_limit(0);
ini_set('memory_limit', '512M');

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

$action = $_GET['action'] ?? '';

$USER_AGENTS = [
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:109.0) Gecko/20100101 Firefox/121.0',
    'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/120.0.0.0',
    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
];

function random_ua(): string {
    global $USER_AGENTS;
    return $USER_AGENTS[array_rand($USER_AGENTS)];
}

function make_ch(string $url, array $extra_headers = []) {
    $ch = curl_init($url);
    $headers = array_merge([
        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'Accept-Language: ja,fr,en;q=0.9',
        'Accept-Encoding: gzip, deflate',
        'Connection: keep-alive',
        'DNT: 1',
    ], $extra_headers);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_USERAGENT      => random_ua(),
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_ENCODING       => '',   
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_SSL_VERIFYHOST => false,
    ]);
    return $ch;
}


function multi_fetch(array $urls): array {
    $mh = curl_multi_init();
    $handles = [];

    foreach ($urls as $key => $url) {
        $ch = make_ch($url);
        curl_multi_add_handle($mh, $ch);
        $handles[$key] = $ch;
    }

    $running = null;
    do {
        curl_multi_exec($mh, $running);
        if ($running) curl_multi_select($mh, 1.0);
    } while ($running > 0);

    $results = [];
    foreach ($handles as $key => $ch) {
        $results[$key] = curl_multi_getcontent($ch);
        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);
    }
    curl_multi_close($mh);
    return $results;
}

function extract_ncode(string $url): ?string {
    if (preg_match('/ncode\.syosetu\.com\/([a-z0-9]+)/i', $url, $m)) return strtolower($m[1]);
    return null;
}

function get_chapter_count(string $ncode): int {
    $base    = "https://ncode.syosetu.com/{$ncode}/";
    $referer = 'Referer: https://ncode.syosetu.com/';

    $ch   = make_ch($base, [$referer]);
    $html = curl_exec($ch);
    curl_close($ch);
    if (!$html) return 0;

    $last_page_url = null;

    if (preg_match(
        '/class="[^"]*c-pager__item--last[^"]*"[^>]*href="([^"]+)"/i',
        $html, $m
    )) {
        $last_page_url = $m[1];
    }
    elseif (preg_match(
        '/href="([^"]+)"[^>]*class="[^"]*c-pager__item--last[^"]*"/i',
        $html, $m
    )) {
        $last_page_url = $m[1];
    }

    $last_html = $html; 

    if ($last_page_url) {
        if (str_starts_with($last_page_url, '/')) {
            $last_page_url = 'https://ncode.syosetu.com' . $last_page_url;
        }
        $ch2       = make_ch($last_page_url, [$referer, "Referer: {$base}"]);
        $last_html = curl_exec($ch2);
        curl_close($ch2);
        if (!$last_html) $last_html = $html;
    }

    if (preg_match_all(
        '#/' . preg_quote($ncode, '#') . '/(\d+)/#',
        $last_html, $m
    )) {
        return (int) max($m[1]);
    }

    $count = preg_match_all('/<dl[^>]+class="[^"]*novel_sublist2[^"]*"/i', $html, $m2);
    return $count > 0 ? $count : 0;
}

function parse_chapter_html(string $html): array {
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xpath = new DOMXPath($dom);

    $title = '';
    foreach (['//p[@class="novel_subtitle"]', '//*[@class="novel_subtitle"]'] as $sel) {
        $nodes = $xpath->query($sel);
        if ($nodes && $nodes->length > 0) { $title = trim($nodes->item(0)->textContent); break; }
    }

    $content_node = null;
    foreach ([
        '//*[contains(@class,"js-novel-text")]',
        '//*[@id="novel_honbun"]',
        '//*[contains(@class,"novel_view")]',
    ] as $sel) {
        $nodes = $xpath->query($sel);
        if ($nodes && $nodes->length > 0) { $content_node = $nodes->item(0); break; }
    }
    if (!$content_node) return ['title' => $title, 'paragraphs' => []];

    $paras = [];
    foreach ($content_node->getElementsByTagName('p') as $p) {
        $t = trim($p->textContent);
        if (strlen($t) > 5) $paras[] = $t;
    }
    if (empty($paras)) {
        $t = trim($content_node->textContent);
        if ($t) $paras = array_filter(array_map('trim', explode("\n", $t)));
    }

    return ['title' => $title, 'paragraphs' => array_values($paras)];
}

$TRANSLATION_CACHE = [];

function translate_google_gtx(string $text): ?string {
    $url = 'https://translate.googleapis.com/translate_a/single?' . http_build_query([
        'client' => 'gtx', 'sl' => 'ja', 'tl' => 'fr',
        'dt' => 't', 'ie' => 'UTF-8', 'oe' => 'UTF-8', 'q' => $text,
    ]);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_USERAGENT      => random_ua(),
        CURLOPT_ENCODING       => '',
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $raw = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200 || !$raw) return null;

    $data = json_decode($raw, true);
    if (is_array($data) && !empty($data[0][0][0])) {
        return $data[0][0][0];
    }
    return null;
}

function translate_google_mobile(string $text): ?string {
    $url = 'https://translate.google.com/m?' . http_build_query([
        'hl' => 'fr', 'sl' => 'ja', 'tl' => 'fr', 'ie' => 'UTF-8', 'q' => $text,
    ]);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (iPhone; CPU iPhone OS 15_0 like Mac OS X) AppleWebKit/605.1.15',
        CURLOPT_ENCODING       => '',
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_FOLLOWLOCATION => true,
    ]);
    $html = curl_exec($ch);
    curl_close($ch);

    if (!$html) return null;

    if (preg_match('/<div[^>]+class="[^"]*t0[^"]*"[^>]*>(.*?)<\/div>/si', $html, $m)) {
        $t = strip_tags($m[1]);
        if ($t && $t !== $text) return html_entity_decode(trim($t), ENT_QUOTES, 'UTF-8');
    }
    return null;
}

function post_process(string $text): string {
    $text = preg_replace('/\s{2,}/', ' ', $text);
    $text = preg_replace_callback('/([.!?]\s+)([a-z])/', fn($m) => $m[1] . strtoupper($m[2]), $text);
    $text = preg_replace('/"([^"]*)"/', '« $1 »', $text);
    return trim($text);
}

function translate_text(string $text): string {
    global $TRANSLATION_CACHE;

    if (!trim($text)) return $text;
    if (strlen($text) > 5000) $text = substr($text, 0, 5000);

    $key = md5($text);
    if (isset($TRANSLATION_CACHE[$key])) return $TRANSLATION_CACHE[$key];

    $result = translate_google_gtx($text)
           ?? translate_google_mobile($text)
           ?? $text;

    $result = post_process($result);
    $TRANSLATION_CACHE[$key] = $result;
    return $result;
}


function translate_batch_parallel(array $paragraphs, int $batch_size = 20): array {
    if (empty($paragraphs)) return [];

    $results = array_fill(0, count($paragraphs), '');
    $chunks  = array_chunk(array_keys($paragraphs), $batch_size, true);

    foreach ($chunks as $chunk_keys) {
        $mh      = curl_multi_init();
        $handles = [];

        foreach ($chunk_keys as $idx) {
            $text = $paragraphs[$idx];
            if (!trim($text)) { $results[$idx] = $text; continue; }

            $url = 'https://translate.googleapis.com/translate_a/single?' . http_build_query([
                'client' => 'gtx', 'sl' => 'ja', 'tl' => 'fr',
                'dt' => 't', 'ie' => 'UTF-8', 'oe' => 'UTF-8', 'q' => substr($text, 0, 5000),
            ]);
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => 8,
                CURLOPT_USERAGENT      => random_ua(),
                CURLOPT_ENCODING       => '',
                CURLOPT_SSL_VERIFYPEER => false,
            ]);
            curl_multi_add_handle($mh, $ch);
            $handles[$idx] = ['ch' => $ch, 'orig' => $text];
        }

        $running = null;
        do {
            curl_multi_exec($mh, $running);
            if ($running) curl_multi_select($mh, 1.0);
        } while ($running > 0);

        foreach ($handles as $idx => $info) {
            $raw  = curl_multi_getcontent($info['ch']);
            $code = curl_getinfo($info['ch'], CURLINFO_HTTP_CODE);
            curl_multi_remove_handle($mh, $info['ch']);
            curl_close($info['ch']);

            if ($code === 200 && $raw) {
                $data = json_decode($raw, true);
                if (!empty($data[0][0][0]) && $data[0][0][0] !== $info['orig']) {
                    $results[$idx] = post_process($data[0][0][0]);
                    continue;
                }
            }
            $results[$idx] = translate_text($info['orig']);
        }
        curl_multi_close($mh);

        usleep(100000); 
    }

    return $results;
}

if ($action === 'detect') {
    header('Content-Type: application/json');
    $body  = json_decode(file_get_contents('php://input'), true);
    $url   = $body['url'] ?? '';
    $ncode = extract_ncode($url);

    if (!$ncode) { http_response_code(400); echo json_encode(['error' => 'URL Syosetu invalide']); exit; }

    $count = get_chapter_count($ncode);
    echo json_encode(['chapters' => $count, 'ncode' => $ncode]);
    exit;
}

if ($action === 'estimate') {
    header('Content-Type: application/json');
    $body  = json_decode(file_get_contents('php://input'), true);
    $count = max(1, (int)($body['chapters'] ?? 1));
    $translate = (bool)($body['translate'] ?? false);
    $mb = round(($count * ($translate ? 20 : 10) * 1024 / 1048576) * 1.1, 2);
    echo json_encode(['size_mb' => $mb]);
    exit;
}

if ($action === 'download') {
    $body      = json_decode(file_get_contents('php://input'), true);
    $url       = $body['url']       ?? '';
    $start     = (int)($body['start']     ?? 1);
    $end       = (int)($body['end']       ?? 10);
    $translate = (bool)($body['translate'] ?? false);
    $filename  = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $body['filename'] ?? 'syosetu.zip');
    if (!str_ends_with($filename, '.zip')) $filename .= '.zip';

    $ncode = extract_ncode($url);
    if (!$ncode) {
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['error' => 'URL Syosetu invalide']);
        exit;
    }

    $all_chapters = range($start, $end);
    $batch_size   = 8;   
    $tmp_zip      = tempnam(sys_get_temp_dir(), 'syo_') . '.zip';

    $zip = new ZipArchive();
    if ($zip->open($tmp_zip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        header('Content-Type: application/json');
        http_response_code(500);
        echo json_encode(['error' => 'Impossible de créer le ZIP']);
        exit;
    }

    foreach (array_chunk($all_chapters, $batch_size) as $batch) {
        $urls = [];
        foreach ($batch as $ch) {
            $urls[$ch] = "https://ncode.syosetu.com/{$ncode}/{$ch}/";
        }

        $pages = multi_fetch($urls);

        foreach ($batch as $ch) {
            $html = $pages[$ch] ?? '';
            if (!$html) continue;

            $parsed = parse_chapter_html($html);
            $paras  = $parsed['paragraphs'];
            $title  = $parsed['title'] ?: "Chapitre {$ch}";

            if (empty($paras)) continue;

            $orig_content  = $title . "\n" . str_repeat('=', 50) . "\n\n";
            $orig_content .= implode("\n\n", $paras);
            $zip->addFromString('original/chapitre_' . str_pad($ch, 3, '0', STR_PAD_LEFT) . '.txt', $orig_content);

            if ($translate) {
                $translated = translate_batch_parallel($paras);
                $tr_content  = $title . " [FR]\n" . str_repeat('=', 50) . "\n\n";
                $tr_content .= implode("\n\n", $translated);
                $zip->addFromString('traduit/chapitre_' . str_pad($ch, 3, '0', STR_PAD_LEFT) . '_fr.txt', $tr_content);
            }
        }

        usleep(150000); 
    }

    $zip->close();

    if (!file_exists($tmp_zip) || filesize($tmp_zip) === 0) {
        header('Content-Type: application/json');
        http_response_code(500);
        echo json_encode(['error' => 'ZIP vide ou introuvable']);
        exit;
    }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . filesize($tmp_zip));
    header('Cache-Control: no-cache');
    readfile($tmp_zip);
    unlink($tmp_zip);
    exit;
}

if ($action === 'health') {
    header('Content-Type: application/json');
    echo json_encode([
        'status'       => 'ok',
        'curl_multi'   => function_exists('curl_multi_init'),
        'zip'          => class_exists('ZipArchive'),
        'memory_limit' => ini_get('memory_limit'),
    ]);
    exit;
}

header('Content-Type: application/json');
http_response_code(404);
echo json_encode(['error' => 'Action inconnue']);