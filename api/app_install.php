<?php
// 앱 설치 알림 접수 (2026-12-17) — POST app, install_id, app_ver, device, os_ver, nickname, message
define('G5_IS_ADMIN', false);
include_once('../common.php');
header('Content-Type: application/json; charset=utf-8');

function ai_out($ok, $msg, $code = 200, $extra = array()) { http_response_code($code); echo json_encode(array_merge(array('ok' => $ok, 'msg' => $msg), $extra), JSON_UNESCAPED_UNICODE); exit; }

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

// 12-17 게시판 계정 자동 생성용 칸 (없을 때만 더함)
$cols = array();
$cq = sql_query(" show columns from `$t` ", false);
while ($cq && ($c = sql_fetch_array($cq))) $cols[$c['Field']] = 1;
if (!isset($cols['ai_mb_id'])) sql_query(" alter table `$t` add ai_mb_id varchar(20) not null default '', add ai_token char(64) not null default '',
  add ai_code char(64) not null default '', add ai_code_exp datetime null ", false);

$e = function ($v) { return sql_real_escape_string($v); };
$prefix = array('okegame' => 'oke', 'plate' => 'plt', 'gilja' => 'gjk');

// 게시판에서 겹치지 않는 닉네임 (겹치면 뒤에 2, 3 … 붙임 · 최대 50번)
function ai_free_nick($nick, $mb_id) {
    global $g5; $nick = $nick !== '' ? $nick : '앱사용자';
    for ($i = 1; $i <= 50; $i++) {
        $try = $i == 1 ? $nick : mb_substr($nick, 0, 18, 'UTF-8').$i;
        $r = sql_fetch(" select count(*) as c from {$g5['member_table']} where mb_nick = '".sql_real_escape_string($try)."' and mb_id <> '".sql_real_escape_string($mb_id)."' ");
        if (!(int)$r['c']) return $try;
    }
    return mb_substr($nick, 0, 12, 'UTF-8').substr($mb_id, -6);
}
function ai_rand($n, $abc = 'abcdefghjkmnpqrstuvwxyz23456789') { $o = ''; for ($i = 0; $i < $n; $i++) $o .= $abc[random_int(0, strlen($abc) - 1)]; return $o; }

// 로그인 코드 받기: 앱이 가진 열쇠(token)가 맞으면 3분짜리 1회용 코드
if (ai_s($in, 'action', 20) === 'login_code') {
    $tok = ai_s($in, 'token', 64);
    $row = sql_fetch(" select ai_id, ai_mb_id, ai_token from `$t` where ai_app = '{$e($app)}' and ai_install_id = '{$e($iid)}' ");
    if (!$row || !$row['ai_mb_id'] || !$tok || !hash_equals($row['ai_token'], hash('sha256', $tok))) ai_out(false, 'no account', 403);
    $code = bin2hex(random_bytes(24));
    sql_query(" update `$t` set ai_code = '".hash('sha256', $code)."', ai_code_exp = date_add(now(), interval 3 minute) where ai_id = '{$row['ai_id']}' ");
    ai_out(true, 'code', 200, array('url' => G5_URL.'/api/app_login.php?c='.$code));
}

// 같은 IP 에서 한 시간 30건 넘으면 거절
$r = sql_fetch(" select count(*) as c from `$t` where ai_ip = '".sql_real_escape_string($ip)."' and ai_datetime > date_sub(now(), interval 1 hour) ");
if ((int)$r['c'] >= 30) ai_out(false, 'too many', 429);

$old = sql_fetch(" select ai_id, ai_nick, ai_mb_id from `$t` where ai_app = '{$e($app)}' and ai_install_id = '{$e($iid)}' ");
$tg_text = '';
if ($old && $old['ai_id']) {
    // 이미 알린 설치: 버전 갱신 · 별명이 바뀌었으면 바꾸고 알림(설정에서 별명을 바꾸면 앱이 다시 보낸다)
    $nick_changed = ($nick !== '' && $nick !== $old['ai_nick']);
    sql_query(" update `$t` set ai_count = ai_count + 1, ai_ver = '{$e($ver)}'".($nick_changed ? ", ai_nick = '{$e($nick)}'" : '')." where ai_id = '{$old['ai_id']}' ");
    if ($nick_changed) $tg_text = "✏️ [{$apps[$app]}] 별명 변경\n«".($old['ai_nick'] ?: '없음')."» → «{$nick}»\n버전 {$ver} · {$dev}\n".G5_URL."/api/app_install_admin.php";
} else {
sql_query(" insert into `$t` set ai_app = '{$e($app)}', ai_install_id = '{$e($iid)}', ai_ver = '{$e($ver)}', ai_device = '{$e($dev)}',
  ai_os = '{$e($os)}', ai_nick = '{$e($nick)}', ai_msg = '{$e($msg)}', ai_ip = '{$e($ip)}', ai_datetime = '".G5_TIME_YMDHIS."' ");
}

// 게시판 계정: 없으면 만들고(아이디 고정·무작위 비밀번호·1회만 알려 줌), 별명이 바뀌면 닉네임만 바꾼다
$row = sql_fetch(" select ai_id, ai_mb_id from `$t` where ai_app = '{$e($app)}' and ai_install_id = '{$e($iid)}' ");
$board = array();
if (!$row['ai_mb_id']) {
    $mb_id = $prefix[$app].substr(sha1($app.'|'.$iid), 0, 10);
    $bn = ai_free_nick($nick, $mb_id); $pw = ai_rand(10); $tok = bin2hex(random_bytes(24));
    $ok = sql_query(" insert into {$g5['member_table']} set mb_id = '$mb_id', mb_password = '".get_encrypt_string($pw)."', mb_name = '{$e($bn)}',
      mb_nick = '{$e($bn)}', mb_nick_date = '".G5_TIME_YMD."', mb_email = '{$mb_id}@app.okepapa.com', mb_homepage = '', mb_tel = '', mb_hp = '', mb_zip1 = '', mb_zip2 = '', mb_addr1 = '', mb_addr2 = '', mb_addr3 = '', mb_addr_jibeon = '',
      mb_signature = '', mb_profile = '', mb_memo = '', mb_lost_certify = '', mb_recommend = '', mb_1 = '', mb_2 = '', mb_3 = '', mb_4 = '', mb_5 = '', mb_6 = '', mb_7 = '', mb_8 = '', mb_9 = '', mb_10 = '',
      mb_today_login = '".G5_TIME_YMDHIS."', mb_datetime = '".G5_TIME_YMDHIS."', mb_ip = '{$e($ip)}', mb_login_ip = '{$e($ip)}', mb_level = '2',
      mb_mailling = 0, mb_sms = 0, mb_open = 0, mb_open_date = '".G5_TIME_YMD."', mb_email_certify = '".G5_TIME_YMDHIS."' ", false);
    if ($ok) {
        sql_query(" update `$t` set ai_mb_id = '$mb_id', ai_token = '".hash('sha256', $tok)."' where ai_id = '{$row['ai_id']}' ");
        $board = array('id' => $mb_id, 'pw' => $pw, 'nick' => $bn, 'token' => $tok);
    } else {
        @file_put_contents(G5_DATA_PATH.'/app_install_tg.log', G5_TIME_YMDHIS." 회원 만들기 실패 ".mysqli_error($g5["connect_db"])."\n", FILE_APPEND);
    }
} elseif ($tg_text) {
    $bn = ai_free_nick($nick, $row['ai_mb_id']);
    sql_query(" update {$g5['member_table']} set mb_nick = '{$e($bn)}', mb_nick_date = '".G5_TIME_YMD."' where mb_id = '{$e($row['ai_mb_id'])}' ");
    $board = array('nick' => $bn);
}
if (!$tg_text && $old && $old['ai_id'] && !$board) ai_out(true, 'already');

// 알림: 텔레그램(관리자 > 기본환경설정 여분필드 1 = 봇 토큰, 2 = 받는 대화 id). 앱에는 먼저 답한다.
echo json_encode(array('ok' => true, 'msg' => ($tg_text ? 'nick' : ($old && $old['ai_id'] ? 'already' : 'saved')), 'board' => $board), JSON_UNESCAPED_UNICODE);
if ($old && $old['ai_id'] && !$tg_text) exit;   // 이미 알린 설치(계정만 새로 만듦) — 텔레그램 안 보냄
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
