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
$old = sql_fetch(" select ai_id from `$t` where ai_app = '{$e($app)}' and ai_install_id = '{$e($iid)}' ");
if ($old && $old['ai_id']) {
    sql_query(" update `$t` set ai_count = ai_count + 1, ai_ver = '{$e($ver)}' where ai_id = '{$old['ai_id']}' ");
    ai_out(true, 'already');
}
sql_query(" insert into `$t` set ai_app = '{$e($app)}', ai_install_id = '{$e($iid)}', ai_ver = '{$e($ver)}', ai_device = '{$e($dev)}',
  ai_os = '{$e($os)}', ai_nick = '{$e($nick)}', ai_msg = '{$e($msg)}', ai_ip = '{$e($ip)}', ai_datetime = '".G5_TIME_YMDHIS."' ");

// 관리자에게 메일 (받는 주소 = 관리자 > 기본환경설정 의 관리자 메일)
// 앱은 응답을 먼저 받고, 메일은 그 뒤에 보낸다(메일 서버가 느려도 앱이 기다리지 않게)
echo json_encode(array('ok' => true, 'msg' => 'saved'), JSON_UNESCAPED_UNICODE);
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
ignore_user_abort(true); set_time_limit(60);
if (!empty($config['cf_admin_email'])) {
    include_once(G5_LIB_PATH.'/mailer.lib.php');
    $tot = sql_fetch(" select count(*) as c from `$t` where ai_app = '{$e($app)}' ");
    $h = function ($v) { return htmlspecialchars($v, ENT_QUOTES, 'UTF-8'); };
    $body = '<h3>'.$h($apps[$app]).' 새 설치 알림</h3><ul>'
        .'<li>앱 버전: '.$h($ver).'</li><li>기종: '.$h($dev).' · 안드로이드 '.$h($os).'</li>'
        .'<li>닉네임: '.$h($nick).'</li><li>한마디: '.nl2br($h($msg)).'</li>'
        .'<li>시각: '.G5_TIME_YMDHIS.'</li><li>이 앱 누적 설치 알림: '.(int)$tot['c'].'건</li></ul>'
        .'<p><a href="'.G5_URL.'/api/app_install_admin.php">설치 현황 보기</a></p>';
    @mailer($config['cf_title'], $config['cf_admin_email'], $config['cf_admin_email'], '['.$apps[$app].'] 새 설치 알림'.($nick ? ' — '.$nick : ''), $body, 1);
}
exit;
