<?php
require_once dirname(__DIR__) . '/lib.php';
$user = novelneko_require_user();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$pdo = novelneko_pdo();

function progress_validate_work_id(string $workId): string {
    $workId = trim($workId);
    if ($workId === '' || strlen($workId) > 180 || str_contains($workId, '/') || str_contains($workId, '\\')) {
        novelneko_json(['error' => 'work_id invalide.'], 422);
    }
    if (!preg_match('/^[\p{L}\p{N}._-]+$/u', $workId)) {
        novelneko_json(['error' => 'work_id invalide.'], 422);
    }
    return $workId;
}

function progress_positive_int($value, string $field): ?int {
    if ($value === null || $value === '') {
        return null;
    }
    if (!is_numeric($value) || (int)$value < 1 || (int)$value > 100000) {
        novelneko_json(['error' => $field . ' invalide.'], 422);
    }
    return (int)$value;
}

function progress_public_base_path(): string {
    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/api/progress/index.php');
    $base = preg_replace('#/api/progress/index\.php$#', '', $script);
    return rtrim($base ?: '', '/');
}

function progress_encode_segment(string $segment): string {
    return str_replace('%2F', '/', rawurlencode($segment));
}

function progress_build_paths(string $workType, string $workId, ?int $chapter, ?int $tome): array {
    $base = progress_public_base_path();
    $id = progress_encode_segment($workId);
    if ($workType === 'webnovel') {
        if ($chapter === null) {
            novelneko_json(['error' => 'chapter requis pour une web novel.'], 422);
        }
        return [
            'last_url' => $base . '/webnovels/' . $id . '/lecture.html?chapitre=' . $chapter,
            'cover' => $base . '/webnovels/' . $id . '/cover.jpg',
        ];
    }
    if ($workType === 'lightnovel') {
        if ($tome === null) {
            novelneko_json(['error' => 'tome requis pour une light novel.'], 422);
        }
        return [
            'last_url' => $base . '/lightnovels/' . $id . '/volumes/tome' . $tome . '.pdf',
            'cover' => $base . '/lightnovels/' . $id . '/cover.jpg',
        ];
    }
    if ($workType === 'manga') {
        if ($chapter === null && $tome === null) {
            novelneko_json(['error' => 'chapter ou tome requis pour un manga.'], 422);
        }
        $query = $chapter !== null ? '?chapitre=' . $chapter : '?tome=' . $tome;
        return [
            'last_url' => $base . '/manga/' . $id . '/lecture.html' . $query,
            'cover' => $base . '/manga/' . $id . '/cover.jpg',
        ];
    }
    novelneko_json(['error' => 'Type d’œuvre invalide.'], 422);
}

if ($method === 'GET') {
    $limit = max(1, min(10, (int)($_GET['limit'] ?? 5)));
    $stmt = $pdo->prepare('SELECT work_id, work_type, title, cover, chapter, tome, last_url, updated_at FROM reading_progress WHERE user_id = ? ORDER BY updated_at DESC LIMIT ' . $limit);
    $stmt->execute([(int)$user['id']]);
    novelneko_json(['items' => $stmt->fetchAll()]);
}

if ($method === 'POST') {
    novelneko_enforce_same_origin();
    $input = json_decode(file_get_contents('php://input'), true);
    if (!is_array($input)) {
        novelneko_json(['error' => 'JSON invalide.'], 400);
    }
    $workId = progress_validate_work_id((string)($input['work_id'] ?? ''));
    $workType = novelneko_validate_work_type((string)($input['work_type'] ?? ''));
    $title = trim((string)($input['title'] ?? ''));
    $chapter = progress_positive_int($input['chapter'] ?? null, 'chapter');
    $tome = progress_positive_int($input['tome'] ?? null, 'tome');
    if ($title === '' || strlen($title) > 240) {
        novelneko_json(['error' => 'Titre invalide.'], 422);
    }
    $paths = progress_build_paths($workType, $workId, $chapter, $tome);
    $stmt = $pdo->prepare(
        'INSERT INTO reading_progress (user_id, work_id, work_type, title, cover, chapter, tome, last_url, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW()) ' .
        'ON DUPLICATE KEY UPDATE title = VALUES(title), cover = VALUES(cover), chapter = VALUES(chapter), tome = VALUES(tome), last_url = VALUES(last_url), updated_at = NOW()'
    );
    $stmt->execute([(int)$user['id'], $workId, $workType, $title, $paths['cover'], $chapter, $tome, $paths['last_url']]);
    novelneko_json(['ok' => true]);
}

if ($method === 'DELETE') {
    novelneko_enforce_same_origin();
    $input = json_decode(file_get_contents('php://input'), true) ?: [];
    $workId = progress_validate_work_id((string)($input['work_id'] ?? ''));
    $workType = novelneko_validate_work_type((string)($input['work_type'] ?? ''));
    $stmt = $pdo->prepare('DELETE FROM reading_progress WHERE user_id = ? AND work_id = ? AND work_type = ?');
    $stmt->execute([(int)$user['id'], $workId, $workType]);
    novelneko_json(['ok' => true]);
}

novelneko_json(['error' => 'Methode non supportee.'], 405);


