<?php
declare(strict_types=1);

defined('ROOT') || define('ROOT', __DIR__);
defined('CONFIG_FILE') || define('CONFIG_FILE', ROOT . '/config/config.php');

if (!is_file(CONFIG_FILE)) {
    if (PHP_SAPI !== 'cli') {
        header('Location: ' . rtrim(dirname($_SERVER['SCRIPT_NAME']), '/\\') . '/install/');
    }
    exit('Avval /install orqali o\'rnating.');
}

$CONFIG = require CONFIG_FILE;

date_default_timezone_set($CONFIG['app']['timezone'] ?? 'Asia/Tashkent');
ini_set('display_errors', !empty($CONFIG['app']['debug']) ? '1' : '0');
ini_set('log_errors', '1');
ini_set('error_log', ROOT . '/storage/logs/php-error.log');

require ROOT . '/lib/helpers.php';
require ROOT . '/lib/db.php';
require ROOT . '/lib/tg.php';
require ROOT . '/lib/i18n.php';
require ROOT . '/lib/core.php';
require ROOT . '/lib/system.php';
require ROOT . '/lib/money.php';

// Yangi versiya yuklangan bo'lsa, baza avtomatik yangilanadi
try {
    if ((int)setting('schema_version') < DB_VERSION) {
        db_migrate();
    }
} catch (Throwable $ex) {
    log_msg('migrate', $ex->getMessage());
}
