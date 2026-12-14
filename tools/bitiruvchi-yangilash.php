<?php
/**
 * Bitiruvchilar so'rovnomasini yangilash (bir martalik, qayta ishlatsa ham xavfsiz):
 *  1) "Muddatli harbiy xizmat" varianti olib tashlanadi
 *  2) OTM bo'limiga "OTMga kira olmasangiz, nima qilasiz?" savoli qo'shiladi
 *  3) Xorij va "Shu yerda ishlash" bo'limlari yangi savol orqali ham ochiladigan bo'ladi
 * Mavjud javoblarga tegilmaydi.
 *
 * Ishlatish (serverda):  php tools/bitiruvchi-yangilash.php
 */
$cfg = '/var/www/sifat/config.php';
if (!is_file($cfg)) { fwrite(STDERR, "config.php topilmadi: $cfg\n"); exit(1); }
require $cfg;
$db = new PDO('sqlite:' . DB_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('PRAGMA busy_timeout=8000');

$R_OTM = 'OTMda oʻqishni davom ettirish';
$R_XOR = 'Xorijga ketish (oʻqish yoki ishlash)';
$R_ISH = 'Shu yerda ishlash, oʻzini band qilish yoki tadbirkorlik';
$K_XOR = 'Xorijga ketaman';
$K_ISH = 'Shu yerda ishlayman yoki oʻzimni band qilaman';
$KIRA = ['id' => 'qkira', 'type' => 'single', 'title' => 'OTMga kira olmasangiz, nima qilasiz?', 'required' => true,
         'options' => [$K_XOR, $K_ISH, 'Hali aniq oʻylab koʻrmadim'], 'hint' => 'Tanlovingizga qarab keyingi savollar ochiladi'];

function condList($q) { $c = $q['cond'] ?? null; if (!$c) return []; return isset($c['q']) ? [$c] : $c; }
function hasCondValue($q, $v) { foreach (condList($q) as $c) if (in_array($v, $c['v'] ?? [], true)) return true; return false; }

$n = 0;
foreach ($db->query('SELECT id, nomi, savollar FROM sorovnomalar')->fetchAll(PDO::FETCH_ASSOC) as $row) {
  $qs = json_decode($row['savollar'], true) ?: [];
  $ri = null;
  foreach ($qs as $i => $q) if (($q['type'] ?? '') === 'single' && in_array($R_OTM, $q['options'] ?? [], true)) { $ri = $i; break; }
  if ($ri === null) continue;
  $rid = $qs[$ri]['id']; $log = [];

  $before = count($qs[$ri]['options']);
  $qs[$ri]['options'] = array_values(array_filter($qs[$ri]['options'], function ($o) { return $o !== 'Muddatli harbiy xizmat'; }));
  if (count($qs[$ri]['options']) < $before) $log[] = '«Muddatli harbiy xizmat» varianti olib tashlandi';

  $xi = $ii = null;
  foreach ($qs as $i => $q) if (($q['type'] ?? '') === 'section') {
    if (hasCondValue($q, $R_XOR)) $xi = $i;
    if (hasCondValue($q, $R_ISH)) $ii = $i;
  }
  if ($xi === null || $ii === null) { echo "«{$row['nomi']}»: xorij yoki ishlash boʻlimi topilmadi — oʻtkazib yuborildi\n"; continue; }

  $has = false; foreach ($qs as $q) if (($q['id'] ?? '') === 'qkira') $has = true;
  if (!$has) {
    array_splice($qs, $xi, 0, [$KIRA]);
    $log[] = '«OTMga kira olmasangiz, nima qilasiz?» savoli OTM boʻlimi oxiriga qoʻshildi';
    if ($ii > $xi) $ii++; $xi++;
  }
  $qs[$xi]['cond'] = [['q' => $rid, 'v' => [$R_XOR]], ['q' => 'qkira', 'v' => [$K_XOR]]];
  $qs[$ii]['cond'] = [['q' => $rid, 'v' => [$R_ISH]], ['q' => 'qkira', 'v' => [$K_ISH]]];
  $log[] = 'Xorij va «Shu yerda ishlash» boʻlimlari yangi savol orqali ham ochiladi';

  $db->prepare('UPDATE sorovnomalar SET savollar=?, yangilangan=? WHERE id=?')
     ->execute([json_encode($qs, JSON_UNESCAPED_UNICODE), date('Y-m-d H:i'), $row['id']]);
  echo "✓ «{$row['nomi']}»:\n   - " . implode("\n   - ", $log) . "\n";
  $n++;
}
$db->exec('PRAGMA wal_checkpoint(TRUNCATE)');
$db = null;
// root ishga tushirgan bo'lsa, baza fayllari yana veb-serverga tegishli bo'lsin
foreach (glob(dirname(DB_PATH) . '/*') as $f) @chown($f, 'www-data');
echo $n ? "Tayyor. Javoblar saqlanib qoldi.\n" : "Yangilanadigan soʻrovnoma topilmadi.\n";
