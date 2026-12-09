<?php
// 가상 사용자 만들기 (관리자 전용)
//
// 왜 필요한가?
//   추천 곡의 일부는 "함께 들은 곡(협업 필터링)"으로 고릅니다.
//   → "내가 들은 곡 A 를 들은 다른 사람들이 곡 B 도 많이 들었다면 B 를 추천"
//   이 방식은 다른 사용자가 많아야 의미가 있으므로, 취향 유형이 있는 가상 사용자를 만들어 넣습니다.
//
// 어떻게 만드나? (무작위로 아무 곡이나 넣으면 추천이 엉뚱해지므로, 사람처럼 "취향"을 줍니다)
//   1. 취향 유형 6가지를 정합니다. (유형마다 좋아하는 장르 비율이 다름)
//   2. 유형마다 장르별 곡에 "인기 순위"를 매기고, 순위가 높을수록 많은 사람이 듣게 합니다. (실제 인기 곡처럼)
//      → 같은 유형끼리 인기 곡이 겹쳐서 "함께 들은 곡" 패턴이 생기고,
//        순위가 낮은 곡도 가끔 누군가는 들어서 특정 곡만 반복 추천되지 않습니다.
//   3. 사용자마다 좋아하는 가수 2~3명을 골라 그 가수 곡을 여러 곡 듣게 합니다. (사람마다 개성)
//   4. 나머지는 유형의 장르 비율대로 곡을 고르고, 5% 는 아무 장르에서나 고릅니다. (다른 유형과 이어지는 곡)
//   5. 재생 횟수: 좋아하는 가수 곡 4~20회, 인기 순위 상위 곡일수록 많이(1~10회)
//   6. 날짜: 최근 1~6개월 사이에 나눠 넣고, 최근일수록 많이 듣게 합니다. (월별 차트가 자연스럽게)
//   7. 연령대·성별은 취향 유형과 상관없이 고르게 줍니다. (연령대 4개 각 25%, 남·여 각 45%, 선택 안 함 10%)
//      → 유형과 묶어 버리면 "10대는 K-POP 을 많이 듣는다" 같은 결과가 우리가 넣은 설정 그대로 나오기 때문입니다.
//   - 아이디는 demo_001 처럼 만들어서 한 번에 지울 수 있고, 비밀번호는 무작위라 로그인할 수 없습니다.
//   - 만들 때마다 난수가 달라서, 같은 유형이라도 듣는 곡·가수·인기 순위가 매번 새로 정해집니다.
require 'db.php';
require 'lib.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
if (!is_admin($conn)) {
    $_SESSION['flash'] = '가상 사용자는 관리자만 만들 수 있어요.';
    header('Location: result.php'); exit;
}

// ---------- 취향 유형: [이름, 장르 비율, 인원 비율] ----------
const DEMO_TYPES = [
    '발라드파'   => [['발라드' => 0.6, '인디' => 0.25, 'R&B' => 0.15], 0.20],
    '힙합R&B파'  => [['힙합' => 0.55, 'R&B' => 0.35, '팝' => 0.10], 0.20],
    'K-POP파'    => [['K-POP' => 0.75, '팝' => 0.15, '발라드' => 0.10], 0.20],
    '인디밴드파' => [['인디' => 0.55, '록' => 0.25, '발라드' => 0.20], 0.15],
    '팝·EDM파'   => [['팝' => 0.45, '일렉트로닉' => 0.35, 'K-POP' => 0.20], 0.10],
    '잡식파'     => [['K-POP' => 0.2, '발라드' => 0.2, '힙합' => 0.15, 'R&B' => 0.15, '인디' => 0.15, '팝' => 0.15], 0.10],
    'J-POP파'    => [['J-POP' => 0.70, 'K-POP' => 0.15, '록' => 0.15], 0.05],
];
const DEMO_LIKE = "demo\\_%";      // 가상 사용자 아이디 모양 (demo_001 ...)

function demo_delete($conn) {
    $conn->query("DELETE FROM plays  WHERE user_id LIKE '" . DEMO_LIKE . "'");
    $n = $conn->affected_rows;
    $conn->query("DELETE FROM shares WHERE user_id LIKE '" . DEMO_LIKE . "'");
    $conn->query("DELETE FROM users  WHERE user_id LIKE '" . DEMO_LIKE . "'");
    return [$conn->affected_rows, $n];
}

// 비율(가중치)대로 하나 고르기
function pick_weighted($weights) {
    $r = mt_rand() / mt_getrandmax() * array_sum($weights);
    foreach ($weights as $k => $w) { if (($r -= $w) <= 0) return $k; }
    return array_key_last($weights);
}

function demo_create($conn, $count) {
    mt_srand(random_int(1, 2147483647));                  // 누를 때마다 다른 난수 → 매번 다른 결과

    // 장르별 곡 목록 (유튜브 주소가 있는 곡만 → 추천·전체 재생에 바로 쓸 수 있게)
    $pool = [];
    foreach ($conn->query("SELECT track_id, artist, genre FROM tracks WHERE youtube_url <> '' ORDER BY track_id") as $t)
        $pool[$t['genre']][] = $t;

    // 유형마다 장르별 "인기 순위" (유형마다 따로 섞어서, 같은 장르라도 유형별 인기 곡이 다름)
    $ranked = [];
    foreach (DEMO_TYPES as $type => [$genres]) {
        foreach ($genres as $g => $w) {
            $list = $pool[$g] ?? [];
            shuffle($list);
            $ranked[$type][$g] = $list;
        }
    }

    // 유형별 인원 (비율대로 나누고 남는 인원은 첫 유형에)
    $people = [];
    foreach (DEMO_TYPES as $type => [, $ratio]) $people[$type] = (int) floor($count * $ratio);
    $people[array_key_first($people)] += $count - array_sum($people);

    $hash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);   // 무작위 비밀번호 → 로그인 불가
    $addUser = $conn->prepare("INSERT INTO users (user_id, password, name, age_group, gender) VALUES (?, ?, ?, ?, ?)");
    $addPlay = $conn->prepare("INSERT INTO plays (user_id, track_id, played_on, play_count, source_key) VALUES (?, ?, ?, ?, ?)");
    $allGenres = array_keys($pool);

    $conn->begin_transaction();
    demo_delete($conn);                                    // 예전 가상 사용자는 지우고 새로 만듦
    $no = 0; $rows = 0;
    foreach ($people as $type => $howMany) {
        $genres = DEMO_TYPES[$type][0];
        for ($i = 0; $i < $howMany; $i++) {
            $no++;
            $uid  = sprintf('demo_%03d', $no);
            $name = sprintf('가상%02d·%s', $no, $type);
            $age    = AGE_GROUPS[mt_rand(0, count(AGE_GROUPS) - 1)];          // 연령대: 고르게
            $r      = mt_rand(1, 100);
            $gender = $r <= 45 ? '남' : ($r <= 90 ? '여' : null);              // 성별: 남 45% · 여 45% · 선택 안 함 10%
            $addUser->bind_param('sssss', $uid, $hash, $name, $age, $gender);
            $addUser->execute();

            $want = mt_rand(30, 70);                       // 이 사람이 들은 곡 수
            $songs = [];                                   // track_id => 재생 횟수

            // ① 좋아하는 가수 2~3명: 그 가수 곡을 여러 곡
            for ($k = mt_rand(2, 3); $k > 0; $k--) {
                $list = $pool[pick_weighted($genres)] ?? [];
                if (!$list) continue;
                $artist = $list[mt_rand(0, count($list) - 1)]['artist'];
                $mine = array_values(array_filter($list, fn($t) => $t['artist'] === $artist));
                shuffle($mine);
                foreach (array_slice($mine, 0, mt_rand(3, 8)) as $t) $songs[$t['track_id']] = mt_rand(4, 20);
            }
            // ② 나머지: 장르 비율대로 고르되, 인기 순위가 높은 곡일수록 잘 뽑힘
            //    순위 = 곡 수 × (0~1 난수)^2.5  → 상위 곡은 자주, 하위 곡도 가끔 뽑힘
            //    5% 는 아무 장르의 아무 곡 (다른 유형과 이어지는 곡)
            for ($guard = 0; count($songs) < $want && $guard < 500; $guard++) {
                if (mt_rand(1, 100) <= 5) {
                    $list = $pool[$allGenres[mt_rand(0, count($allGenres) - 1)]];
                    $t = $list[mt_rand(0, count($list) - 1)];
                    $hot = 0.0;
                } else {
                    $list = $ranked[$type][pick_weighted($genres)] ?? [];
                    if (!$list) continue;
                    $u = mt_rand() / mt_getrandmax();
                    $rank = min(count($list) - 1, (int) floor(count($list) * pow($u, 2.5)));
                    $t = $list[$rank];
                    $hot = 1 - $rank / count($list);           // 1 에 가까울수록 인기 곡
                }
                if (!isset($songs[$t['track_id']])) $songs[$t['track_id']] = 1 + (int) round($hot * $hot * mt_rand(0, 9));
            }

            // ④ 날짜: 이 사람은 최근 30~180일 동안 들었고, 최근일수록 많이 들음 (한 곡을 1~3번에 나눠 기록)
            $span = mt_rand(30, 180);
            foreach ($songs as $tid => $plays) {
                $parts = min($plays, mt_rand(1, 3));
                for ($p = 0; $p < $parts; $p++) {
                    $cnt  = $p < $parts - 1 ? intdiv($plays, $parts) : $plays - intdiv($plays, $parts) * ($parts - 1);
                    $r    = mt_rand() / mt_getrandmax();
                    $date = date('Y-m-d', strtotime('-' . (int) floor($span * $r * $r) . ' days'));
                    $key  = "demo:$tid:$p";
                    $addPlay->bind_param('sisis', $uid, $tid, $date, $cnt, $key);
                    $addPlay->execute();
                    $rows++;
                }
            }
        }
    }
    $conn->commit();
    return [$no, $rows];
}

// ---------- 버튼 처리 ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(form_token(), (string) ($_POST['token'] ?? ''))) {
        $_SESSION['flash'] = '요청이 올바르지 않아요. 화면을 새로고침한 뒤 다시 눌러 주세요.';
    } elseif (($_POST['action'] ?? '') === 'create') {
        $count = in_array((int) ($_POST['count'] ?? 0), [40, 80, 120], true) ? (int) $_POST['count'] : 80;
        [$n, $rows] = demo_create($conn, $count);
        $_SESSION['flash'] = "가상 사용자 {$n}명과 청취 기록 {$rows}줄을 만들었어요.";
    } elseif (($_POST['action'] ?? '') === 'delete') {
        [$n, $rows] = demo_delete($conn);
        $_SESSION['flash'] = "가상 사용자 {$n}명과 청취 기록 {$rows}줄을 지웠어요.";
    }
    header('Location: demo_users.php'); exit;
}

// ---------- 지금 상태 ----------
$users = $conn->query("SELECT COUNT(*) FROM users WHERE user_id LIKE '" . DEMO_LIKE . "'")->fetch_row()[0];
$stat  = $conn->query("SELECT COUNT(*) AS rows_n, COUNT(DISTINCT track_id) AS songs, COALESCE(SUM(play_count), 0) AS plays
                       FROM plays WHERE user_id LIKE '" . DEMO_LIKE . "'")->fetch_assoc();
$byType = [];
foreach ($conn->query("SELECT name FROM users WHERE user_id LIKE '" . DEMO_LIKE . "'") as $r) {
    $type = explode('·', $r['name'], 2)[1] ?? '?';
    $byType[$type] = ($byType[$type] ?? 0) + 1;
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>가상 사용자 - 음악 추천 대시보드</title>
<link rel="stylesheet" href="style.css">
<script src="theme.js"></script>
</head>
<body class="has-nav">
<?php side_nav($conn, 'demo'); ?>
<div class="app">
  <div class="topbar">
    <span class="who">가상 사용자 <small class="muted">협업 필터링용</small></span>
  </div>
  <?php flash(); ?>

  <section>
    <h2 class="sec-title">지금 상태</h2>
    <div class="summary">
      <div class="sum-card"><div class="lab">가상 사용자</div><div class="val"><?= (int) $users ?>명</div></div>
      <div class="sum-card"><div class="lab">청취 기록</div><div class="val"><?= number_format($stat['plays']) ?>회 <small><?= (int) $stat['songs'] ?>곡</small></div></div>
    </div>
    <?php if ($byType): ?>
      <p class="small muted" style="margin-top:8px">
        <?php foreach ($byType as $t => $n): ?><span class="tag"><?= h($t) ?> <?= $n ?>명</span> <?php endforeach; ?>
      </p>
    <?php endif; ?>
  </section>

  <section>
    <h2 class="sec-title">만들기 / 지우기</h2>
    <div class="panel row-between">
      <form method="post" class="row-between" style="flex:1" id="create-form">
        <input type="hidden" name="token" value="<?= h(form_token()) ?>">
        <input type="hidden" name="action" value="create">
        <p class="small">인원을 고르고 만들면, 예전 가상 사용자는 지우고 새로 만들어요. <span class="muted">(진짜 사용자 기록은 그대로)</span></p>
        <select name="count" id="demo-count"><option>40</option><option selected>80</option><option>120</option></select>
        <!-- 바로 만들지 않고, 먼저 확인 창(비율·주의사항)을 띄웁니다 -->
        <button class="btn primary" type="button" id="btn-create">가상 사용자 만들기</button>
      </form>
      <?php if ($users): ?>
      <form method="post" onsubmit="return confirm('가상 사용자와 그 기록을 모두 지울까요?');">
        <input type="hidden" name="token" value="<?= h(form_token()) ?>">
        <input type="hidden" name="action" value="delete">
        <button class="btn danger" type="submit">모두 지우기</button>
      </form>
      <?php endif; ?>
    </div>
  </section>

  <section>
    <h2 class="sec-title">어떻게 만드나요?</h2>
    <div class="panel">
      <p class="small">무작위로 아무 곡이나 넣으면 "함께 들은 곡" 추천이 엉뚱해지므로, 실제 사람처럼 <b>취향 유형</b>을 줘서 만들어요.</p>
      <table class="count-table" style="margin:10px 0">
        <tr><th>취향 유형</th><th>좋아하는 장르 비율</th><th>인원 비율</th></tr>
        <?php foreach (DEMO_TYPES as $type => [$genres, $ratio]): ?>
          <tr><td><?= h($type) ?></td>
              <td><?= h(implode(' · ', array_map(fn($g, $w) => $g . ' ' . round($w * 100) . '%', array_keys($genres), $genres))) ?></td>
              <td><?= round($ratio * 100) ?>%</td></tr>
        <?php endforeach; ?>
      </table>
      <ol class="small" style="margin:0;padding-left:20px">
        <li>유형마다 장르별 곡에 <b>인기 순위</b>를 매기고, 순위가 높은 곡일수록 많은 사람이 듣게 해요. → 같은 유형끼리 인기 곡이 겹쳐 "함께 들은 곡" 패턴이 생기고, 순위가 낮은 곡도 가끔 누군가 들어서 특정 곡만 추천되지 않아요.</li>
        <li>사람마다 <b>좋아하는 가수 2~3명</b>을 골라 그 가수 곡을 3~8곡씩 들어요. → 같은 유형이라도 사람마다 달라요.</li>
        <li>곡은 유형의 장르 비율대로 고르고, <b>5%는 아무 장르의 아무 곡</b>이에요. → 다른 유형과 이어지는 곡이 생겨요.</li>
        <li>한 사람당 30~70곡, 재생 횟수는 좋아하는 가수 곡 4~20회, 나머지는 인기 곡일수록 많이(1~10회) 들어요.</li>
        <li>곡을 새로 추가했다면 <b>다시 만들기</b>를 누르세요. 그때 있는 곡 전체로 새로 만들어요.</li>
        <li>만들 때마다 난수가 달라서, 같은 유형이라도 <b>누가 어떤 곡을 듣는지는 매번 새로</b> 정해져요.</li>
        <li>날짜는 최근 1~6개월에 나눠 넣고, 최근일수록 많이 들은 것으로 만들어요.</li>
        <li><b>연령대·성별은 취향 유형과 상관없이 고르게</b> 줘요. (연령대 4개 각 25%, 남·여 각 45%, 선택 안 함 10%)
            유형과 묶으면 "10대는 K-POP을 많이 듣는다" 같은 결과가 우리가 넣은 설정 그대로 나와 버리기 때문이에요.</li>
        <li>아이디는 demo_001 처럼 만들어서 한 번에 지울 수 있고, 비밀번호가 무작위라 로그인은 안 돼요.</li>
      </ol>
    </div>
  </section>
</div>

<!-- 만들기 확인 창: 고른 인원이 유형별로 몇 명씩 되는지, 곡을 어떻게 고르는지, 주의사항 -->
<div class="scrim" id="demo-modal" hidden>
  <div class="panel demo-modal" role="dialog" aria-modal="true" aria-labelledby="demo-modal-title">
    <h2 class="sec-title" id="demo-modal-title">가상 사용자 <span id="m-count">80</span>명을 만들까요?</h2>

    <h3 class="demo-h">① 취향 유형별 인원</h3>
    <table class="count-table">
      <tr><th>취향 유형</th><th>좋아하는 장르</th><th>인원</th></tr>
      <tbody id="m-types"></tbody>
    </table>

    <h3 class="demo-h">② 한 사람의 기록은 이렇게 만들어요</h3>
    <ul class="small demo-list">
      <li>들은 곡 수: <b>30~70곡</b> (사람마다 다름)</li>
      <li>좋아하는 가수 <b>2~3명</b>의 곡을 3~8곡씩 → 4~20회 재생</li>
      <li>나머지 곡의 <b>95%</b>는 내 유형의 장르 비율대로, 인기 순위가 높은 곡일수록 잘 뽑혀요 → 1~10회 재생</li>
      <li>나머지 곡의 <b>5%</b>는 아무 장르의 아무 곡 → 다른 유형과 이어지는 곡</li>
      <li>날짜: 최근 1~6개월, 최근일수록 많이</li>
      <li>연령대·성별: 취향 유형과 <b>상관없이 고르게</b> (연령대 각 25%, 남·여 각 45%, 선택 안 함 10%)</li>
      <li>같은 힙합R&amp;B파라도 <b>사람마다 고르는 곡이 다르고</b>, 유형의 인기 순위도 <b>만들 때마다 새로</b> 정해져요. (장르 비율만 같음)</li>
    </ul>

    <h3 class="demo-h">③ 주의사항</h3>
    <ul class="small demo-list warn">
      <li>지금 있는 가상 사용자 <b><?= (int) $users ?>명</b>은 <b>지우고 새로</b> 만들어요. 진짜 사용자 기록은 그대로예요.</li>
      <li>만드는 동안(몇 초) 사이트가 잠깐 멈춰요. 다른 사람이 쓰는 중이면 잠시 기다렸다 눌러 주세요.</li>
      <li>누를 때마다 <b>결과가 새로 달라져요.</b> 발표 직전에 다시 만들면 시연할 때 보이는 추천 곡도 바뀌니, 시연 화면을 미리 확인해 두세요.</li>
      <li>곡을 새로 추가했다면 다시 만들어야 새 곡도 "함께 들은 곡" 추천에 들어가요.</li>
      <li>가상 사용자는 로그인할 수 없고, 발표·보고서에는 <b>가상 데이터임을 밝혀 주세요.</b></li>
      <li>또래 비교에서 연령대·성별 차이가 거의 없게 나오는 것이 정상이에요. (고르게 넣었기 때문) 실제 차이는 <b>실제 사용자</b>가 모여야 보여요.</li>
    </ul>

    <div class="row" style="margin-top:14px">
      <button class="btn" type="button" id="m-cancel">취소</button>
      <button class="btn primary" type="button" id="m-ok">만들기</button>
    </div>
  </div>
</div>

<script>
(function () {
  // PHP 의 DEMO_TYPES (유형 → [장르 비율, 인원 비율]) 를 그대로 가져옵니다.
  var TYPES = <?= json_encode(DEMO_TYPES, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  var form = document.getElementById('create-form'), modal = document.getElementById('demo-modal');
  var esc = function (t) { var d = document.createElement('div'); d.textContent = t; return d.innerHTML; };

  // 인원 나누기: PHP(demo_create)와 똑같이 → 비율대로 내림, 남는 인원은 첫 유형에
  function split(count) {
    var names = Object.keys(TYPES), people = {}, sum = 0;
    names.forEach(function (n) { people[n] = Math.floor(count * TYPES[n][1]); sum += people[n]; });
    people[names[0]] += count - sum;
    return people;
  }

  document.getElementById('btn-create').onclick = function () {
    var count = Number(document.getElementById('demo-count').value), people = split(count), rows = '';
    Object.keys(TYPES).forEach(function (n) {
      var genres = Object.keys(TYPES[n][0]).map(function (g) { return g + ' ' + Math.round(TYPES[n][0][g] * 100) + '%'; }).join(' · ');
      rows += '<tr><td>' + esc(n) + '</td><td>' + esc(genres) + '</td><td><b>' + people[n] + '명</b> <span class="muted">(' + Math.round(TYPES[n][1] * 100) + '%)</span></td></tr>';
    });
    document.getElementById('m-types').innerHTML = rows;
    document.getElementById('m-count').textContent = count;
    modal.hidden = false;
  };
  var close = function () { modal.hidden = true; };
  document.getElementById('m-cancel').onclick = close;
  modal.onclick = function (e) { if (e.target === modal) close(); };
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') close(); });
  document.getElementById('m-ok').onclick = function () {
    this.disabled = true; this.textContent = '만드는 중…';
    form.submit();
  };
})();
</script>
</body>
</html>
