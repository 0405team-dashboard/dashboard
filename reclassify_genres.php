
<?php
require_once 'db.php';
require_once 'lib.php';
require_once 'update_genres.php';

// 로그인 확인
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

// 관리자 확인
if (!is_admin($conn)) {
    http_response_code(403);
    exit('관리자만 실행할 수 있습니다.');
}

$result = null;

// 전체 재분류 실행
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (
        !isset($_SESSION['token']) ||
        !hash_equals($_SESSION['token'], $_POST['token'] ?? '')
    ) {
        http_response_code(403);
        exit('잘못된 요청입니다.');
    }

    $result = reclassify_all_genres($conn);
}
?>

<!DOCTYPE html>
<html lang="ko">
<head>
    <meta charset="UTF-8">
    <title>전체 장르 재분류</title>
    <script src="theme.js"></script>
</head>
<body>

<h2>전체 장르 재분류</h2>

<p>
    DB에 저장된 모든 가수를 외부 API로 조회해서
    곡의 장르를 다시 분류합니다.
</p>

<form method="POST">
    <input
        type="hidden"
        name="token"
        value="<?= h(form_token()) ?>"
    >

    <button type="submit"
        onclick="return confirm('모든 가수의 장르를 다시 조회할까요? 시간이 오래 걸릴 수 있습니다.');">
        전체 장르 재분류 시작
    </button>
</form>

<?php if ($result !== null): ?>
    <hr>
    <h3>재분류 결과</h3>
    <p>조회한 가수: <?= (int)$result['checked'] ?></p>
    <p>갱신된 곡: <?= (int)$result['updated'] ?></p>
    <p>조회 실패 가수: <?= (int)$result['failed'] ?></p>
<?php endif; ?>

</body>
</html>
