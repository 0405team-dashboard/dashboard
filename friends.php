<?php
// 친구와 비교: 내 공유 링크 + 친구 링크로 비교하기 + 최근 비교한 친구 / 내 링크를 본 친구
//   비교 화면 자체는 share.php (공유 링크 화면)가 보여 줍니다. 여기서는 그곳으로 가는 길을 모아 둡니다.
//   누가 누구 링크를 봤는지는 share.php 가 share_views 테이블에 남깁니다.
require 'db.php';
require 'lib.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$uid = $_SESSION['user_id'];
friends_schema($conn);

// 친구 링크(또는 8글자 코드)를 붙여 넣으면 → 그 공유 화면으로 이동
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (preg_match('/(?:code=)?([0-9a-f]{8})\b/i', (string) ($_POST['link'] ?? ''), $m)) {
        header('Location: share.php?code=' . strtolower($m[1])); exit;
    }
    $_SESSION['flash'] = '친구가 보낸 링크(…share.php?code=8글자)나 8글자 코드를 붙여 넣어 주세요.';
    header('Location: friends.php'); exit;
}

// 내 공유 링크 (result.php 와 같은 방식)
$https    = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
$shareUrl = ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\')
          . '/share.php?code=' . share_code($conn, $uid);

// 친구 목록: $col 쪽이 나인 기록 (viewer_id = 내가 본 링크, owner_id = 내 링크를 본 사람)
function friend_list($conn, $uid, $mine, $other) {
    $stmt = $conn->prepare("SELECT u.user_id, u.name, v.viewed_at, s.code
                            FROM share_views v JOIN users u ON u.user_id = v.$other
                            LEFT JOIN shares s ON s.user_id = v.$other
                            WHERE v.$mine = ? ORDER BY v.viewed_at DESC LIMIT 10");
    $stmt->bind_param('s', $uid);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
$seen   = friend_list($conn, $uid, 'viewer_id', 'owner_id');   // 내가 비교해 본 친구
$viewer = friend_list($conn, $uid, 'owner_id', 'viewer_id');   // 내 링크를 열어 본 친구
$me = analyze($conn, $uid);
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>친구와 비교 - 음악 추천 대시보드</title>
<link rel="stylesheet" href="style.css">
<script src="theme.js"></script>
</head>
<body class="has-nav">
<?php side_nav($conn, 'friends'); ?>
<div class="app">
  <div class="topbar">
    <span class="who">친구와 비교</span>
  </div>
  <?php flash(); ?>

  <section class="panel" style="display:flex;flex-direction:column;gap:8px">
    <h2 class="sec-title" style="margin:0">① 내 링크 보내기</h2>
    <p class="small muted">이 링크를 받은 친구가 로그인하면, 내 추천 아티스트와 <b>둘의 취향 일치도</b>를 볼 수 있어요. (자세한 청취 기록은 보이지 않아요)</p>
    <div class="filter-row">
      <input id="my-link" value="<?= h($shareUrl) ?>" readonly style="flex:1;min-width:220px">
      <button class="btn primary" type="button" id="btn-copy">링크 복사</button>
      <a class="btn" href="<?= h($shareUrl) ?>">친구가 보는 화면 미리 보기</a>
    </div>
    <p class="toast small" id="toast" hidden></p>
  </section>

  <form class="panel" method="post" style="display:flex;flex-direction:column;gap:8px">
    <h2 class="sec-title" style="margin:0">② 친구 링크로 비교하기</h2>
    <p class="small muted">친구가 보낸 링크를 붙여 넣으면 둘의 취향을 비교해 드려요.</p>
    <div class="filter-row">
      <input name="link" placeholder="https://…/share.php?code=a1b2c3d4" style="flex:1;min-width:220px" required>
      <button class="btn primary" type="submit">비교하기</button>
    </div>
  </form>

  <div class="chart-cols">
    <?php foreach ([['③ 최근 비교해 본 친구', $seen, '아직 비교해 본 친구가 없어요. 친구 링크를 붙여 넣어 보세요.'],
                    ['④ 내 링크를 열어 본 친구', $viewer, '아직 내 링크를 열어 본 친구가 없어요. 링크를 보내 보세요.']] as [$title, $list, $empty]): ?>
      <section class="panel">
        <h2 class="sec-title"><?= $title ?></h2>
        <?php if (!$list): ?>
          <p class="small muted"><?= $empty ?></p>
        <?php else: ?>
          <div class="friend-list">
            <?php foreach ($list as $f): $match = compatibility($me, analyze($conn, $f['user_id'])); ?>
              <div class="friend">
                <?= artist_avatar($conn, $f['name'], 'sm', false) ?>
                <span class="who"><b><?= h($f['name']) ?></b><span class="small muted"><?= h(substr($f['viewed_at'], 0, 16)) ?></span></span>
                <span class="match" title="장르 취향 일치도"><?= $match ?>%</span>
                <?php if ($f['code']): ?><a class="btn" href="share.php?code=<?= h($f['code']) ?>">보기</a><?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    <?php endforeach; ?>
  </div>
</div>
<script>
  document.getElementById('btn-copy').onclick = async () => {
    const box = document.getElementById('my-link'), toast = document.getElementById('toast');
    box.select();
    try { await navigator.clipboard.writeText(box.value); toast.textContent = '링크가 복사되었어요'; }
    catch (e) { toast.textContent = '위 주소를 직접 복사해 주세요 (Ctrl+C)'; }
    toast.hidden = false;
  };
</script>
</body>
</html>
