<?php
// 게시판 관리자 글쓰기 API (2026-12-18) — 앱개발 창 등이 비밀번호 로그인 없이 앱 Q&A 게시판 글을 읽고 쓰기 위한 길
// 인증: 머리글 X-Board-Token = private_html/board_api_token.txt 의 값(저장소에는 값을 넣지 않는다)
// 글쓴이: 게시판 관리자 계정 okeapp_mgr 고정 · 대상: 앱 Q&A 게시판 3곳만 · 지우기 없음
// 요청: POST JSON {"action": ...}
//   list    {bo_table, limit?=20}                       → 글 목록(댓글 수 포함)
//   get     {bo_table, wr_id}                          → 글 본문 + 댓글(비밀글도)
//   write   {bo_table, subject, html, notice?=false}    → 새 글(HTML 본문)
//   update  {bo_table, wr_id, subject?, html?, notice?} → 관리자 계정이 쓴 글만 고침
//   comment {bo_table, wr_id, content}                  → 답변 댓글(글자 그대로, 줄바꿈 유지)
//   upload  {bo_table, name, b64}                       → 그림 올리기(jpg·png·gif·webp, 2MB 이하) → 주소
include_once('../common.php');
header('Content-Type: application/json; charset=utf-8');

function bapi_out($a, $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_UNICODE); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') bapi_out(array('ok' => false, 'err' => 'POST only'), 405);
$tok_file = dirname(G5_PATH).'/private_html/board_api_token.txt';
$tok = is_file($tok_file) ? trim(file_get_contents($tok_file)) : '';
$got = isset($_SERVER['HTTP_X_BOARD_TOKEN']) ? trim($_SERVER['HTTP_X_BOARD_TOKEN']) : '';
if (strlen($tok) < 32 || !hash_equals($tok, $got)) bapi_out(array('ok' => false, 'err' => 'unauthorized'), 401);

$in = json_decode(file_get_contents('php://input'), true);
if (!is_array($in)) bapi_out(array('ok' => false, 'err' => 'bad json'), 400);

$ALLOWED = array('okegame_qa', 'plate_qa', 'gilja_qa');
$MB_ID = 'okeapp_mgr';
$mb = get_member($MB_ID);
if (!$mb || !$mb['mb_id']) bapi_out(array('ok' => false, 'err' => 'admin member missing'), 500);

$act = isset($in['action']) ? $in['action'] : '';
$bo = isset($in['bo_table']) ? $in['bo_table'] : '';
if (!in_array($bo, $ALLOWED, true)) bapi_out(array('ok' => false, 'err' => 'bo_table not allowed', 'allowed' => $ALLOWED), 400);
$wt = $g5['write_prefix'].$bo;
$now = G5_TIME_YMDHIS;
$ip = sql_real_escape_string($_SERVER['REMOTE_ADDR']);
$esc = function ($s) { return sql_real_escape_string((string)$s); };
$view_url = function ($id) use ($bo) { return G5_BBS_URL.'/board.php?bo_table='.$bo.'&wr_id='.$id; };

function bapi_set_notice($bo, $wr_id, $on) {
    global $g5;
    $b = sql_fetch(" select bo_notice from {$g5['board_table']} where bo_table = '$bo' ");
    $ids = array_values(array_filter(array_map('trim', explode(',', $b['bo_notice'])), 'strlen'));
    $ids = array_values(array_diff($ids, array((string)$wr_id)));
    if ($on) array_unshift($ids, (string)$wr_id);
    sql_query(" update {$g5['board_table']} set bo_notice = '".implode(',', $ids)."' where bo_table = '$bo' ");
}
function bapi_clear_latest_cache($bo) {
    foreach ((array)glob(G5_DATA_PATH.'/cache/latest-'.$bo.'-*') as $f) @unlink($f);
}

if ($act === 'list') {
    $lim = max(1, min(100, (int)(isset($in['limit']) ? $in['limit'] : 20)));
    $b = sql_fetch(" select bo_notice from {$g5['board_table']} where bo_table = '$bo' ");
    $notice = array_filter(explode(',', $b['bo_notice']), 'strlen');
    $rows = array();
    $r = sql_query(" select wr_id, wr_subject, wr_name, mb_id, wr_datetime, wr_comment, wr_option, wr_hit from $wt where wr_is_comment = 0 order by wr_num, wr_reply limit $lim ");
    while ($a = sql_fetch_array($r)) {
        $rows[] = array('wr_id' => (int)$a['wr_id'], 'subject' => $a['wr_subject'], 'name' => $a['wr_name'], 'mb_id' => $a['mb_id'],
            'datetime' => $a['wr_datetime'], 'comments' => (int)$a['wr_comment'], 'hit' => (int)$a['wr_hit'],
            'secret' => strpos($a['wr_option'], 'secret') !== false, 'notice' => in_array((string)$a['wr_id'], $notice, true),
            'url' => $view_url($a['wr_id']));
    }
    bapi_out(array('ok' => true, 'bo_table' => $bo, 'items' => $rows));
}

if ($act === 'get') {
    $id = (int)(isset($in['wr_id']) ? $in['wr_id'] : 0);
    $w = sql_fetch(" select * from $wt where wr_id = $id and wr_is_comment = 0 ");
    if (!$w) bapi_out(array('ok' => false, 'err' => 'not found'), 404);
    $cm = array();
    $r = sql_query(" select wr_id, wr_name, mb_id, wr_content, wr_datetime, wr_option from $wt where wr_parent = $id and wr_is_comment = 1 order by wr_comment, wr_comment_reply ");
    while ($a = sql_fetch_array($r)) $cm[] = array('wr_id' => (int)$a['wr_id'], 'name' => $a['wr_name'], 'mb_id' => $a['mb_id'],
        'content' => $a['wr_content'], 'datetime' => $a['wr_datetime'], 'secret' => strpos($a['wr_option'], 'secret') !== false);
    bapi_out(array('ok' => true, 'wr_id' => $id, 'subject' => $w['wr_subject'], 'content' => $w['wr_content'], 'option' => $w['wr_option'],
        'name' => $w['wr_name'], 'mb_id' => $w['mb_id'], 'datetime' => $w['wr_datetime'], 'secret' => strpos($w['wr_option'], 'secret') !== false,
        'comments' => $cm, 'url' => $view_url($id)));
}

if ($act === 'write') {
    $sub = trim(isset($in['subject']) ? $in['subject'] : '');
    $html = isset($in['html']) ? (string)$in['html'] : '';
    if ($sub === '' || trim($html) === '') bapi_out(array('ok' => false, 'err' => 'subject and html required'), 400);
    $num = get_next_num($wt);
    sql_query(" insert into $wt set wr_num = '$num', wr_reply = '', wr_comment = 0, ca_name = '', wr_option = 'html1',
        wr_subject = '".$esc($sub)."', wr_content = '".$esc($html)."', wr_seo_title = '', wr_link1 = '', wr_link2 = '',
        wr_link1_hit = 0, wr_link2_hit = 0, wr_hit = 0, wr_good = 0, wr_nogood = 0, mb_id = '$MB_ID', wr_password = '',
        wr_name = '".$esc($mb['mb_nick'])."', wr_email = '', wr_homepage = '', wr_datetime = '$now', wr_last = '$now', wr_ip = '$ip',
        wr_1 = '', wr_2 = '', wr_3 = '', wr_4 = '', wr_5 = '', wr_6 = '', wr_7 = '', wr_8 = '', wr_9 = '', wr_10 = '' ");
    $id = sql_insert_id();
    sql_query(" update $wt set wr_parent = '$id' where wr_id = '$id' ");
    sql_query(" insert into {$g5['board_new_table']} (bo_table, wr_id, wr_parent, bn_datetime, mb_id) values ('$bo', '$id', '$id', '$now', '$MB_ID') ");
    sql_query(" update {$g5['board_table']} set bo_count_write = bo_count_write + 1 where bo_table = '$bo' ");
    if (!empty($in['notice'])) bapi_set_notice($bo, $id, true);
    bapi_clear_latest_cache($bo);
    bapi_out(array('ok' => true, 'wr_id' => (int)$id, 'url' => $view_url($id)));
}

if ($act === 'update') {
    $id = (int)(isset($in['wr_id']) ? $in['wr_id'] : 0);
    $w = sql_fetch(" select wr_id, mb_id from $wt where wr_id = $id and wr_is_comment = 0 ");
    if (!$w) bapi_out(array('ok' => false, 'err' => 'not found'), 404);
    if ($w['mb_id'] !== $MB_ID) bapi_out(array('ok' => false, 'err' => 'only posts by the board admin account can be updated'), 403);
    $set = array("wr_last = '$now'");
    if (isset($in['subject']) && trim($in['subject']) !== '') $set[] = "wr_subject = '".$esc(trim($in['subject']))."'";
    if (isset($in['html']) && trim($in['html']) !== '') { $set[] = "wr_content = '".$esc($in['html'])."'"; $set[] = "wr_option = 'html1'"; }
    sql_query(" update $wt set ".implode(', ', $set)." where wr_id = $id ");
    if (array_key_exists('notice', $in)) bapi_set_notice($bo, $id, !empty($in['notice']));
    bapi_clear_latest_cache($bo);
    bapi_out(array('ok' => true, 'wr_id' => $id, 'url' => $view_url($id)));
}

if ($act === 'comment') {
    $id = (int)(isset($in['wr_id']) ? $in['wr_id'] : 0);
    $content = trim(isset($in['content']) ? $in['content'] : '');
    $w = sql_fetch(" select wr_id, wr_num, ca_name, wr_option from $wt where wr_id = $id and wr_is_comment = 0 ");
    if (!$w) bapi_out(array('ok' => false, 'err' => 'not found'), 404);
    if ($content === '') bapi_out(array('ok' => false, 'err' => 'content required'), 400);
    $mx = sql_fetch(" select max(wr_comment) as m from $wt where wr_parent = $id and wr_is_comment = 1 ");
    $cno = (int)$mx['m'] + 1;
    $opt = strpos($w['wr_option'], 'secret') !== false ? 'secret' : '';   // 비밀글의 답은 비밀 댓글로
    sql_query(" insert into $wt set ca_name = '".$esc($w['ca_name'])."', wr_option = '$opt', wr_num = '{$w['wr_num']}', wr_reply = '',
        wr_parent = '$id', wr_is_comment = 1, wr_comment = '$cno', wr_comment_reply = '', wr_subject = '', wr_content = '".$esc($content)."',
        mb_id = '$MB_ID', wr_password = '', wr_name = '".$esc($mb['mb_nick'])."', wr_email = '', wr_homepage = '',
        wr_datetime = '$now', wr_last = '', wr_ip = '$ip', wr_seo_title = '', wr_link1 = '', wr_link2 = '',
        wr_1 = '', wr_2 = '', wr_3 = '', wr_4 = '', wr_5 = '', wr_6 = '', wr_7 = '', wr_8 = '', wr_9 = '', wr_10 = '' ");
    $cid = sql_insert_id();
    sql_query(" update $wt set wr_comment = wr_comment + 1, wr_last = '$now' where wr_id = $id ");
    sql_query(" insert into {$g5['board_new_table']} (bo_table, wr_id, wr_parent, bn_datetime, mb_id) values ('$bo', '$cid', '$id', '$now', '$MB_ID') ");
    sql_query(" update {$g5['board_table']} set bo_count_comment = bo_count_comment + 1 where bo_table = '$bo' ");
    bapi_clear_latest_cache($bo);
    bapi_out(array('ok' => true, 'comment_id' => (int)$cid, 'secret' => $opt === 'secret', 'url' => $view_url($id).'#c_'.$cid));
}

if ($act === 'upload') {
    $name = basename(isset($in['name']) ? $in['name'] : '');
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, array('jpg', 'jpeg', 'png', 'gif', 'webp'), true)) bapi_out(array('ok' => false, 'err' => 'image only'), 400);
    $bin = base64_decode(isset($in['b64']) ? $in['b64'] : '', true);
    if ($bin === false || strlen($bin) < 10 || strlen($bin) > 2 * 1024 * 1024) bapi_out(array('ok' => false, 'err' => 'bad or too big (2MB)'), 400);
    $info = @getimagesizefromstring($bin);
    if (!$info) bapi_out(array('ok' => false, 'err' => 'not an image'), 400);
    $dir = G5_DATA_PATH.'/editor/board_api';
    if (!is_dir($dir)) { @mkdir($dir, G5_DIR_PERMISSION); @chmod($dir, G5_DIR_PERMISSION); }
    $fn = $bo.'_'.date('ymdHis').'_'.bin2hex(random_bytes(6)).'.'.($ext === 'jpeg' ? 'jpg' : $ext);
    file_put_contents($dir.'/'.$fn, $bin);
    @chmod($dir.'/'.$fn, G5_FILE_PERMISSION);
    bapi_out(array('ok' => true, 'url' => 'https://'.$_SERVER['HTTP_HOST'].'/data/editor/board_api/'.$fn, 'width' => $info[0], 'height' => $info[1]));
}

bapi_out(array('ok' => false, 'err' => 'unknown action', 'actions' => array('list', 'get', 'write', 'update', 'comment', 'upload')), 400);
