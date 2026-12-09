<?php
// 내 정보: 연령대·성별 바꾸기(또래 비교에 사용), 비밀번호 바꾸기, 화면 테마(라이트·다크)
//   결과 화면의 "또래 비교" 카드에서 바로 저장할 때도 이 파일로 보냅니다. (back=result 이면 결과 화면으로 돌아감)
require 'db.php';
require 'lib.php';
if (!isset($_SESSION['user_id'])) { header('Location: login.php'); exit; }
$uid = $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(form_token(), (string) ($_POST['token'] ?? ''))) {
        $_SESSION['flash'] = '요청이 올바르지 않아요. 화면을 새로고침한 뒤 다시 눌러 주세요.';
    } elseif (($_POST['action'] ?? '') === 'password') {
        // ---------- 비밀번호 바꾸기: 지금 비밀번호가 맞아야 바꿀 수 있음 ----------
        $old = (string) ($_POST['old_pw'] ?? '');
        $new = (string) ($_POST['new_pw'] ?? '');
        $stmt = $conn->prepare("SELECT password FROM users WHERE user_id = ?");
        $stmt->bind_param('s', $uid);
        $stmt->execute();
        $hash = $stmt->get_result()->fetch_row()[0] ?? '';
        if (!password_verify($old, $hash))            $msg = '지금 비밀번호가 맞지 않아요.';
        elseif (strlen($new) < 4)                     $msg = '새 비밀번호는 4자 이상으로 입력해 주세요.';   // 회원가입과 같은 규칙
        elseif ($new !== ($_POST['new_pw2'] ?? ''))   $msg = '새 비밀번호 두 칸이 서로 달라요.';
        elseif ($new === $old)                        $msg = '지금 비밀번호와 다른 비밀번호를 입력해 주세요.';
        else {
            $newHash = password_hash($new, PASSWORD_DEFAULT);       // 비밀번호는 암호화(해시)해서 저장
            $stmt = $conn->prepare("UPDATE users SET password = ? WHERE user_id = ?");
            $stmt->bind_param('ss', $newHash, $uid);
            $stmt->execute();
            session_regenerate_id(true);                            // 세션 번호도 새로 (보안)
            $msg = '비밀번호를 바꿨어요. 다음 로그인부터 새 비밀번호를 쓰세요.';
        }
        $_SESSION['flash'] = $msg;
        header('Location: profile.php#pw'); exit;
    } else {
        [$age, $gender] = clean_profile($_POST['age_group'] ?? '', $_POST['gender'] ?? '');
        $stmt = $conn->prepare("UPDATE users SET age_group = ?, gender = ? WHERE user_id = ?");
        $stmt->bind_param('sss', $age, $gender, $uid);
        $stmt->execute();
        $_SESSION['flash'] = '내 정보를 저장했어요.' . ($age || $gender ? ' 이제 또래와 취향을 비교해 볼 수 있어요.' : '');
    }
    header('Location: ' . (($_POST['back'] ?? '') === 'result' ? 'result.php#sec-peers' : 'profile.php'));
    exit;
}

$stmt = $conn->prepare("SELECT user_id, name, age_group, gender FROM users WHERE user_id = ?");
$stmt->bind_param('s', $uid);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();
?>
<!DOCTYPE html>
<html lang="ko">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>내 정보 - 음악 추천 대시보드</title>
<link rel="stylesheet" href="style.css">
<script src="theme.js"></script>
</head>
<body class="has-nav">
<?php side_nav($conn, 'profile'); ?>
<div class="app">
  <div class="topbar">
    <span class="who">내 정보</span>
  </div>
  <?php flash(); ?>

  <form class="panel auth" method="post" style="margin:0;max-width:420px">
    <input type="hidden" name="token" value="<?= h(form_token()) ?>">
    <p><b><?= h($me['name']) ?></b> <span class="muted small">(아이디 <?= h($me['user_id']) ?>)</span></p>
    <?php profile_fields($me['age_group'], $me['gender']); ?>
    <div class="row"><button class="btn primary" type="submit">저장</button></div>
  </form>

  <!-- 화면 테마: 서버에 저장하지 않고 이 브라우저에 저장 (theme.js) -->
  <section class="panel auth" style="margin:0;max-width:420px">
    <h2 class="sec-title" style="margin:0">화면 테마</h2>
    <div class="theme-pick" id="theme-pick">
      <button class="btn" type="button" data-theme="light">☀️ 라이트</button>
      <button class="btn" type="button" data-theme="dark">🌙 다크</button>
      <button class="btn" type="button" data-theme="auto">💻 기기 설정 따름</button>
    </div>
  </section>

  <!-- 비밀번호 바꾸기 -->
  <form class="panel auth" method="post" id="pw" style="margin:0;max-width:420px">
    <h2 class="sec-title" style="margin:0">비밀번호 바꾸기</h2>
    <input type="hidden" name="token" value="<?= h(form_token()) ?>">
    <input type="hidden" name="action" value="password">
    <label class="field">지금 비밀번호
      <input type="password" name="old_pw" autocomplete="current-password" required>
    </label>
    <label class="field">새 비밀번호 <span class="muted">(4자 이상)</span>
      <input type="password" name="new_pw" autocomplete="new-password" minlength="4" required>
    </label>
    <label class="field">새 비밀번호 확인
      <input type="password" name="new_pw2" autocomplete="new-password" minlength="4" required>
    </label>
    <div class="row"><button class="btn primary" type="submit">비밀번호 바꾸기</button></div>
  </form>
</div>
<script>
// 테마 버튼: 누르면 바로 바뀌고, 지금 고른 버튼을 진하게 표시
(function () {
  var box = document.getElementById('theme-pick');
  function mark(choice) { box.querySelectorAll('button').forEach(function (b) { b.classList.toggle('on', b.dataset.theme === choice); }); }
  mark(window.getTheme ? getTheme() : 'auto');
  box.addEventListener('click', function (e) {
    var b = e.target.closest('button'); if (!b) return;
    setTheme(b.dataset.theme); mark(b.dataset.theme);
  });
})();
</script>
</body>
</html>
