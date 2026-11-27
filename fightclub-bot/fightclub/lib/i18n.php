<?php
declare(strict_types=1);

// 3 til: uz (lotin), uzc (kirill, lotindan avtomatik), ru.
const LANGS = ['uz' => "O'zbekcha", 'uzc' => 'Ўзбекча', 'ru' => 'Русский'];

$GLOBALS['LANG'] = 'uz';

function lang_set(?string $l): void
{
    $GLOBALS['LANG'] = isset(LANGS[$l ?? '']) ? $l : 'uz';
}

function lang_cur(): string
{
    return $GLOBALS['LANG'];
}

function strings_all(): array
{
    static $s = null;
    if ($s === null) {
        $s = require ROOT . '/lang/strings.php';
    }
    return $s;
}

function t(string $key, array $vars = [], ?string $lang = null): string
{
    $lang = $lang ?? lang_cur();
    $row = strings_all()[$key] ?? null;
    if ($row === null) {
        $txt = $key;
    } elseif ($lang === 'ru') {
        $txt = $row['ru'] ?? $row['uz'];
    } elseif ($lang === 'uzc') {
        $txt = $row['uzc'] ?? to_cyr($row['uz']);
    } else {
        $txt = $row['uz'];
    }
    foreach ($vars as $k => $v) {
        $txt = str_replace('{' . $k . '}', (string)$v, $txt);
    }
    return $txt;
}

// Lug'at versiyasi: ilova o'zida saqlaydi va faqat o'zgarganda qayta yuklaydi
function strings_hash(string $lang): string
{
    return substr(md5($lang . '|' . @filemtime(ROOT . '/lang/strings.php') . '|' . @filemtime(ROOT . '/lib/i18n.php')), 0, 12);
}

// Mini App uchun butun lug'at bir tilda
function strings_for(string $lang): array
{
    $out = [];
    foreach (array_keys(strings_all()) as $k) {
        $out[$k] = t($k, [], $lang);
    }
    return $out;
}

// O'zbek lotin -> kirill. {o'zgaruvchi}, <teg> va &entity; o'zgarmaydi.
function to_cyr(string $s): string
{
    // O'girilmaydigan qismlar: {o'zgaruvchi}, teglar, qisqartmalar (PDF, QR...), raqamli so'zlar (AA1234567, I-AN)
    $keep = '\{[^}]*\}|<[^>]*>|&[a-z#0-9]+;|(?<![\p{L}\d])(?:JPG|PNG|PDF|ID|QR|CSS|TIKLASH|Excel|Telegram|FC|HTTPS|URL)(?![\p{L}\d])|(?<![\p{L}\d])[A-Za-z-]*\d[A-Za-z\d-]*|(?<![\p{L}])[A-Z]+-[A-Z]+(?![\p{L}])';
    $parts = preg_split('~(' . $keep . ')~u', $s, -1, PREG_SPLIT_DELIM_CAPTURE);
    $out = '';
    foreach ($parts as $i => $p) {
        $out .= ($i % 2 === 1) ? $p : cyr_chunk($p);
    }
    return $out;
}

function cyr_chunk(string $s): string
{
    $s = preg_replace("~[’ʻ‘ʼ`]~u", "'", $s);
    $pairs = [
        "YO'" => 'ЙЎ', "Yo'" => 'Йў', "yo'" => 'йў',
        "O'" => 'Ў', "o'" => 'ў', "G'" => 'Ғ', "g'" => 'ғ',
        'SH' => 'Ш', 'Sh' => 'Ш', 'sh' => 'ш', 'CH' => 'Ч', 'Ch' => 'Ч', 'ch' => 'ч',
        'YO' => 'Ё', 'Yo' => 'Ё', 'yo' => 'ё', 'YU' => 'Ю', 'Yu' => 'Ю', 'yu' => 'ю',
        'YA' => 'Я', 'Ya' => 'Я', 'ya' => 'я', 'YE' => 'Е', 'Ye' => 'Е', 'ye' => 'е',
    ];
    $single = [
        'a' => 'а', 'b' => 'б', 'd' => 'д', 'e' => 'е', 'f' => 'ф', 'g' => 'г', 'h' => 'ҳ', 'i' => 'и', 'j' => 'ж',
        'k' => 'к', 'l' => 'л', 'm' => 'м', 'n' => 'н', 'o' => 'о', 'p' => 'п', 'q' => 'қ', 'r' => 'р', 's' => 'с',
        't' => 'т', 'u' => 'у', 'v' => 'в', 'x' => 'х', 'y' => 'й', 'z' => 'з', 'c' => 'с', 'w' => 'в',
    ];
    // So'z boshidagi "e" -> "э"
    $s = preg_replace_callback('~(?<![\p{L}\'])([Ee])~u', fn($m) => $m[1] === 'E' ? 'Э' : 'э', $s);
    $s = strtr($s, $pairs);
    $res = '';
    foreach (preg_split('~~u', $s, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
        $low = mb_strtolower($ch);
        if (isset($single[$low])) {
            $res .= $ch === $low ? $single[$low] : mb_strtoupper($single[$low]);
        } elseif ($ch === "'") {
            // So'z ichida tutuq belgisi -> ъ, aks holda o'zgarmaydi (masalan Excel'ga)
            $res .= preg_match('~\p{Cyrillic}$~u', $res) ? 'ъ' : "'";
        } else {
            $res .= $ch;
        }
    }
    return $res;
}
