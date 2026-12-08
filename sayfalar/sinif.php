<?php
// =====================================================================
// SINIF DETAYI
// Sınıfın öğrencileri ve öğretmenleri.
// Admin / yönetici: öğrenci ekler/çıkarır, öğretmen atar/çıkarır, hesap oluşturur.
// Öğretmen: sadece girdiği sınıfı görür (değiştiremez).
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = rol_gerekli(['admin', 'yonetici', 'ogretmen']);
$kid = kurum_gerekli();
$sinif = sinif_getir((int) ($_GET['id'] ?? 0));     // Başka kurumun sınıfıysa burada durur
$yonetici = rol_mu(['admin', 'yonetici']);

// Öğretmen sadece atandığı sınıfı açabilir
if (!$yonetici && !deger("SELECT COUNT(*) FROM sinif_ogretmenleri WHERE sinif_id = ? AND ogretmen_id = ?", [$sinif['id'], $k['id']])) {
    bulunamadi();
}

$geriAdres = 'sayfalar/sinif.php?id=' . $sinif['id'];
$mezunBorclular = null;      // Mezuniyette borçlu öğrenci varsa ikinci onay için liste
$donemHatasi = null;

/** Sonraki dönem için ad önerisi: "9-A" -> "10-A", "Seviye 1" -> "" (sayıyla başlamıyorsa öneri yok) */
function sonraki_sinif_adi(string $ad): string
{
    return preg_match('/^\d+/', $ad) ? preg_replace_callback('/^\d+/', fn($m) => (string) ((int) $m[0] + 1), $ad) : '';
}

// ---------------- FORM İŞLEMLERİ (sadece admin / yönetici) ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if (!$yonetici) { http_response_code(403); exit('Yetkiniz yok.'); }

    // ===== DÖNEM İŞLEMLERİ: sadece admin ve süper admin (yönetici yapamaz) =====
    if (in_array(post('islem'), ['yeni_donem', 'mezun'], true) && !rol_mu(['admin'])) {
        http_response_code(403); exit('Bu işlemi sadece kurum admini yapabilir.');
    }

    // ---------- YENİ DÖNEME GEÇİR ----------
    // Sınıfın adı değişir (9-A -> 10-A), öğrenciler kalır. Eski dönem kapanır:
    // eski dönemin değerlendirme ve yoklamaları veli / öğrenciye kapanır (silinmez).
    if (post('islem') === 'yeni_donem') {
        $yeniAd = post('yeni_ad');
        if (mb_strlen($yeniAd) < 1 || mb_strlen($yeniAd) > 60) {
            $donemHatasi = 'Yeni sınıf adı 1-60 karakter olmalı.';
        } elseif (deger("SELECT COUNT(*) FROM siniflar WHERE kurum_id = ? AND durum = 'aktif' AND ad = ? AND id <> ?", [$kid, $yeniAd, $sinif['id']])) {
            // AYNI KURUMDA bu isimde sınıf var (başka kurumun sınıfları sayılmaz)
            $donemHatasi = "\"{$yeniAd}\" adında bir sınıf zaten var. Önce üst sınıfları (son sınıftan başlayarak) mezun edin veya yeni döneme geçirin.";
        } else {
            db()->beginTransaction();
            sorgu("UPDATE donemler SET aktif = 0, bitis = CURDATE() WHERE sinif_id = ? AND aktif = 1", [$sinif['id']]);
            sorgu("UPDATE siniflar SET ad = ? WHERE id = ?", [$yeniAd, $sinif['id']]);
            sorgu("INSERT INTO donemler (kurum_id, sinif_id, sinif_adi, baslangic) VALUES (?, ?, ?, CURDATE())", [$kid, $sinif['id'], $yeniAd]);
            db()->commit();
            islem_kaydet('yeni_donem', "{$sinif['ad']} -> {$yeniAd} (sınıf #{$sinif['id']})");
            mesaj("\"{$sinif['ad']}\" sınıfı yeni döneme geçirildi. Yeni adı: \"{$yeniAd}\".", 'basari');
            yonlendir($geriAdres);
        }
    }

    // ---------- SINIFI MEZUN ET ----------
    // Borcu olan öğrenci varsa önce liste gösterilir; "evet" denirse borçlar iptal edilir.
    // Sınıf ve öğrenci hesapları ARŞİVE alınır (silinmez, sadece süper admin görür).
    // Başka çocuğu kalmayan veliler de arşive alınır. Öğretmen hesapları KALIR.
    if (post('islem') === 'mezun') {
        $sinifOgrencileri = satirlar("SELECT u.* FROM sinif_ogrencileri so
                                        JOIN kullanicilar u ON u.id = so.ogrenci_id AND u.durum <> 'arsiv'
                                       WHERE so.sinif_id = ?", [$sinif['id']]);
        $borclular = [];
        foreach ($sinifOgrencileri as $o) {
            $borc = ogrenci_kalan_borc((int) $o['id']);
            if ($borc > 0) $borclular[] = ['ad' => kisi_adi($o), 'borc' => $borc];
        }

        if ($borclular && !post('borc_onay')) {
            $mezunBorclular = $borclular;            // Sayfa uyarıyla tekrar gösterilir
        } else {
            foreach ($sinifOgrencileri as $o) hesap_arsivle($o);       // Borç iptali + veliler içeride
            sorgu("UPDATE donemler SET aktif = 0, bitis = CURDATE() WHERE sinif_id = ? AND aktif = 1", [$sinif['id']]);
            sorgu("UPDATE siniflar SET durum = 'arsiv' WHERE id = ?", [$sinif['id']]);
            islem_kaydet('sinif_mezun', "{$sinif['ad']} (#{$sinif['id']}): " . count($sinifOgrencileri) . ' öğrenci mezun, ' . count($borclular) . ' borç iptal');
            mesaj("\"{$sinif['ad']}\" sınıfı mezun edildi. " . count($sinifOgrencileri) . ' öğrenci arşive alındı'
                  . ($borclular ? ', ' . count($borclular) . ' öğrencinin borcu iptal edildi.' : '.'), 'basari');
            yonlendir('sayfalar/siniflar.php');
        }
    }

    switch (post('islem')) {
        case 'ogrenci_ekle':
            $o = kurum_hesabi((int) post('ogrenci_id'));            // Bu kurumda mı? Değilse durur
            if ($o['rol'] !== 'ogrenci') bulunamadi();
            sorgu("INSERT IGNORE INTO sinif_ogrencileri (sinif_id, ogrenci_id) VALUES (?, ?)", [$sinif['id'], $o['id']]);
            mesaj(kisi_adi($o) . ' sınıfa eklendi.', 'basari');
            break;

        case 'ogrenci_cikar':
            $o = kurum_hesabi((int) post('ogrenci_id'));
            sorgu("DELETE FROM sinif_ogrencileri WHERE sinif_id = ? AND ogrenci_id = ?", [$sinif['id'], $o['id']]);
            mesaj(kisi_adi($o) . ' sınıftan çıkarıldı. (Hesabı silinmedi.)', 'basari');
            break;

        case 'ogretmen_ata':
            // Seçilen değer "ogretmenId-dersId" şeklinde gelir, ikiye ayır
            [$ogretmenId, $dersId] = array_map('intval', explode('-', post('atama') . '-0'));
            $o = kurum_hesabi($ogretmenId);
            if (!in_array($o['rol'], ['ogretmen', 'yonetici'], true)) bulunamadi();
            // Ders bu kurumun ders listesinde mi?
            if (!ders_kurumda_mi($dersId, $kid)) {
                mesaj('Geçersiz ders.', 'hata');
                break;
            }
            sorgu("INSERT IGNORE INTO sinif_ogretmenleri (sinif_id, ogretmen_id, ders_id) VALUES (?, ?, ?)", [$sinif['id'], $o['id'], $dersId]);
            mesaj(kisi_adi($o) . ' sınıfa atandı.', 'basari');
            break;

        case 'ogretmen_cikar':
            // Atama satırı bu sınıfa mı ait? (sinif_id şartı başka sınıfın kaydını silmeyi engeller)
            $silinen = sorgu("DELETE FROM sinif_ogretmenleri WHERE id = ? AND sinif_id = ?", [(int) post('atama_id'), $sinif['id']])->rowCount();
            if (!$silinen) bulunamadi();                     // Atama bu sınıfa ait değil
            mesaj('Öğretmen ataması kaldırıldı.', 'basari');
            break;
    }
    // Mezuniyet borç uyarısı veya dönem hatası varsa sayfa uyarıyla gösterilir; yoksa geri dön
    if ($mezunBorclular === null && $donemHatasi === null) yonlendir($geriAdres);
}

// Sınıfın dönem geçmişi (yeniden eskiye)
$donemler = satirlar("SELECT * FROM donemler WHERE sinif_id = ? ORDER BY baslangic DESC, id DESC", [$sinif['id']]);

// ---------------- VERİLER ----------------
$ogrenciler = satirlar(
    "SELECT u.id, u.ad, u.soyad, u.eposta, u.durum,
            (SELECT COUNT(*) FROM veli_ogrenci vo JOIN kullanicilar v ON v.id = vo.veli_id AND v.durum <> 'arsiv'
              WHERE vo.ogrenci_id = u.id) AS veli_sayisi
       FROM sinif_ogrencileri so
       JOIN kullanicilar u ON u.id = so.ogrenci_id AND u.durum <> 'arsiv'
      WHERE so.sinif_id = ?
      ORDER BY u.ad, u.soyad, u.eposta", [$sinif['id']]);

$ogretmenler = satirlar(
    "SELECT sg.id AS atama_id, u.id, u.ad, u.soyad, u.eposta, u.durum, d.ad AS ders
       FROM sinif_ogretmenleri sg
       JOIN kullanicilar u ON u.id = sg.ogretmen_id AND u.durum <> 'arsiv'
       JOIN dersler d ON d.id = sg.ders_id
      WHERE sg.sinif_id = ?
      ORDER BY u.ad, d.ad", [$sinif['id']]);

if ($yonetici) {
    // Sınıfa eklenebilecek öğrenciler (bu kurumda olup bu sınıfta OLMAYANLAR)
    $eklenebilirOgrenciler = satirlar(
        "SELECT id, ad, soyad, eposta FROM kullanicilar
          WHERE kurum_id = ? AND rol = 'ogrenci' AND durum <> 'arsiv'
            AND id NOT IN (SELECT ogrenci_id FROM sinif_ogrencileri WHERE sinif_id = ?)
          ORDER BY ad, soyad", [$kid, $sinif['id']]);

    // Atanabilecek öğretmenler ve her birinin dersleri
    $kurumOgretmenleri = satirlar(
        "SELECT u.id, u.ad, u.soyad, u.eposta, d.id AS ders_id, d.ad AS ders
           FROM kullanicilar u
           JOIN ogretmen_dersleri od ON od.ogretmen_id = u.id
           JOIN dersler d ON d.id = od.ders_id AND d.durum = 'aktif'
          WHERE u.kurum_id = ?
            AND (d.kurum_id = u.kurum_id OR d.id IN (SELECT ders_id FROM kurum_dersleri WHERE kurum_id = u.kurum_id)) AND u.rol IN ('ogretmen', 'yonetici') AND u.durum <> 'arsiv'
          ORDER BY u.ad, d.ad", [$kid]);
}

$sayfaBasligi = 'Sınıf: ' . $sinif['ad'];
require __DIR__ . '/../cekirdek/ust.php';
?>

<div class="kart kart-baslik">
    <div>
        <h2><?= e($sinif['ad']) ?> <span class="rozet"><?= tur_adi($sinif['tur']) ?></span></h2>
        <p class="metin-soluk"><?= count($ogrenciler) ?> öğrenci · <?= count(array_unique(array_column($ogretmenler, 'id'))) ?> öğretmen</p>
    </div>
    <div class="dugme-grubu">
        <a href="<?= url('sayfalar/siniflar.php') ?>" class="dugme dugme-ikincil">Sınıflara dön</a>
        <?php if ($yonetici): ?>
            <a href="<?= url('sayfalar/hesap_ekle.php?sinif=' . $sinif['id']) ?>" class="dugme">Bu sınıfa hesap oluştur</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($donemHatasi): ?>
    <div class="mesaj mesaj-hata" role="alert"><?= e($donemHatasi) ?></div>
<?php endif; ?>

<?php if ($mezunBorclular): ?>
    <!-- ================= MEZUNİYET: BORÇ UYARISI (ikinci onay) ================= -->
    <div class="kart kart-uyari">
        <h2>Borcu olan öğrenciler var</h2>
        <p>Aşağıdaki öğrencilerin muhasebe borcu var. Yine de <b><?= e($sinif['ad']) ?></b> sınıfını mezun edip bu borçları iptal etmek istiyor musunuz?</p>
        <ul class="borc-listesi">
            <?php foreach ($mezunBorclular as $b): ?><li><b><?= e($b['ad']) ?></b> — <?= para($b['borc']) ?></li><?php endforeach; ?>
        </ul>
        <p class="metin-soluk">Borç kayıtları silinmez; "iptal edildi" olarak arşivde saklanır.</p>
        <div class="dugme-grubu">
            <form method="post">
                <?= csrf_alani() ?><input type="hidden" name="islem" value="mezun"><input type="hidden" name="borc_onay" value="1">
                <button type="submit" class="dugme dugme-tehlike">Evet, mezun et ve borçları iptal et</button>
            </form>
            <a href="<?= url($geriAdres) ?>" class="dugme dugme-ikincil">Hayır, vazgeç</a>
        </div>
    </div>
<?php endif; ?>

<!-- ================= ÖĞRENCİLER ================= -->
<div class="kart">
    <div class="kart-baslik">
        <h2>Öğrenciler</h2>
        <?php if ($yonetici && $eklenebilirOgrenciler): ?>
            <form method="post" class="satir-form satir-form-kucuk">
                <?= csrf_alani() ?>
                <input type="hidden" name="islem" value="ogrenci_ekle">
                <select name="ogrenci_id" aria-label="Eklenecek öğrenci">
                    <?php foreach ($eklenebilirOgrenciler as $o): ?>
                        <option value="<?= (int) $o['id'] ?>"><?= e(kisi_adi($o)) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="dugme dugme-ikincil">Mevcut öğrenciyi ekle</button>
            </form>
        <?php endif; ?>
    </div>

    <?php if (!$ogrenciler): ?>
        <p class="bos-durum">Bu sınıfta henüz öğrenci yok.</p>
    <?php else: ?>
    <div class="tablo-kutu">
        <table class="tablo tablo-mobil-kart">
            <thead><tr><th>Ad soyad</th><th>Durum</th><?php if ($yonetici): ?><th>Veli</th><th></th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($ogrenciler as $o): ?>
                <tr>
                    <td data-etiket="Ad soyad"><?= e(kisi_adi($o)) ?></td>
                    <td data-etiket="Durum"><?= $o['durum'] === 'davet' ? '<span class="rozet rozet-uyari">Bilgilerini bekliyor</span>' : '<span class="rozet rozet-basari">Aktif</span>' ?></td>
                    <?php if ($yonetici): ?>
                        <td data-etiket="Veli"><?= (int) $o['veli_sayisi'] ?></td>
                        <td class="islem-hucre">
                            <a href="<?= url('sayfalar/hesap_duzenle.php?id=' . $o['id']) ?>" class="dugme dugme-ikincil dugme-kucuk">Hesap</a>
                            <form method="post" data-onay="<?= e(kisi_adi($o)) ?> bu sınıftan çıkarılsın mı? (Hesabı silinmez.)">
                                <?= csrf_alani() ?>
                                <input type="hidden" name="islem" value="ogrenci_cikar">
                                <input type="hidden" name="ogrenci_id" value="<?= (int) $o['id'] ?>">
                                <button type="submit" class="dugme dugme-ikincil dugme-kucuk">Sınıftan çıkar</button>
                            </form>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- ================= ÖĞRETMENLER ================= -->
<div class="kart">
    <div class="kart-baslik">
        <h2>Öğretmenler</h2>
        <?php if ($yonetici && $kurumOgretmenleri): ?>
            <form method="post" class="satir-form satir-form-kucuk">
                <?= csrf_alani() ?>
                <input type="hidden" name="islem" value="ogretmen_ata">
                <!-- Her seçenek "öğretmen + ders" çiftidir; seçilince ikisi birden gönderilir -->
                <select name="atama" aria-label="Atanacak öğretmen ve ders">
                    <?php foreach ($kurumOgretmenleri as $o): ?>
                        <option value="<?= (int) $o['id'] ?>-<?= (int) $o['ders_id'] ?>"><?= e(kisi_adi($o)) ?> — <?= e($o['ders']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="dugme dugme-ikincil">Öğretmen ata</button>
            </form>
        <?php elseif ($yonetici): ?>
            <span class="metin-soluk">Atama için önce öğretmen hesabı oluşturup ders seçin.</span>
        <?php endif; ?>
    </div>

    <?php if (!$ogretmenler): ?>
        <p class="bos-durum">Bu sınıfa henüz öğretmen atanmadı.</p>
    <?php else: ?>
    <div class="tablo-kutu">
        <table class="tablo tablo-mobil-kart">
            <thead><tr><th>Öğretmen</th><th>Ders</th><th>Durum</th><?php if ($yonetici): ?><th></th><?php endif; ?></tr></thead>
            <tbody>
            <?php foreach ($ogretmenler as $o): ?>
                <tr>
                    <td data-etiket="Öğretmen"><?= e(kisi_adi($o)) ?></td>
                    <td data-etiket="Ders"><?= e($o['ders']) ?></td>
                    <td data-etiket="Durum"><?= $o['durum'] === 'davet' ? '<span class="rozet rozet-uyari">Bilgilerini bekliyor</span>' : '<span class="rozet rozet-basari">Aktif</span>' ?></td>
                    <?php if ($yonetici): ?>
                        <td class="islem-hucre">
                            <form method="post" data-onay="<?= e(kisi_adi($o)) ?> (<?= e($o['ders']) ?>) bu sınıftan çıkarılsın mı?">
                                <?= csrf_alani() ?>
                                <input type="hidden" name="islem" value="ogretmen_cikar">
                                <input type="hidden" name="atama_id" value="<?= (int) $o['atama_id'] ?>">
                                <button type="submit" class="dugme dugme-ikincil dugme-kucuk">Çıkar</button>
                            </form>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php if ($yonetici): ?>
<!-- ================= DÖNEM GEÇMİŞİ (admin / yönetici) ================= -->
<div class="kart">
    <h2>Dönem geçmişi</h2>
    <p class="metin-soluk">Eski dönemlerin değerlendirme ve yoklamaları silinmez; veli ve öğrenciye kapalıdır, yönetim eski haftalara bakabilir.</p>
    <?php foreach ($donemler as $d): ?>
        <div class="liste-satiri">
            <span><b><?= e($d['sinif_adi']) ?></b> · <?= tarih_tr($d['baslangic']) ?> – <?= $d['bitis'] ? tarih_tr($d['bitis']) : 'devam ediyor' ?></span>
            <?= $d['aktif'] ? '<span class="rozet rozet-basari">Aktif dönem</span>' : '<span class="rozet">Kapandı</span>' ?>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if (rol_mu(['admin'])): ?>
<!-- ================= DÖNEM İŞLEMLERİ (sadece admin / süper admin) ================= -->
<div class="kart">
    <h2>Dönem işlemleri</h2>
    <div class="iki-sutun">
        <form method="post" data-onay="Sınıf yeni döneme geçirilsin mi? Eski dönemin değerlendirme ve yoklamaları veli ve öğrencilere kapanacak.">
            <?= csrf_alani() ?>
            <input type="hidden" name="islem" value="yeni_donem">
            <h3>Yeni döneme geçir</h3>
            <p class="metin-soluk">Öğrenciler sınıfta kalır, sınıfın adı değişir. Sınıf tekrarı yapacak öğrenciyi önce sınıftan çıkarın.</p>
            <div class="form-grup">
                <label for="yeni_ad">Yeni sınıf adı</label>
                <input type="text" id="yeni_ad" name="yeni_ad" maxlength="60" value="<?= e(post('yeni_ad') ?: sonraki_sinif_adi($sinif['ad'])) ?>" placeholder="10-A" required>
            </div>
            <button type="submit" class="dugme">Yeni döneme geçir</button>
        </form>

        <form method="post" data-onay="&quot;<?= e($sinif['ad']) ?>&quot; sınıfını gerçekten mezun etmek istiyor musunuz? Sınıf ve <?= count($ogrenciler) ?> öğrencinin hesabı arşive alınacak.">
            <?= csrf_alani() ?>
            <input type="hidden" name="islem" value="mezun">
            <h3>Sınıfı mezun et</h3>
            <p class="metin-soluk">Sınıf ve öğrenci hesapları arşive alınır (silinmez). Başka çocuğu olmayan veliler de arşive alınır. Öğretmenler kalır. Borcu olan öğrenci varsa önce uyarı gösterilir.</p>
            <button type="submit" class="dugme dugme-tehlike-cizgi">Sınıfı mezun et</button>
        </form>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
