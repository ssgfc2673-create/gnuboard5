<?php
if (!defined('_GNUBOARD_')) exit;
// 개발자 보공 게시판 첫 화면 (2026-12-17) — 표지 + 앱 카드 + 앱별 최신글
$bg_img = G5_URL.'/img/bogong';
$bg_apps = array(
    array('okegame_qa', '경락경혈 게임', 'oke-game-icon.png', '경락·경혈을 게임으로 익히는 안드로이드 앱', '#2563eb', 'https://okepapa.com/oke-game-app/'),
    array('plate_qa',   '번호판 기록',   'plate-icon.png',    '차량 번호판 입출차를 사진으로 기록하는 앱', '#1e3a8a', 'https://okepapa.com/play-store-app-install/'),
    array('gilja_qa',   '길자국',        'gilja-icon.png',    '내가 걸어온 길에 남는 자국 — 걸음·여정 기록 앱', '#15803d', ''),
);
?>
<style>
.bg-main *{box-sizing:border-box}
.bg-main{width:100%;max-width:min(1200px,100vw);margin:0 auto;padding:20px 16px 48px;font-family:'Pretendard','Noto Sans KR','Malgun Gothic',sans-serif}
.bg-hero{border-radius:24px;max-width:100%;overflow:hidden;box-shadow:0 20px 50px rgba(15,23,42,.25)}
.bg-hero img{display:block;width:100%;height:auto}
.bg-sec{margin:44px 0 16px;font-size:22px;font-weight:800;color:#0f172a;letter-spacing:-.5px}
.bg-sec small{font-size:14px;font-weight:500;color:#64748b;margin-left:8px}
.bg-cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(260px,100%),1fr));gap:20px}
.bg-card{background:#fff;border:1px solid #e2e8f0;border-radius:20px;padding:22px;display:flex;flex-direction:column;gap:14px;transition:transform .15s,box-shadow .15s}
.bg-card:hover{transform:translateY(-4px);box-shadow:0 14px 30px rgba(15,23,42,.12)}
.bg-card-top{display:flex;align-items:center;gap:14px}
.bg-card-top img{width:60px;height:60px;border-radius:16px}
.bg-cnt{display:inline-block;margin-top:4px;padding:2px 10px;border-radius:999px;background:#f1f5f9;color:#334155;font-size:13px;font-weight:700}
.bg-cnt b{color:#0f172a}
.bg-card h3{margin:0;font-size:19px;font-weight:800;color:#0f172a}
.bg-card p{margin:0;font-size:14px;color:#475569;line-height:1.6}
.bg-btns{display:flex;gap:8px;margin-top:auto}
.bg-btn{flex:1;text-align:center;padding:10px 0;border-radius:12px;font-size:14px;font-weight:700;text-decoration:none!important}
.bg-btn.pri{color:#fff!important}
.bg-btn.sec{background:#f1f5f9;color:#334155!important}
.bg-latest{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr));gap:20px}
.bg-latest>*{min-width:0;max-width:100%}
.bg-latest .lt{width:100%!important;margin:0!important;float:none!important;border-radius:16px;overflow:hidden}
</style>
<div class="bg-main">
  <div class="bg-hero"><img src="<?php echo $bg_img ?>/cover_1600x560.jpg" alt="개발자 보공 게시판 — 경락경혈 게임 · 번호판 기록 · 길자국"></div>

  <h2 class="bg-sec">개발 중인 앱 <small>질문 · 버그 제보 · 기능 제안</small></h2>
  <div class="bg-cards">
  <?php foreach ($bg_apps as $a) {
    $bg_cnt = sql_fetch("select count(*) as cnt from {$g5['write_prefix']}{$a[0]} where wr_is_comment = 0");
    $bg_n = (int)$bg_cnt['cnt']; ?>
    <div class="bg-card">
      <div class="bg-card-top"><img src="<?php echo $bg_img.'/'.$a[2] ?>" alt=""><div><h3><?php echo $a[1] ?></h3><span class="bg-cnt">게시글 <b><?php echo number_format($bg_n) ?></b>개</span></div></div>
      <p><?php echo $a[3] ?></p>
      <div class="bg-btns">
        <a class="bg-btn pri" style="background:<?php echo $a[4] ?>" href="<?php echo get_pretty_url($a[0]) ?>">Q&amp;A 게시판</a>
        <?php if ($a[5]) { ?><a class="bg-btn sec" href="<?php echo $a[5] ?>" target="_blank" rel="noopener">앱 소개</a><?php } ?>
      </div>
    </div>
  <?php } ?>
  </div>

  <h2 class="bg-sec">최근 글</h2>
  <div class="bg-latest">
  <?php foreach ($bg_apps as $a) { echo latest('theme/basic', $a[0], 5, 30); } ?>
  </div>
</div>
