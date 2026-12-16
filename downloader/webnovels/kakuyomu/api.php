<?php
/**
 * KakuyomuFR — api.php
 * Scraping + traduction pour kakuyomu.jp
 * Adapté du script Python KakuyomuWebnovelDownloader
 */

set_time_limit(0);
ini_set('memory_limit', '512M');

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

$action = $_GET['action'] ?? '';

/* ══════════════════════════════════════════════
   USER AGENTS
══════════════════════════════════════════════ */
$USER_AGENTS = [
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
    'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:109.0) Gecko/20100101 Firefox/121.0',
    'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 Chrome/120.0.0.0',
    'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/120.0.0.0 Safari/537.36',
    'Mozilla/5.0 (iPhone; CPU iPhone OS 15_0 like Mac OS X) AppleWebKit/605.1.15',
];

function random_ua(): string {
    global $USER_AGENTS;
    return $USER_AGENTS[array_rand($USER_AGENTS)];
}

/* ══════════════════════════════════════════════
   CURL HELPERS
══════════════════════════════════════════════ */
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
    $mh      = curl_multi_init();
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

/* ══════════════════════════════════════════════
   KAKUYOMU — LISTE DES ÉPISODES
   Extrait depuis __NEXT_DATA__ (Apollo State)
   Reproduit la logique Python get_episode_list_from_api()
══════════════════════════════════════════════ */
function get_episode_list(string $work_id): array {
    $url = "https://kakuyomu.jp/works/{$work_id}";
    $ch  = make_ch($url, ["Referer: https://kakuyomu.jp/"]);
    $html = curl_exec($ch);
    curl_close($ch);

    if (!$html) return [];

    // Extraire __NEXT_DATA__
    if (!preg_match('/<script[^>]+id="__NEXT_DATA__"[^>]*>(.*?)<\/script>/si', $html, $m)) {
        return [];
    }

    $data = json_decode($m[1], true);
    if (!$data) return [];

    $apollo = $data['props']['pageProps']['__APOLLO_STATE__'] ?? [];
    if (!$apollo) return [];

    $episodes = [];
    $chapters  = []; // résumé des parties

    foreach ($apollo as $key => $value) {
        if (!str_starts_with($key, 'TableOfContentsChapter:')) continue;

        // Titre de la partie
        $chapter_data  = $value['chapter'] ?? null;
        $chapter_title = (is_array($chapter_data) && isset($chapter_data['title']))
            ? $chapter_data['title']
            : 'Partie principale';

        $episode_refs = $value['episodeUnions'] ?? [];
        $count = 0;

        foreach ($episode_refs as $ref) {
            $episode_ref = $ref['__ref'] ?? '';
            if (!str_starts_with($episode_ref, 'Episode:')) continue;

            $episode_id   = substr($episode_ref, strlen('Episode:'));
            $episode_data = $apollo[$episode_ref] ?? [];
            $episode_title = $episode_data['title'] ?? 'Sans titre';

            $episodes[] = [
                'id'      => $episode_id,
                'title'   => $episode_title,
                'url'     => "https://kakuyomu.jp/works/{$work_id}/episodes/{$episode_id}",
                'chapter' => $chapter_title,
            ];
            $count++;
        }

        if ($count > 0) {
            $chapters[] = ['title' => $chapter_title, 'count' => $count];
        }
    }

    return ['episodes' => $episodes, 'chapters' => $chapters];
}

/* ══════════════════════════════════════════════
   KAKUYOMU — CONTENU D'UN ÉPISODE
   Reproduit extract_chapter_content() du Python
══════════════════════════════════════════════ */
function parse_episode_html(string $html): array {
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xpath = new DOMXPath($dom);

    // Titre de l'épisode (.widget-episodeTitle)
    $title = '';
    foreach ([
        '//*[contains(@class,"widget-episodeTitle")]',
        '//*[contains(@class,"episodeTitle")]',
    ] as $sel) {
        $nodes = $xpath->query($sel);
        if ($nodes && $nodes->length > 0) {
            $title = trim($nodes->item(0)->textContent);
            break;
        }
    }

    // Contenu de l'épisode (.widget-episodeBody)
    $content_node = null;
    foreach ([
        '//*[contains(@class,"widget-episodeBody")]',
        '//*[contains(@class,"widget-episode-inner")]',
        '//*[contains(@class,"js-episode-body")]',
        '//*[@id="contentMain-text"]',
    ] as $sel) {
        $nodes = $xpath->query($sel);
        if ($nodes && $nodes->length > 0) {
            $content_node = $nodes->item(0);
            break;
        }
    }

    if (!$content_node) return ['title' => $title, 'paragraphs' => []];

    $paras = [];
    foreach ($content_node->getElementsByTagName('p') as $p) {
        $t = preg_replace('/\s+/', ' ', trim($p->textContent));
        if (strlen($t) > 3) $paras[] = $t;
    }

    if (empty($paras)) {
        $t = trim($content_node->textContent);
        if ($t) $paras = array_values(array_filter(array_map('trim', explode("\n", $t))));
    }

    return ['title' => $title, 'paragraphs' => array_values($paras)];
}

/* ══════════════════════════════════════════════
   TRADUCTION
══════════════════════════════════════════════ */
$TRANSLATION_CACHE = [];

function translate_google_gtx(string $text): ?string {
    $url = 'https://translate.googleapis.com/translate_a/single?' . http_build_query([
        'client' => 'gtx', 'sl' => 'ja', 'tl' => 'fr',
        'dt' => 't', 'ie' => 'UTF-8', 'oe' => 'UTF-8',
        'q'  => substr($text, 0, 5000),
    ]);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 6,
        CURLOPT_USERAGENT      => random_ua(),
        CURLOPT_ENCODING       => '',
        CURLOPT_SSL_VERIFYPEER => false,
    ]);
    $raw  = curl_exec($ch);
    $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($code !== 200 || !$raw) return null;

    $data = json_decode($raw, true);
    if (!empty($data[0][0][0])) return $data[0][0][0];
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

    $key = md5($text);
    if (isset($TRANSLATION_CACHE[$key])) return $TRANSLATION_CACHE[$key];

    $result = translate_google_gtx($text)
           ?? translate_google_mobile($text)
           ?? $text;

    $result = post_process($result);
    $TRANSLATION_CACHE[$key] = $result;
    return $result;
}

/**
 * Traduction batch parallèle (reproduit translate_batch_ultra_fast du Python)
 * $turbo = true → 50 connexions simultanées (mode Turbo)
 */
function translate_batch_parallel(array $paragraphs, bool $turbo = false): array {
    if (empty($paragraphs)) return [];

    $batch_size = $turbo ? 50 : 30;
    $results    = array_fill(0, count($paragraphs), '');
    $chunks     = array_chunk(array_keys($paragraphs), $batch_size, true);

    foreach ($chunks as $chunk_keys) {
        $mh      = curl_multi_init();
        $handles = [];

        foreach ($chunk_keys as $idx) {
            $text = $paragraphs[$idx];
            if (!trim($text)) { $results[$idx] = $text; continue; }

            $url = 'https://translate.googleapis.com/translate_a/single?' . http_build_query([
                'client' => 'gtx', 'sl' => 'ja', 'tl' => 'fr',
                'dt' => 't', 'ie' => 'UTF-8', 'oe' => 'UTF-8',
                'q'  => substr($text, 0, 5000),
            ]);
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $turbo ? 5 : 8,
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
            // Fallback séquentiel
            $results[$idx] = translate_text($info['orig']);
        }
        curl_multi_close($mh);

        usleep($turbo ? 20000 : 100000);
    }

    return $results;
}

/* ══════════════════════════════════════════════
   ACTION : detect
   Retourne le nombre total d'épisodes + résumé des parties
══════════════════════════════════════════════ */
if ($action === 'detect') {
    header('Content-Type: application/json');
    $body    = json_decode(file_get_contents('php://input'), true);
    $work_id = trim($body['work_id'] ?? '');

    if (!$work_id || !preg_match('/^\d+$/', $work_id)) {
        http_response_code(400);
        echo json_encode(['error' => 'Work ID invalide (chiffres uniquement)']);
        exit;
    }

    $result = get_episode_list($work_id);
    if (empty($result['episodes'])) {
        http_response_code(404);
        echo json_encode(['error' => 'Aucun épisode trouvé — work_id incorrect ou œuvre privée']);
        exit;
    }

    echo json_encode([
        'total'    => count($result['episodes']),
        'parts'    => count($result['chapters']),
        'chapters' => $result['chapters'],
    ]);
    exit;
}

/* ══════════════════════════════════════════════
   ACTION : estimate
══════════════════════════════════════════════ */
if ($action === 'estimate') {
    header('Content-Type: application/json');
    $body      = json_decode(file_get_contents('php://input'), true);
    $count     = max(1, (int)($body['episodes'] ?? 1));
    $translate = (bool)($body['translate'] ?? false);
    $mb = round(($count * ($translate ? 22 : 10) * 1024 / 1048576) * 1.1, 2);
    echo json_encode(['size_mb' => $mb]);
    exit;
}

/* ══════════════════════════════════════════════
   ACTION : download
   Scrape les épisodes, traduit si demandé, renvoie un ZIP
══════════════════════════════════════════════ */
if ($action === 'download') {
    $body      = json_decode(file_get_contents('php://input'), true);
    $work_id   = trim($body['work_id']  ?? '');
    $start     = (int)($body['start']     ?? 1);
    $end       = (int)($body['end']       ?? 5);
    $translate = (bool)($body['translate'] ?? false);
    $turbo     = (bool)($body['turbo']     ?? false);
    $filename  = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $body['filename'] ?? 'kakuyomu.zip');
    if (!str_ends_with($filename, '.zip')) $filename .= '.zip';

    if (!$work_id || !preg_match('/^\d+$/', $work_id)) {
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['error' => 'Work ID invalide']);
        exit;
    }

    // Récupération de la liste des épisodes
    $result   = get_episode_list($work_id);
    $episodes = $result['episodes'] ?? [];

    if (empty($episodes)) {
        header('Content-Type: application/json');
        http_response_code(404);
        echo json_encode(['error' => 'Aucun épisode trouvé']);
        exit;
    }

    // Clamp sur la plage demandée
    $start = max(1, $start);
    $end   = min($end, count($episodes));
    if ($start > $end) {
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['error' => 'Plage invalide']);
        exit;
    }

    $selected = array_slice($episodes, $start - 1, $end - $start + 1);

    // Création du ZIP
    $tmp_zip = tempnam(sys_get_temp_dir(), 'kak_') . '.zip';
    $zip = new ZipArchive();
    if ($zip->open($tmp_zip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        header('Content-Type: application/json');
        http_response_code(500);
        echo json_encode(['error' => 'Impossible de créer le ZIP']);
        exit;
    }

    $batch_size = $turbo ? 12 : 6;

    foreach (array_chunk($selected, $batch_size, true) as $batch) {
        $urls = [];
        foreach ($batch as $offset => $ep) {
            $urls[$offset] = $ep['url'];
        }

        $pages = multi_fetch($urls);

        foreach ($batch as $offset => $ep) {
            $html = $pages[$offset] ?? '';
            if (!$html) continue;

            $parsed  = parse_episode_html($html);
            $paras   = $parsed['paragraphs'];
            $ep_title = $parsed['title'] ?: $ep['title'];
            $ep_num  = $start + $offset;

            if (empty($paras)) continue;

            // Fichier original (japonais)
            $orig  = "Partie : {$ep['chapter']}\n";
            $orig .= "Épisode {$ep_num} : {$ep_title}\n";
            $orig .= str_repeat('=', 50) . "\n\n";
            $orig .= implode("\n\n", $paras);
            $zip->addFromString(
                'original/episode_' . str_pad($ep_num, 3, '0', STR_PAD_LEFT) . '.txt',
                $orig
            );

            // Fichier traduit (français)
            if ($translate) {
                $translated = translate_batch_parallel($paras, $turbo);

                $tr  = "Partie : {$ep['chapter']}\n";
                $tr .= "Épisode {$ep_num} : {$ep_title} [FR]\n";
                $tr .= str_repeat('=', 50) . "\n\n";
                $tr .= implode("\n\n", $translated);
                $zip->addFromString(
                    'traduit/episode_' . str_pad($ep_num, 3, '0', STR_PAD_LEFT) . '_fr.txt',
                    $tr
                );
            }
        }

        usleep($turbo ? 80000 : 200000);
    }

    // Ajouter un fichier de métadonnées
    $meta  = "KakuyomuFR — Métadonnées\n";
    $meta .= str_repeat('=', 40) . "\n";
    $meta .= "Work ID   : {$work_id}\n";
    $meta .= "Épisodes  : {$start} à {$end} (" . count($selected) . " total)\n";
    $meta .= "Traduction: " . ($translate ? 'Oui' . ($turbo ? ' (Turbo)' : '') : 'Non') . "\n";
    $meta .= "Généré le : " . date('Y-m-d H:i:s') . "\n";
    $zip->addFromString('README.txt', $meta);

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

/* ══════════════════════════════════════════════
   ACTION : health
══════════════════════════════════════════════ */
if ($action === 'health') {
    header('Content-Type: application/json');
    echo json_encode([
        'status'       => 'ok',
        'curl_multi'   => function_exists('curl_multi_init'),
        'zip'          => class_exists('ZipArchive'),
        'memory_limit' => ini_get('memory_limit'),
        'php_version'  => PHP_VERSION,
    ]);
    exit;
}

/* ── 404 ── */
header('Content-Type: application/json');
http_response_code(404);
echo json_encode(['error' => 'Action inconnue']);