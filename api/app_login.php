<?php
// 앱에서 게시판 바로 로그인 (2026-12-17) — 앱이 받은 3분짜리 1회용 코드 c 로 로그인하고 그 앱 Q&A 게시판으로 보낸다
include_once('../common.php');
$boards = array('okegame' => 'okegame_qa', 'plate' => 'plate_qa', 'gilja' => 'gilja_qa');
$c = isset($_GET['c']) ? preg_replace('/[^a-f0-9]/', '', $_GET['c']) : '';
$t = G5_TABLE_PREFIX.'app_install';
$row = strlen($c) == 48 ? sql_fetch(" select ai_id, ai_app, ai_mb_id from `$t` where ai_code = '".hash('sha256', $c)."' and ai_code_exp > now() ") : null;
if (!$row || !$row['ai_mb_id']) alert('로그인 주소가 지났거나 맞지 않습니다. 앱에서 «Q&A 게시판» 버튼을 다시 눌러 주세요.', G5_URL);
sql_query(" update `$t` set ai_code = '', ai_code_exp = null where ai_id = '{$row['ai_id']}' ");   // 1회용
$mb = get_member($row['ai_mb_id']);
if (!$mb || !$mb['mb_id'] || $mb['mb_leave_date'] || $mb['mb_intercept_date']) alert('게시판 계정을 쓸 수 없습니다. 개발자에게 알려 주세요.', G5_URL);
if (function_exists('session_regenerate_id')) session_regenerate_id(false);
set_session('ss_mb_id', $mb['mb_id']);
generate_mb_key($mb);
if (function_exists('update_auth_session_token')) update_auth_session_token($mb['mb_datetime']);
sql_query(" update {$g5['member_table']} set mb_today_login = '".G5_TIME_YMDHIS."', mb_login_ip = '".sql_real_escape_string($_SERVER['REMOTE_ADDR'])."' where mb_id = '{$mb['mb_id']}' ");
goto_url(G5_BBS_URL.'/board.php?bo_table='.($boards[$row['ai_app']] ?? 'okegame_qa'));
