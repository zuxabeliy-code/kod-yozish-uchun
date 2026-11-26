<?php
declare(strict_types=1);

// Avtomatik vazifalar. Hostingda har 5 daqiqada:
//   php /yo'l/cron.php            (cPanel → Cron Jobs)
// yoki URL orqali: https://SAYT/cron.php?key=KALIT (kalit admin panelda ko'rsatiladi)
require __DIR__ . '/bootstrap.php';

if (PHP_SAPI !== 'cli' && !hash_equals(cron_key(), (string)($_GET['key'] ?? ''))) {
    http_response_code(403);
    exit('Kalit noto\'g\'ri');
}
@set_time_limit(300);
$res = cron_run(PHP_SAPI === 'cli' || isset($_GET['force']));
header('Content-Type: application/json; charset=utf-8');
echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
