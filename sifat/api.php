<?php
/**
 * SIFAT — So'rovnomalar platformasi: server qismi (PHP + SQLite)
 * Bu faylni o'zgartirish shart emas. Sozlamalar — config.php da.
 */
require __DIR__ . '/config.php';
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

// ====== BAZA ======
function db() {
  static $pdo = null;
  if ($pdo) return $pdo;
  $dir = dirname(DB_PATH);
  if (!is_dir($dir)) @mkdir($dir, 0750, true);
  $pdo = new PDO('sqlite:' . DB_PATH, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
  $pdo->exec('PRAGMA journal_mode=WAL; PRAGMA busy_timeout=8000; PRAGMA foreign_keys=ON;');
  $pdo->exec("
    CREATE TABLE IF NOT EXISTS talabalar(id INTEGER PRIMARY KEY, bosqich TEXT NOT NULL, guruh TEXT NOT NULL, yonalish TEXT NOT NULL DEFAULT '',
      fish TEXT NOT NULL, tugilgan TEXT NOT NULL DEFAULT '', urinish INTEGER NOT NULL DEFAULT 0);
    CREATE INDEX IF NOT EXISTS ix_tal_guruh ON talabalar(guruh);
    CREATE TABLE IF NOT EXISTS sorovnomalar(id TEXT PRIMARY KEY, nomi TEXT NOT NULL, tavsif TEXT NOT NULL DEFAULT '', turi TEXT NOT NULL,
      holati TEXT NOT NULL, sozlama TEXT NOT NULL DEFAULT '{}', savollar TEXT NOT NULL DEFAULT '[]', yaratilgan TEXT, yangilangan TEXT);
    CREATE TABLE IF NOT EXISTS javoblar(id INTEGER PRIMARY KEY, sid TEXT NOT NULL, vaqt TEXT NOT NULL, bosqich TEXT, guruh TEXT, yonalish TEXT,
      fish TEXT, telefon TEXT, kalit TEXT NOT NULL, javob TEXT NOT NULL, UNIQUE(sid, kalit));
    CREATE INDEX IF NOT EXISTS ix_jav_sid ON javoblar(sid);
    CREATE TABLE IF NOT EXISTS sozlamalar(k TEXT PRIMARY KEY, v TEXT);
    CREATE TABLE IF NOT EXISTS sessiyalar(token TEXT PRIMARY KEY, muddat INTEGER NOT NULL);
    CREATE TABLE IF NOT EXISTS kirish_xato(ip TEXT, vaqt INTEGER);
    CREATE TABLE IF NOT EXISTS oq_hisob(sid TEXT NOT NULL, guruh TEXT NOT NULL, oqituvchi TEXT NOT NULL, n INTEGER NOT NULL DEFAULT 0, PRIMARY KEY(sid, guruh, oqituvchi));
    CREATE TABLE IF NOT EXISTS oq_guruh(sid TEXT NOT NULL, guruh TEXT NOT NULL, n INTEGER NOT NULL DEFAULT 0, PRIMARY KEY(sid, guruh));
  ");
  seed_once($pdo);
  return $pdo;
}
// Birinchi ishga tushishda boshlang'ich so'rovnomalarni yuklash (shaxsiy ma'lumotsiz)
function seed_once($pdo) {
  $f = dirname(DB_PATH) . '/seed.json';
  if (!is_file($f)) return;
  if ((int)$pdo->query('SELECT COUNT(*) FROM sorovnomalar')->fetchColumn() === 0) {
    $list = json_decode(file_get_contents($f), true) ?: [];
    $st = $pdo->prepare('INSERT OR IGNORE INTO sorovnomalar VALUES(?,?,?,?,?,?,?,?,?)');
    $now = date('Y-m-d H:i');
    foreach ($list as $s) $st->execute([$s['id'], $s['nomi'], $s['tavsif'] ?? '', $s['turi'], $s['holati'] ?? 'qoralama',
      json_encode($s['sozlama'] ?? new stdClass(), JSON_UNESCAPED_UNICODE), json_encode($s['savollar'] ?? [], JSON_UNESCAPED_UNICODE), $now, $now]);
  }
  @rename($f, $f . '.done');
}
function q($sql, $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s; }
function all($sql, $p = []) { return q($sql, $p)->fetchAll(); }
function one($sql, $p = []) { $r = q($sql, $p)->fetch(); return $r === false ? null : $r; }
function str($v) { return is_scalar($v) ? trim((string)$v) : ''; }
function now_() { return date('Y-m-d H:i'); }
function today_() { return date('Y-m-d'); }
class UserErr extends Exception {}
function err($m) { throw new UserErr($m); }
function sana($v) {
  $v = str($v);
  if (preg_match('/^(\d{1,2})[.\/-](\d{1,2})[.\/-](\d{4})$/', $v, $m)) return sprintf('%02d.%02d.%s', $m[1], $m[2], $m[3]);
  if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) return "$m[3].$m[2].$m[1]";
  return $v;
}
function natcmp_groups($a, $b) {
  if ($a['bosqich'] !== $b['bosqich']) return strcmp($b['bosqich'], $a['bosqich']);
  return strnatcmp($a['guruh'], $b['guruh']);
}

// ====== MA'LUMOTLAR ======
function survey_row($r) {
  if (!$r) return null;
  $r['sozlama'] = json_decode($r['sozlama'] ?: '{}', true) ?: new stdClass();
  $r['savollar'] = json_decode($r['savollar'] ?: '[]', true) ?: [];
  return $r;
}
function survey($id) { return survey_row(one('SELECT * FROM sorovnomalar WHERE id=?', [str($id)])); }
function soz($s, $k, $d = null) { $z = (array)$s['sozlama']; return array_key_exists($k, $z) ? $z[$k] : $d; }
function is_open($s) {
  if ($s['holati'] !== 'faol') return false;
  $t = soz($s, 'tugash', '');
  return !($t && today_() > $t);
}
function audience($s) {
  $g = soz($s, 'guruhlar', []) ?: [];
  if (!$g) return all('SELECT id,bosqich,guruh,yonalish,fish,tugilgan,urinish FROM talabalar');
  $in = implode(',', array_fill(0, count($g), '?'));
  return all("SELECT id,bosqich,guruh,yonalish,fish,tugilgan,urinish FROM talabalar WHERE guruh IN ($in)", array_values($g));
}
function groups_of($list) {
  $m = [];
  foreach ($list as $t) {
    if (!isset($m[$t['guruh']])) $m[$t['guruh']] = ['guruh' => $t['guruh'], 'bosqich' => $t['bosqich'], 'yonalish' => $t['yonalish'], 'jami' => 0];
    $m[$t['guruh']]['jami']++;
  }
  $m = array_values($m); usort($m, 'natcmp_groups'); return $m;
}
function qcount($s) { if ($s['turi'] === 'oqituvchi') return count(soz($s, 'mezonlar', []) ?: []); return count(array_filter($s['savollar'], function ($q) { return ($q['type'] ?? '') !== 'section'; })); }
// O'qituvchilar yuklamasi: guruh -> [o'qituvchi -> fanlar]
function yuklama_groups($s, $all = false) {
  $m = []; $only = $all ? [] : (soz($s, 'tGuruhlar', []) ?: []);
  foreach ((soz($s, 'yuklama', []) ?: []) as $r) {
    $g = str($r['g'] ?? ''); $o = str($r['o'] ?? ''); $f = str($r['f'] ?? '');
    if ($g === '' || $o === '') continue;
    if ($only && !in_array($g, $only, true)) continue;
    if (!isset($m[$g][$o])) $m[$g][$o] = [];
    if ($f !== '' && !in_array($f, $m[$g][$o], true)) $m[$g][$o][] = $f;
  }
  uksort($m, 'strnatcmp');
  $out = [];
  foreach ($m as $g => $ts) { ksort($ts); $l = []; foreach ($ts as $o => $fs) $l[] = ['o' => $o, 'f' => $fs]; $out[] = ['guruh' => (string)$g, 'oqituvchilar' => $l]; }
  return $out;
}

// ====== OMMAVIY ======
function setting($k, $d = null) { $r = one('SELECT v FROM sozlamalar WHERE k=?', [$k]); return $r ? $r['v'] : $d; }
function pub_info() { return ['muassasa' => MUASSASA, 'url' => '', 'mavzu' => setting('mavzu', 'kok')]; }
function adm_theme($token, $t) {
  chk($token);
  if (!in_array($t, ['kok', 'yashil', 'binafsha', 'firuza', 'bordo'], true)) err('Notoʻgʻri mavzu');
  q("INSERT INTO sozlamalar(k,v) VALUES('mavzu',?) ON CONFLICT(k) DO UPDATE SET v=excluded.v", [$t]); return true;
}
function pub_list() {
  $out = [];
  foreach (all("SELECT * FROM sorovnomalar WHERE holati='faol' ORDER BY yaratilgan DESC") as $r) {
    $s = survey_row($r); if (!is_open($s)) continue;
    $out[] = ['id' => $s['id'], 'nomi' => $s['nomi'], 'tavsif' => $s['tavsif'], 'turi' => $s['turi'], 'tugash' => soz($s, 'tugash', ''), 'savollar' => qcount($s)];
  }
  return $out;
}
function pub_survey($id) {
  $s = survey($id);
  if (!$s) return ['xato' => 'Soʻrovnoma topilmadi.'];
  if (!is_open($s)) return ['xato' => $s['holati'] === 'qoralama' ? 'Bu soʻrovnoma hali eʼlon qilinmagan.' : 'Bu soʻrovnoma yopilgan.'];
  $out = ['id' => $s['id'], 'nomi' => $s['nomi'], 'tavsif' => $s['tavsif'], 'turi' => $s['turi'],
          'sozlama' => ['telefon' => soz($s, 'telefon', true) !== false, 'guruhSorash' => (bool)soz($s, 'guruhSorash', false), 'tugash' => soz($s, 'tugash', '')],
          'savollar' => $s['savollar']];
  if ($s['turi'] === 'oqituvchi') {
    $out['sozlama']['mezonlar'] = soz($s, 'mezonlar', []); $out['sozlama']['min'] = (int)soz($s, 'min', 5);
    $out['guruhlar'] = yuklama_groups($s); $out['savollar'] = [];
    return $out;
  }
  if ($s['turi'] === 'shaxsiy' || soz($s, 'guruhSorash', false)) $out['guruhlar'] = groups_of(audience($s));
  return $out;
}
function pub_students($id, $guruh) {
  $s = survey($id);
  if (!$s || !is_open($s) || $s['turi'] !== 'shaxsiy') return [];
  $done = [];
  foreach (all('SELECT kalit FROM javoblar WHERE sid=?', [$s['id']]) as $r) $done[$r['kalit']] = 1;
  $out = [];
  foreach (audience($s) as $t) {
    if ($t['guruh'] !== str($guruh)) continue;
    $out[] = ['id' => (int)$t['id'], 'fish' => $t['fish'], 'yonalish' => $t['yonalish'], 'toldirgan' => isset($done['t' . $t['id']]), 'bloklangan' => $t['urinish'] >= MAX_URINISH];
  }
  usort($out, function ($a, $b) { return strcmp($a['fish'], $b['fish']); });
  return $out;
}
function clean_answers($s, $javob) {
  $javob = is_array($javob) ? $javob : [];
  $out = [];
  foreach ($s['savollar'] as $q) {
    $id = $q['id'] ?? ''; if (($q['type'] ?? '') === 'section' || !array_key_exists($id, $javob)) continue;
    $v = $javob[$id];
    if (is_array($v)) { $v = array_slice(array_values(array_filter(array_map(function ($x) { return mb_substr(str($x), 0, 300); }, $v), 'strlen')), 0, 50); if ($v) $out[$id] = $v; }
    else { $v = mb_substr(str($v), 0, 2000); if ($v !== '') $out[$id] = $v; }
    if (!empty($javob[$id . '__boshqa'])) $out[$id . '__boshqa'] = mb_substr(str($javob[$id . '__boshqa']), 0, 500);
  }
  return $out;
}
function pub_submit($p) {
  $p = is_array($p) ? $p : [];
  $pdo = db(); $pdo->exec('BEGIN IMMEDIATE');
  try {
    $r = submit_inner($p); $pdo->exec('COMMIT'); return $r;
  } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
}
function submit_inner($p) {
  $s = survey($p['sid'] ?? '');
  if (!$s || !is_open($s)) return ['ok' => false, 'xato' => 'Soʻrovnoma yopilgan yoki topilmadi.'];
  if ($s['turi'] === 'oqituvchi') return submit_teacher($s, $p);
  $javob = json_encode(clean_answers($s, $p['javob'] ?? []), JSON_UNESCAPED_UNICODE);
  if ($s['turi'] === 'shaxsiy') {
    $t = one('SELECT * FROM talabalar WHERE id=?', [(int)($p['id'] ?? 0)]);
    $g = soz($s, 'guruhlar', []) ?: [];
    if (!$t || $t['guruh'] !== str($p['guruh'] ?? '') || $t['fish'] !== str($p['fish'] ?? '') || ($g && !in_array($t['guruh'], $g, true)))
      return ['ok' => false, 'xato' => 'Oʻquvchi topilmadi. Sahifani yangilab, qaytadan tanlang.'];
    if ($t['urinish'] >= MAX_URINISH) return ['ok' => false, 'bloklangan' => true, 'xato' => 'Urinishlar soni tugadi. Guruh rahbaringizga murojaat qiling.'];
    $tel = '';
    if (soz($s, 'telefon', true) !== false) {
      $d = preg_replace('/\D/', '', str($p['telefon'] ?? ''));
      if (strlen($d) === 12 && strpos($d, '998') === 0) $d = substr($d, 3);
      if (strlen($d) !== 9) return ['ok' => false, 'xato' => 'Telefon raqami notoʻgʻri.'];
      $tel = '+998 ' . substr($d, 0, 2) . ' ' . substr($d, 2, 3) . '-' . substr($d, 5, 2) . '-' . substr($d, 7);
    }
    if (sana($p['tugilgan'] ?? '') !== sana($t['tugilgan'])) {
      $u = $t['urinish'] + 1;
      q('UPDATE talabalar SET urinish=? WHERE id=?', [$u, $t['id']]);
      $qol = MAX_URINISH - $u;
      return ['ok' => false, 'bloklangan' => $qol <= 0, 'xato' => $qol > 0
        ? "Tugʻilgan sana bazadagi maʼlumotga mos kelmadi. Qolgan urinishlar: $qol."
        : 'Urinishlar soni tugadi. Guruh rahbaringizga murojaat qiling.'];
    }
    if ($t['urinish']) q('UPDATE talabalar SET urinish=0 WHERE id=?', [$t['id']]);
    q('INSERT INTO javoblar(sid,vaqt,bosqich,guruh,yonalish,fish,telefon,kalit,javob) VALUES(?,?,?,?,?,?,?,?,?)
       ON CONFLICT(sid,kalit) DO UPDATE SET vaqt=excluded.vaqt,bosqich=excluded.bosqich,guruh=excluded.guruh,yonalish=excluded.yonalish,fish=excluded.fish,telefon=excluded.telefon,javob=excluded.javob',
      [$s['id'], now_(), $t['bosqich'], $t['guruh'], $t['yonalish'], $t['fish'], $tel, 't' . $t['id'], $javob]);
    return ['ok' => true, 'fish' => $t['fish']];
  }
  $g = null;
  if (soz($s, 'guruhSorash', false)) {
    foreach (groups_of(audience($s)) as $x) if ($x['guruh'] === str($p['guruh'] ?? '')) $g = $x;
    if (!$g) return ['ok' => false, 'xato' => 'Guruhni tanlang.'];
  }
  q('INSERT INTO javoblar(sid,vaqt,bosqich,guruh,yonalish,fish,telefon,kalit,javob) VALUES(?,?,?,?,?,?,?,?,?)',
    [$s['id'], now_(), $g['bosqich'] ?? '', $g['guruh'] ?? '', $g['yonalish'] ?? '', '', '', 'anon-' . bin2hex(random_bytes(6)), $javob]);
  return ['ok' => true, 'fish' => ''];
}

// O'qituvchilarni baholash: guruh faqat tekshirish uchun ishlatiladi va SAQLANMAYDI
// Teng taqsimot: guruhdagi o'qituvchilar shu paytgacha eng kam baholangani birinchi (tenglarda tasodifiy)
function pub_teacher_order($id, $guruh) {
  $s = survey($id);
  if (!$s || !is_open($s) || $s['turi'] !== 'oqituvchi') return [];
  $grp = null; foreach (yuklama_groups($s) as $g) if ($g['guruh'] === str($guruh)) $grp = $g;
  if (!$grp) return [];
  $n = []; foreach (all('SELECT oqituvchi, n FROM oq_hisob WHERE sid=? AND guruh=?', [$s['id'], $grp['guruh']]) as $r) $n[$r['oqituvchi']] = (int)$r['n'];
  $l = $grp['oqituvchilar'];
  foreach ($l as $i => $t) $l[$i]['_k'] = [($n[$t['o']] ?? 0), mt_rand()];
  usort($l, function ($a, $b) { return $a['_k'] <=> $b['_k']; });
  return array_map(function ($t) { return ['o' => $t['o'], 'f' => $t['f']]; }, $l);
}
function submit_teacher($s, $p) {
  $mez = soz($s, 'mezonlar', []) ?: []; $nm = count($mez);
  $grp = null; foreach (yuklama_groups($s) as $g) if ($g['guruh'] === str($p['guruh'] ?? '')) $grp = $g;
  if (!$grp) return ['ok' => false, 'xato' => 'Guruhni tanlang.'];
  $allowed = []; foreach ($grp['oqituvchilar'] as $t) $allowed[$t['o']] = $t['f'];
  $skip = 0; foreach ((is_array($p['otmaydi'] ?? null) ? $p['otmaydi'] : []) as $o) if (isset($allowed[str($o)])) $skip++;
  $need = max(1, min(max(1, (int)soz($s, 'min', 5)), count($allowed) - $skip));
  $seen = []; $bah = [];
  foreach ((is_array($p['baholar'] ?? null) ? $p['baholar'] : []) as $b) {
    $o = str($b['o'] ?? '');
    if (!isset($allowed[$o]) || isset($seen[$o])) continue;
    $m = array_values(is_array($b['m'] ?? null) ? $b['m'] : []);
    if (count($m) !== $nm) continue;
    $ok = true; foreach ($m as $i => $v) { $v = (int)$v; if ($v < 1 || $v > 5) $ok = false; $m[$i] = $v; }
    if (!$ok) continue;
    $seen[$o] = 1;
    $bah[] = ['o' => $o, 'm' => $m, 'izoh' => mb_substr(str($b['izoh'] ?? ''), 0, 600)];
  }
  if (count($bah) < $need) return ['ok' => false, 'xato' => "Kamida $need ta oʻqituvchini toʻliq baholang."];
  if (mb_strlen(str($p['umumiy'] ?? '')) < 3) return ['ok' => false, 'xato' => 'Umumiy taklif va fikringizni yozing.'];
  shuffle($bah);
  $javob = json_encode(['baholar' => $bah, 'umumiy' => mb_substr(str($p['umumiy'] ?? ''), 0, 2000)], JSON_UNESCAPED_UNICODE);
  // vaqt faqat sana bilan, guruh/ism yozilmaydi
  q('INSERT INTO javoblar(sid,vaqt,bosqich,guruh,yonalish,fish,telefon,kalit,javob) VALUES(?,?,?,?,?,?,?,?,?)',
    [$s['id'], today_(), '', '', '', '', '', 'anon-' . bin2hex(random_bytes(8)), $javob]);
  // hisoblagich: faqat "guruh -> o'qituvchi -> necha marta" (kim va qanday baholagani yo'q)
  $st = db()->prepare('INSERT INTO oq_hisob(sid,guruh,oqituvchi,n) VALUES(?,?,?,1) ON CONFLICT(sid,guruh,oqituvchi) DO UPDATE SET n=n+1');
  foreach ($bah as $b) $st->execute([$s['id'], $grp['guruh'], $b['o']]);
  // faqat son: shu guruhdan nechta oʻquvchi toʻldirgani (javobga bogʻlanmaydi)
  q('INSERT INTO oq_guruh(sid,guruh,n) VALUES(?,?,1) ON CONFLICT(sid,guruh) DO UPDATE SET n=n+1', [$s['id'], $grp['guruh']]);
  return ['ok' => true, 'fish' => ''];
}

// ====== ADMIN: kirish ======
function ip() { return $_SERVER['REMOTE_ADDR'] ?? '?'; }
function admin_hash() { $r = one("SELECT v FROM sozlamalar WHERE k='admin_hash'"); return $r ? $r['v'] : null; }
function check_pass($p) { $h = admin_hash(); return $h ? password_verify(str($p), $h) : hash_equals(ADMIN_PAROL, str($p)); }
function chk($token) {
  q('DELETE FROM sessiyalar WHERE muddat<?', [time()]);
  if (!$token || !one('SELECT token FROM sessiyalar WHERE token=?', [str($token)])) throw new Exception('SESSIYA');
}
function adm_login($parol) {
  q('DELETE FROM kirish_xato WHERE vaqt<?', [time() - 600]);
  $n = one('SELECT COUNT(*) n FROM kirish_xato WHERE ip=?', [ip()])['n'];
  if ($n >= 8) return ['ok' => false, 'xato' => 'Juda koʻp notoʻgʻri urinish. 10 daqiqadan soʻng qayta urining.'];
  if (!check_pass($parol)) { q('INSERT INTO kirish_xato VALUES(?,?)', [ip(), time()]); usleep(400000); return ['ok' => false, 'xato' => 'Parol notoʻgʻri.']; }
  $t = bin2hex(random_bytes(24));
  q('INSERT INTO sessiyalar VALUES(?,?)', [$t, time() + SESSIYA_SOAT * 3600]);
  return ['ok' => true, 'token' => $t, 'muassasa' => MUASSASA, 'url' => '', 'jadval' => '', 'standart' => !admin_hash()];
}
function adm_logout($token) { q('DELETE FROM sessiyalar WHERE token=?', [str($token)]); return true; }
function adm_password($token, $eski, $yangi) {
  chk($token);
  if (!check_pass($eski)) return ['ok' => false, 'xato' => 'Joriy parol notoʻgʻri.'];
  if (mb_strlen(str($yangi)) < 8) return ['ok' => false, 'xato' => 'Yangi parol kamida 8 belgidan iborat boʻlsin.'];
  q("INSERT INTO sozlamalar(k,v) VALUES('admin_hash',?) ON CONFLICT(k) DO UPDATE SET v=excluded.v", [password_hash(str($yangi), PASSWORD_DEFAULT)]);
  q('DELETE FROM sessiyalar WHERE token<>?', [str($token)]);
  return ['ok' => true];
}

// ====== ADMIN: umumiy ======
function adm_overview($token) {
  chk($token);
  $by = []; foreach (all('SELECT sid, COUNT(*) n FROM javoblar GROUP BY sid') as $r) $by[$r['sid']] = (int)$r['n'];
  $days = []; foreach (all("SELECT substr(vaqt,1,10) d, COUNT(*) n FROM javoblar WHERE vaqt>=? GROUP BY d", [date('Y-m-d', time() - 40 * 86400)]) as $r) $days[$r['d']] = (int)$r['n'];
  $tal = all('SELECT guruh, urinish FROM talabalar');
  $gs = []; $bl = 0; foreach ($tal as $t) { $gs[$t['guruh']] = 1; if ($t['urinish'] >= MAX_URINISH) $bl++; }
  $svs = [];
  foreach (all('SELECT * FROM sorovnomalar ORDER BY yaratilgan DESC') as $r) {
    $s = survey_row($r);
    $svs[] = ['id' => $s['id'], 'nomi' => $s['nomi'], 'turi' => $s['turi'], 'holati' => $s['holati'], 'ochiq' => is_open($s), 'tugash' => soz($s, 'tugash', ''),
              'javob' => $by[$s['id']] ?? 0, 'auditoriya' => $s['turi'] === 'shaxsiy' ? count(audience($s)) : 0, 'yangilangan' => $s['yangilangan'], 'savollar' => qcount($s)];
  }
  return ['talabalar' => count($tal), 'guruhlar' => count($gs), 'bloklangan' => $bl,
          'javoblar' => array_sum($by), 'bugun' => $days[today_()] ?? 0, 'kunlar' => (object)$days, 'bugunSana' => today_(), 'sorovnomalar' => $svs];
}
function adm_groups($token) { chk($token); return groups_of(all('SELECT bosqich,guruh,yonalish FROM talabalar')); }

// ====== ADMIN: so'rovnomalar ======
function adm_get($token, $id) { chk($token); $s = survey($id); if (!$s) err('Soʻrovnoma topilmadi'); return $s; }
function adm_save($token, $s) {
  chk($token);
  if (!is_array($s) || !str($s['nomi'] ?? '')) err('Soʻrovnoma nomini kiriting');
  $types = ['section', 'single', 'multi', 'dropdown', 'text', 'textarea', 'number', 'scale', 'date'];
  $ids = [];
  foreach (($s['savollar'] ?? []) as $q) {
    if (!in_array($q['type'] ?? '', $types, true)) err('Nomaʼlum savol turi');
    if (!str($q['id'] ?? '') || isset($ids[$q['id']])) err('Savol ID takrorlangan');
    $ids[$q['id']] = 1;
    if (!str($q['title'] ?? '')) err('Har bir savol/boʻlim nomi boʻlishi kerak');
  }
  $ex = !empty($s['id']) ? survey($s['id']) : null;
  $id = $ex ? $ex['id'] : 'S' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
  $holat = in_array($s['holati'] ?? '', ['faol', 'yopiq', 'qoralama'], true) ? $s['holati'] : 'qoralama';
  $turi = in_array($s['turi'] ?? '', ['anonim', 'oqituvchi'], true) ? $s['turi'] : 'shaxsiy';
  if ($turi === 'oqituvchi') {
    $z = is_array($s['sozlama'] ?? null) ? $s['sozlama'] : [];
    $z['mezonlar'] = array_slice(array_values(array_filter(array_map('str', $z['mezonlar'] ?? []), 'strlen')), 0, 10);
    if (!$z['mezonlar']) err('Kamida bitta baholash mezoni kerak');
    $z['min'] = max(1, min(20, (int)($z['min'] ?? 5)));
    $y = []; foreach (($z['yuklama'] ?? []) as $r) { $g = mb_substr(str($r['g'] ?? ''), 0, 20); $o = mb_substr(str($r['o'] ?? ''), 0, 120); if ($g !== '' && $o !== '') $y[] = ['g' => $g, 'o' => $o, 'f' => mb_substr(str($r['f'] ?? ''), 0, 160)]; }
    if (!$y) err('Oʻqituvchilar yuklamasi boʻsh');
    $z['yuklama'] = array_slice($y, 0, 5000); $z['guruhlar'] = [];
    $z['tGuruhlar'] = array_values(array_filter(array_map(function ($g) { return mb_substr(str($g), 0, 20); }, is_array($z['tGuruhlar'] ?? null) ? $z['tGuruhlar'] : []), 'strlen'));
    $s['sozlama'] = $z; $s['savollar'] = [];
  }
  $row = [$id, str($s['nomi']), str($s['tavsif'] ?? ''), $turi, $holat,
          json_encode($s['sozlama'] ?? new stdClass(), JSON_UNESCAPED_UNICODE), json_encode($s['savollar'] ?? [], JSON_UNESCAPED_UNICODE), $ex ? $ex['yaratilgan'] : now_(), now_()];
  q('INSERT INTO sorovnomalar VALUES(?,?,?,?,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET nomi=excluded.nomi,tavsif=excluded.tavsif,turi=excluded.turi,holati=excluded.holati,sozlama=excluded.sozlama,savollar=excluded.savollar,yangilangan=excluded.yangilangan', $row);
  return ['ok' => true, 'id' => $id];
}
function adm_status($token, $id, $h) {
  chk($token);
  if (!in_array($h, ['faol', 'yopiq', 'qoralama'], true)) err('Notoʻgʻri holat');
  q('UPDATE sorovnomalar SET holati=?, yangilangan=? WHERE id=?', [$h, now_(), str($id)]); return true;
}
function adm_duplicate($token, $id) {
  chk($token); $s = survey($id); if (!$s) err('Topilmadi');
  return adm_save($token, ['nomi' => $s['nomi'] . ' (nusxa)', 'tavsif' => $s['tavsif'], 'turi' => $s['turi'], 'holati' => 'qoralama', 'sozlama' => $s['sozlama'], 'savollar' => $s['savollar']]);
}
function adm_delete($token, $id) {
  chk($token);
  q('DELETE FROM javoblar WHERE sid=?', [str($id)]); q('DELETE FROM oq_hisob WHERE sid=?', [str($id)]); q('DELETE FROM oq_guruh WHERE sid=?', [str($id)]); q('DELETE FROM sorovnomalar WHERE id=?', [str($id)]); return true;
}

// ====== ADMIN: natijalar ======
function adm_results($token, $id) {
  chk($token); $s = survey($id); if (!$s) err('Topilmadi');
  $res = array_map(function ($j) {
    return ['vaqt' => $j['vaqt'], 'bosqich' => $j['bosqich'], 'guruh' => $j['guruh'], 'yonalish' => $j['yonalish'], 'fish' => $j['fish'],
            'telefon' => $j['telefon'], 'kalit' => $j['kalit'], 'javob' => json_decode($j['javob'], true) ?: new stdClass()];
  }, all('SELECT * FROM javoblar WHERE sid=? ORDER BY vaqt', [$s['id']]));
  $aud = [];
  if ($s['turi'] === 'shaxsiy' || soz($s, 'guruhSorash', false))
    foreach (audience($s) as $t) $aud[] = ['bosqich' => $t['bosqich'], 'guruh' => $t['guruh'], 'yonalish' => $t['yonalish'], 'fish' => $t['fish']];
  $out = ['survey' => $s, 'javoblar' => $res, 'auditoriya' => $aud, 'url' => '', 'bugunSana' => today_()];
  if ($s['turi'] === 'oqituvchi') {
    $out['hisob'] = all('SELECT guruh, oqituvchi, n FROM oq_hisob WHERE sid=?', [$s['id']]);
    $out['gsoni'] = all('SELECT guruh, n FROM oq_guruh WHERE sid=?', [$s['id']]);
    $out['gjami'] = all('SELECT guruh, COUNT(*) n FROM talabalar GROUP BY guruh');
  }
  return $out;
}
function adm_deleteResponse($token, $id, $kalit) { chk($token); q('DELETE FROM javoblar WHERE sid=? AND kalit=?', [str($id), str($kalit)]); return true; }

// ====== ADMIN: o'quvchilar ======
function adm_students($token) {
  chk($token);
  return array_map(function ($t) {
    return ['row' => (int)$t['id'], 'bosqich' => $t['bosqich'], 'guruh' => $t['guruh'], 'yonalish' => $t['yonalish'], 'fish' => $t['fish'],
            'tugilgan' => $t['tugilgan'], 'urinish' => (int)$t['urinish'], 'bloklangan' => $t['urinish'] >= MAX_URINISH];
  }, all('SELECT * FROM talabalar ORDER BY bosqich DESC, guruh, fish'));
}
function adm_unlock($token, $id) { chk($token); q('UPDATE talabalar SET urinish=0 WHERE id=?', [(int)$id]); return true; }
function student_fields($t) {
  $r = ['bosqich' => str($t['bosqich'] ?? ''), 'guruh' => str($t['guruh'] ?? ''), 'yonalish' => str($t['yonalish'] ?? ''),
        'fish' => preg_replace('/\s+/u', ' ', str($t['fish'] ?? '')), 'tugilgan' => sana($t['tugilgan'] ?? '')];
  if (!$r['guruh'] || !$r['fish']) err('Guruh va F.I.Sh majburiy');
  if (!preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $r['tugilgan'])) err('Tugʻilgan sana notoʻgʻri (' . $r['fish'] . '): kk.oo.yyyy boʻlishi kerak');
  return $r;
}
function adm_student_save($token, $t) {
  chk($token); $r = student_fields($t);
  if (!empty($t['row'])) q('UPDATE talabalar SET bosqich=?,guruh=?,yonalish=?,fish=?,tugilgan=? WHERE id=?', [$r['bosqich'], $r['guruh'], $r['yonalish'], $r['fish'], $r['tugilgan'], (int)$t['row']]);
  else q('INSERT INTO talabalar(bosqich,guruh,yonalish,fish,tugilgan) VALUES(?,?,?,?,?)', [$r['bosqich'], $r['guruh'], $r['yonalish'], $r['fish'], $r['tugilgan']]);
  return true;
}
function adm_student_delete($token, $id) { chk($token); q('DELETE FROM talabalar WHERE id=?', [(int)$id]); return true; }
function adm_students_import($token, $rows, $almashtirish) {
  chk($token);
  if (!is_array($rows) || !$rows) err('Import uchun maʼlumot yoʻq');
  $clean = []; foreach ($rows as $i => $t) { try { $clean[] = student_fields($t); } catch (UserErr $e) { err(($i + 1) . '-qator: ' . $e->getMessage()); } }
  $pdo = db(); $pdo->exec('BEGIN IMMEDIATE');
  try {
    $add = 0; $upd = 0;
    if ($almashtirish) {
      // mavjudlarini moslab yangilaymiz (javoblar bog'lanishi saqlanadi), yo'qlarini o'chiramiz
      $keep = [];
      foreach ($clean as $r) {
        $ex = one('SELECT id FROM talabalar WHERE guruh=? AND fish=?', [$r['guruh'], $r['fish']]);
        if ($ex) { q('UPDATE talabalar SET bosqich=?,yonalish=?,tugilgan=? WHERE id=?', [$r['bosqich'], $r['yonalish'], $r['tugilgan'], $ex['id']]); $keep[] = $ex['id']; $upd++; }
        else { q('INSERT INTO talabalar(bosqich,guruh,yonalish,fish,tugilgan) VALUES(?,?,?,?,?)', [$r['bosqich'], $r['guruh'], $r['yonalish'], $r['fish'], $r['tugilgan']]); $keep[] = $pdo->lastInsertId(); $add++; }
      }
      $in = implode(',', array_map('intval', $keep));
      $del = q("DELETE FROM talabalar WHERE id NOT IN ($in)")->rowCount();
    } else {
      $del = 0;
      foreach ($clean as $r) {
        $ex = one('SELECT id FROM talabalar WHERE guruh=? AND fish=?', [$r['guruh'], $r['fish']]);
        if ($ex) { q('UPDATE talabalar SET bosqich=?,yonalish=?,tugilgan=? WHERE id=?', [$r['bosqich'], $r['yonalish'], $r['tugilgan'], $ex['id']]); $upd++; }
        else { q('INSERT INTO talabalar(bosqich,guruh,yonalish,fish,tugilgan) VALUES(?,?,?,?,?)', [$r['bosqich'], $r['guruh'], $r['yonalish'], $r['fish'], $r['tugilgan']]); $add++; }
      }
    }
    $pdo->exec('COMMIT');
    return ['qoshildi' => $add, 'yangilandi' => $upd, 'ochirildi' => $del];
  } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
}

// ====== ZAXIRA NUSXA ======
function backup($token) {
  chk($token);
  db()->exec('PRAGMA wal_checkpoint(TRUNCATE)');
  $tmp = tempnam(sys_get_temp_dir(), 'sifat');
  @unlink($tmp);
  db()->exec("VACUUM INTO " . db()->quote($tmp));
  header('Content-Type: application/octet-stream');
  header('Content-Disposition: attachment; filename="sifat-zaxira-' . date('Y-m-d') . '.sqlite"');
  header('Content-Length: ' . filesize($tmp));
  readfile($tmp); @unlink($tmp); exit;
}

// ====== SO'ROVLARNI QABUL QILISH ======
$PUBLIC = ['pub_info', 'pub_list', 'pub_survey', 'pub_students', 'pub_submit', 'pub_teacher_order', 'adm_login'];
$ADMIN = ['adm_theme', 'adm_logout', 'adm_password', 'adm_overview', 'adm_groups', 'adm_get', 'adm_save', 'adm_status', 'adm_duplicate', 'adm_delete',
          'adm_results', 'adm_deleteResponse', 'adm_students', 'adm_unlock', 'adm_student_save', 'adm_student_delete', 'adm_students_import'];

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
if (isset($_POST['backup'])) backup($_POST['token'] ?? '');

header('Content-Type: application/json; charset=utf-8');
$in = json_decode(file_get_contents('php://input'), true);
$fn = is_array($in) ? ($in['fn'] ?? '') : '';
$args = is_array($in) && is_array($in['args'] ?? null) ? array_values($in['args']) : [];
try {
  if (!in_array($fn, $PUBLIC, true) && !in_array($fn, $ADMIN, true)) { http_response_code(400); err('Nomaʼlum soʻrov'); }
  $data = call_user_func_array($fn, $args);
  echo json_encode(['ok' => true, 'data' => $data], JSON_UNESCAPED_UNICODE);
} catch (UserErr $e) {
  echo json_encode(['ok' => false, 'error' => $e->getMessage()], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
  if ($e->getMessage() === 'SESSIYA') { echo json_encode(['ok' => false, 'error' => 'SESSIYA']); exit; }
  error_log('SIFAT: ' . $e);
  echo json_encode(['ok' => false, 'error' => 'Server xatosi. Birozdan soʻng qayta urining.'], JSON_UNESCAPED_UNICODE);
}
