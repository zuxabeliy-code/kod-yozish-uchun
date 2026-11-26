<?php
declare(strict_types=1);

// Plastik karta (85.6 x 54 mm) chop etish sahifasi. Havola imzolangan: faqat ilovadagi xodim ochadi.
require dirname(__DIR__) . '/bootstrap.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id || !hash_equals(card_sign($id), (string)($_GET['s'] ?? ''))) {
    http_response_code(403);
    exit('Havola noto\'g\'ri');
}
$a = athlete_get($id);
if (!$a || $a['status'] !== 'active') {
    http_response_code(404);
    exit('Sportchi topilmadi');
}
$shifts = athlete_shift_rows($id);
$sh = $shifts ? count($shifts) . ' · ' . substr($shifts[0]['start_time'], 0, 5) : '—';
$accent = preg_match('~^#[0-9a-fA-F]{6}$~', setting('accent')) ? setting('accent') : '#D4FF00';
$photo = photo_url($a['photo']);
header('Referrer-Policy: no-referrer');
?><!doctype html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(athlete_full($a)) ?> · Karta</title>
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@1,800&family=Inter:wght@500;700;800&display=swap">
<style>
  :root { --acc: <?= e($accent) ?>; }
  * { box-sizing: border-box; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  body { margin: 0; background: #1a1a1c; font-family: Inter, system-ui, sans-serif; display: flex; flex-direction: column; align-items: center; gap: 8mm; padding: 10mm; }
  .card { width: 85.6mm; height: 54mm; border-radius: 3.2mm; position: relative; overflow: hidden; color: #fff;
    background: linear-gradient(135deg, color-mix(in srgb, var(--acc) 10%, #121212) 0%, #0a0a0a 55%, #070707 100%); }
  .glow { position: absolute; width: 50mm; height: 50mm; right: -16mm; top: -20mm; background: radial-gradient(circle, color-mix(in srgb, var(--acc) 30%, transparent), transparent 65%); }
  .slash { position: absolute; right: -6mm; bottom: 4mm; width: 36mm; height: 1.8mm; background: var(--acc); transform: rotate(-40deg); }
  .brand { position: absolute; left: 4mm; top: 3.6mm; display: flex; align-items: center; gap: 2.2mm; }
  .logo { width: 9mm; height: 9mm; border: .6mm solid var(--acc); clip-path: polygon(50% 0, 100% 25%, 100% 75%, 50% 100%, 0 75%, 0 25%); display: grid; place-items: center;
    font: italic 800 4.2mm 'Barlow Condensed', sans-serif; color: var(--acc); background: transparent; }
  .bn { font: italic 800 5.2mm/1 'Barlow Condensed', sans-serif; letter-spacing: .2mm; }
  .bs { font: 700 1.7mm Inter; letter-spacing: .7mm; color: var(--acc); margin-top: .6mm; }
  .tag { position: absolute; right: 4mm; top: 4.6mm; border: .25mm solid var(--acc); color: var(--acc); font: 800 1.6mm Inter; letter-spacing: .35mm; padding: .7mm 1.6mm; border-radius: 3mm; }
  .photo { position: absolute; left: 4mm; top: 15mm; width: 20mm; height: 26mm; border-radius: 1.8mm; border: .4mm solid var(--acc); overflow: hidden; background: #262b1e; }
  .photo img { width: 100%; height: 100%; object-fit: cover; }
  .info { position: absolute; left: 28mm; top: 15.6mm; right: 4mm; }
  .k { color: #8a8a8a; font: 700 1.3mm Inter; letter-spacing: .3mm; text-transform: uppercase; }
  .nm { font: italic 800 4.6mm/1.05 'Barlow Condensed', sans-serif; text-transform: uppercase; margin: .4mm 0 1.6mm; }
  .md { font: 700 2.6mm Inter; color: #d6d6d6; margin: .4mm 0 1.6mm; }
  .row { display: flex; gap: 5mm; }
  .v { font: 800 2.4mm Inter; margin-top: .3mm; }
  .g { color: var(--acc); }
  .qr { position: absolute; left: 50%; top: 50%; transform: translate(-50%, -50%); width: 30mm; height: 30mm; background: #fff; border-radius: 2mm; padding: 2mm; box-shadow: 0 0 0 .5mm var(--acc); }
  .qr svg, .qr img { width: 100%; height: 100%; display: block; }
  .foot { position: absolute; left: 4mm; right: 4mm; bottom: 2.6mm; display: flex; justify-content: flex-end; font: 800 1.8mm Inter; letter-spacing: .3mm; color: var(--acc); }
  .tools { color: #bbb; text-align: center; font-size: 14px; }
  .tools button { margin-top: 8px; padding: 12px 22px; border: 0; border-radius: 10px; background: var(--acc); color: #0b0b0b; font: 800 15px Inter, sans-serif; cursor: pointer; }
  @page { size: 85.6mm 54mm; margin: 0; }
  @media print { body { background: none; padding: 0; gap: 0; display: block; } .card { page-break-after: always; border-radius: 0; } .tools { display: none; } }
</style>
</head>
<body>
<div class="tools">Bank kartasi o'lchami: 85.6 × 54 mm. Ikki tomonini chop eting.<br><button onclick="window.print()">Chop etish</button></div>
<div class="card">
  <div class="glow"></div><div class="slash"></div>
  <div class="brand"><div class="logo">FC</div><div><div class="bn"><?= e(setting('brand_name')) ?></div><div class="bs"><?= e(setting('brand_sub')) ?></div></div></div>
  <div class="tag">MEMBER</div>
  <div class="photo"><?php if ($photo): ?><img src="<?= e($photo) ?>" alt=""><?php endif; ?></div>
  <div class="info">
    <div class="k">Familiya, ism</div><div class="nm"><?= e(athlete_full($a)) ?></div>
    <div class="k">Otasining ismi</div><div class="md"><?= e($a['middle_name'] ?: '—') ?></div>
    <div class="row"><div><div class="k">ID</div><div class="v g"><?= e($a['code']) ?></div></div><div><div class="k">Smena</div><div class="v"><?= e($sh) ?></div></div></div>
  </div>
</div>
<div class="card">
  <div class="glow" style="left:-16mm;right:auto;top:auto;bottom:-24mm"></div>
  <div class="qr" id="qr"></div>
  <div class="foot"><?= e(setting('brand_name')) ?></div>
</div>
<script src="../app/vendor/qrcode.js"></script>
<script>
  var q = qrcode(0, 'M'); q.addData(<?= json_encode('FC:' . $a['qr_token']) ?>); q.make();
  document.getElementById('qr').innerHTML = q.createSvgTag({ cellSize: 4, margin: 0, scalable: true });
</script>
</body>
</html>
