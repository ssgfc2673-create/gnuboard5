<?php
// 앱 설치 알림 접수 (2026-12-17) — POST app, install_id, app_ver, device, os_ver, nickname, message
define('G5_IS_ADMIN', false);
include_once('../common.php');
header('Content-Type: application/json; charset=utf-8');

function ai_out($ok, $msg, $code = 200) { http_response_code($code); echo json_encode(array('ok' => $ok, 'msg' => $msg), JSON_UNESCAPED_UNICODE); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') ai_out(false, 'POST only', 405);

$apps = array('okegame' => '경락경혈 게임', 'plate' => '번호판 기록', 'gilja' => '길자국');
$in = $_POST;
if (!$in) { $j = json_decode(file_get_contents('php://input'), true); if (is_array($j)) $in = $j; }
function ai_s($in, $k, $n) { $v = isset($in[$k]) ? trim(strip_tags((string)$in[$k])) : ''; return mb_substr($v, 0, $n, 'UTF-8'); }

$app = ai_s($in, 'app', 20);
$iid = ai_s($in, 'install_id', 64);
if (!isset($apps[$app])) ai_out(false, 'unknown app', 400);
if (!preg_match('/^[A-Za-z0-9\-_]{8,64}$/', $iid)) ai_out(false, 'bad install_id', 400);
$ver = ai_s($in, 'app_ver', 30); $dev = ai_s($in, 'device', 60); $os = ai_s($in, 'os_ver', 30);
$nick = ai_s($in, 'nickname', 30); $msg = ai_s($in, 'message', 300);
$ip = $_SERVER['HTTP_CF_CONNECTING_IP'] ?? $_SERVER['REMOTE_ADDR'];

$t = G5_TABLE_PREFIX.'app_install';
sql_query(" create table if not exists `$t` (
  ai_id int not null auto_increment primary key,
  ai_app varchar(20) not null, ai_install_id varchar(64) not null,
  ai_ver varchar(30) not null default '', ai_device varchar(60) not null default '', ai_os varchar(30) not null default '',
  ai_nick varchar(30) not null default '', ai_msg varchar(300) not null default '',
  ai_ip varchar(45) not null default '', ai_datetime datetime not null, ai_count int not null default 1,
  unique key uk_app_iid (ai_app, ai_install_id), key k_ip_time (ai_ip, ai_datetime)
) default charset=utf8mb4 ", false);

// 같은 IP 에서 한 시간 30건 넘으면 거절
$r = sql_fetch(" select count(*) as c from `$t` where ai_ip = '".sql_real_escape_string($ip)."' and ai_datetime > date_sub(now(), interval 1 hour) ");
if ((int)$r['c'] >= 30) ai_out(false, 'too many', 429);

$e = function ($v) { return sql_real_escape_string($v); };
$old = sql_fetch(" select ai_id, ai_nick from `$t` where ai_app = '{$e($app)}' and ai_install_id = '{$e($iid)}' ");
$tg_text = '';
if ($old && $old['ai_id']) {
    // 이미 알린 설치: 버전 갱신 · 별명이 바뀌었으면 바꾸고 알림(설정에서 별명을 바꾸면 앱이 다시 보낸다)
    $nick_changed = ($nick !== '' && $nick !== $old['ai_nick']);
    sql_query(" update `$t` set ai_count = ai_count + 1, ai_ver = '{$e($ver)}'".($nick_changed ? ", ai_nick = '{$e($nick)}'" : '')." where ai_id = '{$old['ai_id']}' ");
    if (!$nick_changed) ai_out(true, 'already');
    $tg_text = "✏️ [{$apps[$app]}] 별명 변경\n«".($old['ai_nick'] ?: '없음')."» → «{$nick}»\n버전 {$ver} · {$dev}\n".G5_URL."/api/app_install_admin.php";
} else {
sql_query(" insert into `$t` set ai_app = '{$e($app)}', ai_install_id = '{$e($iid)}', ai_ver = '{$e($ver)}', ai_device = '{$e($dev)}',
  ai_os = '{$e($os)}', ai_nick = '{$e($nick)}', ai_msg = '{$e($msg)}', ai_ip = '{$e($ip)}', ai_datetime = '".G5_TIME_YMDHIS."' ");
}

// 알림: 텔레그램(관리자 > 기본환경설정 여분필드 1 = 봇 토큰, 2 = 받는 대화 id). 앱에는 먼저 답한다.
echo json_encode(array('ok' => true, 'msg' => ($tg_text ? 'nick' : 'saved')), JSON_UNESCAPED_UNICODE);
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
ignore_user_abort(true); set_time_limit(30);
if (!empty($config['cf_1']) && !empty($config['cf_2'])) {
    $tot = sql_fetch(" select count(*) as c from `$t` where ai_app = '{$e($app)}' ");
    $txt = $tg_text ? $tg_text : "📲 [{$apps[$app]}] 새 설치 알림\n"
        ."버전 {$ver} · {$dev} · 안드로이드 {$os}\n"
        .($nick ? "닉네임: {$nick}\n" : '')
        .($msg ? "한마디: {$msg}\n" : '')
        ."누적 {$tot['c']}건 · ".G5_TIME_YMDHIS."\n"
        .G5_URL."/api/app_install_admin.php";
    $ch = curl_init('https://api.telegram.org/bot'.$config['cf_1'].'/sendMessage');
    curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_POSTFIELDS => array('chat_id' => $config['cf_2'], 'text' => $txt, 'disable_web_page_preview' => 'true')));
    $res = curl_exec($ch); $err = curl_error($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    @file_put_contents(G5_DATA_PATH.'/app_install_tg.log', G5_TIME_YMDHIS." http=$code err=$err res=".substr((string)$res, 0, 200)."\n", FILE_APPEND);
} else {
    @file_put_contents(G5_DATA_PATH.'/app_install_tg.log', G5_TIME_YMDHIS." 설정 없음(cf_1/cf_2)\n", FILE_APPEND);
}
exit;
