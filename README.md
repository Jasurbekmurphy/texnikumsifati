# SIFAT — So'rovnomalar platformasi

Paxtaobod tuman 2-son texnikumi, Ta'lim sifatini ta'minlash bo'limi uchun so'rovnomalar platformasi.

- **O'quvchilar** guruhini va ismini tanlaydi, telefon raqamini kiritadi, so'rovnomani to'ldiradi. Oxirida tug'ilgan sanasi bilan shaxsi tasdiqlanadi.
- **Boshqaruv panelida** quyidagilar bor:
  - so'rovnoma konstruktori (9 xil savol turi, shartli savollar, shablonlar);
  - infografika va diagrammalar;
  - qamrov: kim to'ldirmaganini ko'rish;
  - guruhlar kesimi;
  - rasmiy hisobot (A4, PDF);
  - Excel'ga eksport;
  - o'quvchilarni Excel'dan import qilish;
  - 5 ta rang mavzusi va qorong'i rejim.
- **Texnologiya:** PHP 7.4+ va SQLite. Alohida ma'lumotlar bazasi serveri kerak emas.

Repozitoriyada **shaxsiy ma'lumot yo'q**. O'quvchilar bazasi faqat serverda (`/var/lib/sifat/`) saqlanadi va `.gitignore` orqali GitHub'ga tushishdan himoyalangan.

## Serverga o'rnatish (Ubuntu / Debian)

```bash
ssh root@SERVER_IP
apt install -y git
git clone https://github.com/Jasurbekmurphy/texnikumsifati
cd texnikumsifati
bash install.sh --tekshir       # HECH NARSANI O'ZGARTIRMAYDI: nima qilinishini ko'rsatadi
bash install.sh                 # domensiz: http://SERVER_IP:8088
# yoki
bash install.sh sorovnoma.uz    # domen serverga yo'naltirilgan bo'lsa
```

### Serverdagi boshqa ma'lumotlar xavfsizligi
- O'rnatuvchi faqat **`/var/www/sifat`**, **`/var/lib/sifat`** va bitta **`sifat.conf`** sozlama faylini yaratadi. Boshqa saytlar, bazalar va papkalarga tegmaydi, hech narsani o'chirmaydi.
- Veb-server qayta ishga tushirilmaydi, faqat `reload` qilinadi. Ishlab turgan saytlar uzilmaydi.
- Quyidagi holatlarda o'rnatish **boshlanmasdan to'xtaydi** va serverda hech narsa o'zgarmaydi:
  - port band bo'lsa;
  - domen boshqa saytda ishlatilayotgan bo'lsa;
  - `/var/www/sifat` yoki `sifat.conf` boshqa loyihaga tegishli bo'lsa.
- Yangi sozlama tekshiruvdan (`nginx -t`) o'tmasa, o'zgarish avtomatik bekor qilinadi.
- Olib tashlash: `bash install.sh --ochirish`. Bu buyruq faqat SIFAT yaratgan sozlama va fayllarni o'chiradi, baza esa saqlanib qoladi.

O'rnatuvchi oxirida **admin parolini** chiqaradi, uni yozib oling.

O'rnatuvchi quyidagilarni bajaradi:
- serverdagi Nginx yoki Apache'ni o'zi aniqlaydi;
- PHP-FPM va SQLite'ni o'rnatadi;
- sayt fayllarini `/var/www/sifat` ga, bazani `/var/lib/sifat` ga joylaydi;
- «Bitiruvchilarning kelajak rejalari» so'rovnomasini faol holda qo'shadi (2-kurslar uchun).

Serverdagi boshqa saytlarga tegmaydi.

## Birinchi sozlash
1. `http://SERVER_IP:8088/?admin` manzilini oching va parol bilan kiring.
2. **O'quvchilar → Excel'dan import** bo'limida o'quvchilar bazasi Excel faylini tanlang. Ustunlar nomidan o'zi aniqlanadi: Bosqich, Guruh, Ta'lim yo'nalishi, F.I.Sh, Tug'ilgan sana. Pasport, JSHSHIR kabi boshqa ustunlar serverga yuborilmaydi.
3. **Sozlamalar** bo'limida parolni almashtiring.
4. So'rovnoma havolasi yoki QR kodini guruh rahbarlariga yuboring.

## Yangilash
```bash
cd ~/texnikumsifati && git pull && bash install.sh
```
Baza, parol va javoblar saqlanib qoladi. Yangilashdan oldin `/var/lib/sifat/` ichiga avtomatik zaxira nusxa olinadi.

## Bitiruvchilar so'rovnomasini yangilash (bir martalik)
Serverda ishlab turgan so'rovnomaga OTM bo'limidagi «OTMga kira olmasangiz, nima qilasiz?» savolini qo'shish va «Muddatli harbiy xizmat» variantini olib tashlash uchun:
```bash
cd ~/texnikumsifati && git pull && bash install.sh && php tools/bitiruvchi-yangilash.php
```
Mavjud javoblarga tegilmaydi. Skriptni qayta ishga tushirish ham xavfsiz.

## O'qituvchilarni baholash
Panel → **Yangi so'rovnoma → «O'qituvchilar faoliyatini baholash»** shablonini tanlang. Keyin **«Excel'dan olish»** tugmasi orqali dars jadvalini yuklang: guruh ustunlari ostida fan va o'qituvchi yozilgan jadval yoki `Guruh | O'qituvchi | Fan` ko'rinishidagi oddiy ro'yxat bo'lishi mumkin.

So'rovnoma quyidagicha ishlaydi:
- O'quvchi guruhini tanlaydi. Guruh faqat o'qituvchilar ro'yxatini chiqarish uchun ishlatiladi va **saqlanmaydi**.
- O'qituvchilar har bir o'quvchiga tasodifiy tartibda chiqadi. O'quvchi kamida 5 nafarini 5 ta mezon bo'yicha 1–5 ballga baholaydi.
- Bazaga faqat sana va baholar yoziladi: ism, guruh, telefon va soat yozilmaydi.
- Natijalar faqat kamida 5 ta baho olgan o'qituvchilar uchun ko'rsatiladi. Natijalar sahifasida infografika, reyting, mezonlar, izohlar, Excel va rasmiy hisobot bor.

O'qituvchilar ro'yxati so'rovnomaning o'zida saqlanadi va repozitoriyaga tushmaydi.

**Teng taqsimot.** Tizim har bir guruhda har bir o'qituvchi necha marta baholanganini hisoblab boradi. Har bir yangi o'quvchiga shu paytgacha eng kam baholangan o'qituvchilar biriktiriladi, qolganlarini esa xohlasa baholaydi. Hisoblagichda faqat son saqlanadi, kim baholagani va qanday ball qo'ygani yo'q. Natijalar sahifasidagi «Teng taqsimot» bo'limida ko'rinadi. So'rovnoma qaysi guruhlarga tegishli ekanini konstruktorda tanlaysiz.

## Word (.docx) eksport
Natijalar → **Javoblar ro'yxati**:
- javobni ochib **«Word (.docx)»** tugmasini bossangiz, bitta o'quvchining javobi chiqadi;
- **«Word'ga (N ta…)»** tugmasi ro'yxatdagi hammasini bitta faylga chiqaradi, har bir o'quvchi alohida sahifada bo'ladi. Guruh filtri ham ishlaydi.

Hujjat qog'oz so'rovnoma ko'rinishida bo'ladi: belgilangan variantlar ☑, qolganlari ☐ belgisi bilan, oxirida imzo joylari.

## Domen va HTTPS
1. Domen panelida ikkita **A-yozuv** qo'shing: `@` va `www`, ikkalasi ham server IP manziliga (masalan `13.140.188.11`). Yozuvlar kuchga kirishini kuting: `ping texnikumsifati.uz` buyrug'i server IP manzilini ko'rsatishi kerak.
2. Serverda quyidagilarni bajaring:
```bash
cd ~/texnikumsifati && git pull
bash install.sh texnikumsifati.uz --tekshir
bash install.sh texnikumsifati.uz
certbot --nginx -d texnikumsifati.uz -d www.texnikumsifati.uz
```
- `www.` manzili avtomatik qo'shiladi.
- Avval tarqatilgan `http://SERVER_IP:8088/...` havolalari va QR kodlar **yangi domenga avtomatik yo'naltiriladi**, shuning uchun 8088-portni yopmang.
- Certbot qo'shgan HTTPS sozlamasi keyingi `bash install.sh` yangilanishlarida saqlanib qoladi.
- Domen bo'lmasa, bepul `sifat.13-140-188-11.sslip.io` nomidan ham xuddi shu tartibda foydalanish mumkin.

## Foydali buyruqlar
| Vazifa | Buyruq |
|---|---|
| Xatolar jurnali | `tail -50 /var/log/nginx/error.log` |
| Bazani kompyuterga olish | `scp root@SERVER_IP:/var/lib/sifat/sifat.sqlite .` |
| Parolni tiklash | `php -r '$d=new PDO("sqlite:/var/lib/sifat/sifat.sqlite");$d->exec("DELETE FROM sozlamalar WHERE k=\"admin_hash\"");'`. Shundan keyin `/var/www/sifat/config.php` dagi `ADMIN_PAROL` ishlaydi. |

### Har kecha avtomatik zaxira (`crontab -e` ga qo'shing)
```
0 2 * * * f=/var/lib/sifat/kunlik-$(date +\%a).sqlite; rm -f $f; php -r '$d=new PDO("sqlite:/var/lib/sifat/sifat.sqlite");$d->exec("VACUUM INTO \"".$argv[1]."\"");' $f; chmod 600 $f
```

## Tuzilishi
```
install.sh                 serverga o'rnatuvchi
seed/sorovnomalar.json     boshlang'ich so'rovnoma (shaxsiy ma'lumotsiz)
sifat/index.html           sayt interfeysi (o'quvchi sahifasi + boshqaruv paneli)
sifat/api.php              server qismi (PHP + SQLite)
sifat/config.php           sozlamalar
```
