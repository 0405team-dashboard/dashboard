<?php
// 인기 차트: 사이트 전체 사용자가 많이 들은 곡
//   - 순위 기준: 들은 사람 수 (같으면 재생 횟수) → 한 사람이 수백 번 들은 곡이 1위가 되지 않도록
//   - ?g=장르 : 장르별 차트, ?p=30 : 최근 30일만, ?who=real : 가상 사용자(demo_…) 빼고 실제 사용자만
//   - 급상승: 최근 30일에 들은 사람 수 - 그 전 30일에 들은 사람 수
require 'db.php';
require 'lib.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$uid = $_SESSION['user_id'];

$genre  = (string) ($_GET['g'] ?? '');
$recent = ($_GET['p'] ?? '') === '30';
$real   = ($_GET['who'] ?? '') === 'real';

// 장르 버튼: 곡이 10곡 이상인 장르만 ('기타' 제외)
$genres = array_column($conn->query("SELECT genre FROM tracks WHERE genre <> '기타' GROUP BY genre HAVING COUNT(*) >= 10 ORDER BY COUNT(*) DESC")->fetch_all(), 0);
if ($genre !== '' && !in_array($genre, $genres, true)) $genre = '';

// 조건 만들기 (값은 모두 bind_param 으로 넘김)
$where = ["1 = 1"]; $types = ''; $args = [];
if ($genre !== '') { $where[] = "t.genre = ?"; $types .= 's'; $args[] = $genre; }
if ($recent)       { $where[] = "p.played_on >= CURDATE() - INTERVAL 30 DAY"; }
if ($real)         { $where[] = "p.user_id NOT LIKE 'demo\\_%'"; }

// TOP 50
$stmt = $conn->prepare(
    "SELECT t.track_id, t.title, t.artist, t.genre, t.youtube_url,
            COUNT(DISTINCT p.user_id) AS listeners, SUM(p.play_count) AS plays
     FROM plays p JOIN tracks t ON t.track_id = p.track_id
     WHERE " . implode(' AND ', $where) . "
     GROUP BY t.track_id, t.title, t.artist, t.genre, t.youtube_url
     ORDER BY listeners DESC, plays DESC, t.track_id
     LIMIT 50");
if ($types) $stmt->bind_param($types, ...$args);
$stmt->execute();
$top = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$all = play_all_link($top, 50);

// 급상승 TOP 10 (장르·실제 사용자 조건은 같이 적용, 기간 조건은 따로)
$where2 = array_values(array_filter($where, fn($w) => !str_contains($w, 'played_on')));
// (MariaDB 는 ORDER BY 에서 별칭끼리 계산(now_n - before_n)을 못 해서, 안쪽에서 세고 바깥에서 거릅니다)
$stmt = $conn->prepare(
    "SELECT * FROM (
        SELECT t.track_id, t.title, t.artist, t.genre, t.youtube_url,
               COUNT(DISTINCT CASE WHEN p.played_on >= CURDATE() - INTERVAL 30 DAY THEN p.user_id END) AS now_n,
               COUNT(DISTINCT CASE WHEN p.played_on <  CURDATE() - INTERVAL 30 DAY
                                    AND p.played_on >= CURDATE() - INTERVAL 60 DAY THEN p.user_id END) AS before_n
        FROM plays p JOIN tracks t ON t.track_id = p.track_id
        WHERE " . implode(' AND ', $where2) . " AND p.played_on >= CURDATE() - INTERVAL 60 DAY
        GROUP BY t.track_id, t.title, t.artist, t.genre, t.youtube_url
     ) x
     WHERE now_n >= 3 AND now_n > before_n
     ORDER BY now_n - before_n DESC, now_n DESC
     LIMIT 10");
if ($types) $stmt->bind_param($types, ...$args);
$stmt->execute();
$rising = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// 내가 들은 곡 표시용
$stmt = $conn->prepare("SELECT DISTINCT track_id FROM plays WHERE user_id = ?");
$stmt->bind_param('s', $uid);
$stmt->execute();
$heard = array_flip(array_column($stmt->get_result()->fetch_all(), 0));

// 버튼 주소 만들기: 지금 조건에서 하나만 바꿈
function chart_url($change) {
    $q = array_merge(['g' => $_GET['g'] ?? '', 'p' => $_GET['p'] ?? '', 'who' => $_GET['who'] ?? ''], $change);
    return 'charts.php?' . http_build_query(array_filter($q, fn($v) => $v !== ''));
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>인기 차트 - 음악 추천 대시보드</title>
<link rel="stylesheet" href="style.css">
<script src="theme.js"></script>
</head>
<body class="has-nav">
<?php side_nav($conn, 'charts'); ?>
<div class="app">
  <div class="topbar">
    <span class="who">인기 차트 <small class="muted"><?= $genre !== '' ? h($genre) : '전체' ?> · <?= $recent ? '최근 30일' : '전체 기간' ?></small></span>
  </div>
  <?php flash(); ?>

  <section class="panel" style="display:flex;flex-direction:column;gap:8px">
    <div class="chips">
      <a class="chip <?= $genre === '' ? 'on' : '' ?>" href="<?= h(chart_url(['g' => ''])) ?>">전체</a>
      <?php foreach ($genres as $g): ?>
        <a class="chip <?= $genre === $g ? 'on' : '' ?>" href="<?= h(chart_url(['g' => $g])) ?>"><?= h($g) ?></a>
      <?php endforeach; ?>
    </div>
    <div class="chips">
      <a class="chip <?= !$recent ? 'on' : '' ?>" href="<?= h(chart_url(['p' => ''])) ?>">전체 기간</a>
      <a class="chip <?= $recent ? 'on' : '' ?>" href="<?= h(chart_url(['p' => '30'])) ?>">최근 30일</a>
      <span style="width:12px"></span>
      <a class="chip <?= !$real ? 'on' : '' ?>" href="<?= h(chart_url(['who' => ''])) ?>">가상 사용자 포함</a>
      <a class="chip <?= $real ? 'on' : '' ?>" href="<?= h(chart_url(['who' => 'real'])) ?>">실제 사용자만</a>
    </div>
    <p class="small muted">순위는 <b>들은 사람 수</b> 순서예요. (같으면 재생 횟수 순) 한 사람이 많이 들은 곡보다 여러 사람이 들은 곡이 위로 와요.</p>
  </section>

  <div class="chart-cols">
    <section class="panel">
      <div class="row-between" style="margin-bottom:6px">
        <h2 class="sec-title" style="margin:0">TOP 50</h2>
        <?php if ($all['count']): ?>
          <a class="btn primary" href="<?= h($all['url']) ?>" target="_blank" rel="noopener">▶ 전체 재생 <?= $all['count'] ?>곡</a>
        <?php endif; ?>
      </div>
      <?php if (!$top): ?>
        <p class="small muted">아직 이 조건으로 들은 기록이 없어요.</p>
      <?php else: ?>
        <div class="chart-list">
          <?php foreach ($top as $i => $t)
              chart_row($t, $i + 1, $t['listeners'] . '명 · ' . number_format($t['plays']) . '회', isset($heard[$t['track_id']])); ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="panel" style="align-self:start">
      <h2 class="sec-title">🔥 급상승 <small class="muted">최근 30일</small></h2>
      <p class="small muted" style="margin-bottom:6px">그 전 30일보다 들은 사람이 많이 늘어난 곡이에요.</p>
      <?php if (!$rising): ?>
        <p class="small muted">아직 급상승 곡이 없어요.</p>
      <?php else: ?>
        <div class="chart-list">
          <?php foreach ($rising as $i => $t)
              chart_row($t, $i + 1, '+' . ($t['now_n'] - $t['before_n']) . '명 (' . $t['before_n'] . '→' . $t['now_n'] . ')', isset($heard[$t['track_id']])); ?>
        </div>
      <?php endif; ?>
    </section>
  </div>
</div>
</body>
</html>
