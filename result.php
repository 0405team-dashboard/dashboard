<?php
// 결과 화면 (로그인 후): 요약 → 취향 저격 아티스트(공유하기) → 추천 플레이리스트 → 추천 곡 → 차트
require 'db.php';
require 'lib.php';
require 'spotify.php';
if (!isset($_SESSION['user_id'])) { header('Location: index.php'); exit; }   // 로그인 안 했으면 메인으로
$uid  = $_SESSION['user_id'];
$name = $_SESSION['name'];

$a      = analyze($conn, $uid);                 // 장르·가수별 청취 횟수
$total  = $a['total'];
$recs   = recommend_songs($a, 5, $conn);        // 추천 곡 5개 (취향 + 함께 들은 곡 + 다양성)
$artist = recommend_artist($a);                 // 공유 팜플렛에 들어갈 추천 아티스트
// 추천 플레이리스트에 쓸 장르: '기타'(장르를 아직 모르는 곡)는 빼고 많이 들은 순서
$realGenres = array_diff_key($a['genres'], ['기타' => 0]);
$top    = array_key_first($realGenres ?: $a['genres']);   // 최다 장르 ('기타'만 있으면 기타)

// 월별 청취 수 (최근 6개월)
$stmt = $conn->prepare(
    "SELECT DATE_FORMAT(played_on, '%Y-%m') AS ym, SUM(play_count) AS plays
     FROM plays
     WHERE user_id = ? AND played_on >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
     GROUP BY ym ORDER BY ym");
$stmt->bind_param('s', $uid);
$stmt->execute();
$found = [];
foreach ($stmt->get_result() as $r) $found[$r['ym']] = (int) $r['plays'];

// 최근 6개월을 먼저 0으로 만들어 두고, 기록이 있는 달만 채웁니다. (기록 없는 달도 0으로 표시)
$monthly = [];
for ($i = 5; $i >= 0; $i--) {
    $ym = date('Y-m', strtotime(date('Y-m-01') . " -$i month"));
    $monthly[] = ['ym' => $ym, 'plays' => $found[$ym] ?? 0];
}

// 장르별 곡 수 (플레이리스트 카드에 표시)
$genreSongs = [];
foreach ($conn->query("SELECT genre, COUNT(*) AS n FROM tracks GROUP BY genre") as $r) $genreSongs[$r['genre']] = $r['n'];
// 플레이리스트 이름·설명 (장르 자동 조회로 생길 수 있는 장르까지). 여기 없는 장르는 "○○ 모음"으로 나옵니다.
$playlistName = ['발라드' => '새벽 감성 발라드', '인디' => '잔잔한 인디 모음', 'R&B' => '밤에 듣는 R&B',
                 '힙합' => '리듬 타는 힙합', 'K-POP' => '신나는 K-POP', '팝' => '귀에 꽂히는 팝',
                 '일렉트로닉' => '심장이 뛰는 일렉트로닉', '록' => '볼륨 올리는 록', '재즈' => '느긋한 재즈 한 잔',
                 '클래식' => '마음이 차분해지는 클래식', '메탈' => '묵직한 메탈', '컨트리' => '햇살 같은 컨트리·포크',
                 '레게' => '여유로운 레게'];
$playlistDesc = ['발라드'     => '마음을 천천히 울리는 감성 발라드',
                 '인디'       => '가볍게 흘려 듣기 좋은 밴드·인디 음악',
                 'R&B'        => '밤에 어울리는 부드러운 R&B',
                 '힙합'       => '리듬감 넘치는 국내 힙합',
                 'K-POP'      => '기분 전환에 좋은 아이돌 히트곡',
                 '팝'         => '한 번 들으면 흥얼거리게 되는 팝송',
                 '일렉트로닉' => '신나는 비트의 전자 음악',
                 '록'         => '시원하게 터지는 기타 사운드',
                 '재즈'       => '조용한 밤에 어울리는 재즈',
                 '클래식'     => '공부하거나 쉴 때 듣기 좋은 클래식',
                 '메탈'       => '강렬한 사운드의 메탈',
                 '컨트리'     => '어쿠스틱 기타가 편안한 컨트리·포크',
                 '레게'       => '느긋한 리듬의 레게'];

// 추천 플레이리스트에 쓸 장르: 곡이 너무 적은 장르(예: 재즈 1곡)는 플레이리스트가 빈약하므로 뺍니다.
// (차트와 '최다 장르'에는 그대로 나옵니다)
const PLAYLIST_MIN_SONGS = 10;
$plGenres = array_filter($realGenres, fn($plays, $g) => ($genreSongs[$g] ?? 0) >= PLAYLIST_MIN_SONGS, ARRAY_FILTER_USE_BOTH);

// 또래 비교 (peers.php): 기본은 가상 사용자 포함, 주소에 ?peer=real 을 붙이면 실제 사용자만
require_once 'peers.php';
$withDemo = ($_GET['peer'] ?? '') !== 'real';
$people   = peer_people($conn, $withDemo);
$stmt = $conn->prepare("SELECT age_group, gender FROM users WHERE user_id = ?");
$stmt->bind_param('s', $uid);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();
$myShare = $people[$uid]['share'] ?? [];
arsort($myShare);
$demoN = count(array_filter(array_keys($people), fn($id) => str_starts_with((string) $id, 'demo_')));
$realN = count($people) - $demoN;
$notMe = fn($id) => (string) $id !== (string) $uid;                       // 비교할 때 나는 빼고
$byAge    = $me['age_group'] ? peer_avg($people, fn($u, $id) => $notMe($id) && $u['age'] === $me['age_group']) : null;
$byGender = $me['gender']    ? peer_avg($people, fn($u, $id) => $notMe($id) && $u['gender'] === $me['gender']) : null;
$peerSongs   = ($byAge && $byAge['n'] >= PEER_MIN) ? peer_top_songs($conn, $uid, $me['age_group'], $withDemo, 4) : [];
$ageChart    = peer_chart($people, 'age', AGE_GROUPS);
$genderChart = peer_chart($people, 'gender', GENDERS);
$peerGenres  = array_slice(array_keys(peer_avg($people, fn() => true)['avg']), 0, 7);   // 차트에 쓸 장르 7개 (나머지는 '그 외')

// 공유 링크 주소
$shareUrl = '';
if ($total) {
    // 터널(ngrok)로 들어오면 바깥 주소는 https 이므로, 터널이 알려 주는 X-Forwarded-Proto 도 봅니다.
    $https    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    $scheme   = $https ? 'https' : 'http';
    $shareUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/share.php?code=' . share_code($conn, $uid);
}
$reason = $artist ? $artist['genre'] . ' 장르를 ' . share($a, $artist['genre']) . '% 들어서 추천했어요' : '';
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= h($name) ?>님의 음악 분석</title>
<link rel="stylesheet" href="style.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js"></script>
<script src="theme.js"></script>
</head>
<body class="has-nav">
<?php side_nav($conn, 'result'); ?>
<div class="app">
  <div class="topbar">
    <span class="who"><?= h($name) ?>님의 음악 분석</span>
  </div>
  <?php flash(); ?>
  <?php upload_result_card(); ?>

<?php if ($total == 0): ?>
  <?php upload_card($name, '기록을 올리거나 아래 곡을 재생하면, 취향을 분석해서 음악을 추천해 드려요.', 'result.php'); ?>
<?php else: ?>

  <!-- 1. 한눈에 요약 -->
  <section id="sec-summary">
    <h2 class="sec-title">한눈에 요약</h2>
    <div class="summary">
      <div class="sum-card">
        <div class="lab">총 청취 곡</div>
        <div class="val"><?= $a['songs'] ?>곡 <small>재생 <?= $total ?>회</small></div>
      </div>
      <div class="sum-card">
        <div class="lab">최다 장르</div>
        <div class="val"><?= h($top) ?> <small><?= share($a, $top) ?>%</small></div>
      </div>
    </div>
  </section>

  <!-- 1-1. 취향 저격 아티스트: 공유하기 버튼은 공유할 내용 바로 옆에 둡니다 -->
  <?php if ($artist): ?>
  <section class="panel pick-artist">
    <?= artist_avatar($conn, $artist['artist'], 'sm') ?>
    <div class="pa-text">
      <span class="muted small">취향 저격 아티스트 · 일치도 <?= $artist['score'] ?>%</span>
      <b><?= h($artist['artist']) ?></b>
      <span class="muted small"><?= h($reason) ?></span>
    </div>
    <button class="btn primary" id="btn-share" type="button">공유하기</button>
  </section>
  <?php endif; ?>

  <!-- 2. 추천 플레이리스트 TOP 3 (많이 들은 장르 순서, 순위가 높을수록 진한 배경) -->
  <?php if ($plGenres): ?>
  <section id="sec-playlist">
    <h2 class="sec-title">추천 플레이리스트 TOP <?= min(3, count($plGenres)) ?></h2>
    <div class="pl-grid">
      <?php $plLists = []; $i = 0; foreach (array_slice($plGenres, 0, 3, true) as $genre => $plays): $i++; ?>
        <div class="pl r<?= $i ?>">
          <span class="badge"><?= $i ?></span>
          <span class="name"><?= h($playlistName[$genre] ?? $genre . ' 모음') ?></span>
          <span class="desc"><?= h($playlistDesc[$genre] ?? $genre . ' 장르 곡 모음') ?></span>
          <?php $songs = playlist_play_songs($a, $genre, 30);                // 목록 = [전체 재생]과 같은 곡 (최대 30곡)
                if (!$songs) $songs = playlist_songs($a, $genre, 10);         // 영상 주소가 하나도 없으면 곡 이름만이라도 10곡
                $all   = play_all_link($songs, 30);
                $plLists[$i] = ['name' => $playlistName[$genre] ?? $genre . ' 모음', 'songs' => $songs];   // 아래 넓은 목록 칸에서 사용
                $singers = array_slice(array_unique(array_column(array_slice($songs, 0, 10), 'artist')), 0, 3); ?>
          <span class="why">내가 들은 곡의 <?= share($a, $genre) ?>%가 <?= h($genre) ?>예요</span>
          <span class="cnt"><?= h(implode(' · ', $singers)) ?> 등 <?= (int) ($genreSongs[$genre] ?? 0) ?>곡</span>
          <span class="tag">기준 · <?= h($genre) ?></span>
          <button type="button" class="pl-open" data-pl="<?= $i ?>" data-count="<?= count($songs) ?>" aria-controls="pl-panel-<?= $i ?>" aria-expanded="false">▸ 곡 목록 보기 (<?= count($songs) ?>곡)</button>
          <?php if ($all['count']): ?>
            <a class="playall" href="<?= h($all['url']) ?>" target="_blank" rel="noopener">▶ 전체 재생 <span class="n"><?= $all['count'] ?>곡</span></a>
          <?php else: ?>
            <span class="playall off" aria-disabled="true">▶ 전체 재생 준비 중</span>
            <span class="sub">곡의 유튜브 영상 주소가 등록되면 이어서 들을 수 있어요</span>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <!-- 곡 목록: 카드 안이 아니라 세 카드 아래에 넓게 펼침 (한 번에 하나만, 처음 10곡 + 더 보기) -->
    <?php foreach ($plLists as $n => $pl): $cnt = count($pl['songs']); ?>
      <div class="pl-panel" id="pl-panel-<?= $n ?>" hidden>
        <div class="pl-panel-head">
          <b><?= h($pl['name']) ?></b> <span class="muted small"><?= $cnt ?>곡 · [전체 재생]과 같은 순서</span>
          <button type="button" class="pl-close" data-pl="<?= $n ?>">닫기 ✕</button>
        </div>
        <div class="pl-list">
          <?php foreach ($pl['songs'] as $k => $t): ?>
            <?php if ($k >= 10): ?><div class="pl-extra"><?php endif; ?>
            <?php song_row($t, $k + 1); ?>
            <?php if ($k >= 10): ?></div><?php endif; ?>
          <?php endforeach; ?>
        </div>
        <?php if ($cnt > 10): ?>
          <button type="button" class="pl-more" data-more="<?= $cnt - 10 ?>"><?= $cnt - 10 ?>곡 더 보기 ▾</button>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    <script>
    // 곡 목록 열기·닫기: 카드의 [곡 목록 보기]를 누르면 아래 넓은 칸에 그 플레이리스트만 펼침
    //   재생 버튼을 누르면 화면이 새로고침되므로, 열어 둔 목록을 브라우저에 잠깐 기억했다가 다시 펼침
    (function () {
      const sec = document.getElementById('sec-playlist');
      function show(n, scroll) {
        sec.querySelectorAll('.pl-panel').forEach(function (p) { p.hidden = p.id !== 'pl-panel-' + n; });
        sec.querySelectorAll('.pl').forEach(function (c, i) { c.classList.toggle('sel', String(i + 1) === String(n)); });
        sec.querySelectorAll('.pl-open').forEach(function (b) {
          const on = b.dataset.pl === String(n);
          b.setAttribute('aria-expanded', on ? 'true' : 'false');
          b.textContent = on ? '▾ 곡 목록 닫기' : '▸ 곡 목록 보기 (' + b.dataset.count + '곡)';
        });
        try { n ? sessionStorage.setItem('plOpen', n) : sessionStorage.removeItem('plOpen'); } catch (e) {}
        const p = document.getElementById('pl-panel-' + n);
        if (p && scroll) p.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      }
      sec.querySelectorAll('.pl-open').forEach(function (b) {
        b.addEventListener('click', function () {
          const open = b.getAttribute('aria-expanded') === 'true';
          show(open ? '' : b.dataset.pl, !open);
        });
      });
      sec.querySelectorAll('.pl-close').forEach(function (b) { b.addEventListener('click', function () { show('', false); }); });
      sec.querySelectorAll('.pl-more').forEach(function (b) {
        b.addEventListener('click', function () {
          const p = b.closest('.pl-panel'); const all = p.classList.toggle('all');
          b.textContent = all ? '접기 ▴' : b.dataset.more + '곡 더 보기 ▾';
        });
      });
      let saved = ''; try { saved = sessionStorage.getItem('plOpen') || ''; } catch (e) {}
      if (saved && document.getElementById('pl-panel-' + saved)) show(saved, false);
    })();
    </script>
  </section>
  <?php endif; ?>
<?php endif; ?>

  <!-- 3. 추천 곡 -->
  <?php if ($recs): ?>
  <section id="sec-recs">
    <h2 class="sec-title"><?= $total ? '추천 곡' : '먼저 들어 볼 만한 곡' ?></h2>
    <div class="mini-grid">
      <?php foreach ($recs as $i => $s):
          song_card($s, 'result.php', $i + 1, $s['why']);      // 곡마다 추천 이유 표시
      endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

<?php if ($total > 0): ?>
  <!-- 4. 청취 분석 차트 -->
  <section id="sec-charts">
    <h2 class="sec-title">청취 분석 차트</h2>
    <div class="charts">
      <div class="panel"><div class="chart-title">장르별 비율</div><div class="chart-box"><canvas id="genreChart"></canvas></div></div>
      <div class="panel"><div class="chart-title">월별 청취 수 (최근 6개월)</div><div class="chart-box"><canvas id="monthChart"></canvas></div></div>
    </div>
  </section>

  <!-- 4-1. 또래와 비교: 연령대·성별이 같은 사람들의 평균 장르 비율과 비교 -->
  <section id="sec-peers">
    <h2 class="sec-title">또래와 비교</h2>
    <p class="small muted peer-basis">
      <?php if ($withDemo): ?>
        기준: <b>가상 사용자 포함</b> (실제 <?= $realN ?>명 · 가상 <?= $demoN ?>명) · <a href="result.php?peer=real#sec-peers">실제 사용자만 보기</a>
      <?php else: ?>
        기준: <b>실제 사용자만</b> (<?= $realN ?>명) · <a href="result.php#sec-peers">가상 사용자 포함해서 보기</a>
      <?php endif; ?>
      · <?= PEER_MIN ?>명 미만인 그룹은 보여 주지 않아요.
    </p>

    <?php if (!$me['age_group'] && !$me['gender']): ?>
      <form class="panel row-between" method="post" action="profile.php">
        <input type="hidden" name="token" value="<?= h(form_token()) ?>">
        <input type="hidden" name="back" value="result">
        <p class="small">연령대·성별을 알려 주시면 <b>내 또래와 취향을 비교</b>해 드려요. <span class="muted">(다른 사람에게 보이지 않아요)</span></p>
        <?php profile_fields(); ?>
        <button class="btn primary" type="submit">저장하고 비교하기</button>
      </form>
    <?php else: ?>
      <div class="peer-grid">
        <?php foreach ([[$me['age_group'], $byAge], [$me['gender'] ? $me['gender'] . '성' : null, $byGender]] as [$label, $grp]):
              if (!$label) continue; ?>
          <div class="panel peer-card">
            <?php if ($grp['n'] < PEER_MIN): ?>
              <b><?= h($label) ?></b>
              <p class="small muted">아직 <?= h($label) ?> 사용자가 <?= $grp['n'] ?>명이라 비교할 수 없어요. (<?= PEER_MIN ?>명 이상 필요)</p>
            <?php else: ?>
              <span class="muted small"><?= h($label) ?> <?= $grp['n'] ?>명과 비교</span>
              <b class="peer-say"><?= h(peer_sentence($label, $myShare, $grp['avg'])) ?></b>
              <?php peer_cmp_rows($myShare, $grp['avg'], $label . ' 평균'); ?>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="small muted" style="margin-top:6px">연령대·성별은 <a href="profile.php">내 정보</a>에서 바꿀 수 있어요.</p>
    <?php endif; ?>

    <div class="charts" style="margin-top:12px">
      <div class="panel"><div class="chart-title">연령대별 장르 비율</div>
        <div class="chart-box"><?php if ($ageChart): ?><canvas id="peerAgeChart"></canvas><?php else: ?><p class="small muted">아직 <?= PEER_MIN ?>명 이상인 연령대가 없어요.</p><?php endif; ?></div></div>
      <div class="panel"><div class="chart-title">성별 장르 비율</div>
        <div class="chart-box"><?php if ($genderChart): ?><canvas id="peerGenderChart"></canvas><?php else: ?><p class="small muted">아직 <?= PEER_MIN ?>명 이상인 성별 그룹이 없어요.</p><?php endif; ?></div></div>
    </div>

    <?php if ($peerSongs): ?>
      <h3 class="sec-title" style="margin-top:14px;font-size:15px"><?= h($me['age_group']) ?> 사용자들이 많이 들은 곡 <small class="muted">(내가 아직 안 들은 곡)</small></h3>
      <div class="mini-grid">
        <?php foreach ($peerSongs as $t)
            song_card($t, 'result.php', null, $me['age_group'] . ' ' . $byAge['n'] . '명 중 ' . $t['listeners'] . '명이 들었어요'); ?>
      </div>
    <?php endif; ?>

    <script>
    // 그룹별 장르 비율을 100% 가로 막대로 (장르 7개 + 그 외)
    (function () {
      if (!window.Chart) return;
      const P = <?= json_encode(['age' => $ageChart, 'gender' => $genderChart, 'genres' => $peerGenres], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
      // 다크 모드에서는 밝은 파스텔 대신 조금 어두운 색을 씁니다.
      const dark = document.documentElement.getAttribute('data-theme') === 'dark';
      const colors = dark ? ['#7b6cd9', '#a88d45', '#b0677b', '#4f8ca6', '#5d9661', '#b07c48', '#8f69ad']
                          : ['#b6a9ee', '#f0dfae', '#f2b9c4', '#a9d8ea', '#b8e0b0', '#f5c99b', '#d9b8e8'];
      const pct = (x, g) => Math.round((x.avg[g] || 0) * 100);
      function draw(id, groups) {
        const el = document.getElementById(id);
        if (!el || !groups.length) return;
        const sets = P.genres.map((g, i) => ({ label: g, data: groups.map(x => pct(x, g)), backgroundColor: colors[i] }));
        sets.push({ label: '그 외', data: groups.map(x => Math.max(0, 100 - P.genres.reduce((s, g) => s + pct(x, g), 0))), backgroundColor: dark ? '#4a4658' : '#dddddd' });
        new Chart(el, {
          type: 'bar',
          data: { labels: groups.map(x => x.label), datasets: sets },
          options: {
            indexAxis: 'y', maintainAspectRatio: false,
            scales: { x: { stacked: true, max: 100, ticks: { callback: v => v + '%' } }, y: { stacked: true } },
            plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, padding: 8 } },
                       tooltip: { callbacks: { label: c => c.dataset.label + ' ' + c.raw + '%' } } },
          },
        });
      }
      draw('peerAgeChart', P.age);
      draw('peerGenderChart', P.gender);
    })();
    </script>
  </section>

  <!-- 5. 공유하기 팝업: 추천 아티스트 팜플렛 -->
  <div class="scrim" id="share-modal" hidden>
    <div class="modal" role="dialog" aria-modal="true" aria-label="추천 아티스트 팜플렛">
      <div class="pamphlet">
        <header>
          <h3><?= h($name) ?>님 취향 저격 아티스트</h3>
          <p><?= date('Y년 n월') ?> · 나의 음악 분석</p>
          <button class="close" id="btn-close" type="button" aria-label="닫기">×</button>
        </header>
        <div class="in">
          <?= artist_avatar($conn, $artist['artist']) ?>
          <div class="artist"><?= h($artist['artist']) ?></div>
          <span class="tag center"><?= h($artist['genre']) ?></span>
          <div class="meter">
            <div class="top"><span class="muted">취향 일치도</span><b><?= $artist['score'] ?>%</b></div>
            <div class="bar"><i style="width:<?= $artist['score'] ?>%"></i></div>
          </div>
          <div class="stretch"><b>대표곡</b><ol><?php foreach ($artist['titles'] as $t): ?><li><?= h($t) ?></li><?php endforeach; ?></ol></div>
          <div class="reason"><?= h($reason) ?></div>
        </div>
      </div>
      <div class="row">
        <button class="btn primary" id="btn-png" type="button">PNG로 저장</button>
        <button class="btn" id="btn-copy" type="button">링크 복사</button>
      </div>
      <input class="linkbox" id="share-link" value="<?= h($shareUrl) ?>" readonly hidden>
      <p class="toast" id="toast" hidden></p>
    </div>
  </div>

  <script>
  // PHP가 SQL로 구한 결과를 JavaScript로 넘깁니다.
  const J = <?= json_encode([
      'genres'  => array_map(fn($g, $n) => ['genre' => $g, 'plays' => $n], array_keys($a['genres']), $a['genres']),
      'monthly' => $monthly, 'name' => $name, 'uid' => $uid, 'artist' => $artist, 'reason' => $reason,
      'month'   => date('Y년 n월'),
      'artistImg' => $artist ? artist_image($conn, $artist['artist']) : null,
  ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

  // ----- 차트 ----- (인터넷이 안 되어 Chart.js를 못 불러오면 차트만 건너뜁니다)
  if (window.Chart) {
    // 장르별 비율: 실제로 들은 장르만 ('기타'는 장르를 모르는 곡이라 뺌)
    const chartGenres = J.genres.filter(g => Number(g.plays) > 0 && g.genre !== '기타');
    new Chart(document.getElementById('genreChart'), {
      type: 'pie',
      data: {
        labels: chartGenres.map(g => g.genre),
        datasets: [{
          data: chartGenres.map(g => Number(g.plays)),
          // 다크 모드에서는 밝은 파스텔 대신 조금 어두운 색
          backgroundColor: document.documentElement.getAttribute('data-theme') === 'dark'
            ? ['#7b6cd9', '#a88d45', '#b0677b', '#4f8ca6', '#6b6880', '#5d9661', '#b07c48',
               '#8f69ad', '#4f8a78', '#a85f5f', '#5f72a8', '#8c7c5c', '#5c5a68', '#4a4658']
            : ['#b6a9ee', '#f0dfae', '#f2b9c4', '#a9d8ea', '#c9c9c9', '#b8e0b0', '#f5c99b',
               '#d9b8e8', '#9dc9b8', '#e8a9a9', '#a8b9e8', '#d6c5a8', '#b8b8b8', '#dddddd'],
        }],
      },
      options: {
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom', labels: { boxWidth: 14, padding: 12 } } },
      },
    });

    // 월별 청취 수: 이번 달 막대만 진하게
    new Chart(document.getElementById('monthChart'), {
      type: 'bar',
      data: {
        labels: J.monthly.map(m => Number(m.ym.slice(5)) + '월'),
        datasets: [{
          data: J.monthly.map(m => Number(m.plays)),
          backgroundColor: document.documentElement.getAttribute('data-theme') === 'dark'
            ? J.monthly.map((m, i) => i === J.monthly.length - 1 ? '#8b7ae6' : '#3d3570')     // 다크 모드
            : J.monthly.map((m, i) => i === J.monthly.length - 1 ? '#4a3a9c' : '#d5cdf6'),
        }],
      },
      options: {
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true } },
      },
    });
  } else {
    document.querySelectorAll('.chart-box').forEach(box => {
      box.textContent = '차트를 불러오지 못했어요. 인터넷 연결을 확인해 주세요.';
    });
  }

  // ----- 공유하기 팝업 -----
  const modal = document.getElementById('share-modal'), toast = document.getElementById('toast');
  const say = msg => { toast.textContent = msg; toast.hidden = false; };
  (document.getElementById('btn-share') || {}).onclick = () => { modal.hidden = false; toast.hidden = true; };
  document.getElementById('btn-close').onclick = () => { modal.hidden = true; };
  modal.onclick = e => { if (e.target === modal) modal.hidden = true; };
  document.addEventListener('keydown', e => { if (e.key === 'Escape') modal.hidden = true; });

  // 링크 복사
  document.getElementById('btn-copy').onclick = async () => {
    const box = document.getElementById('share-link');
    box.hidden = false; box.select();
    try { await navigator.clipboard.writeText(box.value); say('링크가 복사되었어요'); }
    catch (e) { say('아래 주소를 직접 복사해 주세요 (Ctrl+C)'); }
  };

  // PNG로 저장: 팜플렛을 캔버스에 그린 뒤 이미지 파일로 내려받습니다.
  document.getElementById('btn-png').onclick = () => {
    if (!J.artistImg) return drawPamphlet(null);
    const photo = new Image();
    photo.onload = () => drawPamphlet(photo);
    photo.onerror = () => drawPamphlet(null);
    photo.src = J.artistImg;
  };
  function drawPamphlet(photo) {
    const W = 720, H = 1000, c = document.createElement('canvas'); c.width = W; c.height = H;
    const x = c.getContext('2d'), F = (w, s) => `${w} ${s}px 'Malgun Gothic', sans-serif`, ar = J.artist;
    const text = (t, px, py, font, color, align = 'center') => { x.font = font; x.fillStyle = color; x.textAlign = align; x.fillText(t, px, py); };
    x.fillStyle = '#ffffff'; x.fillRect(0, 0, W, H);
    x.fillStyle = '#b6a9ee'; x.fillRect(0, 0, W, 150);
    text(J.name + '님 취향 저격 아티스트', W / 2, 78, F(700, 40), '#1d1a2b');
    text(J.month + ' · 나의 음악 분석', W / 2, 120, F(400, 24), '#3a2f7a');
    x.fillStyle = '#d5cdf6'; x.beginPath(); x.arc(W / 2, 290, 100, 0, Math.PI * 2); x.fill();
    if (photo) {                       // 가수 사진을 동그랗게 잘라서 그림 (가운데 기준으로 꽉 채움)
      const s = Math.min(photo.naturalWidth, photo.naturalHeight);
      x.save(); x.beginPath(); x.arc(W / 2, 290, 100, 0, Math.PI * 2); x.clip();
      x.drawImage(photo, (photo.naturalWidth - s) / 2, (photo.naturalHeight - s) / 2, s, s, W / 2 - 100, 190, 200, 200);
      x.restore();
    } else {
      text([...ar.artist][0], W / 2, 322, F(700, 88), '#4a3a9c');
    }
    text(ar.artist, W / 2, 480, F(700, 64), '#1d1a2b');
    x.font = F(400, 26); const tw = x.measureText(ar.genre).width + 36;
    x.strokeStyle = '#4a3a9c'; x.lineWidth = 2; x.strokeRect(W / 2 - tw / 2, 506, tw, 44); text(ar.genre, W / 2, 538, F(400, 26), '#4a3a9c');
    text('취향 일치도', 90, 622, F(400, 26), '#6a6680', 'left'); text(ar.score + '%', W - 90, 622, F(700, 30), '#4a3a9c', 'right');
    x.fillStyle = '#ebe7fb'; x.fillRect(90, 640, W - 180, 24); x.fillStyle = '#b6a9ee'; x.fillRect(90, 640, (W - 180) * ar.score / 100, 24);
    text('대표곡', 90, 728, F(700, 28), '#1d1a2b', 'left');
    ar.titles.forEach((t, i) => text((i + 1) + '. ' + t, 110, 772 + i * 40, F(400, 26), '#1d1a2b', 'left'));
    x.fillStyle = '#ebe7fb'; x.fillRect(70, 890, W - 140, 60); text(J.reason, W / 2, 930, F(400, 26), '#4a3a9c');
    x.strokeStyle = '#1d1a2b'; x.lineWidth = 6; x.strokeRect(3, 3, W - 6, H - 6);
    c.toBlob(blob => {
      const link = document.createElement('a');
      link.href = URL.createObjectURL(blob); link.download = J.uid + '_추천아티스트.png';
      document.body.append(link); link.click(); link.remove();
      say('팜플렛 이미지를 저장했어요');
    }, 'image/png');
  }
  </script>

  <!-- 6. 청취 기록 초기화 (본인 기록만 삭제) -->
  <section class="panel reset-box">
    <div>
      <h2 class="sec-title">청취 기록 초기화</h2>
      <p class="muted small">지금까지 올리거나 재생한 기록 <?= $total ?>회를 모두 지우고 처음부터 다시 분석해요. 지운 기록은 되돌릴 수 없어요.</p>
    </div>
    <form method="post" action="reset.php"
          onsubmit="return confirm('청취 기록을 모두 지울까요?\n지운 기록은 되돌릴 수 없어요.');">
      <input type="hidden" name="token" value="<?= h(form_token()) ?>">
      <button class="btn danger" type="submit">기록 모두 지우기</button>
    </form>
  </section>
<?php endif; ?>
</div>
</body>
</html>
