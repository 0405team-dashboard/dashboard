<?php
// 또래 비교: 연령대·성별이 같은 사람들의 장르 취향과 내 취향을 비교합니다. (result.php 에서 사용)
//
//  - 사람마다 장르 비율을 먼저 구한 뒤 평균을 냅니다. (한 사람당 같은 무게 → 많이 듣는 한 사람이 결과를 좌우하지 않음)
//  - '기타'(장르를 모르는 곡)는 뺍니다.
//  - PEER_MIN 명보다 적은 그룹은 보여 주지 않습니다. (한두 명이면 사실상 그 사람의 기록이 드러나므로)
//  - $withDemo 가 false 면 가상 사용자(demo_001 …)를 빼고 실제 사용자만으로 계산합니다.
const PEER_MIN  = 5;
const PEER_DEMO = "demo\\_%";      // 가상 사용자 아이디 모양

// 사람별 연령대·성별·장르 비율
function peer_people($conn, $withDemo) {
    $sql = "SELECT p.user_id, u.age_group, u.gender, t.genre, SUM(p.play_count) AS n
            FROM plays p JOIN users u ON u.user_id = p.user_id JOIN tracks t ON t.track_id = p.track_id
            WHERE t.genre <> '기타'" . ($withDemo ? '' : " AND p.user_id NOT LIKE '" . PEER_DEMO . "'") . "
            GROUP BY p.user_id, u.age_group, u.gender, t.genre";
    $people = [];
    foreach ($conn->query($sql) as $r) {
        $id = $r['user_id'];
        $people[$id]['age']    = $r['age_group'];
        $people[$id]['gender'] = $r['gender'];
        $people[$id]['plays'][$r['genre']] = (int) $r['n'];
    }
    foreach ($people as $id => $u) {
        $sum = array_sum($u['plays']);
        $people[$id]['share'] = array_map(fn($n) => $n / $sum, $u['plays']);
    }
    return $people;
}

// 조건($fn(사람, 아이디))에 맞는 사람들의 평균 장르 비율과 인원
function peer_avg($people, $fn) {
    $group = array_filter($people, $fn, ARRAY_FILTER_USE_BOTH);
    $avg = [];
    foreach ($group as $u) foreach ($u['share'] as $g => $v) $avg[$g] = ($avg[$g] ?? 0) + $v;
    foreach ($avg as $g => $v) $avg[$g] = $v / count($group);
    arsort($avg);
    return ['n' => count($group), 'avg' => $avg];
}

// 한 줄 요약: 내가 그룹 평균보다 가장 "더" 듣는 장르 (내가 5% 이상 듣는 장르 중에서)
function peer_sentence($label, $mine, $avg) {
    $best = null;
    foreach ($mine as $g => $v) {
        if ($v < 0.05) continue;
        $ratio = $v / max($avg[$g] ?? 0, 0.01);
        if (!$best || $ratio > $best[1]) $best = [$g, $ratio];
    }
    if (!$best) return '';
    if ($best[1] < 1.2) return "{$label} 평균과 취향이 비슷해요";
    return "{$label} 평균보다 {$best[0]}을(를) " . number_format($best[1], 1) . "배 더 들어요";
}

// 같은 연령대가 많이 들은 곡 중 내가 아직 안 들은 곡 (들은 사람이 많은 순)
function peer_top_songs($conn, $uid, $age, $withDemo, $count) {
    $stmt = $conn->prepare(
        "SELECT t.track_id, t.title, t.artist, t.genre, t.youtube_url, COUNT(DISTINCT p.user_id) AS listeners
         FROM plays p JOIN users u ON u.user_id = p.user_id JOIN tracks t ON t.track_id = p.track_id
         WHERE u.age_group = ? AND p.user_id <> ?" . ($withDemo ? '' : " AND p.user_id NOT LIKE '" . PEER_DEMO . "'") . "
           AND t.track_id NOT IN (SELECT track_id FROM plays WHERE user_id = ?)
         GROUP BY t.track_id, t.title, t.artist, t.genre, t.youtube_url
         ORDER BY listeners DESC, t.track_id
         LIMIT ?");
    $stmt->bind_param('sssi', $age, $uid, $uid, $count);
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

// 차트용: 그룹(연령대 또는 성별)마다 평균 장르 비율. PEER_MIN 명 이상인 그룹만.
function peer_chart($people, $key, $groups) {
    $out = [];
    foreach ($groups as $g) {
        $r = peer_avg($people, fn($u) => $u[$key] === $g);
        if ($r['n'] >= PEER_MIN) $out[] = ['label' => "$g ({$r['n']}명)", 'avg' => $r['avg']];
    }
    return $out;
}

// 나와 그룹의 장르 비율 막대 (내가 많이 듣는 장르 3개)
function peer_cmp_rows($mine, $avg, $label) {
    foreach (array_slice($mine, 0, 3, true) as $g => $v) {
        $me = (int) round($v * 100); $them = (int) round(($avg[$g] ?? 0) * 100); ?>
        <div class="cmp-row">
          <span class="g"><?= h($g) ?></span>
          <span class="bars"><i class="me" style="width:<?= $me ?>%"></i><i class="them" style="width:<?= $them ?>%"></i></span>
          <span class="num">나 <b><?= $me ?>%</b> · <?= h($label) ?> <?= $them ?>%</span>
        </div>
<?php }
}
