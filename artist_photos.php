<?php
// =====================================================================
// 가수 사진 찾기 (스포티파이 공식 사진)
//   - 스포티파이에서 가수 이름을 검색해서, 공식 프로필 사진 "주소"와 가수 페이지 주소만 artist_spotify 표에 적어 둡니다.
//     (사진 파일은 내려받지 않습니다. 화면에서는 스포티파이 주소로 바로 불러옵니다 → lib.php 의 artist_avatar)
//   - 우리 앱 자체의 인증(client credentials)을 쓰므로, 사용자 로그인이나 개발 모드 5명 제한과 상관없습니다.
//   - 이름이 똑같은 가수가 있으면 그 가수를, 없으면 스포티파이 검색 1위를 씁니다. (동명이인은 곡 관리에서 사진을 직접 올리면 그 사진이 우선)
//   - 한 번 찾아본 가수는 다시 찾지 않습니다. 자동 가져오기(spotify_auto_sync.php)가 30분마다 새 가수를 조금씩 채웁니다.
// =====================================================================
require_once __DIR__ . '/spotify.php';

function artist_photo_schema($conn) {
    $conn->query("CREATE TABLE IF NOT EXISTS artist_spotify (
        name VARCHAR(100) PRIMARY KEY,        -- 우리 DB의 가수 이름
        image_url VARCHAR(255) NULL,          -- 스포티파이 사진 주소 (https://i.scdn.co/...)
        spotify_url VARCHAR(255) NULL,        -- 스포티파이 가수 페이지 (https://open.spotify.com/artist/...)
        matched VARCHAR(150) NULL,            -- 스포티파이에서 찾은 이름 (확인용)
        status VARCHAR(10) NOT NULL,          -- ok / none(못 찾음)
        looked_at DATETIME NOT NULL
    ) CHARACTER SET utf8mb4");
}

// 앱 인증 토큰 (1시간 유효, 한 번 실행하는 동안 재사용)
function sp_app_token() {
    static $token = null;
    if ($token) return $token;
    $r = spotify_token(['grant_type' => 'client_credentials']);
    if (empty($r['access_token'])) throw new RuntimeException('스포티파이 앱 인증에 실패했어요.');
    return $token = $r['access_token'];
}

function sp_artist_key($s) {
    return mb_strtolower(preg_replace('/[\s.\-_·]+/u', '', (string) $s), 'UTF-8');
}

// 가수 1명 검색 → ['image' => 사진 주소, 'url' => 가수 페이지, 'matched' => 찾은 이름] 또는 null
function find_artist_photo($name) {
    $data  = spotify_get('/search?type=artist&limit=5&market=KR&q=' . rawurlencode($name), sp_app_token());
    $items = $data['artists']['items'] ?? [];
    // 사진이 있는 계정만 후보로 (같은 이름의 사진 없는 계정이 따로 있는 경우가 있음. 예: '성시경' 계정 vs 공식 'Sung Si Kyung')
    $items = array_values(array_filter($items, fn($it) => is_array($it) && !empty($it['images'])));
    if (!$items) return null;
    $pick = null;
    foreach ($items as $it) {
        if (sp_artist_key($it['name'] ?? '') === sp_artist_key($name)) { $pick = $it; break; }
    }
    $pick = $pick ?: $items[0];
    $images = $pick['images'] ?? [];                    // 큰 사진부터 들어 있음 → 300px 안팎 것을 고름
    $img = '';
    foreach ($images as $im) { $img = $im['url'] ?? ''; if (($im['width'] ?? 0) <= 320) break; }
    $url = $pick['external_urls']['spotify'] ?? '';
    if (!preg_match('~^https://(i\.scdn\.co|[a-z0-9-]+\.spotifycdn\.com)/~', $img) || !preg_match('~^https://open\.spotify\.com/~', $url)) return null;
    return ['image' => $img, 'url' => $url, 'matched' => mb_substr($pick['name'] ?? '', 0, 150)];
}

// 아직 찾아보지 않은 가수를 곡이 많은 가수부터 $limit명 채웁니다. → ['ok' => 찾음, 'none' => 못 찾음, 'left' => 남은 가수]
function fill_artist_photos($conn, $limit = 20) {
    artist_photo_schema($conn);
    if (!spotify_ready()) return ['ok' => 0, 'none' => 0, 'left' => 0];
    $limit = max(1, (int) $limit);
    $names = array_column($conn->query("SELECT t.artist FROM tracks t
        LEFT JOIN artist_spotify a ON a.name = t.artist
        WHERE a.name IS NULL AND t.artist <> ''
        GROUP BY t.artist ORDER BY COUNT(*) DESC, t.artist LIMIT $limit")->fetch_all(), 0);
    $save = $conn->prepare("INSERT INTO artist_spotify (name, image_url, spotify_url, matched, status, looked_at)
        VALUES (?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE image_url = VALUES(image_url), spotify_url = VALUES(spotify_url),
        matched = VALUES(matched), status = VALUES(status), looked_at = NOW()");
    $ok = 0; $none = 0;
    foreach ($names as $name) {
        try {
            $r = find_artist_photo($name);
        } catch (Throwable $e) {
            break;      // 요청 한도·네트워크 문제 → 이번에는 여기까지 (기록하지 않으므로 다음에 다시 시도)
        }
        $img = $r['image'] ?? ''; $url = $r['url'] ?? ''; $m = $r['matched'] ?? null; $st = $r ? 'ok' : 'none';
        $save->bind_param('sssss', $name, $img, $url, $m, $st);
        $save->execute();
        $r ? $ok++ : $none++;
        usleep(150000);   // 스포티파이에 너무 빨리 요청하지 않게
    }
    $left = (int) $conn->query("SELECT COUNT(DISTINCT t.artist) FROM tracks t LEFT JOIN artist_spotify a ON a.name = t.artist
        WHERE a.name IS NULL AND t.artist <> ''")->fetch_row()[0];
    return ['ok' => $ok, 'none' => $none, 'left' => $left];
}
