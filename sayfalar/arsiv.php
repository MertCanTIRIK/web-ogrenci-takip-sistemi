<?php
// =====================================================================
// ARŞİV (SADECE süper admin)
// Silinen / mezun olan hesaplar, sınıflar, kurumlar ve iptal edilen ödemeler.
//  - "Geri al"    : kaydı tekrar aktif yapar
//  - "Kalıcı sil" : kaydı veritabanından GERÇEKTEN siler (geri alınamaz).
//    Soru metni: "... silmek istiyor musunuz? (Gerçekten)"
//    Sadece ARŞİVDEKİ kayıtlar kalıcı silinebilir (aktif kayıt bu sayfadan silinemez).
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = rol_gerekli([]);                   // Sadece süper admin

$sekmeler = ['hesap' => 'Hesaplar', 'sinif' => 'Sınıflar', 'kurum' => 'Kurumlar', 'odeme' => 'İptal edilen ödemeler'];
$tur = isset($sekmeler[$_GET['tur'] ?? '']) ? $_GET['tur'] : 'hesap';
$buSayfa = 'sayfalar/arsiv.php?tur=' . $tur;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $id = (int) post('id');
    $islem = post('islem');

    try {
        // ---------------- HESAP ----------------
        if ($tur === 'hesap') {
            $h = satir("SELECT * FROM kullanicilar WHERE id = ? AND durum = 'arsiv' AND rol <> 'super_admin'", [$id]);
            if (!$h) bulunamadi();
            if ($islem === 'geri_al') {
                // Şifresi olan hesap aktif, bilgilerini hiç doldurmamış hesap "davet" durumuna döner
                sorgu("UPDATE kullanicilar SET durum = ?, arsiv_tarihi = NULL, arsivleyen_id = NULL WHERE id = ?",
                      [$h['sifre_hash'] ? 'aktif' : 'davet', $h['id']]);
                islem_kaydet('arsivden_geri_alindi', 'Hesap: ' . kisi_adi($h) . " (#{$h['id']})", (int) $h['kurum_id']);
                mesaj(kisi_adi($h) . ' hesabı geri alındı. (İptal edilen borçlar ve sınıf üyelikleri kendiliğinden geri gelmez.)', 'basari');
            }
            if ($islem === 'kalici_sil') {
                sorgu("DELETE FROM kullanicilar WHERE id = ? AND durum = 'arsiv' AND rol <> 'super_admin'", [$h['id']]);
                islem_kaydet('kalici_silindi', 'Hesap: ' . kisi_adi($h) . " (#{$h['id']}, " . rol_adi($h['rol']) . ')', null);
                mesaj(kisi_adi($h) . ' hesabı ve bağlı bütün kayıtları kalıcı olarak silindi.', 'basari');
            }
        }

        // ---------------- SINIF ----------------
        if ($tur === 'sinif') {
            $s = satir("SELECT * FROM siniflar WHERE id = ? AND durum = 'arsiv'", [$id]);
            if (!$s) bulunamadi();
            if ($islem === 'geri_al') {
                sorgu("UPDATE siniflar SET durum = 'aktif' WHERE id = ?", [$s['id']]);
                // Son dönemi tekrar aç
                sorgu("UPDATE donemler SET aktif = 1, bitis = NULL WHERE id = (SELECT id FROM (SELECT MAX(id) AS id FROM donemler WHERE sinif_id = ?) t)", [$s['id']]);
                islem_kaydet('arsivden_geri_alindi', "Sınıf: {$s['ad']} (#{$s['id']})", (int) $s['kurum_id']);
                mesaj("\"{$s['ad']}\" sınıfı geri alındı. (Mezun olan öğrenci hesapları ayrıca geri alınmalı.)", 'basari');
            }
            if ($islem === 'kalici_sil') {
                sorgu("DELETE FROM siniflar WHERE id = ? AND durum = 'arsiv'", [$s['id']]);
                islem_kaydet('kalici_silindi', "Sınıf: {$s['ad']} (#{$s['id']})", null);
                mesaj("\"{$s['ad']}\" sınıfı ve bağlı bütün kayıtları kalıcı olarak silindi.", 'basari');
            }
        }

        // ---------------- KURUM ----------------
        if ($tur === 'kurum') {
            $ku = satir("SELECT * FROM kurumlar WHERE id = ? AND durum = 'arsiv'", [$id]);
            if (!$ku) bulunamadi();
            if ($islem === 'geri_al') {
                sorgu("UPDATE kurumlar SET durum = 'aktif' WHERE id = ?", [$ku['id']]);
                islem_kaydet('arsivden_geri_alindi', "Kurum: {$ku['ad']} (#{$ku['id']})", (int) $ku['id']);
                mesaj("\"{$ku['ad']}\" kurumu geri alındı. Hesapları tekrar giriş yapabilir.", 'basari');
            }
            if ($islem === 'kalici_sil') {
                sorgu("DELETE FROM kurumlar WHERE id = ? AND durum = 'arsiv'", [$ku['id']]);
                islem_kaydet('kalici_silindi', "Kurum: {$ku['ad']} (#{$ku['id']}) ve BÜTÜN verisi", null);
                mesaj("\"{$ku['ad']}\" kurumu ve bütün verisi kalıcı olarak silindi.", 'basari');
            }
        }

        // ---------------- İPTAL EDİLEN ÖDEME ----------------
        if ($tur === 'odeme') {
            $o = satir("SELECT * FROM odemeler WHERE id = ? AND durum = 'iptal'", [$id]);
            if (!$o) bulunamadi();
            if ($islem === 'geri_al') {
                sorgu("UPDATE odemeler SET durum = 'aktif', iptal_tarihi = NULL, iptal_eden_id = NULL WHERE id = ?", [$o['id']]);
                islem_kaydet('arsivden_geri_alindi', 'Ödeme #' . $o['id'] . ': ' . para((float) $o['tutar']), (int) $o['kurum_id']);
                mesaj(para((float) $o['tutar']) . ' tutarındaki ödeme geri alındı; hesaplara tekrar dahil edildi.', 'basari');
            }
            if ($islem === 'kalici_sil') {
                sorgu("DELETE FROM odemeler WHERE id = ? AND durum = 'iptal'", [$o['id']]);
                islem_kaydet('kalici_silindi', 'Ödeme #' . $o['id'] . ': ' . para((float) $o['tutar']), null);
                mesaj(para((float) $o['tutar']) . ' tutarındaki ödeme kaydı kalıcı olarak silindi.', 'basari');
            }
        }
    } catch (PDOException $hata) {
        // 23000: aynı e-posta / aynı sınıf adı şu an aktif başka bir kayıtta kullanılıyor
        if ($hata->getCode() != 23000) throw $hata;
        mesaj('Geri alınamadı: aynı e-posta adresi veya aynı sınıf adı şu anda aktif başka bir kayıtta kullanılıyor.', 'hata');
    }
    yonlendir($buSayfa);
}

// ---------------- LİSTELER ----------------
$arama = trim((string) ($_GET['q'] ?? ''));
$kalip = '%' . $arama . '%';
$liste = [];
if ($tur === 'hesap') {
    $liste = satirlar("SELECT u.*, ku.ad AS kurum_adi, ku.durum AS kurum_durum, CONCAT_WS(' ', a.ad, a.soyad) AS arsivleyen
                         FROM kullanicilar u LEFT JOIN kurumlar ku ON ku.id = u.kurum_id LEFT JOIN kullanicilar a ON a.id = u.arsivleyen_id
                        WHERE u.durum = 'arsiv'
                          AND (? = '' OR u.ad LIKE ? OR u.soyad LIKE ? OR u.eposta LIKE ? OR ku.ad LIKE ?)
                        ORDER BY u.arsiv_tarihi DESC LIMIT 500", [$arama, $kalip, $kalip, $kalip, $kalip]);
    // Not: e-posta sütunu farklı karşılaştırma kuralıyla (collation) tutulduğu için
    // ad + e-posta tek metinde birleştirilip aranamaz; her sütun ayrı aranır.
} elseif ($tur === 'sinif') {
    $liste = satirlar("SELECT s.*, ku.ad AS kurum_adi,
                              (SELECT MAX(bitis) FROM donemler WHERE sinif_id = s.id) AS kapanis,
                              (SELECT COUNT(*) FROM sinif_ogrencileri WHERE sinif_id = s.id) AS ogrenci_sayisi
                         FROM siniflar s JOIN kurumlar ku ON ku.id = s.kurum_id
                        WHERE s.durum = 'arsiv' AND (? = '' OR CONCAT_WS(' ', s.ad, ku.ad) LIKE ?)
                        ORDER BY kapanis DESC, s.id DESC LIMIT 500", [$arama, $kalip]);
} elseif ($tur === 'kurum') {
    $liste = satirlar("SELECT ku.*, (SELECT COUNT(*) FROM kullanicilar WHERE kurum_id = ku.id) AS hesap_sayisi
                         FROM kurumlar ku WHERE ku.durum = 'arsiv' AND (? = '' OR ku.ad LIKE ?) ORDER BY ku.id DESC", [$arama, $kalip]);
} else {
    $liste = satirlar("SELECT o.*, ku.ad AS kurum_adi, CONCAT_WS(' ', u.ad, u.soyad) AS ogrenci, p.ad AS plan_adi,
                              CONCAT_WS(' ', i.ad, i.soyad) AS iptal_eden
                         FROM odemeler o JOIN ucret_planlari p ON p.id = o.plan_id
                         JOIN kullanicilar u ON u.id = p.ogrenci_id JOIN kurumlar ku ON ku.id = o.kurum_id
                         LEFT JOIN kullanicilar i ON i.id = o.iptal_eden_id
                        WHERE o.durum = 'iptal' AND (? = '' OR CONCAT_WS(' ', u.ad, u.soyad, ku.ad) LIKE ?)
                        ORDER BY o.iptal_tarihi DESC LIMIT 500", [$arama, $kalip]);
}

/** Geri al + kalıcı sil butonları ("(Gerçekten)" soru metniyle) */
function arsiv_dugmeleri(int $id, string $soru, string $sonuc): string
{
    return '<form method="post">' . csrf_alani() . '<input type="hidden" name="islem" value="geri_al"><input type="hidden" name="id" value="' . $id . '">'
         . '<button type="submit" class="dugme dugme-ikincil dugme-kucuk">Geri al</button></form>'
         . '<form method="post" data-onay="' . e($soru . ' (Gerçekten)' . "\n\n" . $sonuc) . '">' . csrf_alani()
         . '<input type="hidden" name="islem" value="kalici_sil"><input type="hidden" name="id" value="' . $id . '">'
         . '<button type="submit" class="dugme dugme-tehlike dugme-kucuk">Kalıcı sil</button></form>';
}

$sayfaBasligi = 'Arşiv';
require __DIR__ . '/../cekirdek/ust.php';
?>

<div class="kart">
    <p class="metin-soluk">Arşivi sadece siz görürsünüz. "Kalıcı sil" geri alınamaz.</p>
    <nav class="sekme-listesi" aria-label="Arşiv türü">
        <?php foreach ($sekmeler as $kod => $ad): ?>
            <a href="?tur=<?= $kod ?>" class="sekme<?= $tur === $kod ? ' aktif' : '' ?>"><?= $ad ?></a>
        <?php endforeach; ?>
    </nav>
    <form method="get" class="satir-form satir-form-kucuk arama-formu">
        <input type="hidden" name="tur" value="<?= e($tur) ?>">
        <input type="text" name="q" value="<?= e($arama) ?>" placeholder="İsim, e-posta veya kurum ile ara" aria-label="Ara">
        <button type="submit" class="dugme dugme-ikincil">Ara</button>
    </form>

    <?php if (!$liste): ?>
        <p class="bos-durum">Arşivde kayıt yok.</p>
    <?php else: ?>
    <div class="tablo-kutu">
        <table class="tablo tablo-mobil-kart">
        <?php if ($tur === 'hesap'): ?>
            <thead><tr><th>Hesap</th><th>Rol</th><th>Kurum</th><th>Silinme</th><th>Silen</th><th></th></tr></thead><tbody>
            <?php foreach ($liste as $h): ?>
                <tr><td data-etiket="Hesap"><b><?= e(kisi_adi($h)) ?></b><div class="metin-kucuk"><?= e($h['eposta']) ?></div></td>
                    <td data-etiket="Rol"><?= e(rol_adi($h['rol'])) ?></td>
                    <td data-etiket="Kurum"><?= e($h['kurum_adi'] ?? '-') ?><?= ($h['kurum_durum'] ?? '') === 'arsiv' ? ' <span class="rozet rozet-hata">silinmiş kurum</span>' : '' ?></td>
                    <td data-etiket="Silinme"><?= tarih_tr($h['arsiv_tarihi'], true) ?></td>
                    <td data-etiket="Silen"><?= e($h['arsivleyen'] ?: '-') ?></td>
                    <td class="islem-hucre"><?= arsiv_dugmeleri((int) $h['id'], 'Bu hesabı silmek istiyor musunuz?', 'Hesap ve hesaba bağlı bütün kayıtlar (değerlendirme, yoklama, deneme sonuçları, ücret planları ve ödemeler) KALICI olarak silinir ve geri alınamaz.') ?></td></tr>
            <?php endforeach; ?></tbody>
        <?php elseif ($tur === 'sinif'): ?>
            <thead><tr><th>Sınıf</th><th>Kurum</th><th>Kapanış</th><th>Öğrenci</th><th></th></tr></thead><tbody>
            <?php foreach ($liste as $s): ?>
                <tr><td data-etiket="Sınıf"><b><?= e($s['ad']) ?></b> <span class="rozet"><?= tur_adi($s['tur']) ?></span></td>
                    <td data-etiket="Kurum"><?= e($s['kurum_adi']) ?></td><td data-etiket="Kapanış"><?= tarih_tr($s['kapanis']) ?></td>
                    <td data-etiket="Öğrenci"><?= (int) $s['ogrenci_sayisi'] ?></td>
                    <td class="islem-hucre"><?= arsiv_dugmeleri((int) $s['id'], 'Bu sınıfı silmek istiyor musunuz?', 'Sınıf ve sınıfa ait bütün değerlendirme, yoklama ve deneme sonuçları KALICI olarak silinir. Öğrenci hesapları silinmez.') ?></td></tr>
            <?php endforeach; ?></tbody>
        <?php elseif ($tur === 'kurum'): ?>
            <thead><tr><th>Kurum</th><th>Hesap sayısı</th><th>Kayıt</th><th></th></tr></thead><tbody>
            <?php foreach ($liste as $ku): ?>
                <tr><td data-etiket="Kurum"><b><?= e($ku['ad']) ?></b></td><td data-etiket="Hesap sayısı"><?= (int) $ku['hesap_sayisi'] ?></td>
                    <td data-etiket="Kayıt"><?= tarih_tr($ku['olusturma']) ?></td>
                    <td class="islem-hucre"><?= arsiv_dugmeleri((int) $ku['id'], 'Bu kurumu silmek istiyor musunuz?', 'Kurum ve kuruma ait BÜTÜN veriler (bütün hesaplar, sınıflar, değerlendirmeler, yoklamalar, denemeler, muhasebe) KALICI olarak silinir ve geri alınamaz.') ?></td></tr>
            <?php endforeach; ?></tbody>
        <?php else: ?>
            <thead><tr><th>Öğrenci</th><th>Kurum</th><th>Tutar</th><th>Ödeme tarihi</th><th>İptal</th><th></th></tr></thead><tbody>
            <?php foreach ($liste as $o): ?>
                <tr><td data-etiket="Öğrenci"><b><?= e($o['ogrenci']) ?></b><div class="metin-kucuk"><?= e($o['plan_adi']) ?><?= $o['aciklama'] ? ' · ' . e($o['aciklama']) : '' ?></div></td>
                    <td data-etiket="Kurum"><?= e($o['kurum_adi']) ?></td><td data-etiket="Tutar"><?= para((float) $o['tutar']) ?></td>
                    <td data-etiket="Ödeme tarihi"><?= tarih_tr($o['odeme_tarihi']) ?></td>
                    <td data-etiket="İptal"><?= tarih_tr($o['iptal_tarihi'], true) ?><div class="metin-kucuk"><?= e($o['iptal_eden'] ?: '-') ?></div></td>
                    <td class="islem-hucre"><?= arsiv_dugmeleri((int) $o['id'], 'Bu ödeme kaydını silmek istiyor musunuz?', 'Ödeme kaydı KALICI olarak silinir ve geri alınamaz.') ?></td></tr>
            <?php endforeach; ?></tbody>
        <?php endif; ?>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
