<?php
// =====================================================================
// HAFTALIK DEĞERLENDİRME (0-100 puan + açıklama)
//
// GÖRÜNÜMLER:
//  1) Yazma ekranı (öğretmen, admin, yönetici): BU HAFTANIN puanlarını yazar.
//     Öğretmen sadece derse girdiği sınıflara yazar ve sadece KENDİ yazdığını görür.
//  2) Tüm değerlendirmeler (sadece admin / yönetici): bütün öğretmenlerin
//     yazdıkları, bütün haftalar.
//  3) Veli ekranı: sadece kendi çocuğu (ve çocuğunun sınıfı), sadece içinde
//     bulunulan dönem.
//  Öğrenci bu sayfayı AÇAMAZ.
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = rol_gerekli(['admin', 'yonetici', 'ogretmen', 'veli']);
$kid = kurum_gerekli();
$yonetici = rol_mu(['admin', 'yonetici']);
$buHafta = hafta_baslangic();               // Bu haftanın pazartesi günü

// =====================================================================
// 3) VELİ EKRANI
// =====================================================================
if ($k['rol'] === 'veli') {
    // Velinin çocukları (sadece aktif olanlar)
    $cocuklar = satirlar("SELECT u.id, u.ad, u.soyad, u.eposta FROM veli_ogrenci vo
                            JOIN kullanicilar u ON u.id = vo.ogrenci_id AND u.durum = 'aktif'
                           WHERE vo.veli_id = ? ORDER BY u.ad", [$k['id']]);

    // Seçilen çocuk MUTLAKA velinin çocukları arasında olmalı (başka çocuğu görmeyi engeller)
    $secilenId = (int) ($_GET['ogrenci'] ?? ($cocuklar[0]['id'] ?? 0));
    $cocuk = $cocuklar[0] ?? null;          // Varsayılan: ilk çocuk
    foreach ($cocuklar as $c) if ((int) $c['id'] === $secilenId) $cocuk = $c;   // Adresteki numara SADECE kendi çocuğuysa kabul edilir

    $haftalar = [];
    if ($cocuk) {
        // Çocuğun aktif sınıfları ve o sınıfların AKTİF dönemleri (eski dönemler veliye kapalı)
        $donemler = satirlar("SELECT s.id AS sinif_id, s.ad AS sinif_adi, d.id AS donem_id
                                FROM sinif_ogrencileri so
                                JOIN siniflar s ON s.id = so.sinif_id AND s.durum = 'aktif'
                                JOIN donemler d ON d.sinif_id = s.id AND d.aktif = 1
                               WHERE so.ogrenci_id = ?", [$cocuk['id']]);
        $donemIdleri = array_column($donemler, 'donem_id') ?: [0];
        $yerTutucu = implode(',', array_fill(0, count($donemIdleri), '?'));

        // Çocuğa yazılanlar + çocuğun sınıfına yazılanlar (sadece aktif dönem)
        $kayitlar = satirlar(
            "SELECT d.hafta, d.puan, d.aciklama, d.ogrenci_id, s.ad AS sinif_adi,
                    y.ad AS yazan_ad, y.soyad AS yazan_soyad, y.rol AS yazan_rol
               FROM degerlendirmeler d
               JOIN siniflar s ON s.id = d.sinif_id
               LEFT JOIN kullanicilar y ON y.id = d.yazan_id
              WHERE d.kurum_id = ? AND d.donem_id IN ($yerTutucu)
                AND (d.ogrenci_id = ? OR d.ogrenci_id IS NULL)
              ORDER BY d.hafta DESC, d.ogrenci_id IS NULL, y.ad",
            array_merge([$kid], $donemIdleri, [$cocuk['id']]));

        // Haftalara grupla
        foreach ($kayitlar as $r) $haftalar[$r['hafta']][] = $r;
    }

    $sayfaBasligi = 'Değerlendirme';
    require __DIR__ . '/../cekirdek/ust.php';
    ?>
    <?php if (!$cocuklar): ?>
        <div class="kart"><p class="bos-durum">Hesabınıza bağlı aktif bir öğrenci yok.</p></div>
    <?php else: ?>
        <?php if (count($cocuklar) > 1): ?>
            <nav class="sekme-listesi" aria-label="Öğrenci seçimi">
                <?php foreach ($cocuklar as $c): ?>
                    <a href="?ogrenci=<?= (int) $c['id'] ?>" class="sekme<?= (int) $c['id'] === (int) $cocuk['id'] ? ' aktif' : '' ?>"><?= e(kisi_adi($c)) ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>

        <?php if (!$haftalar): ?>
            <div class="kart"><p class="bos-durum"><?= e(kisi_adi($cocuk)) ?> için bu dönem henüz değerlendirme yapılmadı.</p></div>
        <?php endif; ?>

        <?php foreach ($haftalar as $hafta => $satirlar):
            $kisisel = array_filter($satirlar, fn($r) => $r['ogrenci_id'] !== null);
            $sinifsal = array_filter($satirlar, fn($r) => $r['ogrenci_id'] === null);
            $ortalama = $kisisel ? round(array_sum(array_column($kisisel, 'puan')) / count($kisisel)) : null; ?>
            <div class="kart">
                <div class="kart-baslik">
                    <h2><?= hafta_araligi($hafta) ?><?= $hafta === $buHafta ? ' <span class="rozet">Bu hafta</span>' : '' ?></h2>
                    <?php if ($ortalama !== null): ?><span class="puan-rozeti <?= puan_sinifi($ortalama) ?>">Ortalama <?= $ortalama ?></span><?php endif; ?>
                </div>

                <?php foreach ($kisisel as $r): ?>
                    <div class="deger-kart">
                        <div class="deger-ust">
                            <b><?= e(trim($r['yazan_ad'] . ' ' . $r['yazan_soyad']) ?: 'Silinmiş kullanıcı') ?></b>
                            <span class="puan-rozeti <?= puan_sinifi((int) $r['puan']) ?>"><?= (int) $r['puan'] ?></span>
                        </div>
                        <?php if ($r['aciklama']): ?><p class="deger-metin"><?= nl2br(e($r['aciklama'])) ?></p><?php endif; ?>
                    </div>
                <?php endforeach; ?>

                <?php foreach ($sinifsal as $r): ?>
                    <div class="deger-kart deger-kart-sinif">
                        <div class="deger-ust">
                            <span><b>Sınıf değerlendirmesi</b> · <?= e($r['sinif_adi']) ?> · <?= e(trim($r['yazan_ad'] . ' ' . $r['yazan_soyad'])) ?></span>
                            <span class="puan-rozeti <?= puan_sinifi((int) $r['puan']) ?>"><?= (int) $r['puan'] ?></span>
                        </div>
                        <?php if ($r['aciklama']): ?><p class="deger-metin"><?= nl2br(e($r['aciklama'])) ?></p><?php endif; ?>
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
// ÖĞRETMEN / ADMİN / YÖNETİCİ
// =====================================================================

// Yazabileceği sınıflar: admin/yönetici hepsine, öğretmen sadece derse girdiklerine
$siniflar = $yonetici
    ? satirlar("SELECT id, ad FROM siniflar WHERE kurum_id = ? AND durum = 'aktif' ORDER BY CAST(ad AS UNSIGNED), ad", [$kid])
    : satirlar("SELECT DISTINCT s.id, s.ad FROM siniflar s
                  JOIN sinif_ogretmenleri sg ON sg.sinif_id = s.id AND sg.ogretmen_id = ?
                 WHERE s.kurum_id = ? AND s.durum = 'aktif' ORDER BY CAST(s.ad AS UNSIGNED), s.ad", [$k['id'], $kid]);

// Seçilen sınıf: listede yoksa ilk sınıf (başka sınıfa yazmayı engeller)
$sinifIdleri = array_map('intval', array_column($siniflar, 'id'));
$sinifId = (int) ($_GET['sinif'] ?? $_POST['sinif'] ?? 0);
if (!in_array($sinifId, $sinifIdleri, true)) {
    // Kayıt sırasında yetkisiz sınıf gönderildiyse REDDET (sessizce başka sınıfa yazma)
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { http_response_code(403); exit('Bu sınıfa değerlendirme yazma yetkiniz yok.'); }
    $sinifId = $sinifIdleri[0] ?? 0;
}
$sinifAdi = '';
foreach ($siniflar as $s) if ((int) $s['id'] === $sinifId) $sinifAdi = $s['ad'];

// Sınıfın öğrencileri
$ogrenciler = $sinifId ? satirlar("SELECT u.id, u.ad, u.soyad, u.eposta FROM sinif_ogrencileri so
                                      JOIN kullanicilar u ON u.id = so.ogrenci_id AND u.durum <> 'arsiv'
                                     WHERE so.sinif_id = ? ORDER BY u.ad, u.soyad", [$sinifId]) : [];

$gorunum = ($yonetici && ($_GET['gorunum'] ?? '') === 'tumu') ? 'tumu' : 'yaz';
$hatalar = [];

// ---------------- KAYDET (sadece bu hafta, sadece kendi kaydı) ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $sinifId) {
    csrf_dogrula();
    $donemId = aktif_donem_id($sinifId);
    $puanlar = (array) ($_POST['puan'] ?? []);
    $aciklamalar = (array) ($_POST['aciklama'] ?? []);

    // Geçerli hedefler: 0 = sınıfın kendisi + bu sınıfın öğrencileri (başka öğrenciye yazılamaz)
    $hedefler = array_merge([0], array_map('intval', array_column($ogrenciler, 'id')));
    $kaydedilen = 0;

    db()->beginTransaction();
    foreach ($hedefler as $hedef) {
        $puan = trim((string) ($puanlar[$hedef] ?? ''));
        $aciklama = mb_substr(trim((string) ($aciklamalar[$hedef] ?? '')), 0, 1000);   // En fazla 1000 karakter

        if ($puan === '' && $aciklama === '') {
            // İkisi de boşsa: varsa eski kaydı sil (öğretmen kendi kaydını geri alabilsin)
            sorgu("DELETE FROM degerlendirmeler WHERE yazan_id = ? AND sinif_id = ? AND hedef_anahtari = ? AND hafta = ?",
                  [$k['id'], $sinifId, $hedef, $buHafta]);
            continue;
        }
        if (!ctype_digit($puan) || (int) $puan > 100) {
            $hatalar[] = ($hedef === 0 ? 'Sınıf' : 'Bir öğrenci') . ' için puan 0 ile 100 arasında bir sayı olmalı.';
            continue;
        }
        // Varsa güncelle, yoksa ekle (aynı kişi aynı hafta aynı hedefe tek kayıt)
        sorgu("INSERT INTO degerlendirmeler (kurum_id, sinif_id, donem_id, ogrenci_id, yazan_id, hafta, puan, aciklama)
               VALUES (?, ?, ?, ?, ?, ?, ?, NULLIF(?, ''))
               ON DUPLICATE KEY UPDATE puan = VALUES(puan), aciklama = VALUES(aciklama), donem_id = VALUES(donem_id)",
              [$kid, $sinifId, $donemId, $hedef ?: null, $k['id'], $buHafta, (int) $puan, $aciklama]);
        $kaydedilen++;
    }
    if ($hatalar) {
        db()->rollBack();           // Hata varsa hiçbirini kaydetme, kullanıcı düzeltsin
    } else {
        db()->commit();
        mesaj("{$kaydedilen} değerlendirme kaydedildi.", 'basari');
        yonlendir('sayfalar/degerlendirme.php?sinif=' . $sinifId);
    }
}

// ---------------- YAZMA EKRANI VERİSİ: bu haftaki KENDİ kayıtlarım ----------------
$benimkiler = [];
if ($sinifId && $gorunum === 'yaz') {
    foreach (satirlar("SELECT hedef_anahtari, puan, aciklama FROM degerlendirmeler
                        WHERE yazan_id = ? AND sinif_id = ? AND hafta = ?", [$k['id'], $sinifId, $buHafta]) as $r) {
        $benimkiler[(int) $r['hedef_anahtari']] = $r;
    }
    // Hata olduysa kullanıcının yazdıkları kaybolmasın
    if ($hatalar) {
        foreach ((array) ($_POST['puan'] ?? []) as $h => $p) $benimkiler[(int) $h] = ['puan' => $p, 'aciklama' => $_POST['aciklama'][$h] ?? ''];
    }
}

// ---------------- TÜM DEĞERLENDİRMELER (admin / yönetici) ----------------
$secilenHafta = $buHafta;
$tumKayitlar = [];
if ($gorunum === 'tumu' && $sinifId) {
    $secilenHafta = hafta_baslangic(preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hafta'] ?? '') ? $_GET['hafta'] : null);
    foreach (satirlar("SELECT d.hedef_anahtari, d.puan, d.aciklama, y.ad AS yazan_ad, y.soyad AS yazan_soyad
                         FROM degerlendirmeler d LEFT JOIN kullanicilar y ON y.id = d.yazan_id
                        WHERE d.kurum_id = ? AND d.sinif_id = ? AND d.hafta = ?
                        ORDER BY y.ad", [$kid, $sinifId, $secilenHafta]) as $r) {
        $tumKayitlar[(int) $r['hedef_anahtari']][] = $r;
    }
}

$sayfaBasligi = 'Değerlendirme';
require __DIR__ . '/../cekirdek/ust.php';
?>

<?php if (!$siniflar): ?>
    <div class="kart"><p class="bos-durum"><?= $yonetici ? 'Önce bir sınıf oluşturun.' : 'Henüz bir sınıfa atanmadınız.' ?></p></div>
<?php else: ?>

<!-- Sınıf seçimi + görünüm sekmeleri -->
<div class="kart">
    <form method="get" class="satir-form satir-form-kucuk">
        <?php if ($gorunum === 'tumu'): ?><input type="hidden" name="gorunum" value="tumu"><input type="hidden" name="hafta" value="<?= e($secilenHafta) ?>"><?php endif; ?>
        <select name="sinif" aria-label="Sınıf" data-otomatik-gonder>
            <?php foreach ($siniflar as $s): ?>
                <option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === $sinifId ? 'selected' : '' ?>><?= e($s['ad']) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="submit" class="dugme dugme-ikincil">Sınıfı aç</button>
    </form>
    <?php if ($yonetici): ?>
        <nav class="sekme-listesi sekme-listesi-alt" aria-label="Görünüm">
            <a href="?sinif=<?= $sinifId ?>" class="sekme<?= $gorunum === 'yaz' ? ' aktif' : '' ?>">Değerlendirme yaz</a>
            <a href="?sinif=<?= $sinifId ?>&amp;gorunum=tumu" class="sekme<?= $gorunum === 'tumu' ? ' aktif' : '' ?>">Tüm değerlendirmeler</a>
        </nav>
    <?php endif; ?>
</div>

<?php if ($gorunum === 'yaz'): ?>
<!-- ================= 1) YAZMA EKRANI ================= -->
<form method="post" class="kart">
    <?= csrf_alani() ?>
    <input type="hidden" name="sinif" value="<?= $sinifId ?>">
    <div class="kart-baslik">
        <div>
            <h2><?= e($sinifAdi) ?> · <?= hafta_araligi($buHafta) ?></h2>
            <p class="metin-soluk">Sadece bu haftaya yazılır. Yazdıklarınızı sadece siz, veliler ve kurum yönetimi görür; öğrenciler göremez.</p>
        </div>
    </div>

    <?php if ($hatalar): ?>
        <div class="mesaj mesaj-hata" role="alert"><?php foreach (array_unique($hatalar) as $h): ?><div><?= e($h) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <div class="deger-liste">
        <!-- Sınıfın kendisi (hedef 0) -->
        <div class="deger-satir deger-satir-sinif">
            <div class="deger-ad"><b>Sınıf geneli</b><span class="metin-kucuk"><?= e($sinifAdi) ?></span></div>
            <input type="number" name="puan[0]" min="0" max="100" inputmode="numeric" placeholder="0-100" aria-label="Sınıf puanı" value="<?= e($benimkiler[0]['puan'] ?? '') ?>">
            <textarea name="aciklama[0]" rows="2" maxlength="1000" placeholder="Sınıf hakkında açıklama (isteğe bağlı)" aria-label="Sınıf açıklaması"><?= e($benimkiler[0]['aciklama'] ?? '') ?></textarea>
        </div>

        <?php foreach ($ogrenciler as $o): $id = (int) $o['id']; ?>
            <div class="deger-satir">
                <div class="deger-ad"><b><?= e(kisi_adi($o)) ?></b></div>
                <input type="number" name="puan[<?= $id ?>]" min="0" max="100" inputmode="numeric" placeholder="0-100" aria-label="<?= e(kisi_adi($o)) ?> puanı" value="<?= e($benimkiler[$id]['puan'] ?? '') ?>">
                <textarea name="aciklama[<?= $id ?>]" rows="2" maxlength="1000" placeholder="Açıklama (isteğe bağlı)" aria-label="<?= e(kisi_adi($o)) ?> açıklaması"><?= e($benimkiler[$id]['aciklama'] ?? '') ?></textarea>
            </div>
        <?php endforeach; ?>

        <?php if (!$ogrenciler): ?><p class="bos-durum">Bu sınıfta öğrenci yok.</p><?php endif; ?>
    </div>

    <div class="form-alt">
        <span class="form-ipucu">Puanı ve açıklamayı silip kaydederseniz o kayıt kaldırılır.</span>
        <button type="submit" class="dugme">Kaydet</button>
    </div>
</form>

<?php else: ?>
<!-- ================= 2) TÜM DEĞERLENDİRMELER (admin / yönetici) ================= -->
<div class="kart">
    <div class="kart-baslik">
        <h2><?= e($sinifAdi) ?> · <?= hafta_araligi($secilenHafta) ?></h2>
        <div class="dugme-grubu">
            <a class="dugme dugme-ikincil dugme-kucuk" href="?sinif=<?= $sinifId ?>&amp;gorunum=tumu&amp;hafta=<?= date('Y-m-d', strtotime($secilenHafta . ' -7 days')) ?>">‹ Önceki hafta</a>
            <?php if ($secilenHafta < $buHafta): ?>
                <a class="dugme dugme-ikincil dugme-kucuk" href="?sinif=<?= $sinifId ?>&amp;gorunum=tumu&amp;hafta=<?= date('Y-m-d', strtotime($secilenHafta . ' +7 days')) ?>">Sonraki hafta ›</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (!$tumKayitlar): ?>
        <p class="bos-durum">Bu hafta bu sınıf için değerlendirme yapılmamış.</p>
    <?php else: ?>
        <?php
        // Önce sınıf geneli (0), sonra öğrenciler
        $isimler = [0 => 'Sınıf geneli'];
        foreach ($ogrenciler as $o) $isimler[(int) $o['id']] = kisi_adi($o);
        foreach ($isimler as $hedef => $isim):
            if (empty($tumKayitlar[$hedef])) continue;
            $liste = $tumKayitlar[$hedef];
            $ort = round(array_sum(array_column($liste, 'puan')) / count($liste)); ?>
            <div class="deger-kart<?= $hedef === 0 ? ' deger-kart-sinif' : '' ?>">
                <div class="deger-ust">
                    <b><?= e($isim) ?></b>
                    <span class="puan-rozeti <?= puan_sinifi($ort) ?>">Ort. <?= $ort ?></span>
                </div>
                <?php foreach ($liste as $r): ?>
                    <div class="deger-alt-satir">
                        <span class="metin-kucuk"><?= e(trim($r['yazan_ad'] . ' ' . $r['yazan_soyad']) ?: 'Silinmiş kullanıcı') ?></span>
                        <span class="puan-kucuk"><?= (int) $r['puan'] ?></span>
                        <?php if ($r['aciklama']): ?><p class="deger-metin"><?= nl2br(e($r['aciklama'])) ?></p><?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php endif; ?>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
