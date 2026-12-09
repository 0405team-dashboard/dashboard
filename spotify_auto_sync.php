<?php
// =====================================================================
// 스포티파이 자동 가져오기 (Last.fm 처럼 기록이 계속 쌓이게)
//   스포티파이는 "최근 50곡"만 알려 주기 때문에, 사용자가 버튼을 누르지 않으면 그 사이 기록이 사라집니다.
//   이 파일을 윈도우 작업 스케줄러가 30분마다 실행해서, 연결된 사용자 전원의 최근 기록을 가져옵니다.
//   (같은 기록은 두 번 저장하지 않으므로 자주 실행해도 괜찮습니다)
//
//   - 웹 브라우저로는 열 수 없고, 명령 창(php.exe)으로만 실행됩니다.
//   - 켜기/끄기: 노트북의 _backup\autosync_on.bat / autosync_off.bat
//   - 기록: _backup\autosync_log.php (메모장으로 열기. 웹에서는 열리지 않게 맨 위에 exit 를 넣어 둠)
//   - 화면 표시: 스포티파이 연결 화면에 '자동 가져오기 켜짐/꺼짐'과 마지막 실행 시각이 나옴
//   - 웹 서버(php -S)와 따로 실행되므로, 가져오는 동안 사이트가 멈추지 않습니다.
// =====================================================================
if (PHP_SAPI !== 'cli' && !defined('AUTOSYNC_TEST')) { http_response_code(403); exit('명령 창에서만 실행할 수 있어요.'); }
chdir(__DIR__);
date_default_timezone_set('Asia/Seoul');   // 기록 시간을 한국 시간으로
@set_time_limit(600);

$logFile = __DIR__ . '/_backup/autosync_log.php';
if (!is_file($logFile)) @file_put_contents($logFile, "<?php exit; ?>" . PHP_EOL);   // 웹에서 열면 아무것도 안 보이게
function auto_log($msg) {
    global $logFile;
    $line = date('Y-m-d H:i:s') . ' ' . $msg . PHP_EOL;
    echo $line;
    @file_put_contents($logFile, $line, FILE_APPEND);
}

// 이전 실행이 아직 안 끝났으면 이번에는 건너뜀 (두 개가 동시에 돌지 않게)
$lock = fopen(__DIR__ . '/_backup/autosync.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { auto_log('이전 실행이 아직 진행 중이라 건너뜀'); exit(0); }

try {
    require __DIR__ . '/db.php';
    require_once __DIR__ . '/spotify.php';
    sp_schema($conn);
    sp_autosync_schema($conn);
    $mark = $conn->prepare("INSERT INTO spotify_autosync_user (user_id, run_at, ok, new_count, message) VALUES (?, NOW(), ?, ?, ?)
        ON DUPLICATE KEY UPDATE run_at = NOW(), ok = VALUES(ok), new_count = VALUES(new_count), message = VALUES(message)");

    if (!spotify_ready()) { auto_log('스포티파이 설정이 없어 건너뜀'); exit(0); }

    // 지금 동의 버전으로 연결된 사용자만 (연결을 해제했거나 다시 동의가 필요한 사람은 제외)
    $stmt = $conn->prepare("SELECT user_id FROM spotify_user_links
        WHERE consent_version = ? AND refresh_token IS NOT NULL AND refresh_token <> ''
          AND user_id NOT IN (SELECT user_id FROM spotify_autosync_optout)   -- 자동 가져오기를 끈 사용자는 제외
        ORDER BY user_id");
    $v = SP_CONSENT_VERSION;
    $stmt->bind_param('s', $v);
    $stmt->execute();
    $users = array_column($stmt->get_result()->fetch_all(MYSQLI_NUM), 0);

    $ok = 0; $fail = 0;
    if (!$users) { auto_log('연결된 사용자 없음'); }

    foreach ($users as $uid) {
        try {
            $token = spotify_access_token($conn, $uid);
            $msg = spotify_sync($conn, $uid, $token);
            // 결과 문장에서 숫자만 뽑아 짧게 기록 ("새 기록 N건 / 분석 반영 M건")
            preg_match_all('/(\d+)건/u', $msg, $m);
            auto_log("[$uid] 성공: 새 기록 " . ($m[1][0] ?? '?') . '건, 분석 반영 ' . ($m[1][1] ?? '?') . '건');
            $one = 1; $n = isset($m[1][0]) ? (int) $m[1][0] : null; $note = null;
            $mark->bind_param('siis', $uid, $one, $n, $note); $mark->execute();
            $ok++;
        } catch (Throwable $e) {
            // 한 사람이 실패해도 다음 사람은 계속 진행. 비밀값이 섞이지 않도록 오류 문장만 기록
            auto_log("[$uid] 실패: " . mb_substr($e->getMessage(), 0, 200));
            try { $zero = 0; $n = null; $note = mb_substr($e->getMessage(), 0, 250); $mark->bind_param('siis', $uid, $zero, $n, $note); $mark->execute(); } catch (Throwable $ignore) {}
            $fail++;
        }
        sleep(1);   // 스포티파이에 요청을 너무 빨리 보내지 않게
    }
    auto_log("완료: 성공 {$ok}명, 실패 {$fail}명");
    // 사진이 없는 새 가수의 스포티파이 공식 사진을 조금씩 채움 (30분마다 40명까지)
    try {
        require_once __DIR__ . '/artist_photos.php';
        $ph = fill_artist_photos($conn, 40);
        if ($ph['ok'] || $ph['none']) auto_log("가수 사진: 찾음 {$ph['ok']}명, 못 찾음 {$ph['none']}명, 남은 가수 {$ph['left']}명");
    } catch (Throwable $e) {
        auto_log('가수 사진 찾기 실패: ' . mb_substr($e->getMessage(), 0, 150));
    }
    // 이번 실행 기록 (연결 화면의 '켜짐' 표시와 마지막 실행 시각에 사용)
    $run = $conn->prepare('INSERT INTO spotify_autosync_runs (run_at, ok_count, fail_count) VALUES (NOW(), ?, ?)');
    $run->bind_param('ii', $ok, $fail); $run->execute();
} catch (Throwable $e) {
    auto_log('전체 오류: ' . mb_substr($e->getMessage(), 0, 200));
    exit(1);
} finally {
    // 기록 파일이 너무 커지지 않게 마지막 1000줄만 남김
    $lines = @file($logFile);
    if ($lines && count($lines) > 1000) @file_put_contents($logFile, $lines[0] . implode('', array_slice($lines, -1000)));
}
