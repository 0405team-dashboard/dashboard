<?php
/* Spotify 기록을 기존 분석용 plays에 연결합니다. API/로그인 설정은 변경하지 않습니다. */
function sp_analysis_name($value) {
    return mb_strtolower(preg_replace('/\s+/u', ' ', trim($value)), 'UTF-8');
}

/* 기존 tracks의 100자 제한을 지키되 긴 이름끼리 잘려서 합쳐지지 않도록 합니다. */
function sp_catalog_text($value) {
    $value = trim($value);
    return mb_strlen($value, 'UTF-8') <= 100 ? $value
        : mb_substr($value, 0, 81, 'UTF-8') . '…' . substr(hash('sha256', $value), 0, 18);
}

function sp_analysis_user_lock($conn, $uid) {
    $stmt = $conn->prepare('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE');
    $stmt->bind_param('s', $uid);
    $stmt->execute();
    if (!$stmt->get_result()->fetch_row()) {
        throw new RuntimeException('사용자 정보를 찾지 못했습니다. 다시 로그인해 주십시오.');
    }
}

/* 재연결/철회 시 Spotify 출처만 정리합니다. 업로드/수동 입력은 보존합니다. */
function sp_analysis_delete($conn, $uid) {
    $stmt = $conn->prepare("DELETE FROM plays WHERE user_id = ?
        AND (source_key LIKE 'sp:%' OR source_key LIKE 'sptop:%')");
    $stmt->bind_param('s', $uid);
    $stmt->execute();
}

/* 호출자가 트랜잭션과 카탈로그 잠금을 유지해야 합니다. */
function sp_analysis_project($conn, $uid) {
    $catalog = [];
    $artistGenres = [];
    foreach ($conn->query('SELECT track_id, title, artist, genre FROM tracks ORDER BY track_id') as $track) {
        $artist = sp_analysis_name($track['artist']);
        $key = sp_analysis_name($track['title']) . "\0" . $artist;
        // 같은 제목만으로 다른 가수의 곡을 합치지 않습니다.
        if (!isset($catalog[$key])) $catalog[$key] = (int) $track['track_id'];
        if ($track['genre'] !== '' && $track['genre'] !== '기타') {
            $artistGenres[$artist][$track['genre']] = ($artistGenres[$artist][$track['genre']] ?? 0) + 1;
        }
    }
    $genres = [];
    foreach ($artistGenres as $artist => $counts) {
        arsort($counts);
        $genres[$artist] = array_key_first($counts);
    }

    $read = $conn->prepare('SELECT event_key, title, artist, played_at
        FROM spotify_user_history WHERE user_id = ? ORDER BY played_at, event_key');
    $read->bind_param('s', $uid);
    $read->execute();
    $events = $read->get_result()->fetch_all(MYSQLI_ASSOC);
    $addTrack = $conn->prepare('INSERT INTO tracks (title, artist, genre) VALUES (?, ?, ?)');
    $addPlay = $conn->prepare('INSERT INTO plays (user_id, track_id, played_on, play_count, source_key)
        VALUES (?, ?, ?, 1, ?) ON DUPLICATE KEY UPDATE source_key = VALUES(source_key)');
    $added = 0;
    foreach ($events as $event) {
        $title = sp_catalog_text($event['title']);
        $artist = sp_catalog_text($event['artist']);
        $artistKey = sp_analysis_name($artist);
        $key = sp_analysis_name($title) . "\0" . $artistKey;
        if (!isset($catalog[$key])) {
            // 기존 카탈로그의 가수별 대표 장르를 활용하고, 모르면 기타로 둡니다.
            $genre = $genres[$artistKey] ?? '기타';
            $addTrack->bind_param('sss', $title, $artist, $genre);
            $addTrack->execute();
            $catalog[$key] = (int) $conn->insert_id;
        }
        $tid = $catalog[$key];
        $date = (new DateTimeImmutable($event['played_at'], new DateTimeZone('UTC')))
            ->setTimezone(new DateTimeZone('Asia/Seoul'))->format('Y-m-d');
        // 원본의 곡 ID + 청취 시각 해시. 같은 이벤트는 사용자당 한 번만 반영합니다.
        $source = 'sp:' . $event['event_key'];
        $addPlay->bind_param('siss', $uid, $tid, $date, $source);
        $addPlay->execute();
        if ($addPlay->affected_rows === 1) $added++;
    }
    return $added;
}

/* API 응답 저장과 분석 반영은 함께 성공하거나 함께 되돌립니다. */
function sp_store_history($conn, $uid, $rows, $expectedLink) {
    $db = $conn->query('SELECT DATABASE()')->fetch_row()[0];
    $lockName = 'sp_catalog_' . substr(hash('sha256', (string) $db), 0, 40);
    $lock = $conn->prepare('SELECT GET_LOCK(?, 10)');
    $lock->bind_param('s', $lockName);
    $lock->execute();
    if ((int) $lock->get_result()->fetch_row()[0] !== 1) {
        throw new RuntimeException('다른 기록을 처리 중입니다. 잠시 후 다시 시도해 주십시오.');
    }
    try {
        $conn->begin_transaction();
        try {
            sp_analysis_user_lock($conn, $uid);
            $link = $conn->prepare('SELECT consent_version, refresh_token, consent_at FROM spotify_user_links WHERE user_id = ? FOR UPDATE');
            $link->bind_param('s', $uid);
            $link->execute();
            $user = $link->get_result()->fetch_assoc();
            if (!$user || !$expectedLink || $user['consent_version'] !== SP_CONSENT_VERSION
                || empty($user['refresh_token'])
                || $user['refresh_token'] !== ($expectedLink['refresh_token'] ?? null)
                || $user['consent_at'] !== ($expectedLink['consent_at'] ?? null)) {
                throw new RuntimeException('Spotify 데이터 이용 안내에 동의하고 계정을 다시 연결해 주십시오.');
            }
            $save = $conn->prepare('INSERT INTO spotify_user_history
                (user_id, event_key, track_id, title, artist, played_at) VALUES (?, ?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE title = VALUES(title), artist = VALUES(artist)');
            $newCount = 0;
            foreach ($rows as $row) {
                $save->bind_param('ssssss', $uid, $row['key'], $row['id'], $row['title'], $row['artist'], $row['time']);
                $save->execute();
                if ($save->affected_rows === 1) $newCount++;
            }
            $analysisCount = sp_analysis_project($conn, $uid);
            $stamp = $conn->prepare('UPDATE spotify_user_links SET synced_at = UTC_TIMESTAMP() WHERE user_id = ?');
            $stamp->bind_param('s', $uid);
            $stamp->execute();
            $conn->commit();
            return ['new' => $newCount, 'analysis' => $analysisCount];
        } catch (Throwable $e) {
            $conn->rollback();
            throw $e;
        }
    } finally {
        $release = $conn->prepare('SELECT RELEASE_LOCK(?)');
        $release->bind_param('s', $lockName);
        $release->execute();
    }
}
