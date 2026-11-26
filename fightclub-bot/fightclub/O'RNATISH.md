# FIGHT CLUB bot: o'rnatish

## Eski versiyani yangilash (v1 → v2)
1. Zaxira oling (admin → Tizim → "Hozir zaxira olish").
2. Yangi ZIP ni oching. **`config/`, `uploads/`, `storage/` papkalarini ustiga yozmang**, qolgan fayllarni almashtiring.
3. `install/` papkasini yuklamang (yoki yuklagandan keyin o'chiring).
4. Botga yoki ilovaga bir marta kiring: baza avtomatik yangilanadi (oldidan zaxira olinadi).

## Kerak bo'ladi
- Hosting: PHP 7.4+ (8.x tavsiya), MySQL yoki MariaDB, **HTTPS** (bepul SSL yetadi)
- @BotFather'dan bot tokeni
- Sizning Telegram ID raqamingiz (@userinfobot ko'rsatadi)

## 1. Yuklash
1. Hosting panelida (cPanel → MySQL Databases) baza va foydalanuvchi yarating.
2. `fightclub.zip` ni sayt papkasiga yuklang va oching (masalan `public_html/fc/`).
3. Papkalarga yozish ruxsati: `config`, `storage`, `uploads` (odatda 755 yetadi).

## 2. O'rnatish
1. Brauzerda oching: `https://SAYTINGIZ/fc/install/`
2. Baza, zal nomi, panel login-paroli, bot tokeni va Telegram ID'ingizni kiriting.
3. "O'rnatish" ni bosing. Installer jadvallarni yaratadi, botni ulaydi va o'zini o'chiradi.

## 3. Cron (tavsiya etiladi)
cPanel → Cron Jobs → har 5 daqiqada (aniq buyruq: admin web-ilova → Xabarlar):
```
php /yo'l/fc/cron.php
```
Cron qo'yilmasa ham bot har so'rovda avtomatik vazifalarni bajaradi, lekin cron ishonchliroq
(avto "chiqdi", eslatmalar, tabriklar, kunlik zaxira).

## 4. Admin web-ilova (iPhone ekraniga)
1. Safari'da oching: `https://SAYTINGIZ/fc/admin/` → login va parol (o'rnatishda yozgansiz).
2. Ulashish → **«Bosh ekranga qo'shish»**. Ekranda FC ikonkali ilova paydo bo'ladi (30 kun qayta login so'ramaydi).
3. Telegram botda faqat **Sportchi** va **Trener** qismi bor. Admin boshqaruvi shu web-ilovada.

## 5. Birinchi qadamlar
1. Botga `/start` bosing (Telegram ID'ingiz admin sifatida yozilgan).
2. Admin web-ilova → **Zal**: smenlar (kun, vaqt, limit), narxlar, karta raqami, bar mahsulotlari.
3. **Admin → Jamoa**: "Trener qo'shish" havolasini trenerga yuboring.
4. **Trener → Bosh → Kunlik reja**: har kun uchun mashg'ulot turi va olib kelinadigan narsalar.
5. **Admin → Xabarlar**: cron buyrug'ini nusxalab hostingga qo'ying, rejali xabarlarni yozing.

## MCP (Claude orqali boshqarish)
1. Admin web-ilova → Tizim → MCP: manzilni nusxalang.
2. claude.ai → Settings → Connectors → **Add custom connector** → manzilni qo'ying.
3. Endi Claude bilan oddiy so'z bilan gaplashasiz: "qarzdorlarni ko'rsat", "1-smen narxini 270 000 qil", "dushanba 09:00 da hammaga xabar qo'y".
4. Kodni o'zgartirish: Claude avval zaxira oladi, sintaksisni tekshiradi, bot buzilsa o'zi qaytaradi. `kod_tarixi` va `kod_qaytarish` bilan istalgan o'zgarishni orqaga qaytarasiz.
5. Manzil sizdan chiqsa: Tizim → "Kalitni almashtirish".

## Biror narsa buzilsa
- Admin web-ilova → **Tizim** → "Hammasini tuzatish".
- Ilova umuman ochilmasa: `https://SAYTINGIZ/fc/admin/?p=health` (favqulodda panel).
  Baza ishlamay qolganda ham shu yerga kirib, sababini ko'rasiz.
- Funksiya xato bersa: **Xavfsiz rejim** ni yoqing, asosiy qism ishlashda davom etadi.
- Ma'lumot buzilsa: **Zaxiralar → Tiklash**. Tiklashdan oldingi holat ham saqlanadi.
- Bot tokeni o'zgarsa: zaxira panel → Sozlamalar → Bot tokeni.

## Muhim
- `config/config.php` ichida parol va token bor, hech kimga bermang.
- Pasport ma'lumotlari saqlanadi: O'zbekiston qonuniga ko'ra serverni O'zbekistonda saqlash talab qilinadi.
  Hosting provayderingizdan buni aniqlang.
