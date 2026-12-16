<?php
set_time_limit(0);
ini_set('memory_limit', '512M');

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit(0);

$api_action = $_GET['action'] ?? '';


function extract_novel_id($url) {
    if (preg_match('/\/novel\/([^\/\?#]+)/', $url, $m)) return $m[1];
    return null;
}

/**
 * Pool de User-Agents réalistes pour réduire la "signature" identique
 * de toutes les requêtes (un même UA sur 667 requêtes = signal fort pour un WAF).
 */
function random_user_agent(): string {
    static $agents = [
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36',
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:127.0) Gecko/20100101 Firefox/127.0',
        'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15',
    ];
    return $agents[array_rand($agents)];
}

/**
 * Crée un handle cURL avec un jeu de headers qui imite un vrai navigateur
 * (Chrome envoie systématiquement les headers sec-ch-ua / sec-fetch-*,
 * leur absence est l'un des signaux les plus simples à détecter pour un WAF/Cloudflare).
 */
function make_curl_handle($url, ?string $referer = null) {
    $ua = random_user_agent();
    $is_chrome = str_contains($ua, 'Chrome') && !str_contains($ua, 'Firefox');

    $headers = [
        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,*/*;q=0.8',
        'Accept-Language: fr-FR,fr;q=0.9,en-US;q=0.8,en;q=0.7',
        'Cache-Control: no-cache',
        'Pragma: no-cache',
        'Upgrade-Insecure-Requests: 1',
        'Connection: keep-alive',
    ];

    if ($is_chrome) {
        $headers[] = 'sec-ch-ua: "Chromium";v="126", "Google Chrome";v="126", "Not.A/Brand";v="24"';
        $headers[] = 'sec-ch-ua-mobile: ?0';
        $headers[] = 'sec-ch-ua-platform: "Windows"';
        $headers[] = 'sec-fetch-dest: document';
        $headers[] = 'sec-fetch-mode: navigate';
        $headers[] = 'sec-fetch-site: ' . ($referer ? 'same-origin' : 'none');
        $headers[] = 'sec-fetch-user: ?1';
    }

    if ($referer) {
        $headers[] = 'Referer: ' . $referer;
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 5,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_USERAGENT      => $ua,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_ENCODING       => '',
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_COOKIEJAR      => sys_get_temp_dir() . '/nf_cookies.txt',
        CURLOPT_COOKIEFILE     => sys_get_temp_dir() . '/nf_cookies.txt',
    ]);
    return $ch;
}

/**
 * Convertit le HTML d'un noeud en texte, en respectant les sauts de paragraphe
 * même si le site n'utilise pas de balises <p> (cas fréquent sur les sites Next.js
 * qui mettent tout le chapitre dans un seul <div> avec des <br>).
 */
function node_html_to_paragraphs(DOMDocument $dom, DOMNode $node): array {
    $html = $dom->saveHTML($node);
    if ($html === false || $html === '') return [];

    // Supprime scripts/styles résiduels
    $html = preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is', ' ', $html);

    // Transforme les sauts de ligne HTML en vrais sauts de ligne AVANT de retirer les balises
    $html = preg_replace('#<br\s*/?>#i', "\n", $html);
    $html = preg_replace('#</(p|div|li|h[1-6]|blockquote|tr)>#i', "\n\n", $html);
    $html = preg_replace('#<(p|div|li|h[1-6]|blockquote|tr)[^>]*>#i', '', $html);

    // Retire toutes les balises restantes
    $text = strip_tags($html);
    $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

    // Normalise les espaces sans détruire les sauts de paragraphe
    $lines = preg_split('/\n{1,}/', $text);
    $paras = [];
    foreach ($lines as $line) {
        $line = trim(preg_replace('/[ \t\x{00A0}]+/u', ' ', $line));
        if (mb_strlen($line) > 2) $paras[] = $line;
    }

    // Fusionne les doublons consécutifs éventuels (résidus de balises imbriquées)
    $result = [];
    foreach ($paras as $p) {
        if (empty($result) || end($result) !== $p) $result[] = $p;
    }
    return $result;
}

/**
 * Choisit le meilleur noeud "conteneur de contenu" de façon générique :
 * on retire d'abord tout ce qui est clairement du bruit (nav, header, footer,
 * script, style, aside, formulaires, boutons de partage...), puis on prend le
 * noeud restant qui contient le plus de texte.
 */
function find_content_node(DOMDocument $dom, DOMXPath $xpath): ?DOMNode {
    // 1. Sélecteurs spécifiques connus (rapide, prioritaire si présents)
    $known_selectors = [
        '//*[contains(concat(" ", normalize-space(@class), " "), " reading-content ")]',
        '//*[@id="chapter-content"]',
        '//*[contains(concat(" ", normalize-space(@class), " "), " chapter-content ")]',
        '//*[contains(concat(" ", normalize-space(@class), " "), " prose ")]',
        '//article',
        '//main',
    ];
    foreach ($known_selectors as $sel) {
        $nodes = $xpath->query($sel);
        if ($nodes && $nodes->length > 0) {
            // Prend le plus long si plusieurs matches
            $best = null; $bestLen = 0;
            foreach ($nodes as $n) {
                $len = mb_strlen(trim($n->textContent));
                if ($len > $bestLen) { $bestLen = $len; $best = $n; }
            }
            if ($best && $bestLen > 200) return $best;
        }
    }

    // 2. Nettoyage du bruit avant heuristique générique
    $junk_selectors = [
        '//script', '//style', '//noscript', '//nav', '//header', '//footer',
        '//aside', '//form', '//*[contains(@class,"comment")]',
        '//*[contains(@class,"advert")]', '//*[contains(@class,"share")]',
        '//*[contains(@class,"sidebar")]', '//*[contains(@class,"menu")]',
        '//*[contains(@class,"nav")]',
    ];
    foreach ($junk_selectors as $sel) {
        $nodes = $xpath->query($sel);
        if (!$nodes) continue;
        foreach ($nodes as $n) {
            if ($n->parentNode) $n->parentNode->removeChild($n);
        }
    }

    // 3. Heuristique : le div/section contenant le plus de texte "dense"
    // (on ignore html/body eux-mêmes pour éviter de tout ramasser en vrac)
    $candidates = $xpath->query('//div | //section | //main | //article');
    $best = null; $bestScore = 0;
    if ($candidates) {
        foreach ($candidates as $n) {
            $len = mb_strlen(trim($n->textContent));
            // Score = longueur du texte, pénalisé si beaucoup de liens (menus/listes)
            $linkLen = 0;
            foreach ($n->getElementsByTagName('a') as $a) {
                $linkLen += mb_strlen(trim($a->textContent));
            }
            $density = $len > 0 ? 1 - ($linkLen / $len) : 0;
            $score = $len * max($density, 0.3);
            if ($score > $bestScore) { $bestScore = $score; $best = $n; }
        }
    }
    if ($best && mb_strlen(trim($best->textContent)) > 200) return $best;

    // 4. Dernier recours : body
    $body = $dom->getElementsByTagName('body');
    return $body->length > 0 ? $body->item(0) : null;
}

function parse_chapter($html, array &$debug = null) {
    if (!$html) {
        if ($debug !== null) $debug['reason'] = 'html_vide';
        return ['title' => '', 'content' => ''];
    }

    libxml_use_internal_errors(true);
    $dom = new DOMDocument();
    $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
    $xpath = new DOMXPath($dom);
    libxml_clear_errors();

    $title = '';
    $title_selectors = [
        '//h1[contains(@class,"chapter-title")]',
        '//h1[contains(@class,"title")]',
        '//h1',
        '//*[contains(@class,"chapter-title")]',
        '//*[contains(@class,"chapter-name")]',
    ];
    foreach ($title_selectors as $sel) {
        $nodes = $xpath->query($sel);
        if ($nodes && $nodes->length > 0) {
            $t = trim($nodes->item(0)->textContent);
            if ($t !== '') { $title = $t; break; }
        }
    }

    $content_node = find_content_node($dom, $xpath);
    if (!$content_node) {
        if ($debug !== null) $debug['reason'] = 'aucun_conteneur_trouve';
        return ['title' => $title, 'content' => ''];
    }

    $paras = node_html_to_paragraphs($dom, $content_node);

    if ($debug !== null) {
        $debug['title_found']    = $title !== '';
        $debug['content_length'] = mb_strlen(trim($content_node->textContent));
        $debug['paragraphs']     = count($paras);
    }

    return ['title' => $title, 'content' => implode("\n\n", $paras)];
}

/**
 * Détecte si le HTML reçu est une page de challenge / blocage anti-bot
 * (Cloudflare "Just a moment", captcha, page d'erreur générique très courte...)
 * plutôt qu'une vraie page de chapitre.
 */
function looks_like_block_page(string $html, int $http_code): bool {
    if ($http_code === 403 || $http_code === 429 || $http_code === 503) return true;
    if ($html === '') return true;
    if (strlen($html) < 3000) {
        $needles = ['Just a moment', 'Checking your browser', 'cf-browser-verification',
                    'Attention Required', 'captcha', 'Access denied', 'cloudflare'];
        foreach ($needles as $n) {
            if (stripos($html, $n) !== false) return true;
        }
    }
    return false;
}

/**
 * Scrape un chapitre avec retry : si la première tentative échoue (bloquée
 * ou vide), on retente jusqu'à $max_retries fois avec un backoff croissant.
 * C'est essentiel car un WAF peut bloquer une requête sur cinq de façon
 * aléatoire plutôt que systématiquement.
 */
function scrape_chapter_with_retry(string $url, string $referer, int $max_retries = 3): array {
    $attempt = 0;
    $last = ['title' => '', 'content' => '', '_http_code' => 0, '_curl_error' => '', '_debug' => []];

    while ($attempt <= $max_retries) {
        if ($attempt > 0) {
            // Backoff progressif : 1s, 2s, 4s... pour laisser retomber un éventuel rate-limit
            usleep((int) (pow(2, $attempt - 1) * 1000000));
        }

        $ch = make_curl_handle($url, $referer);
        $html      = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error     = curl_error($ch);
        curl_close($ch);

        if ($error === '' && $html !== false && !looks_like_block_page($html, $http_code)) {
            $debug = [];
            $parsed = parse_chapter($html, $debug);
            if (!empty($parsed['content'])) {
                $parsed['_http_code']  = $http_code;
                $parsed['_curl_error'] = $error;
                $parsed['_debug']      = $debug;
                $parsed['_attempts']   = $attempt + 1;
                return $parsed;
            }
        }

        $last = [
            'title' => '', 'content' => '',
            '_http_code'  => $http_code,
            '_curl_error' => $error,
            '_debug'      => ['reason' => 'echec_ou_bloque', 'html_len' => strlen($html ?: '')],
            '_attempts'   => $attempt + 1,
        ];
        $attempt++;
    }

    return $last;
}

function scrape_batch(string $novel_id, array $chapter_nums): array {
    $referer = "https://novelfrance.fr/novel/{$novel_id}/";
    $results = [];

    // Séquentiel + retry au lieu de curl_multi en parallèle : moins de requêtes
    // simultanées depuis la même IP = signal beaucoup plus faible pour un WAF.
    foreach ($chapter_nums as $ch) {
        $url = "https://novelfrance.fr/novel/{$novel_id}/chapter-{$ch}";
        $results[$ch] = scrape_chapter_with_retry($url, $referer);

        // Petite pause aléatoire entre chaque chapitre pour ne pas avoir un
        // pattern de timing parfaitement régulier (autre signal de bot).
        usleep(random_int(150000, 400000));
    }

    return $results;
}

if ($api_action === 'detect-chapters') {
    header('Content-Type: application/json');
    $data     = json_decode(file_get_contents('php://input'), true);
    $url      = $data['url'] ?? '';
    $novel_id = extract_novel_id($url);

    if (!$novel_id) { http_response_code(400); echo json_encode(['error' => 'URL invalide']); exit; }

    $ch       = make_curl_handle("https://novelfrance.fr/novel/{$novel_id}/");
    $html     = curl_exec($ch);
    curl_close($ch);

    $count = 0;
    if ($html && preg_match_all('/chapter-(\d+)/', $html, $m)) {
        $count = max(array_map('intval', $m[1]));
    }

    echo json_encode(['chapters' => $count ?: 666, 'novelId' => $novel_id]);
    exit;
}

if ($api_action === 'estimate-size') {
    header('Content-Type: application/json');
    $data  = json_decode(file_get_contents('php://input'), true);
    $count = max(1, (int)($data['chapters'] ?? 1));
    $mb    = round(($count * 15 * 1024 / 1048576) * 1.1, 2);
    echo json_encode(['size_mb' => $mb]);
    exit;
}

// Endpoint de debug pour un seul chapitre.
// Renvoie le code HTTP, une erreur curl éventuelle, un extrait du HTML brut,
// et le résultat du parsing (titre/nb paragraphes) — pour diagnostiquer
// rapidement pourquoi un chapitre donné échoue.
if ($api_action === 'debug-chapter') {
    header('Content-Type: application/json');
    $data     = json_decode(file_get_contents('php://input'), true);
    $url      = $data['url'] ?? '';
    $chapter  = (int)($data['chapter'] ?? 1);
    $novel_id = extract_novel_id($url);

    if (!$novel_id) { http_response_code(400); echo json_encode(['error' => 'URL invalide']); exit; }

    $target  = "https://novelfrance.fr/novel/{$novel_id}/chapter-{$chapter}";
    $referer = "https://novelfrance.fr/novel/{$novel_id}/";
    $ch = make_curl_handle($target, $referer);
    $html = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    $debug = [];
    $parsed = parse_chapter($html, $debug);

    echo json_encode([
        'url'             => $target,
        'http_code'       => $http_code,
        'curl_error'      => $error,
        'html_length'     => strlen($html ?: ''),
        'looks_blocked'   => looks_like_block_page($html ?: '', $http_code),
        'html_snippet'    => substr($html ?: '', 0, 1500),
        'title_found'     => $parsed['title'],
        'paragraphs_ok'   => $debug['paragraphs'] ?? 0,
        'content_preview' => mb_substr($parsed['content'], 0, 500),
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

if ($api_action === 'download') {
    $data     = json_decode(file_get_contents('php://input'), true);
    $url      = $data['url']      ?? '';
    $start_ch = (int)($data['start']    ?? 1);
    $end_ch   = (int)($data['end']      ?? 10);
    $filename = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $data['filename'] ?? 'novel.zip');

    if (!str_ends_with($filename, '.zip')) $filename .= '.zip';

    $novel_id = extract_novel_id($url);
    if (!$novel_id) {
        header('Content-Type: application/json');
        http_response_code(400);
        echo json_encode(['error' => 'URL invalide']);
        exit;
    }

    $all_chapters = range($start_ch, $end_ch);
    // Batch plus petit : on garde le découpage pour pouvoir journaliser la
    // progression / ne pas tout perdre en cas de timeout, mais le scraping
    // interne est désormais séquentiel avec retry (voir scrape_batch).
    $batch_size   = 5;

    $tmp_zip = tempnam(sys_get_temp_dir(), 'nf_') . '.zip';

    $zip = new ZipArchive();
    if ($zip->open($tmp_zip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        header('Content-Type: application/json');
        http_response_code(500);
        echo json_encode(['error' => 'Impossible de créer le ZIP']);
        exit;
    }

    $chapters_added = 0;
    $empty_chapters = 0;
    $blocked_chapters = 0; // chapitres où le HTTP code / contenu laisse penser à un blocage

    foreach (array_chunk($all_chapters, $batch_size) as $batch) {
        $results = scrape_batch($novel_id, $batch);

        foreach ($batch as $ch) {
            $d = $results[$ch] ?? ['title' => '', 'content' => '', '_http_code' => 0];

            if (($d['_http_code'] ?? 0) >= 400 || ($d['_http_code'] ?? 0) === 0) {
                $blocked_chapters++;
            }

            if (empty($d['content']) && empty($d['title'])) {
                $empty_chapters++;
                continue;
            }

            $text = '';
            if (!empty($d['title'])) {
                $text = $d['title'] . "\n" . str_repeat('=', 50) . "\n\n";
            }

            if (!empty($d['content'])) {
                $text .= $d['content'];
            } else {
                $text .= "[Contenu non disponible — code HTTP: " . ($d['_http_code'] ?? '?') . "]";
            }

            $entry = 'chapitre_' . str_pad($ch, 3, '0', STR_PAD_LEFT) . '.txt';
            $zip->addFromString($entry, $text);
            $chapters_added++;
        }
    }

    $zip->close();

    if (!file_exists($tmp_zip)) {
        header('Content-Type: application/json');
        http_response_code(500);
        echo json_encode(['error' => 'Fichier ZIP non créé', 'debug' => "Chapitres ajoutés: $chapters_added, vides: $empty_chapters"]);
        exit;
    }

    $file_size = filesize($tmp_zip);

    if ($file_size === 0) {
        @unlink($tmp_zip);
        header('Content-Type: application/json');
        http_response_code(500);
        echo json_encode([
            'error' => 'ZIP vide - Aucun contenu trouvé',
            'debug' => "Chapitres ajoutés: $chapters_added, vides: $empty_chapters, blocages HTTP: $blocked_chapters"
        ]);
        exit;
    }

    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . $file_size);
    header('Cache-Control: no-cache');
    header('X-Chapters-Added: ' . $chapters_added);
    header('X-Chapters-Empty: ' . $empty_chapters);
    header('X-Chapters-Blocked: ' . $blocked_chapters);

    readfile($tmp_zip);
    unlink($tmp_zip);
    exit;
}

if ($api_action === 'health') {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'ok', 'curl_multi' => function_exists('curl_multi_init')]);
    exit;
}

header('Content-Type: application/json');
http_response_code(404);
echo json_encode(['error' => 'Action non trouvée']);