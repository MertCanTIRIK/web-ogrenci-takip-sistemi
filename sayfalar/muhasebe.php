<?php
// =====================================================================
// MUHASEBE (ana sayfa)
//  - Muhasebeyi yönetenler : bütün öğrencilerin borç durumu, özet, sınıfa toplu plan
//      (normalde admin + yönetici; "muhasebe ayrı" ise admin + muhasebeci)
//  - Veli                  : çocuğunu seçer (tek çocuksa doğrudan onun sayfası)
//  - Öğrenci               : doğrudan kendi sayfası
//  Öğretmen bu sayfayı AÇAMAZ.
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';
require_once __DIR__ . '/../cekirdek/muhasebe.php';

$k = rol_gerekli(array_merge(muhasebe_rolleri(), ['veli', 'ogrenci']));
$kid = kurum_gerekli();

// ---------------- ÖĞRENCİ / VELİ: kendi sayfasına git ----------------
if ($k['rol'] === 'ogrenci') yonlendir('sayfalar/muhasebe_ogrenci.php?id=' . $k['id']);
if ($k['rol'] === 'veli') {
    $cocuklar = satirlar("SELECT u.id, u.ad, u.soyad, u.eposta FROM veli_ogrenci vo
                            JOIN kullanicilar u ON u.id = vo.ogrenci_id AND u.durum = 'aktif'
                           WHERE vo.veli_id = ? ORDER BY u.ad", [$k['id']]);
    if (count($cocuklar) === 1) yonlendir('sayfalar/muhasebe_ogrenci.php?id=' . $cocuklar[0]['id']);

    $sayfaBasligi = 'Muhasebe';
    require __DIR__ . '/../cekirdek/ust.php';
    ?>
    <div class="kart">
        <h2>Öğrenci seçin</h2>
        <?php if (!$cocuklar): ?><p class="bos-durum">Hesabınıza bağlı aktif bir öğrenci yok.</p><?php endif; ?>
        <?php foreach ($cocuklar as $c): ?>
            <div class="liste-satiri"><b><?= e(kisi_adi($c)) ?></b>
                <a class="dugme dugme-ikincil dugme-kucuk" href="<?= url('sayfalar/muhasebe_ogrenci.php?id=' . $c['id']) ?>">Muhasebe</a></div>
        <?php endforeach; ?>
    </div>
    <?php
    require __DIR__ . '/../cekirdek/alt.php';
    exit;
}

// =====================================================================
// MUHASEBEYİ YÖNETENLER (admin + yönetici veya admin + muhasebeci)
// =====================================================================
$siniflar = satirlar("SELECT id, ad FROM siniflar WHERE kurum_id = ? AND durum = 'aktif' ORDER BY CAST(ad AS UNSIGNED), ad", [$kid]);
$sinifIdleri = array_map('intval', array_column($siniflar, 'id'));

// Seviyeler: sınıf adının başındaki sayıya göre gruplar ("9-A", "9-B" -> 9. sınıflar)
$seviyeler = [];
foreach ($siniflar as $s) {
    if (preg_match('/^(\d+)/', $s['ad'], $m)) $seviyeler[(int) $m[1]][] = $s;
}
ksort($seviyeler);

$hatalar = [];
$toplu = ['ad' => '', 'baslangic' => '', 'bitis' => '', 'tutar' => '', 'taksit' => '10', 'ilk_taksit' => '', 'kime' => ''];

// ---------------- TOPLU ÜCRET PLANI (bir sınıf veya bütün bir seviye) ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && post('islem') === 'toplu_plan') {
    csrf_dogrula();
    $toplu = array_merge($toplu, array_map(fn($v) => is_string($v) ? trim($v) : '', $_POST));

    // "kime": "sinif:5" (tek sınıf) veya "seviye:9" (bütün 9. sınıflar)
    $hedefSiniflar = [];
    $hedefAdi = '';
    if (preg_match('/^sinif:(\d+)$/', post('kime'), $m) && in_array((int) $m[1], $sinifIdleri, true)) {
        $hedefSiniflar = [(int) $m[1]];
        $hedefAdi = 'Sınıf #' . $m[1];
    } elseif (preg_match('/^seviye:(\d+)$/', post('kime'), $m) && isset($seviyeler[(int) $m[1]])) {
        $hedefSiniflar = array_map('intval', array_column($seviyeler[(int) $m[1]], 'id'));
        $hedefAdi = 'Tüm ' . $m[1] . '. sınıflar';
    } else {
        $hatalar[] = 'Planın kime açılacağını seçin (sınıf veya seviye).';
    }
    [$f, $formHatalari] = plan_formu_dogrula($_POST);
    $hatalar = array_merge($hatalar, $formHatalari);

    if (!$hatalar) {
        // DISTINCT: bir öğrenci aynı seviyede iki sınıftaysa bile tek plan açılır
        $yerTutucu = implode(',', array_fill(0, count($hedefSiniflar), '?'));
        $ogrenciler = satirlar("SELECT DISTINCT u.id, u.ad, u.soyad, u.eposta FROM sinif_ogrencileri so
                                  JOIN kullanicilar u ON u.id = so.ogrenci_id AND u.durum <> 'arsiv'
                                 WHERE so.sinif_id IN ($yerTutucu)", $hedefSiniflar);
        $basarili = 0; $atlanan = [];
        foreach ($ogrenciler as $o) {
            $hata = plan_olustur($kid, (int) $o['id'], $f, !empty($_POST['devret']), (int) $k['id']);
            if ($hata) {
                $atlanan[] = kisi_adi($o) . ': ' . $hata;     // Bu öğrenci atlandı (sebebiyle)
            } else {
                $basarili++;
            }
        }
        islem_kaydet('toplu_ucret_plani', "{$hedefAdi}, {$f['ad']}, {$basarili} öğrenci");
        mesaj("{$basarili} öğrenciye \"{$f['ad']}\" ücret planı oluşturuldu." . ($atlanan ? ' ' . count($atlanan) . ' öğrenci atlandı.' : ''), $atlanan ? 'uyari' : 'basari');
        foreach (array_slice($atlanan, 0, 10) as $a) mesaj($a, 'uyari');
        yonlendir('sayfalar/muhasebe.php');
    }
}

// ---------------- LİSTE ----------------
$secilenSinif = in_array((int) ($_GET['sinif'] ?? 0), $sinifIdleri, true) ? (int) $_GET['sinif'] : 0;
$arama = trim((string) ($_GET['q'] ?? ''));
$sartlar = ["u.kurum_id = ?", "u.rol = 'ogrenci'", "u.durum <> 'arsiv'"];
$degerler = [$kid];
if ($secilenSinif) { $sartlar[] = "u.id IN (SELECT ogrenci_id FROM sinif_ogrencileri WHERE sinif_id = ?)"; $degerler[] = $secilenSinif; }
if ($arama !== '') { $sartlar[] = "(CONCAT(u.ad, ' ', u.soyad) LIKE ? OR u.eposta LIKE ?)"; $degerler[] = "%{$arama}%"; $degerler[] = "%{$arama}%"; }

$ogrenciler = satirlar(
    "SELECT u.id, u.ad, u.soyad, u.eposta,
            (SELECT GROUP_CONCAT(s.ad ORDER BY CAST(s.ad AS UNSIGNED), s.ad SEPARATOR ', ') FROM sinif_ogrencileri so
               JOIN siniflar s ON s.id = so.sinif_id AND s.durum = 'aktif' WHERE so.ogrenci_id = u.id) AS siniflari
       FROM kullanicilar u WHERE " . implode(' AND ', $sartlar) . " ORDER BY u.ad, u.soyad LIMIT 1000", $degerler);

// Her öğrencinin aktif planlarının özeti
$genel = ['toplam' => 0, 'odenen' => 0, 'kalan' => 0, 'geciken' => 0];
foreach ($ogrenciler as &$o) {
    $o['toplam'] = $o['odenen'] = $o['kalan'] = $o['gecikmis'] = 0; $o['plan'] = null;
    foreach (satirlar("SELECT * FROM ucret_planlari WHERE ogrenci_id = ? AND durum = 'aktif'", [$o['id']]) as $p) {
        $oz = plan_ozeti($p);
        $o['toplam'] += $oz['toplam']; $o['odenen'] += $oz['odenen']; $o['kalan'] += $oz['kalan']; $o['gecikmis'] += $oz['gecikmis'];
        $o['plan'] = $p['ad'];
    }
    $genel['toplam'] += $o['toplam']; $genel['odenen'] += $o['odenen']; $genel['kalan'] += $o['kalan'];
    if ($o['gecikmis']) $genel['geciken']++;
}
unset($o);

$sayfaBasligi = 'Muhasebe';
require __DIR__ . '/../cekirdek/ust.php';
?>

<div class="ozet-izgara">
    <div class="ozet-kutu"><div class="etiket">Toplam alacak (aktif planlar)</div><div class="sayi sayi-para"><?= kurus_tl($genel['toplam']) ?></div></div>
    <div class="ozet-kutu"><div class="etiket">Tahsil edilen (aktif planlar)</div><div class="sayi sayi-para sayi-basari"><?= kurus_tl($genel['odenen']) ?></div></div>
    <div class="ozet-kutu"><div class="etiket">Kalan</div><div class="sayi sayi-para sayi-uyari"><?= kurus_tl($genel['kalan']) ?></div></div>
    <div class="ozet-kutu"><div class="etiket">Taksiti geciken öğrenci</div><div class="sayi sayi-hata"><?= $genel['geciken'] ?></div></div>
</div>

<!-- ================= SINIFA TOPLU PLAN ================= -->
<details class="kart acilir"<?= $hatalar ? ' open' : '' ?>>
    <summary><h2>Toplu ücret planı oluştur</h2></summary>
    <p class="metin-soluk">Seçilen sınıftaki veya seviyedeki (ör. bütün 9. sınıflar) bütün öğrencilere aynı ücret planı açılır. Tek bir öğrenciye plan açmak için öğrencinin "Detay" sayfasını kullanın. Öğrencinin önceki planında kalan borç varsa "devret" seçiliyse yeni plana eklenir; seçili değilse o öğrenci atlanır.</p>
    <?php if ($hatalar): ?>
        <div class="mesaj mesaj-hata" role="alert"><?php foreach ($hatalar as $h): ?><div><?= e($h) ?></div><?php endforeach; ?></div>
    <?php endif; ?>
    <form method="post" novalidate>
        <?= csrf_alani() ?>
        <input type="hidden" name="islem" value="toplu_plan">
        <div class="form-satir">
            <div class="form-grup"><label for="t_kime">Kime</label>
                <select id="t_kime" name="kime"><option value="">Seçin</option>
                    <?php if ($seviyeler): ?>
                    <optgroup label="Bütün bir seviye">
                        <?php foreach ($seviyeler as $seviye => $grup): $deger = 'seviye:' . $seviye; ?>
                            <option value="<?= $deger ?>" <?= $toplu['kime'] === $deger ? 'selected' : '' ?>>Tüm <?= $seviye ?>. sınıflar (<?= e(implode(', ', array_column($grup, 'ad'))) ?>)</option>
                        <?php endforeach; ?>
                    </optgroup>
                    <?php endif; ?>
                    <optgroup label="Tek sınıf">
                        <?php foreach ($siniflar as $s): $deger = 'sinif:' . $s['id']; ?>
                            <option value="<?= $deger ?>" <?= $toplu['kime'] === $deger ? 'selected' : '' ?>><?= e($s['ad']) ?></option>
                        <?php endforeach; ?>
                    </optgroup>
                </select></div>
            <div class="form-grup"><label for="t_ad">Plan adı</label><input type="text" id="t_ad" name="ad" value="<?= e($toplu['ad']) ?>" maxlength="50" placeholder="2026-2027"></div>
        </div>
        <div class="form-satir">
            <div class="form-grup"><label for="t_bas">Eğitim yılı başlangıcı</label><input type="date" id="t_bas" name="baslangic" value="<?= e($toplu['baslangic']) ?>"></div>
            <div class="form-grup"><label for="t_bit">Eğitim yılı bitişi</label><input type="date" id="t_bit" name="bitis" value="<?= e($toplu['bitis']) ?>"></div>
        </div>
        <div class="form-satir">
            <div class="form-grup"><label for="t_tutar">Yıllık ücret (TL)</label><input type="text" id="t_tutar" name="tutar" value="<?= e($toplu['tutar']) ?>" inputmode="decimal" placeholder="100.000"></div>
            <div class="form-grup"><label for="t_taksit">Taksit sayısı</label><input type="number" id="t_taksit" name="taksit" value="<?= e($toplu['taksit']) ?>" min="1" max="24" inputmode="numeric"></div>
            <div class="form-grup"><label for="t_ilk">İlk taksit tarihi</label><input type="date" id="t_ilk" name="ilk_taksit" value="<?= e($toplu['ilk_taksit']) ?>"></div>
        </div>
        <div class="form-grup"><label class="onay-kutusu"><input type="checkbox" name="devret" value="1" checked><span>Önceki plandan kalan borcu yeni plana devret</span></label></div>
        <button type="submit" class="dugme">Planları oluştur</button>
    </form>
</details>

<!-- ================= ÖĞRENCİ LİSTESİ ================= -->
<div class="kart">
    <div class="kart-baslik"><h2>Öğrenciler (<?= count($ogrenciler) ?>)</h2></div>
    <form method="get" class="satir-form satir-form-kucuk arama-formu">
        <select name="sinif" aria-label="Sınıf" data-otomatik-gonder>
            <option value="">Bütün sınıflar</option>
            <?php foreach ($siniflar as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === $secilenSinif ? 'selected' : '' ?>><?= e($s['ad']) ?></option><?php endforeach; ?>
        </select>
        <input type="text" name="q" value="<?= e($arama) ?>" placeholder="İsim ile ara" aria-label="Ara">
        <button type="submit" class="dugme dugme-ikincil">Filtrele</button>
    </form>

    <?php if (!$ogrenciler): ?>
        <p class="bos-durum">Öğrenci bulunamadı.</p>
    <?php else: ?>
    <div class="tablo-kutu">
        <table class="tablo tablo-mobil-kart">
            <thead><tr><th>Öğrenci</th><th>Sınıf</th><th>Plan</th><th>Toplam</th><th>Ödenen</th><th>Kalan</th><th>Durum</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($ogrenciler as $o): ?>
                <tr>
                    <td data-etiket="Öğrenci"><b><?= e(kisi_adi($o)) ?></b></td>
                    <td data-etiket="Sınıf"><?= e($o['siniflari'] ?: '-') ?></td>
                    <td data-etiket="Plan"><?= e($o['plan'] ?? '-') ?></td>
                    <td data-etiket="Toplam"><?= $o['plan'] ? kurus_tl($o['toplam']) : '-' ?></td>
                    <td data-etiket="Ödenen"><?= $o['plan'] ? kurus_tl($o['odenen']) : '-' ?></td>
                    <td data-etiket="Kalan"><b><?= $o['plan'] ? kurus_tl($o['kalan']) : '-' ?></b></td>
                    <td data-etiket="Durum">
                        <?php if (!$o['plan']): ?><span class="rozet">Plan yok</span>
                        <?php elseif ($o['gecikmis']): ?><span class="rozet rozet-hata"><?= $o['gecikmis'] ?> taksit gecikti</span>
                        <?php elseif ($o['kalan'] === 0): ?><span class="rozet rozet-basari">Ödendi</span>
                        <?php else: ?><span class="rozet rozet-uyari">Devam ediyor</span><?php endif; ?>
                    </td>
                    <td class="islem-hucre"><a class="dugme dugme-ikincil dugme-kucuk" href="<?= url('sayfalar/muhasebe_ogrenci.php?id=' . $o['id']) ?>">Detay</a></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
