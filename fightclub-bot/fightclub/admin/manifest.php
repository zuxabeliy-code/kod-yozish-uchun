<?php
declare(strict_types=1);
// Web-ilova manifesti (bosh ekranga qo'shish uchun)
require dirname(__DIR__) . '/bootstrap.php';
header('Content-Type: application/manifest+json; charset=utf-8');
echo json_encode([
    'name' => setting('brand_name') . ' Admin',
    'short_name' => 'FC Admin',
    'start_url' => './',
    'scope' => './',
    'display' => 'standalone',
    'background_color' => '#0b0b0c',
    'theme_color' => '#0b0b0c',
    'icons' => [
        ['src' => 'icon-192.png', 'sizes' => '192x192', 'type' => 'image/png'],
        ['src' => 'icon-512.png', 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
