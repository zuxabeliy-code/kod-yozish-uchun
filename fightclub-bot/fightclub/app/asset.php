<?php
declare(strict_types=1);

// Ilova fayllarini siqib (gzip) va uzoq muddatga keshlab beradi.
// Manzil versiyali (?v=...), shuning uchun telefon faylni faqat o'zgarganda qayta yuklaydi.
$files = ['app.js' => 'application/javascript', 'app.css' => 'text/css', 'vendor/qrcode.js' => 'application/javascript'];
$f = (string)($_GET['f'] ?? '');
if (!isset($files[$f]) || !is_file(__DIR__ . '/' . $f)) {
    http_response_code(404);
    exit;
}
$path = __DIR__ . '/' . $f;
$etag = '"' . md5($f . filemtime($path) . filesize($path)) . '"';
header('Content-Type: ' . $files[$f] . '; charset=utf-8');
header('Cache-Control: public, max-age=31536000, immutable');
header('ETag: ' . $etag);
header('Vary: Accept-Encoding');
if (trim((string)($_SERVER['HTTP_IF_NONE_MATCH'] ?? '')) === $etag) {
    http_response_code(304);
    exit;
}
$body = (string)file_get_contents($path);
if (function_exists('gzencode') && stripos((string)($_SERVER['HTTP_ACCEPT_ENCODING'] ?? ''), 'gzip') !== false && !ini_get('zlib.output_compression')) {
    $body = gzencode($body, 6);
    header('Content-Encoding: gzip');
}
header('Content-Length: ' . strlen($body));
echo $body;
