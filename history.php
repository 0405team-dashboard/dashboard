<?php
// 내 청취 기록: 내가 들은 기록을 날짜순으로 보고, 검색하고, 한 줄씩 지웁니다.
//   - 검색: 곡 제목이나 가수 (WHERE ... LIKE ?)
//   - 출처: source_key 앞부분으로 구분 (up: 파일 업로드, sp:/sptop: 스포티파이, 비어 있음: 곡 고르기·재생 버튼)
//   - 페이지 나누기: 한 쪽에 30줄 (LIMIT 30 OFFSET …)
//   - 지우기: 내 기록(user_id 가 나)인 줄만 지울 수 있음
require 'db.php';
require 'lib.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$uid = $_SESSION['user_id'];
const HIST_PER_PAGE = 30;

$q    = trim((string) ($_GET['q'] ?? ''));
$src  = in_array($_GET['src'] ?? '', ['up', 'sp', 'me'], true) ? $_GET['src'] : '';
$page = max(1, (int) ($_GET['page'] ?? 1));
$self = 'history.php?' . http_build_query(array_filter(['q' => $q, 'src' => $src, 'page' => $page > 1 ? $page : '']));

// ---------- 한 줄 지우기 ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(form_token(), (string) ($_POST['token'] ?? ''))) {
        $_SESSION['flash'] = '요청이 올바르지 않아요. 화면을 새로고침한 뒤 다시 눌러 주세요.';
    } else {
        $id = (int) ($_POST['play_id'] ?? 0);
        $stmt = $conn->prepare("DELETE FROM plays WHERE play_id = ? AND user_id = ?");    // 내 기록만
        $stmt->bind_param('is', $id, $uid);
        $stmt->execute();
        $_SESSION['flash'] = $stmt->affected_rows ? '기록 한 줄을 지웠어요. 분석에도 바로 반영돼요.' : '지울 기록을 찾지 못했어요.';
    }
    header('Location: ' . $self); exit;
}

// ---------- 조건 ----------
$where = ["p.user_id = ?"]; $types = 's'; $args = [$uid];
if ($q !== '') { $where[] = "(t.title LIKE ? OR t.artist LIKE ?)"; $types .= 'ss'; $like = '%' . $q . '%'; array_push($args, $like, $like); }
if ($src === 'up') $where[] = "p.source_key LIKE 'up:%'";
if ($src === 'sp') $where[] = "(p.source_key LIKE 'sp:%' OR p.source_key LIKE 'sptop:%')";
if ($src === 'me') $where[] = "p.source_key IS NULL";
$whereSql = implode(' AND ', $where);

// 전체 줄 수 (페이지 수 계산)
$stmt = $conn->prepare("SELECT COUNT(*), COALESCE(SUM(p.play_count), 0), MIN(p.played_on), MAX(p.played_on)
                        FROM plays p JOIN tracks t ON t.track_id = p.track_id WHERE $whereSql");
$stmt->bind_param($types, ...$args);
$stmt->execute();
[$rows, $plays, $first, $last] = $stmt->get_result()->fetch_row();
$pages = max(1, (int) ceil($rows / HIST_PER_PAGE));
$page  = min($page, $pages);
$offset = ($page - 1) * HIST_PER_PAGE;

// 이번 쪽 기록
$stmt = $conn->prepare("SELECT p.play_id, p.played_on, p.play_count, p.source_key, t.track_id, t.title, t.artist, t.genre
                        FROM plays p JOIN tracks t ON t.track_id = p.track_id
                        WHERE $whereSql
                        ORDER BY p.played_on DESC, p.play_id DESC
                        LIMIT " . HIST_PER_PAGE . " OFFSET ?");
$stmt->bind_param($types . 'i', ...array_merge($args, [$offset]));
$stmt->execute();
$list = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

function source_label($key) {
    if ($key === null || $key === '') return '곡 고르기·재생';
    if (str_starts_with($key, 'up:')) return '파일 업로드';
    if (str_starts_with($key, 'sp')) return '스포티파이';
    return '기타';
}
function page_url($n) {
    global $q, $src;
    return 'history.php?' . http_build_query(array_filter(['q' => $q, 'src' => $src, 'page' => $n > 1 ? $n : '']));
}
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>내 청취 기록 - 음악 추천 대시보드</title>
<link rel="stylesheet" href="style.css">
<script src="theme.js"></script>
</head>
<body class="has-nav">
<?php side_nav($conn, 'history'); ?>
<div class="app">
  <div class="topbar">
    <span class="who">내 청취 기록</span>
  </div>
  <?php flash(); ?>

  <div class="summary">
    <div class="sum-card"><div class="lab"><?= $q !== '' || $src ? '찾은 기록' : '전체 기록' ?></div>
      <div class="val"><?= number_format($rows) ?>줄 <small>재생 <?= number_format($plays) ?>회</small></div></div>
    <div class="sum-card"><div class="lab">기간</div>
      <div class="val" style="font-size:17px"><?= $first ? h($first) . ' ~ ' . h($last) : '-' ?></div></div>
  </div>

  <form class="panel filter-row" method="get">
    <input type="search" name="q" value="<?= h($q) ?>" placeholder="곡 제목이나 가수 검색">
    <select name="src">
      <option value="">출처 전체</option>
      <option value="up" <?= $src === 'up' ? 'selected' : '' ?>>파일 업로드</option>
      <option value="sp" <?= $src === 'sp' ? 'selected' : '' ?>>스포티파이</option>
      <option value="me" <?= $src === 'me' ? 'selected' : '' ?>>곡 고르기·재생</option>
    </select>
    <button class="btn primary" type="submit">찾기</button>
    <?php if ($q !== '' || $src): ?><a class="btn" href="history.php">처음으로</a><?php endif; ?>
  </form>

  <section class="panel">
    <?php if (!$list): ?>
      <p class="small muted"><?= $q !== '' || $src ? '조건에 맞는 기록이 없어요.' : '아직 청취 기록이 없어요. <a href="add.php">기록 추가</a>에서 곡을 고르거나 파일을 올려 보세요.' ?></p>
    <?php else: ?>
      <table class="hist-table">
        <tr><th>날짜</th><th>곡</th><th>장르</th><th>횟수</th><th>출처</th><th></th></tr>
        <?php foreach ($list as $r): ?>
          <tr>
            <td class="small"><?= h($r['played_on']) ?></td>
            <td><?= h($r['title']) ?> <span class="muted small">· <?= h($r['artist']) ?></span></td>
            <td class="small"><?= h($r['genre']) ?></td>
            <td class="small"><?= (int) $r['play_count'] ?>회</td>
            <td><span class="src"><?= h(source_label($r['source_key'])) ?></span></td>
            <td>
              <form method="post" onsubmit="return confirm('이 기록 한 줄을 지울까요?');">
                <input type="hidden" name="token" value="<?= h(form_token()) ?>">
                <input type="hidden" name="play_id" value="<?= (int) $r['play_id'] ?>">
                <button class="del" type="submit" title="이 기록 지우기">지우기</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
      </table>

      <?php if ($pages > 1): ?>
        <nav class="pager" aria-label="쪽 이동">
          <?php if ($page > 1): ?><a href="<?= h(page_url($page - 1)) ?>">‹ 이전</a><?php endif; ?>
          <?php for ($n = max(1, $page - 3); $n <= min($pages, $page + 3); $n++): ?>
            <?php if ($n === $page): ?><b><?= $n ?></b><?php else: ?><a href="<?= h(page_url($n)) ?>"><?= $n ?></a><?php endif; ?>
          <?php endfor; ?>
          <?php if ($page < $pages): ?><a href="<?= h(page_url($page + 1)) ?>">다음 ›</a><?php endif; ?>
          <span class="small muted"><?= $page ?> / <?= $pages ?>쪽</span>
        </nav>
      <?php endif; ?>
    <?php endif; ?>
  </section>
</div>
</body>
</html>
