# FIGHT CLUB — Telegram bot + Mini App: texnik topshiriq

Holat: 1-versiya yozildi va sinaldi (`fightclub/`, `fightclub.zip`). Keyingi bosqich funksiyalari admin panelda "Keyingi bosqichda" deb belgilangan.

## Asosiy qarorlar
- Bitta zal: FIGHT CLUB (kikboks), 1-maktab.
- Dizayn: VOLT (qora + neon-yashil #D4FF00), logo `logo/v2/ikonka_volt*`.
- Tillar: o'zbek (lotin), o'zbek (kirill), rus.
- Texnologiya: PHP + MySQL, `/install` brauzer installer, ZIP. Hosting bor (HTTPS va cron tekshirilsin).
- Token, karta raqami va sirlar kodda emas, installer/admin orqali kiritiladi.

## Rollar
- **Bosh admin (Zuxa):** faqat tizim: trenerlar, funksiyalarni yoqish/o'chirish, sozlamalar, dizayn.
- **Trener (zal egasi):** sportchilar, smenlar, to'lov/chek tasdiqlash, karta raqami, davomat, QR skaner, hisobotlar.
- **Sportchi / ota-ona:** anketa, smen, to'lov, onlayn karta. Ota-ona akkauntida bir nechta farzand. 16+ bola o'z akkaunti, ota-onaga bog'lanadi.

## Asos (doim yoqiq)
- Anketa: familiya, ism, otasining ismi, tug'ilgan sana, pasport yoki guvohnoma (seriya, raqam), telefon, manzil, ota-ona ma'lumoti, rozilik (shaxsiy ma'lumot), qoidalar va oferta.
- Smenlar: kun, vaqt, limit trener/admin tomonidan yoziladi; to'lsa yopiladi.
- Vznos: karta raqami ko'rsatiladi, chek web appda yuklanadi, trener tasdiqlaydi. Bir xil chek qayta yuklanmaydi.
- Funksiyalarni yoqish/o'chirish tizimi.

## Davomat (QR)
- Trener skaner qiladi -> web appda sportchi rasmi, F.I.Sh., ID, smena, to'lov holati, oy davomati chiqadi -> "KELDI" tugmasi -> ota-onaga xabar.
- Avtomatik "chiqdi": admin belgilagan soatdan keyin (masalan 2 soat), xabar boradi. Trener qo'lda ham "Ketdi" bosishi mumkin.
- Karta yo'q bo'lsa trener ro'yxatdan qo'lda belgilaydi.

## A'zolik karta
- Dizayn: `logo/karta/` (old: rasm, familiya-ism, otasining ismi, ID, smena; orqa: markazda QR).
- Telefonda bepul onlayn karta. Plastik karta (PDF) 10 000 so'm, narxni trener o'zgartiradi.
- Qoidalar bo'limida: karta yo'qolsa qayta chiqarish pullik. Eski QR bekor qilinadi.

## Yoqib-o'chiriladigan funksiyalar
- Anketa: rasm 3x4, bo'y-vazn, sog'liq, tajriba darajasi.
- Davomat: QR davomat, eslatmalar, jadval, murabbiylar.
- To'lov: qarzdorlar, chegirma/promo, abonement muzlatish.
- Rivojlanish: progress kartasi, musobaqalar, reyting/nishonlar.
- Marketing: ommaviy xabar, statistika, Excel, referal, tug'ilgan kun tabrigi, sinov mashg'uloti, fikr va baho.
- Zal: elektron karta, kutish navbati, do'kon, bir nechta admin (rollar), zaxira nusxa.

- Zamonaviy: animatsiyalar (haptic, konfetti), streak, oylik sertifikat PDF, galereya.
- Aqlli: ketib qolish xavfi, oylik hisobot ota-onaga, ovozli xabar.
- Standart holat: HAMMA funksiyalar yoqiq chiqadi.

## Narx va abonement
- Oylik abonement: to'langan kundan 30 kun.
- 1, 2, 3 smen uchun alohida narx (zal egasi yozadi).
- Avto "chiqdi": smen tugash vaqtida (qo'lda soat yozish ham mumkin).

## Rollar (aniqlashtirilgan)
- Tizim admini (Zuxa): funksiyalar, brend, dizayn, zal egasini qo'shish.
- Zal egasi: hamma ish va pul.
- Yollangan trener: o'z guruhi, davomat, skaner; pulni ko'rmaydi.

## Ziddiyat yechimlari
- Plastik karta yoqiq bo'lsa rasm majburiy.
- Sinov mashg'uloti uchun alohida limit.
- Trener matnlari avtomatik tarjima qilinmaydi.

## White-label (boshqa zalga sotish)
- Brend sozlamalari: nom, logo, ranglar, matnlar, tillar, valyuta, karta narxi — hammasi admin paneldan.
- Kodda "FIGHT CLUB" qattiq yozilmaydi; har bir mijoz o'z hostingiga alohida o'rnatadi (alohida baza).
- Hozirgi o'rnatish: FIGHT CLUB, VOLT.

## Qo'shimcha talablar
- Dizayn muharriri: bosh admin ranglarni qo'lda tanlaydi + "maxsus CSS" maydoni (faqat CSS, JS emas).
- MCP server: Claude orqali botni boshqarish (sportchilar, smenlar, sozlamalar, xabarlar). Kodni o'zgartirish GitHub orqali.
- Mashg'ulot bekor bo'lsa / smen o'zgarsa xabar; trener guruhini boshqasiga o'tkazish; faollik jurnali.

## Bosqichlar
1. Asos, anketa, rollar, smenlar, vznos/chek, yoqish-o'chirish, installer.
2. Davomat/QR, karta, to'lov qo'shimchalari, navbat, rollar, zaxira, dizayn muharriri.
3. Rivojlanish, marketing, do'kon, MCP.
