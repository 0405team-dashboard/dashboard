<?php
require_once __DIR__ . '/spotify_config.php';
require_once __DIR__ . '/spotify_analysis.php';

// 복귀 주소(Redirect URI)를 지금 접속한 주소에 맞춰 고릅니다.
//   spotify_config.php 에 $SPOTIFY_REDIRECT_URIS (여러 개)를 적어 두면, 그중 지금 주소(호스트)와 같은 것을 씁니다.
//   예) ngrok 주소로 들어오면 ngrok 복귀 주소, 노트북에서 127.0.0.1:8080 으로 들어오면 127.0.0.1 복귀 주소
//   ※ 여기 적은 주소는 Spotify 개발자 대시보드의 Redirect URIs 에도 글자 하나 다르지 않게 등록해야 합니다.
// Cloudflare 임시 주소(○○○.trycloudflare.com)로 들어온 경우: 주소가 켤 때마다 바뀌므로 지금 주소로 복귀 주소를 만듭니다.
//   ※ 이 주소도 Spotify 개발자 대시보드의 Redirect URIs 에 등록되어 있어야 연결됩니다. (서버를 다시 켜서 주소가 바뀌면 새로 등록)
$spHostNow = strtolower($_SERVER['HTTP_HOST'] ?? '');
if (preg_match('/^[a-z0-9-]+\.trycloudflare\.com$/', $spHostNow)) {
    $SPOTIFY_REDIRECT_URIS = array_merge($SPOTIFY_REDIRECT_URIS ?? [], ['https://' . $spHostNow . '/spotify_callback.php']);
}
if (!empty($SPOTIFY_REDIRECT_URIS) && is_array($SPOTIFY_REDIRECT_URIS)) {
    $spHost = strtolower($_SERVER['HTTP_HOST'] ?? '');
    foreach ($SPOTIFY_REDIRECT_URIS as $spUri) {
        $p = parse_url($spUri);
        if (strtolower(($p['host'] ?? '') . (isset($p['port']) ? ':' . $p['port'] : '')) === $spHost) {
            $SPOTIFY_REDIRECT_URI = $spUri;
            break;
        }
    }
}

const SP_CONSENT_VERSION = '2026-12-08-analysis-v2';

/* Spotify 앱 설정 여부 */
function spotify_ready() {
    global $SPOTIFY_CLIENT_ID;
    global $SPOTIFY_CLIENT_SECRET;
    global $SPOTIFY_REDIRECT_URI;

    return trim($SPOTIFY_CLIENT_ID ?? '') !== ''
        && trim($SPOTIFY_CLIENT_SECRET ?? '') !== ''
        && trim($SPOTIFY_REDIRECT_URI ?? '') !== '';
}

/* 기존 테이블과 별도로 연결 정보와 개인 기록을 저장 */
function sp_schema($conn) {
    $conn->query("
        CREATE TABLE IF NOT EXISTS spotify_user_links (
            user_id VARCHAR(20) PRIMARY KEY,
            consent_version VARCHAR(30) NOT NULL,
            consent_at DATETIME NOT NULL,
            refresh_token TEXT NULL,
            synced_at DATETIME NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");

    $conn->query("
        CREATE TABLE IF NOT EXISTS spotify_user_history (
            user_id VARCHAR(20) NOT NULL,
            event_key CHAR(64) NOT NULL,
            track_id VARCHAR(64) NOT NULL,
            title VARCHAR(255) NOT NULL,
            artist VARCHAR(500) NOT NULL,
            played_at DATETIME(3) NOT NULL,
            PRIMARY KEY (user_id, event_key),
            INDEX by_user_time (user_id, played_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    ");
}

/* 현재 사용자의 연결 정보 */
function sp_user($conn, $uid) {
    $stmt = $conn->prepare(
        'SELECT * FROM spotify_user_links WHERE user_id = ?'
    );

    $stmt->bind_param('s', $uid);
    $stmt->execute();

    return $stmt->get_result()->fetch_assoc();
}

/* 위조 요청 방지용 토큰 */
function sp_csrf() {
    if (empty($_SESSION['sp_csrf'])) {
        $_SESSION['sp_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['sp_csrf'];
}

function sp_check_post() {
    $valid =
        $_SERVER['REQUEST_METHOD'] === 'POST'
        && is_string($_POST['csrf'] ?? null)
        && hash_equals(sp_csrf(), $_POST['csrf']);

    if (!$valid) {
        http_response_code(403);
        exit('요청이 만료되었습니다. 이전 화면을 새로고침하고 다시 시도해 주십시오.');
    }
}

/* 안내 메시지를 남기고 연결 화면으로 이동 */
function sp_finish($message) {
    $_SESSION['flash'] = $message;
    header('Location: spotify_connect.php');
    exit;
}

/* Spotify 서버 요청 */
function spotify_http($method, $url, $headers = [], $body = null) {
    if (!function_exists('curl_init')) {
        throw new RuntimeException(
            '서버의 PHP cURL 확장을 켜 주십시오.'
        );
    }

    $curl = curl_init($url);

    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 25,
    ]);

    if ($body !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, $body);
    }

    $raw = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);

    curl_close($curl);

    if ($raw === false) {
        throw new RuntimeException(
            'Spotify와 연결하지 못했습니다. 서버의 인터넷 및 인증서 설정을 확인해 주십시오.'
        );
    }

    $data = json_decode($raw, true);
    /* HTTP 400의 오류 종류만 안전하게 표시 */
if ($status === 400) {
    $error = is_array($data) ? ($data['error'] ?? '') : '';

    if (is_array($error)) {
        $error = '';
    }

    $reasons = [
        'invalid_client' =>
            '앱 인증 정보를 확인해야 합니다. Client ID와 Client Secret이 같은 앱의 현재 값인지 확인해 주십시오.',
        'invalid_grant' =>
            '인증 코드 또는 갱신 토큰이 거부되었습니다. 인증 코드 만료·재사용 여부와 로그인 요청/토큰 요청의 복귀 주소 일치를 확인해야 합니다.',
        'invalid_request' =>
            '요청에 필요한 값이 빠졌거나 요청 형식이 올바르지 않습니다.',
        'unauthorized_client' =>
            '이 앱에 해당 인증 방식이 허용되지 않았습니다.',
        'unsupported_grant_type' =>
            '지원하지 않는 토큰 발급 방식입니다.',
        'invalid_scope' =>
            '요청한 접근 권한을 확인해야 합니다.',
    ];

    $reason = is_string($error)
        ? ($reasons[$error] ?? '추가 오류 확인이 필요합니다.')
        : '추가 오류 확인이 필요합니다.';

    $errorCode = is_string($error) && isset($reasons[$error])
        ? $error
        : 'unknown_error';

    throw new RuntimeException(
        'Spotify 요청 실패 (HTTP 400 / '
        . $errorCode . '): ' . $reason,
        400
    );
}

    if ($status === 401) {
        throw new RuntimeException(
            'Spotify 인증이 만료되었습니다. 다시 연결해 주십시오.',
            401
        );
    }

    if ($status === 403) {
        throw new RuntimeException(
            'Spotify가 접근을 허용하지 않았습니다. 운영자에게 테스트 사용자 허용 목록과 앱 권한을 확인해 달라고 요청해 주십시오.',
            403
        );
    }

    if ($status === 429) {
        throw new RuntimeException(
            'Spotify 요청 한도에 도달했습니다. 잠시 후 다시 시도해 주십시오.',
            429
        );
    }

    if ($status < 200 || $status >= 300 || !is_array($data)) {
        throw new RuntimeException(
            'Spotify 요청을 완료하지 못했습니다. 다시 시도하거나 계정을 재연결해 주십시오. (HTTP '
            . $status . ')',
            $status
        );
    }

    return $data;
}

/* 인증 코드 또는 갱신 토큰으로 접근 토큰 발급 */
function spotify_token($params) {
    global $SPOTIFY_CLIENT_ID;
    global $SPOTIFY_CLIENT_SECRET;
    global $SPOTIFY_ACCOUNTS_URL;

    return spotify_http(
        'POST',
        $SPOTIFY_ACCOUNTS_URL . '/api/token',
        [
            'Authorization: Basic ' . base64_encode(
                $SPOTIFY_CLIENT_ID . ':' . $SPOTIFY_CLIENT_SECRET
            ),
            'Content-Type: application/x-www-form-urlencoded',
        ],
        http_build_query($params)
    );
}

function spotify_get($path, $token) {
    global $SPOTIFY_API_URL;

    return spotify_http(
        'GET',
        $SPOTIFY_API_URL . $path,
        ['Authorization: Bearer ' . $token]
    );
}

/* API 응답에서 필요한 정보만 추출 */
function sp_rows($items) {
    $rows = [];

    foreach ($items as $item) {
        $track = $item['track'] ?? [];
        $id = $track['id'] ?? '';

        if (
            !is_string($id)
            || !preg_match('/^[A-Za-z0-9]{22}$/D', $id)
            || empty($track['name'])
            || empty($item['played_at'])
        ) {
            continue;
        }

        try {
            $time = new DateTimeImmutable($item['played_at']);
        } catch (Exception $e) {
            continue;
        }

        $utc = $time
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s.v');

        $artists = array_column($track['artists'] ?? [], 'name');

        $rows[] = [
            'key' => hash('sha256', $id . '|' . $utc),
            'id' => $id,
            'title' => mb_substr($track['name'], 0, 255),
            'artist' => mb_substr(implode(', ', $artists), 0, 500),
            'time' => $utc,
        ];
    }

    return $rows;
}

/* 저장된 갱신 토큰으로 접근 토큰 갱신 */
function spotify_access_token($conn, $uid) {
    $user = sp_user($conn, $uid);

    if (
        !$user
        || $user['consent_version'] !== SP_CONSENT_VERSION
        || empty($user['refresh_token'])
    ) {
        throw new RuntimeException(
            '동의 화면에서 Spotify 계정을 먼저 연결해 주십시오.'
        );
    }

    $token = spotify_token([
        'grant_type' => 'refresh_token',
        'refresh_token' => $user['refresh_token'],
    ]);

    if (empty($token['access_token'])) {
        throw new RuntimeException(
            '인증 정보를 받지 못했습니다. 다시 연결해 주십시오.'
        );
    }

    if (!empty($token['refresh_token'])) {
        $stmt = $conn->prepare(
            'UPDATE spotify_user_links
             SET refresh_token = ?
             WHERE user_id = ?'
        );

        $stmt->bind_param('ss', $token['refresh_token'], $uid);
        $stmt->execute();
    }

    return $token['access_token'];
}

/* 최근 기록을 본인 전용 테이블에 저장 */
function spotify_sync($conn, $uid, $token) {
    $expectedLink = sp_user($conn, $uid);
    $data = spotify_get(
        '/me/player/recently-played?limit=50',
        $token
    );

    if (!isset($data['items']) || !is_array($data['items'])) {
        throw new RuntimeException(
            '청취 기록 응답을 읽지 못했습니다.'
        );
    }

    $rows = sp_rows($data['items']);
    $saved = sp_store_history($conn, $uid, $rows, $expectedLink);
    // 새로 추가된 곡에 유튜브 주소 연결 (10곡까지). 실패해도 기록 저장은 이미 끝났으므로 그냥 넘어갑니다.
    try {
        require_once __DIR__ . '/youtube_lookup.php';
        fill_missing_youtube($conn, 10);
    } catch (Throwable $e) {
    }
    return '최근 기록을 확인했습니다. 새 기록 ' . $saved['new']
        . '건을 저장했고 분석에 ' . $saved['analysis']
        . '건을 새로 반영했습니다. 내 분석·청취 차트에서 확인해 주십시오.';
}

/* =====================================================================
   자동 가져오기 상태 (spotify_auto_sync.php 가 30분마다 기록을 남김)
   ===================================================================== */
const SP_AUTOSYNC_TASK = 'MusicDashboard_SpotifyAutoSync';   // 윈도우 작업 스케줄러에 등록되는 이름

function sp_autosync_schema($conn) {
    // 실행할 때마다 한 줄 (언제, 몇 명 성공·실패)
    $conn->query("CREATE TABLE IF NOT EXISTS spotify_autosync_runs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        run_at DATETIME NOT NULL,
        ok_count INT NOT NULL DEFAULT 0,
        fail_count INT NOT NULL DEFAULT 0
    ) CHARACTER SET utf8mb4");
    // 자동 가져오기를 끈 사용자 (여기 없으면 켜짐 = 기본값)
    $conn->query("CREATE TABLE IF NOT EXISTS spotify_autosync_optout (
        user_id VARCHAR(20) PRIMARY KEY,
        off_at DATETIME NOT NULL
    ) CHARACTER SET utf8mb4");
    // 사용자별 마지막 자동 가져오기 결과
    $conn->query("CREATE TABLE IF NOT EXISTS spotify_autosync_user (
        user_id VARCHAR(20) PRIMARY KEY,
        run_at DATETIME NOT NULL,
        ok TINYINT NOT NULL,
        new_count INT NULL,
        message VARCHAR(255) NULL
    ) CHARACTER SET utf8mb4");
}

/* 이 사용자가 자동 가져오기를 켜 두었는지 (기본은 켜짐) */
function sp_autosync_user_on($conn, $uid) {
    sp_autosync_schema($conn);
    $s = $conn->prepare('SELECT 1 FROM spotify_autosync_optout WHERE user_id = ?');
    $s->bind_param('s', $uid);
    $s->execute();
    return !$s->get_result()->fetch_row();
}

/* 사용자별 자동 가져오기 켜기·끄기 */
function sp_autosync_set_user($conn, $uid, $on) {
    sp_autosync_schema($conn);
    $s = $on
        ? $conn->prepare('DELETE FROM spotify_autosync_optout WHERE user_id = ?')
        : $conn->prepare('INSERT IGNORE INTO spotify_autosync_optout (user_id, off_at) VALUES (?, NOW())');
    $s->bind_param('s', $uid);
    $s->execute();
}

/* 작업 스케줄러에 자동 가져오기가 등록돼 있는지 (true/false, 확인할 수 없으면 null) */
function sp_autosync_task_registered() {
    if (PHP_OS_FAMILY !== 'Windows' || !function_exists('exec')) return null;
    $out = []; $code = 1;
    @exec('schtasks /Query /TN "' . SP_AUTOSYNC_TASK . '" 2>NUL', $out, $code);
    return $code === 0;
}

/* 화면에 보여 줄 상태: state = on(정상) / wait(켜졌는데 실행 기록 없음) / stalled(켜졌는데 멈춘 듯) / off(꺼짐) */
function sp_autosync_info($conn, $uid) {
    sp_autosync_schema($conn);
    $task = sp_autosync_task_registered();
    $last = $conn->query("SELECT DATE_FORMAT(run_at, '%m-%d %H:%i') AS at,
            DATE_FORMAT(DATE_ADD(run_at, INTERVAL 30 MINUTE), '%H:%i') AS next_at,
            TIMESTAMPDIFF(MINUTE, run_at, NOW()) AS ago, ok_count, fail_count
        FROM spotify_autosync_runs ORDER BY id DESC LIMIT 1")->fetch_assoc();

    $s = $conn->prepare("SELECT DATE_FORMAT(run_at, '%m-%d %H:%i') AS at, ok, new_count, message
        FROM spotify_autosync_user WHERE user_id = ?");
    $s->bind_param('s', $uid);
    $s->execute();
    $mine = $s->get_result()->fetch_assoc();

    $recent = $last && (int) $last['ago'] <= 45;     // 30분마다 실행되므로 45분 안에 기록이 있으면 정상
    if ($task === false)      $state = 'off';
    elseif ($recent)          $state = 'on';
    elseif ($task === true)   $state = $last ? 'stalled' : 'wait';
    else                      $state = 'off';          // 작업 등록 여부를 알 수 없고 최근 실행도 없음
    return ['state' => $state, 'last' => $last, 'mine' => $mine, 'user_on' => sp_autosync_user_on($conn, $uid)];
}

/* DB의 UTC 시간을 한국 시간으로 표시 */
function sp_kst($utc) {
    if (!$utc) {
        return '아직 가져오지 않음';
    }

    return (new DateTimeImmutable(
        $utc,
        new DateTimeZone('UTC')
    ))
        ->setTimezone(new DateTimeZone('Asia/Seoul'))
        ->format('Y-m-d H:i');
}

/* 기존 result.php에서 호출하는 함수 이름 유지 */
function spotify_box($conn, $uid) {
    ?>
    <section
        class="panel"
        style="margin:20px 0;padding:24px;border-left:5px solid #1db954"
    >
        <h2 style="margin:0 0 8px">Spotify 청취 기록 연결</h2>

        <p>
            내 Spotify 계정으로 로그인하고 최근 들은 음악을 확인해 보십시오.
        </p>

        <a class="btn primary" href="spotify_connect.php">
            Spotify 연결 및 기록 관리
        </a>

        <p class="small muted">
            <?= spotify_ready()
                ? '데이터 수집 안내를 확인한 후 연결할 수 있습니다.'
                : '현재 연결 준비 중입니다. 데이터 수집 안내 화면은 미리 확인할 수 있습니다.'
            ?>
        </p>
    </section>
    <?php
}