<?php
/**
 * SIFAT — So'rovnomalar platformasi: sozlamalar
 * Faqat shu faylni tahrirlang.
 */

// Boshlang'ich admin paroli. Birinchi kirishdan keyin paneldagi "Sozlamalar"dan albatta almashtiring.
define('ADMIN_PAROL', 'Sifat2026');

// Muassasa nomi (sayt sarlavhasida ko'rinadi)
define('MUASSASA', 'Paxtaobod tuman 2-son texnikumi');

// Ma'lumotlar bazasi fayli. Iloji bo'lsa, veb-ildizdan TASHQARIGA ko'chiring,
// masalan: define('DB_PATH', '/home/USER/sifat-data/sifat.sqlite');
define('DB_PATH', __DIR__ . '/data/sifat.sqlite');

// Noto'g'ri tug'ilgan sana uchun ruxsat etilgan urinishlar
define('MAX_URINISH', 5);

// Admin sessiyasi davomiyligi (soat)
define('SESSIYA_SOAT', 12);

date_default_timezone_set('Asia/Tashkent');
