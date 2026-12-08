<?php
// =====================================================================
// YOKLAMA
//
// GÖRÜNÜMLER:
//  1) Yoklama alma (öğretmen, admin, yönetici):
//     Sınıf + tarih + ders saati + ders seçilir, öğrencilere Var/Yok/Geç/İzinli verilir.
//     - Öğretmen: sadece derse girdiği sınıflar, bugün ve son 7 gün,
//       başkasının aldığı yoklamayı görür ama DEĞİŞTİREMEZ.
//     - Admin / yönetici: her sınıf, her geçmiş gün.
//  2) Haftalık yoklama (veli, öğrenci):
//     Öğrenci kendisini, veli kendi çocuğunu görür. Haftalık toplamlar gösterilir.
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = rol_gerekli(['admin', 'yonetici', 'ogretmen', 'veli', 'ogrenci']);
$kid = kurum_gerekli();
$yonetici = rol_mu(['admin', 'yonetici']);
$bugun = date('Y-m-d');
$gunAdlari = ['Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi', 'Pazar'];
$durumlar = ['var' => 'Var', 'yok' => 'Yok', 'gec' => 'Geç', 'izinli' => 'İzinli'];

// =====================================================================
// 2) VELİ / ÖĞRENCİ: HAFTALIK YOKLAMA
// =====================================================================
if (in_array($k['rol'], ['veli', 'ogrenci'], true)) {

    // Kimin yoklamasına bakılıyor?
    if ($k['rol'] === 'ogrenci') {
        $cocuklar = [satir("SELECT id, ad, soyad, eposta FROM kullanicilar WHERE id = ?", [$k['id']])];
    } else {
        $cocuklar = satirlar("SELECT u.id, u.ad, u.soyad, u.eposta FROM veli_ogrenci vo
                                JOIN kullanicilar u ON u.id = vo.ogrenci_id AND u.durum = 'aktif'
                               WHERE vo.veli_id = ? ORDER BY u.ad", [$k['id']]);
    }
    $cocuk = $cocuklar[0] ?? null;
    foreach ($cocuklar as $c) if ((int) $c['id'] === (int) ($_GET['ogrenci'] ?? 0)) $cocuk = $c;   // Sadece kendi çocuğu kabul edilir

    // Hangi hafta? (adresten gelir, gelmezse bu hafta)
    $hafta = hafta_baslangic(preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hafta'] ?? '') ? $_GET['hafta'] : null);
    $haftaSonu = date('Y-m-d', strtotime($hafta . ' +6 days'));

    $kayitlar = [];
    $toplam = ['var' => 0, 'yok' => 0, 'gec' => 0, 'izinli' => 0];
    if ($cocuk) {
        // Sadece AKTİF dönemin yoklamaları (eski dönemler veli/öğrenciye kapalı)
        $kayitlar = satirlar(
            "SELECT y.tarih, y.ders_saati, yd.durum, d.ad AS ders, s.ad AS sinif
               FROM yoklama_detaylari yd
               JOIN yoklamalar y ON y.id = yd.yoklama_id
               JOIN donemler dn ON dn.id = y.donem_id AND dn.aktif = 1
               JOIN siniflar s ON s.id = y.sinif_id
               LEFT JOIN dersler d ON d.id = y.ders_id
              WHERE yd.ogrenci_id = ? AND y.kurum_id = ? AND y.tarih BETWEEN ? AND ?
              ORDER BY y.tarih, y.ders_saati", [$cocuk['id'], $kid, $hafta, $haftaSonu]);
        foreach ($kayitlar as $r) $toplam[$r['durum']]++;
    }
    // Günlere grupla
    $gunler = [];
    foreach ($kayitlar as $r) $gunler[$r['tarih']][] = $r;

    $sayfaBasligi = 'Yoklama';
    require __DIR__ . '/../cekirdek/ust.php';
    ?>
    <?php if (!$cocuk): ?>
        <div class="kart"><p class="bos-durum">Hesabınıza bağlı aktif bir öğrenci yok.</p></div>
    <?php else: ?>
        <?php if (count($cocuklar) > 1): ?>
            <nav class="sekme-listesi" aria-label="Öğrenci seçimi">
                <?php foreach ($cocuklar as $c): ?>
                    <a href="?ogrenci=<?= (int) $c['id'] ?>&amp;hafta=<?= $hafta ?>" class="sekme<?= (int) $c['id'] === (int) $cocuk['id'] ? ' aktif' : '' ?>"><?= e(kisi_adi($c)) ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <div class="kart kart-baslik">
            <h2><?= e(kisi_adi($cocuk)) ?> · <?= hafta_araligi($hafta) ?></h2>
            <div class="dugme-grubu">
                <a class="dugme dugme-ikincil dugme-kucuk" href="?ogrenci=<?= (int) $cocuk['id'] ?>&amp;hafta=<?= date('Y-m-d', strtotime($hafta . ' -7 days')) ?>">‹ Önceki hafta</a>
                <?php if ($hafta < hafta_baslangic()): ?>
                    <a class="dugme dugme-ikincil dugme-kucuk" href="?ogrenci=<?= (int) $cocuk['id'] ?>&amp;hafta=<?= date('Y-m-d', strtotime($hafta . ' +7 days')) ?>">Sonraki hafta ›</a>
                <?php endif; ?>
            </div>
        </div>

        <!-- Haftalık özet -->
        <div class="ozet-izgara">
            <div class="ozet-kutu"><div class="etiket">Toplam ders</div><div class="sayi"><?= count($kayitlar) ?></div></div>
            <div class="ozet-kutu"><div class="etiket">Var</div><div class="sayi sayi-basari"><?= $toplam['var'] ?></div></div>
            <div class="ozet-kutu"><div class="etiket">Yok</div><div class="sayi sayi-hata"><?= $toplam['yok'] ?></div></div>
            <div class="ozet-kutu"><div class="etiket">Geç</div><div class="sayi sayi-uyari"><?= $toplam['gec'] ?></div></div>
            <div class="ozet-kutu"><div class="etiket">İzinli</div><div class="sayi"><?= $toplam['izinli'] ?></div></div>
        </div>

        <?php if (!$kayitlar): ?>
            <div class="kart"><p class="bos-durum">Bu hafta için yoklama kaydı yok.</p></div>
        <?php endif; ?>

        <?php foreach ($gunler as $tarih => $satirlar): ?>
            <div class="kart">
                <h3><?= $gunAdlari[(int) date('N', strtotime($tarih)) - 1] ?> · <?= tarih_tr($tarih) ?></h3>
                <?php foreach ($satirlar as $r): ?>
                    <div class="liste-satiri">
                        <span><b><?= (int) $r['ders_saati'] ?>. ders</b> · <?= e($r['ders'] ?? 'Ders') ?> <span class="metin-kucuk">(<?= e($r['sinif']) ?>)</span></span>
                        <span class="yoklama-rozeti yoklama-<?= e($r['durum']) ?>"><?= e($durumlar[$r['durum']]) ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
    <?php
    require __DIR__ . '/../cekirdek/alt.php';
    exit;
}

// =====================================================================
// 1) ÖĞRETMEN / ADMİN / YÖNETİCİ: YOKLAMA ALMA
// =====================================================================

$gunlukDers = (int) deger("SELECT gunluk_ders_sayisi FROM kurumlar WHERE id = ?", [$kid]);

// Yoklama alabileceği sınıflar
$siniflar = $yonetici
    ? satirlar("SELECT id, ad FROM siniflar WHERE kurum_id = ? AND durum = 'aktif' ORDER BY CAST(ad AS UNSIGNED), ad", [$kid])
    : satirlar("SELECT DISTINCT s.id, s.ad FROM siniflar s
                  JOIN sinif_ogretmenleri sg ON sg.sinif_id = s.id AND sg.ogretmen_id = ?
                 WHERE s.kurum_id = ? AND s.durum = 'aktif' ORDER BY CAST(s.ad AS UNSIGNED), s.ad", [$k['id'], $kid]);
$sinifIdleri = array_map('intval', array_column($siniflar, 'id'));

// Seçimler (adres veya formdan). Yetkisiz sınıf -> kayıtta reddet, görüntülemede ilk sınıf
$sinifId = (int) ($_POST['sinif'] ?? $_GET['sinif'] ?? 0);
if (!in_array($sinifId, $sinifIdleri, true)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { http_response_code(403); exit('Bu sınıfın yoklamasını alma yetkiniz yok.'); }
    $sinifId = $sinifIdleri[0] ?? 0;
}
$sinifAdi = '';
foreach ($siniflar as $s) if ((int) $s['id'] === $sinifId) $sinifAdi = $s['ad'];

$tarih = (string) ($_POST['tarih'] ?? $_GET['tarih'] ?? $bugun);
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tarih) || !strtotime($tarih)) $tarih = $bugun;
$saat = (int) ($_POST['saat'] ?? $_GET['saat'] ?? 1);
if ($saat < 1 || $saat > $gunlukDers) $saat = 1;

// Tarih izni: gelecek tarih yok; öğretmen sadece bugün ve son 7 gün
$enEskiTarih = $yonetici ? '2000-01-01' : date('Y-m-d', strtotime('-7 days'));
$tarihUygun = $tarih <= $bugun && $tarih >= $enEskiTarih;

// Seçilebilecek dersler: öğretmen bu sınıfta girdiği dersleri, admin/yönetici sınıfa atanmış dersleri
// (sınıfa hiç ders atanmamışsa kurumun bütün dersleri)
$dersler = [];
if ($sinifId) {
    $dersler = $yonetici
        ? satirlar("SELECT DISTINCT d.id, d.ad FROM sinif_ogretmenleri sg JOIN dersler d ON d.id = sg.ders_id WHERE sg.sinif_id = ? ORDER BY d.ad", [$sinifId])
        : satirlar("SELECT DISTINCT d.id, d.ad FROM sinif_ogretmenleri sg JOIN dersler d ON d.id = sg.ders_id WHERE sg.sinif_id = ? AND sg.ogretmen_id = ? ORDER BY d.ad", [$sinifId, $k['id']]);
    if (!$dersler && $yonetici) $dersler = ders_listesi($kid);
}
$dersIdleri = array_map('intval', array_column($dersler, 'id'));

// Sınıfın öğrencileri
$ogrenciler = $sinifId ? satirlar("SELECT u.id, u.ad, u.soyad, u.eposta FROM sinif_ogrencileri so
                                      JOIN kullanicilar u ON u.id = so.ogrenci_id AND u.durum <> 'arsiv'
                                     WHERE so.sinif_id = ? ORDER BY u.ad, u.soyad", [$sinifId]) : [];

// Bu sınıf + tarih + saat için daha önce yoklama alınmış mı?
$mevcut = $sinifId ? satir("SELECT y.*, u.ad AS alan_ad, u.soyad AS alan_soyad FROM yoklamalar y
                               LEFT JOIN kullanicilar u ON u.id = y.alan_id
                              WHERE y.sinif_id = ? AND y.tarih = ? AND y.ders_saati = ?", [$sinifId, $tarih, $saat]) : null;

// Değiştirebilir mi? Admin/yönetici her zaman; öğretmen sadece kendi aldığını (veya yeni yoklamayı)
$degistirebilir = $tarihUygun && ($yonetici || !$mevcut || (int) $mevcut['alan_id'] === (int) $k['id']);

// Mevcut yoklamanın dersi listede yoksa (başka öğretmenin dersi) EKRANDA doğru görünsün diye listeye ekle.
// Bu sadece gösterim içindir: kayıtta yine $dersIdleri (izinli dersler) kontrol edilir.
$gosterilenDersler = $dersler;
if ($mevcut && $mevcut['ders_id'] && !in_array((int) $mevcut['ders_id'], $dersIdleri, true)) {
    array_unshift($gosterilenDersler, ['id' => $mevcut['ders_id'], 'ad' => deger("SELECT ad FROM dersler WHERE id = ?", [$mevcut['ders_id']])]);
}

// ---------------- KAYDET ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $sinifId) {
    csrf_dogrula();
    $dersId = (int) post('ders_id');

    if (!$tarihUygun) {
        mesaj($tarih > $bugun ? 'İleri bir tarihe yoklama alınamaz.' : 'Bu tarihin yoklamasını değiştirme yetkiniz yok (en fazla 7 gün geriye).', 'hata');
    } elseif (!$degistirebilir) {
        mesaj('Bu yoklamayı başka bir öğretmen aldı; değiştiremezsiniz.', 'hata');
    } elseif (!in_array($dersId, $dersIdleri, true)) {
        mesaj('Geçerli bir ders seçin.', 'hata');
    } else {
        $gelen = (array) ($_POST['durum'] ?? []);
        db()->beginTransaction();
        if ($mevcut) {
            $yoklamaId = (int) $mevcut['id'];
            sorgu("UPDATE yoklamalar SET ders_id = ? WHERE id = ?", [$dersId, $yoklamaId]);
        } else {
            sorgu("INSERT INTO yoklamalar (kurum_id, sinif_id, donem_id, ders_id, alan_id, tarih, ders_saati) VALUES (?, ?, ?, ?, ?, ?, ?)",
                  [$kid, $sinifId, aktif_donem_id($sinifId), $dersId, $k['id'], $tarih, $saat]);
            $yoklamaId = son_id();
        }
        // Her öğrencinin durumu (sadece bu sınıfın öğrencileri; geçersiz değer gelirse "var" sayılır)
        foreach ($ogrenciler as $o) {
            $d = (string) ($gelen[$o['id']] ?? 'var');
            if (!isset($durumlar[$d])) $d = 'var';
            sorgu("INSERT INTO yoklama_detaylari (yoklama_id, ogrenci_id, durum) VALUES (?, ?, ?)
                   ON DUPLICATE KEY UPDATE durum = VALUES(durum)", [$yoklamaId, $o['id'], $d]);
        }
        db()->commit();
        mesaj("{$sinifAdi} · " . tarih_tr($tarih) . " · {$saat}. ders yoklaması kaydedildi.", 'basari');
    }
    yonlendir("sayfalar/yoklama.php?sinif={$sinifId}&tarih={$tarih}&saat={$saat}");
}

// Mevcut yoklamanın öğrenci durumları
$mevcutDurumlar = [];
if ($mevcut) {
    foreach (satirlar("SELECT ogrenci_id, durum FROM yoklama_detaylari WHERE yoklama_id = ?", [$mevcut['id']]) as $r) {
        $mevcutDurumlar[(int) $r['ogrenci_id']] = $r['durum'];
    }
}

// O günün bütün ders saatleri: hangisinin yoklaması alındı?
$gununYoklamalari = [];
if ($sinifId) {
    // GROUP BY yerine alt sorgu: hem MySQL hem MariaDB'nin katı modunda çalışır
    foreach (satirlar("SELECT y.ders_saati, d.ad AS ders, u.ad, u.soyad,
                              (SELECT COUNT(*) FROM yoklama_detaylari yd
                                WHERE yd.yoklama_id = y.id AND yd.durum = 'yok') AS yok_sayisi
                         FROM yoklamalar y
                         LEFT JOIN dersler d ON d.id = y.ders_id
                         LEFT JOIN kullanicilar u ON u.id = y.alan_id
                        WHERE y.sinif_id = ? AND y.tarih = ?", [$sinifId, $tarih]) as $r) {
        $gununYoklamalari[(int) $r['ders_saati']] = $r;
    }
}

$sayfaBasligi = 'Yoklama';
require __DIR__ . '/../cekirdek/ust.php';
?>

<?php if (!$siniflar): ?>
    <div class="kart"><p class="bos-durum"><?= $yonetici ? 'Önce bir sınıf oluşturun.' : 'Henüz bir sınıfa atanmadınız.' ?></p></div>
<?php else: ?>

<!-- Sınıf + tarih + ders saati seçimi -->
<div class="kart">
    <form method="get" class="satir-form">
        <div class="form-grup">
            <label for="sinif">Sınıf</label>
            <select id="sinif" name="sinif" data-otomatik-gonder>
                <?php foreach ($siniflar as $s): ?>
                    <option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === $sinifId ? 'selected' : '' ?>><?= e($s['ad']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-grup">
            <label for="tarih">Tarih</label>
            <input type="date" id="tarih" name="tarih" value="<?= e($tarih) ?>" max="<?= $bugun ?>" min="<?= $yonetici ? '' : $enEskiTarih ?>" data-otomatik-gonder>
        </div>
        <input type="hidden" name="saat" value="<?= $saat ?>">
        <div class="form-grup"><button type="submit" class="dugme dugme-ikincil">Göster</button></div>
    </form>

    <!-- O günün ders saatleri: tıklanınca o saatin yoklaması açılır -->
    <div class="saat-izgara" aria-label="Ders saatleri">
        <?php for ($i = 1; $i <= $gunlukDers; $i++): $y = $gununYoklamalari[$i] ?? null; ?>
            <a href="?sinif=<?= $sinifId ?>&amp;tarih=<?= e($tarih) ?>&amp;saat=<?= $i ?>"
               class="saat-kutu<?= $i === $saat ? ' secili' : '' ?><?= $y ? ' alindi' : '' ?>">
                <b><?= $i ?>. ders</b>
                <span><?= $y ? e($y['ders'] ?? 'Alındı') : 'Alınmadı' ?></span>
                <?php if ($y && $y['yok_sayisi'] > 0): ?><span class="metin-kucuk"><?= (int) $y['yok_sayisi'] ?> yok</span><?php endif; ?>
            </a>
        <?php endfor; ?>
    </div>
</div>

<!-- Yoklama formu -->
<form method="post" class="kart">
    <?= csrf_alani() ?>
    <input type="hidden" name="sinif" value="<?= $sinifId ?>">
    <input type="hidden" name="tarih" value="<?= e($tarih) ?>">
    <input type="hidden" name="saat" value="<?= $saat ?>">

    <div class="kart-baslik">
        <div>
            <h2><?= e($sinifAdi) ?> · <?= $gunAdlari[(int) date('N', strtotime($tarih)) - 1] ?> <?= tarih_tr($tarih) ?> · <?= $saat ?>. ders</h2>
            <p class="metin-soluk">
                <?php if ($mevcut): ?>
                    Bu yoklamayı <?= e(trim($mevcut['alan_ad'] . ' ' . $mevcut['alan_soyad']) ?: 'silinmiş kullanıcı') ?> aldı.
                    <?= $degistirebilir ? 'Değişiklik yapıp kaydedebilirsiniz.' : 'Sadece görüntüleyebilirsiniz.' ?>
                <?php elseif (!$tarihUygun): ?>
                    Bu tarihe yoklama alamazsınız.
                <?php else: ?>
                    Herkes "Var" olarak gelir; sadece gelmeyenleri değiştirin.
                <?php endif; ?>
            </p>
        </div>
        <div class="form-grup form-grup-satir">
            <label for="ders_id">Ders</label>
            <select id="ders_id" name="ders_id" <?= $degistirebilir ? '' : 'disabled' ?>>
                <?php foreach ($gosterilenDersler as $d): ?>
                    <option value="<?= (int) $d['id'] ?>" <?= (int) ($mevcut['ders_id'] ?? 0) === (int) $d['id'] ? 'selected' : '' ?>><?= e($d['ad']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <?php if (!$ogrenciler): ?>
        <p class="bos-durum">Bu sınıfta öğrenci yok.</p>
    <?php else: ?>
        <div class="yoklama-liste">
            <?php foreach ($ogrenciler as $o): $id = (int) $o['id']; $secili = $mevcutDurumlar[$id] ?? 'var'; ?>
                <div class="yoklama-satir">
                    <span class="yoklama-ad"><?= e(kisi_adi($o)) ?></span>
                    <!-- Dört seçenekli düğme grubu (radyo düğmeleri) -->
                    <div class="secim-grubu" role="radiogroup" aria-label="<?= e(kisi_adi($o)) ?> yoklama durumu">
                        <?php foreach ($durumlar as $deger => $etiket): ?>
                            <label class="secim secim-<?= $deger ?>">
                                <input type="radio" name="durum[<?= $id ?>]" value="<?= $deger ?>" <?= $secili === $deger ? 'checked' : '' ?> <?= $degistirebilir ? '' : 'disabled' ?>>
                                <span><?= $etiket ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        <?php if ($degistirebilir): ?>
            <div class="form-alt">
                <span class="form-ipucu"><?= count($ogrenciler) ?> öğrenci</span>
                <button type="submit" class="dugme">Yoklamayı kaydet</button>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</form>

<?php endif; ?>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
