<?php
// =====================================================================
// 유튜브 주소 자동 연결
//   새로 추가된 곡(파일 업로드·스포티파이·곡 관리 CSV)에 유튜브 주소가 없으면,
//   유튜브에서 "가수 + 제목"으로 검색해서 첫 번째 영상 주소를 넣어 줍니다.
//
//   - 곡 1개에 1초 정도 걸립니다. php -S 서버는 한 번에 요청 하나만 처리하므로
//     한 번에 너무 많이 하지 않도록 $limit 곡까지만 처리합니다.
//   - 남은 곡은 다음 업로드 때 이어서 하거나, 재생 버튼을 누를 때 그 곡만 바로 찾습니다.
//   - 한 번 찾아봤는데 못 찾은 곡은 youtube_lookup_attempts 에 적어 두고 다시 찾지 않습니다.
//     (계속 실패하는 곡 때문에 매번 시간이 걸리지 않게)
// =====================================================================

// 유튜브 검색 결과 페이지에서 첫 번째 영상 ID(11글자)를 찾아 돌려줍니다. 못 찾으면 null
function youtube_search_id($query) {
    if (!function_exists('curl_init')) return null;
    $ch = curl_init('https://www.youtube.com/results?hl=ko&gl=KR&search_query=' . urlencode($query));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131 Safari/537.36',
        CURLOPT_HTTPHEADER     => ['Accept-Language: ko-KR,ko;q=0.9', 'Cookie: CONSENT=YES+1'],
    ]);
    $html = curl_exec($ch);
    curl_close($ch);
    if (!$html) return null;

    // 검색 결과 안의 영상 정보에서 videoId 를 찾습니다. (광고·재생목록보다 일반 영상이 먼저 나오도록 순서대로 시도)
    if (preg_match('/"videoRenderer":\{"videoId":"([A-Za-z0-9_-]{11})"/', $html, $m)) return $m[1];
    if (preg_match('/"videoId":"([A-Za-z0-9_-]{11})"/', $html, $m)) return $m[1];
    if (preg_match('~/watch\?v=([A-Za-z0-9_-]{11})~', $html, $m)) return $m[1];
    return null;
}

// 못 찾은 곡을 적어 두는 표 (없으면 만듦)
function youtube_lookup_schema($conn) {
    $conn->query("CREATE TABLE IF NOT EXISTS youtube_lookup_attempts (
        track_id INT PRIMARY KEY,
        attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) CHARACTER SET utf8mb4");
}

// 곡 1개의 유튜브 주소를 찾아서 DB에 저장하고, 찾은 주소를 돌려줍니다. 못 찾으면 null
function youtube_fill_track($conn, $trackId, $title, $artist) {
    $id = youtube_search_id($artist . ' ' . $title)
       ?: youtube_search_id($title . ' ' . $artist . ' audio');     // 첫 검색이 실패하면 순서를 바꿔 한 번 더

    if (!$id) {
        // 못 찾은 곡은 기록해 두고 자동 연결에서 다시 찾지 않음
        youtube_lookup_schema($conn);
        $stmt = $conn->prepare("INSERT IGNORE INTO youtube_lookup_attempts (track_id) VALUES (?)");
        $stmt->bind_param('i', $trackId);
        $stmt->execute();
        return null;
    }

    $url  = 'https://www.youtube.com/watch?v=' . $id;
    $stmt = $conn->prepare("UPDATE tracks SET youtube_url = ? WHERE track_id = ? AND (youtube_url IS NULL OR youtube_url = '')");
    $stmt->bind_param('si', $url, $trackId);
    $stmt->execute();
    return $url;
}

// 유튜브 주소가 없는 곡을 최근에 추가된 곡부터 $limit 곡까지 채웁니다. 채운 곡 수를 돌려줍니다.
function fill_missing_youtube($conn, $limit = 10) {
    youtube_lookup_schema($conn);

    $limit = max(1, (int) $limit);
    $rows  = $conn->query("SELECT t.track_id, t.title, t.artist FROM tracks t
        LEFT JOIN youtube_lookup_attempts a ON a.track_id = t.track_id
        WHERE (t.youtube_url IS NULL OR t.youtube_url = '') AND a.track_id IS NULL
        ORDER BY t.track_id DESC LIMIT $limit")->fetch_all(MYSQLI_ASSOC);

    $filled = 0;
    foreach ($rows as $r) {
        if (youtube_fill_track($conn, (int) $r['track_id'], $r['title'], $r['artist'])) $filled++;
    }
    return $filled;
}
