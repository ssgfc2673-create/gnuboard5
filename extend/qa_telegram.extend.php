<?php
if (!defined('_GNUBOARD_')) exit;
/*
 * Q&A 게시판 새 글 → 텔레그램 알림 (2026-12-18)
 * - 대상: 게시판 id 가 qa 이거나 _qa 로 끝나는 것 (okegame_qa · plate_qa · gilja_qa · qa)
 * - 새 글(w='')·답글(w='r')만. 고치기(w='u')·최고관리자가 쓴 글은 알리지 않는다.
 * - 봇 토큰·받는 대화 id 는 설치 알림과 같은 곳: 관리자 > 기본환경설정 여분필드 1·2
 * - 실패해도 글쓰기는 그대로 끝난다(시간 제한 10초, 재시도 없음). 기록 data/qa_tg.log
 */
add_event('write_update_after', 'oke_qa_telegram_notify', G5_HOOK_DEFAULT_PRIORITY, 5);

function oke_qa_telegram_notify($board, $wr_id, $w, $qstr, $redirect_url)
{
    global $config, $g5, $member, $is_admin;
    $bo = isset($board['bo_table']) ? $board['bo_table'] : '';
    if (!($bo === 'qa' || substr($bo, -3) === '_qa')) return;
    if (!($w === '' || $w === 'r')) return;
    if ($is_admin === 'super') return;
    if (empty($config['cf_1']) || empty($config['cf_2'])) return;
    if (!function_exists('curl_init')) return;

    $wr = get_write($g5['write_prefix'] . $bo, (int)$wr_id);
    if (!$wr) return;
    $name = $wr['wr_name'] !== '' ? $wr['wr_name'] : '(이름 없음)';
    $subj = strip_tags($wr['wr_subject']);
    $body = trim(preg_replace('/\s+/u', ' ', strip_tags(str_replace(array('<br>', '<br/>', '<br />', '</p>'), ' ', $wr['wr_content']))));
    if (mb_strlen($body, 'UTF-8') > 300) $body = mb_substr($body, 0, 300, 'UTF-8') . '…';
    $secret = strpos($wr['wr_option'], 'secret') !== false ? ' 🔒비밀글' : '';
    $txt = ($w === 'r' ? '↩️' : '❓') . ' [' . strip_tags($board['bo_subject']) . '] ' . ($w === 'r' ? '답글' : '새 글') . $secret . "\n"
         . '제목: ' . $subj . "\n"
         . '글쓴이: ' . $name . "\n"
         . ($body !== '' ? $body . "\n" : '')
         . G5_BBS_URL . '/board.php?bo_table=' . $bo . '&wr_id=' . (int)$wr_id;

    $ch = curl_init('https://api.telegram.org/bot' . $config['cf_1'] . '/sendMessage');
    curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
        CURLOPT_POSTFIELDS => array('chat_id' => $config['cf_2'], 'text' => $txt, 'disable_web_page_preview' => 'true')));
    $res = curl_exec($ch); $err = curl_error($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    @file_put_contents(G5_DATA_PATH . '/qa_tg.log', G5_TIME_YMDHIS . " $bo/$wr_id w=$w http=$code err=$err\n", FILE_APPEND);
}
