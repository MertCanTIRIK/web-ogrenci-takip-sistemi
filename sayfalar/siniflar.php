<?php
// =====================================================================
// SINIFLAR
// Admin / yönetici: sınıf ekler, düzenler, siler (arşive alır).
// Öğretmen: sadece kendi girdiği sınıfları görür (değiştiremez).
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = rol_gerekli(['admin', 'yonetici', 'ogretmen']);
$kid = kurum_gerekli();
$yonetici = rol_mu(['admin', 'yonetici']);      // Ekleme/düzenleme/silme yetkisi var mı

// ---------------- FORM İŞLEMLERİ (sadece admin / yönetici) ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if (!$yonetici) { http_response_code(403); exit('Yetkiniz yok.'); }   // Butonu gizlemek yetmez, burada da kontrol

    $islem = post('islem');
    $ad  = post('ad');
    $tur = post('tur');

    if ($islem === 'ekle' || $islem === 'duzenle') {
        if (mb_strlen($ad) < 1 || mb_strlen($ad) > 60 || !in_array($tur, ['akademik', 'mesleki', 'dini'], true)) {
            mesaj('Sınıf adı 1-60 karakter olmalı ve tür seçilmeli.', 'hata');
            yonlendir('sayfalar/siniflar.php');
        }
        try {
            if ($islem === 'ekle') {
                sorgu("INSERT INTO siniflar (kurum_id, ad, tur) VALUES (?, ?, ?)", [$kid, $ad, $tur]);
                $sinifId = son_id();
                // Her sınıfın bir aktif dönemi olur (haftalık puan, yoklama bu döneme bağlanır)
                sorgu("INSERT INTO donemler (kurum_id, sinif_id, sinif_adi, baslangic) VALUES (?, ?, ?, CURDATE())",
                      [$kid, $sinifId, $ad]);
                mesaj("\"{$ad}\" sınıfı oluşturuldu.", 'basari');
            } else {
                $s = sinif_getir((int) post('id'));         // Başka kurumun sınıfıysa burada durur
                sorgu("UPDATE siniflar SET ad = ?, tur = ? WHERE id = ?", [$ad, $tur, $s['id']]);
                sorgu("UPDATE donemler SET sinif_adi = ? WHERE sinif_id = ? AND aktif = 1", [$ad, $s['id']]);
                mesaj('Sınıf güncellendi.', 'basari');
            }
        } catch (PDOException $hata) {
            if ($hata->getCode() != 23000) throw $hata;
            mesaj("\"{$ad}\" adında bir sınıf zaten var. Farklı bir ad seçin.", 'hata');
        }
    }

    if ($islem === 'sil') {
        $s = sinif_getir((int) post('id'));
        sorgu("UPDATE siniflar SET durum = 'arsiv' WHERE id = ?", [$s['id']]);
        islem_kaydet('sinif_arsivlendi', "Sınıf: {$s['ad']} (#{$s['id']})");
        mesaj("\"{$s['ad']}\" sınıfı silindi.", 'basari');
    }
    yonlendir('sayfalar/siniflar.php');
}

// ---------------- LİSTE ----------------
// Öğretmen sadece kendi sınıflarını görür; admin/yönetici hepsini
$ogretmenSarti = $yonetici ? '' : "AND s.id IN (SELECT sinif_id FROM sinif_ogretmenleri WHERE ogretmen_id = " . (int) $k['id'] . ")";
$siniflar = satirlar(
    "SELECT s.*,
            (SELECT COUNT(*) FROM sinif_ogrencileri so JOIN kullanicilar u ON u.id = so.ogrenci_id AND u.durum <> 'arsiv'
              WHERE so.sinif_id = s.id) AS ogrenci_sayisi,
            (SELECT COUNT(DISTINCT sg.ogretmen_id) FROM sinif_ogretmenleri sg JOIN kullanicilar u ON u.id = sg.ogretmen_id AND u.durum <> 'arsiv'
              WHERE sg.sinif_id = s.id) AS ogretmen_sayisi
       FROM siniflar s
      WHERE s.kurum_id = ? AND s.durum = 'aktif' {$ogretmenSarti}
      ORDER BY CAST(s.ad AS UNSIGNED), s.ad", [$kid]);

// Düzenlenecek sınıf (?duzenle=5)
$duzenlenen = ($yonetici && isset($_GET['duzenle'])) ? sinif_getir((int) $_GET['duzenle']) : null;

$sayfaBasligi = 'Sınıflar';
require __DIR__ . '/../cekirdek/ust.php';
?>

<?php if ($yonetici): ?>
<div class="kart">
    <h2><?= $duzenlenen ? 'Sınıfı düzenle' : 'Yeni sınıf' ?></h2>
    <form method="post" class="satir-form">
        <?= csrf_alani() ?>
        <input type="hidden" name="islem" value="<?= $duzenlenen ? 'duzenle' : 'ekle' ?>">
        <?php if ($duzenlenen): ?><input type="hidden" name="id" value="<?= (int) $duzenlenen['id'] ?>"><?php endif; ?>
        <div class="form-grup">
            <label for="ad">Sınıf adı</label>
            <input type="text" id="ad" name="ad" maxlength="60" value="<?= e($duzenlenen['ad'] ?? '') ?>" placeholder="9-A, Seviye 1, Eczacılık 1" required>
        </div>
        <div class="form-grup">
            <label for="tur">Tür</label>
            <select id="tur" name="tur">
                <?php foreach (['akademik', 'mesleki', 'dini'] as $t): ?>
                    <option value="<?= $t ?>" <?= ($duzenlenen['tur'] ?? '') === $t ? 'selected' : '' ?>><?= tur_adi($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-grup">
            <button type="submit" class="dugme"><?= $duzenlenen ? 'Kaydet' : 'Sınıf ekle' ?></button>
            <?php if ($duzenlenen): ?><a href="<?= url('sayfalar/siniflar.php') ?>" class="dugme dugme-ikincil">Vazgeç</a><?php endif; ?>
        </div>
    </form>
</div>
<?php endif; ?>

<div class="kart">
    <div class="kart-baslik"><h2><?= $yonetici ? 'Sınıflar' : 'Sınıflarım' ?> (<?= count($siniflar) ?>)</h2></div>

    <?php if (!$siniflar): ?>
        <p class="bos-durum"><?= $yonetici ? 'Henüz sınıf yok. Yukarıdan ilk sınıfınızı ekleyin.' : 'Henüz bir sınıfa atanmadınız.' ?></p>
    <?php else: ?>
    <div class="tablo-kutu">
        <table class="tablo tablo-mobil-kart">
            <thead><tr><th>Sınıf</th><th>Tür</th><th>Öğrenci</th><th>Öğretmen</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($siniflar as $s): ?>
                <tr>
                    <td data-etiket="Sınıf"><a href="<?= url('sayfalar/sinif.php?id=' . $s['id']) ?>"><b><?= e($s['ad']) ?></b></a></td>
                    <td data-etiket="Tür"><span class="rozet"><?= tur_adi($s['tur']) ?></span></td>
                    <td data-etiket="Öğrenci"><?= (int) $s['ogrenci_sayisi'] ?></td>
                    <td data-etiket="Öğretmen"><?= (int) $s['ogretmen_sayisi'] ?></td>
                    <td class="islem-hucre">
                        <a href="<?= url('sayfalar/sinif.php?id=' . $s['id']) ?>" class="dugme dugme-ikincil dugme-kucuk">Aç</a>
                        <?php if ($yonetici): ?>
                            <a href="<?= url('sayfalar/siniflar.php?duzenle=' . $s['id']) ?>" class="dugme dugme-ikincil dugme-kucuk">Düzenle</a>
                            <form method="post" data-onay="&quot;<?= e($s['ad']) ?>&quot; sınıfını gerçekten silmek istiyor musunuz?">
                                <?= csrf_alani() ?>
                                <input type="hidden" name="islem" value="sil">
                                <input type="hidden" name="id" value="<?= (int) $s['id'] ?>">
                                <button type="submit" class="dugme dugme-tehlike-cizgi dugme-kucuk">Sil</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
