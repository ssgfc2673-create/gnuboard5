<?php
// 앱 설치 현황 콘솔 (최고관리자만) — 앱·기간 조회, 일자별 표, 목록
include_once('../common.php');
if ($is_admin != 'super') { alert('최고관리자만 볼 수 있습니다.', G5_BBS_URL.'/login.php?url='.urlencode(G5_URL.'/api/app_install_admin.php')); }
$apps = array('okegame' => '경락경혈 게임', 'plate' => '번호판 기록', 'gilja' => '길자국');
$t = G5_TABLE_PREFIX.'app_install';
$ex = sql_fetch(" show tables like '$t' ");
if ($ex && isset($_POST['del_test']) && strpos($_SERVER['HTTP_REFERER'] ?? '', G5_URL) === 0) {
    sql_query(" delete m from {$g5['member_table']} m join `$t` a on a.ai_mb_id = m.mb_id where a.ai_install_id like 'TEST-%' and a.ai_mb_id <> '' ", false);   // 같이 만든 게시판 계정도
    sql_query(" delete from `$t` where ai_install_id like 'TEST-%' ");
    goto_url(G5_URL.'/api/app_install_admin.php');
}
if ($ex && isset($_POST['del_id']) && strpos($_SERVER['HTTP_REFERER'] ?? '', G5_URL) === 0) {   // 줄 하나 지우기
    sql_query(" delete m from {$g5['member_table']} m join `$t` a on a.ai_mb_id = m.mb_id where a.ai_id = '".(int)$_POST['del_id']."' and a.ai_mb_id <> '' ", false);   // 같이 만든 게시판 계정도
    sql_query(" delete from `$t` where ai_id = '".(int)$_POST['del_id']."' ");
    goto_url(G5_URL.'/api/app_install_admin.php');
}
$h = function ($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); };
$sel = isset($_GET['app']) && isset($apps[$_GET['app']]) ? $_GET['app'] : '';
$re = '/^\d{4}-\d{2}-\d{2}$/';
$to = isset($_GET['to']) && preg_match($re, $_GET['to']) ? $_GET['to'] : G5_TIME_YMD;
$fr = isset($_GET['fr']) && preg_match($re, $_GET['fr']) ? $_GET['fr'] : date('Y-m-d', strtotime($to.' -29 day'));
if ($fr > $to) { $x = $fr; $fr = $to; $to = $x; }
$w = " ai_datetime between '$fr 00:00:00' and '$to 23:59:59' ".($sel ? " and ai_app = '$sel' " : '');
$show = $sel ? array($sel => $apps[$sel]) : $apps;
?><!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>앱 설치 현황</title>
<style>
*{box-sizing:border-box}body{font-family:'Noto Sans KR','Malgun Gothic',sans-serif;background:#0f172a;margin:0;padding:24px;color:#e2e8f0}
a{color:#93c5fd}h1{font-size:24px;margin:0 0 4px}.sub{color:#94a3b8;font-size:13px;margin-bottom:18px}
form.q{display:flex;gap:8px;flex-wrap:wrap;align-items:center;background:#1e293b;padding:12px;border-radius:12px;margin-bottom:18px}
form.q select,form.q input,form.q button{background:#0f172a;color:#e2e8f0;border:1px solid #334155;border-radius:8px;padding:7px 10px;font-size:14px}
form.q button{background:#4f46e5;border-color:#4f46e5;cursor:pointer}.quick a{font-size:13px;margin-right:8px}
.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:22px}
.c{background:#1e293b;border-radius:14px;padding:14px 18px}.c span{color:#94a3b8;font-size:13px}.c b{display:block;font-size:30px;margin:4px 0}
h2{font-size:17px;margin:26px 0 10px}.tw{overflow-x:auto}
table{border-collapse:collapse;width:100%;background:#1e293b;border-radius:12px;overflow:hidden;font-size:14px}
th,td{padding:8px 10px;border-bottom:1px solid #334155;text-align:left;white-space:nowrap}th{background:#273449;color:#cbd5e1}
td.n{text-align:right;font-variant-numeric:tabular-nums}.bar{display:inline-block;height:8px;background:#6366f1;border-radius:4px;vertical-align:middle;margin-left:6px}
.del{margin-top:24px}.del button{background:#334155;color:#cbd5e1;border:0;border-radius:8px;padding:6px 10px;cursor:pointer}
</style></head><body>
<h1>📲 앱 설치 현황</h1><div class="sub">설치 알림 버튼으로 들어온 기록 · <a href="<?php echo G5_URL ?>">게시판으로</a></div>
<form class="q" method="get">
 <select name="app"><option value="">전체 앱</option><?php foreach ($apps as $k => $n) echo '<option value="'.$k.'"'.($sel == $k ? ' selected' : '').'>'.$h($n).'</option>'; ?></select>
 <input type="date" name="fr" value="<?php echo $fr ?>"> ~ <input type="date" name="to" value="<?php echo $to ?>">
 <button>조회</button>
 <span class="quick"><?php foreach (array(7 => '7일', 30 => '30일', 90 => '90일', 365 => '1년') as $dn => $dl) echo '<a href="?app='.$sel.'&fr='.date('Y-m-d', strtotime(G5_TIME_YMD.' -'.($dn - 1).' day')).'&to='.G5_TIME_YMD.'">'.$dl.'</a>'; ?></span>
</form>
<?php if (!$ex) { echo '<p>아직 설치 알림이 없습니다.</p></body></html>'; exit; }
// 요약 카드
echo '<div class="cards">';
foreach ($show as $k => $n) {
    $a = sql_fetch(" select count(*) c from `$t` where ai_app = '$k' ");
    $p = sql_fetch(" select count(*) c from `$t` where ai_app = '$k' and ai_datetime between '$fr 00:00:00' and '$to 23:59:59' ");
    echo '<div class="c"><span>'.$h($n).'</span><b>'.(int)$p['c'].'</b><span>조회 기간 · 전체 누적 '.(int)$a['c'].'</span></div>';
}
echo '</div>';
// 일자별 표 (한 번의 group by 로 모음)
$q = sql_query(" select date(ai_datetime) d, ai_app, count(*) c from `$t` where $w group by d, ai_app ");
$day = array(); $max = 1;
while ($r = sql_fetch_array($q)) { $day[$r['d']][$r['ai_app']] = (int)$r['c']; }
foreach ($day as $dd => $v) { $max = max($max, array_sum($v)); }
krsort($day);
?>
<h2>일자별 설치</h2><div class="tw"><table><tr><th>날짜</th><?php foreach ($show as $n) echo '<th>'.$h($n).'</th>'; ?><th>합계</th></tr>
<?php if (!$day) echo '<tr><td colspan="9">이 기간에 기록이 없습니다.</td></tr>';
foreach ($day as $dd => $v) { $sum = array_sum($v);
  echo '<tr><td>'.$dd.'</td>'; foreach ($show as $k => $n) echo '<td class="n">'.($v[$k] ?? 0).'</td>';
  echo '<td class="n">'.$sum.'<span class="bar" style="width:'.round(80 * $sum / $max).'px"></span></td></tr>'; } ?>
</table></div>
<h2>설치 목록 <span class="sub">(최근 500건)</span></h2><div class="tw"><table><tr><th>시각</th><th>앱</th><th>버전</th><th>기종</th><th>안드로이드</th><th>닉네임</th><th>게시판 ID</th><th>한마디</th><th>다시 보냄</th><th></th></tr>
<?php $q = sql_query(" select * from `$t` where $w order by ai_id desc limit 500 ");
while ($r = sql_fetch_array($q)) { ?>
<tr><td><?php echo $h($r['ai_datetime']) ?></td><td><?php echo $h($apps[$r['ai_app']] ?? $r['ai_app']) ?></td><td><?php echo $h($r['ai_ver']) ?></td>
<td><?php echo $h($r['ai_device']) ?></td><td><?php echo $h($r['ai_os']) ?></td><td><?php echo $h($r['ai_nick']) ?></td><td><?php echo $h($r['ai_mb_id'] ?? '') ?></td><td style="white-space:normal;min-width:200px"><?php echo nl2br($h($r['ai_msg'])) ?></td><td class="n"><?php echo (int)$r['ai_count'] - 1 ?></td><td><form method="post" onsubmit="return confirm('이 줄을 지울까요?')"><input type="hidden" name="del_id" value="<?php echo (int)$r['ai_id'] ?>"><button style="background:none;border:1px solid #475569;color:#94a3b8;border-radius:6px;cursor:pointer">지우기</button></form></td></tr>
<?php } ?></table></div>
<h2>텔레그램 알림 기록 <span class="sub">(최근 10줄)</span></h2><pre style="background:#1e293b;padding:12px;border-radius:12px;white-space:pre-wrap"><?php $lg = @file(G5_DATA_PATH.'/app_install_tg.log'); echo $lg ? $h(implode('', array_slice($lg, -10))) : '(아직 없음)'; ?></pre>
<form class="del" method="post"><button name="del_test" value="1">시험 기록(TEST-) 지우기</button></form>
</body></html>
