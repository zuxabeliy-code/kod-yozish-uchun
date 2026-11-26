<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
$bot = (string)cfg('bot.username');
header('Location: ' . ($bot !== '' ? 'https://t.me/' . rawurlencode($bot) : 'admin/'));
