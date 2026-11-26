<?php
declare(strict_types=1);
// Telegram Mini App qobig'i. Ma'lumotlar api.php orqali keladi.
$v = static fn(string $f): string => (string)@filemtime(__DIR__ . '/' . $f);
header('Cache-Control: no-cache');
?><!doctype html>
<html lang="uz">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, viewport-fit=cover">
<title>Fight Club</title>
<script src="https://telegram.org/js/telegram-web-app.js"></script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:ital,wght@0,700;1,700;1,800&family=Inter:wght@400;500;600;700;800&display=swap">
<link rel="stylesheet" href="app.css?v=<?= $v('app.css') ?>">
<style id="brand-css"></style>
</head>
<body>
<div class="boot" id="boot"><svg class="hex" viewBox="0 0 100 100"><polygon points="50,4 92,27 92,73 50,96 8,73 8,27" fill="none" stroke="#D4FF00" stroke-width="7"/></svg></div>
<header class="top" id="top"></header>
<div id="modes"></div>
<div id="safe"></div>
<main id="main" class="anim"></main>
<nav class="nav" id="nav"></nav>
<div class="toast" id="toast"><div class="ic" id="toastIc">✓</div><div id="toastText"></div></div>
<canvas class="confetti" id="confetti"></canvas>
<div id="sheetRoot"></div>
<script src="vendor/qrcode.js?v=<?= $v('vendor/qrcode.js') ?>"></script>
<script src="app.js?v=<?= $v('app.js') ?>"></script>
</body>
</html>
