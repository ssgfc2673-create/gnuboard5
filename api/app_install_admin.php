<?php
// 앱 설치 현황 (최고관리자만)
include_once('../common.php');
if ($is_admin != 'super') { alert('최고관리자만 볼 수 있습니다.', G5_BBS_URL.'/login.php?url='.urlencode(G5_URL.'/api/app_install_admin.php')); }
$apps = array('okegame' => '경락경혈 게임', 'plate' => '번호판 기록', 'gilja' => '길자국');
$t = G5_TABLE_PREFIX.'app_install';
$ex = sql_fetch(" show tables like '$t' ");
if ($ex && isset($_POST['del_test']) && strpos($_SERVER['HTTP_REFERER'] ?? '', G5_URL) === 0) {
    sql_query(" delete from `$t` where ai_install_id like 'TEST-%' ");
    goto_url(G5_URL.'/api/app_install_admin.php');
}
$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
?><!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>앱 설치 현황</title>
<style>body{font-family:'Noto Sans KR','Malgun Gothic',sans-serif;background:#f8fafc;margin:0;padding:24px;color:#0f172a}
h1{font-size:24px}.cards{display:flex;gap:12px;flex-wrap:wrap;margin-bottom:20px}.c{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:14px 20px;min-width:160px}
.c b{display:block;font-size:28px}table{border-collapse:collapse;width:100%;background:#fff;font-size:14px}th,td{border-bottom:1px solid #e2e8f0;padding:8px;text-align:left}th{background:#f1f5f9}</style></head><body>
<h1>앱 설치 현황</h1>
<form method="post" style="margin:-8px 0 16px"><button name="del_test" value="1">시험 기록(TEST-) 지우기</button></form>
<?php if (!$ex) { echo '<p>아직 설치 알림이 없습니다.</p></body></html>'; exit; } ?>
<div class="cards"><?php foreach ($apps as $k => $n) { $r = sql_fetch(" select count(*) c, sum(ai_datetime > date_sub(now(), interval 7 day)) w from `$t` where ai_app='$k' "); ?>
<div class="c"><?php echo $h($n) ?><b><?php echo (int)$r['c'] ?></b>최근 7일 <?php echo (int)$r['w'] ?></div><?php } ?></div>
<table><tr><th>시각</th><th>앱</th><th>버전</th><th>기종</th><th>안드로이드</th><th>닉네임</th><th>한마디</th><th>재전송</th></tr>
<?php $q = sql_query(" select * from `$t` order by ai_id desc limit 300 ");
while ($r = sql_fetch_array($q)) { ?>
<tr><td><?php echo $h($r['ai_datetime']) ?></td><td><?php echo $h($apps[$r['ai_app']] ?? $r['ai_app']) ?></td><td><?php echo $h($r['ai_ver']) ?></td>
<td><?php echo $h($r['ai_device']) ?></td><td><?php echo $h($r['ai_os']) ?></td><td><?php echo $h($r['ai_nick']) ?></td><td><?php echo nl2br($h($r['ai_msg'])) ?></td><td><?php echo (int)$r['ai_count'] - 1 ?></td></tr>
<?php } ?></table></body></html>
