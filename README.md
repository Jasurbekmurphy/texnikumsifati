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
bash install.sh                 # domensiz: http://SERVER_IP:8088
# yoki
bash install.sh sorovnoma.uz    # domen serverga yo'naltirilgan bo'lsa
```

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

## HTTPS
Tug'ilgan sana va telefon raqami internet orqali yuborilgani uchun **domen + HTTPS tavsiya etiladi**:
```bash
bash install.sh sorovnoma.texnikum.uz
apt install -y certbot python3-certbot-nginx
certbot --nginx -d sorovnoma.texnikum.uz
```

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
