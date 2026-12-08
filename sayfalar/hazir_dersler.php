<?php
// =====================================================================
// HAZIR DERSLER (sadece süper admin)
// Bütün kurumların "Dersler" sayfasında seçebildiği ortak ders listesi.
//  - Yeni hazır ders ekleme
//  - Listeden kaldırma: ders, onu seçmiş kurumların listesinden de düşer
//    (kayıt silinmez; eski yoklama / deneme kayıtları bozulmaz, geri alınabilir)
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

rol_gerekli([]);            // Boş liste = sadece süper admin

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $id = (int) post('id');

    if (post('islem') === 'ekle') {
        $ad = post('ad'); $tur = post('tur');
        if (mb_strlen($ad) < 2 || mb_strlen($ad) > 80 || !in_array($tur, ['akademik', 'mesleki', 'dini'], true)) {
            mesaj('Ders adı 2-80 karakter olmalı ve tür seçilmeli.', 'hata');
        } elseif (deger("SELECT COUNT(*) FROM dersler WHERE ad = ? AND kurum_id IS NULL AND durum = 'aktif'", [$ad])) {
            mesaj("\"{$ad}\" hazır listede zaten var.", 'hata');
        } else {
            sorgu("INSERT INTO dersler (kurum_id, ad, tur) VALUES (NULL, ?, ?)", [$ad, $tur]);
            islem_kaydet('hazir_ders_eklendi', $ad);
            mesaj("\"{$ad}\" hazır listeye eklendi. Kurumlar artık bu dersi seçebilir.", 'basari');
        }
    }
    // kurum_id IS NULL şartı: kurumların kendi yazdığı derslere dokunulmaz
    if (post('islem') === 'kaldir' && sorgu("UPDATE dersler SET durum = 'arsiv' WHERE id = ? AND kurum_id IS NULL", [$id])->rowCount()) {
        islem_kaydet('hazir_ders_kaldirildi', "Ders #{$id}");
        mesaj('Ders hazır listeden kaldırıldı.', 'basari');
    }
    if (post('islem') === 'geri_al' && sorgu("UPDATE dersler SET durum = 'aktif' WHERE id = ? AND kurum_id IS NULL", [$id])->rowCount()) {
        islem_kaydet('hazir_ders_geri_alindi', "Ders #{$id}");
        mesaj('Ders hazır listeye geri alındı.', 'basari');
    }
    yonlendir('sayfalar/hazir_dersler.php');
}

// Hazır dersler ve her birini kaç kurumun seçtiği
$dersler = satirlar("SELECT d.id, d.ad, d.tur, d.durum,
                            (SELECT COUNT(*) FROM kurum_dersleri kd WHERE kd.ders_id = d.id) AS kurum_sayisi
                       FROM dersler d WHERE d.kurum_id IS NULL
                      ORDER BY FIELD(d.tur, 'akademik', 'mesleki', 'dini'), d.ad");
$aktifler = array_filter($dersler, fn($d) => $d['durum'] === 'aktif');
$kaldirilanlar = array_filter($dersler, fn($d) => $d['durum'] !== 'aktif');

$sayfaBasligi = 'Hazır Dersler';
require __DIR__ . '/../cekirdek/ust.php';
?>

<div class="kart">
    <h2>Hazır listeye ders ekleyin</h2>
    <p class="metin-soluk">Bu liste bütün kurumlar için ortaktır. Kurum adminleri "Dersler" sayfasında buradan kullandıklarını seçer.</p>
    <form method="post" class="satir-form">
        <?= csrf_alani() ?>
        <input type="hidden" name="islem" value="ekle">
        <div class="form-grup">
            <label for="ad">Ders adı</label>
            <input type="text" id="ad" name="ad" maxlength="80" required>
        </div>
        <div class="form-grup">
            <label for="tur">Tür</label>
            <select id="tur" name="tur">
                <option value="akademik">Akademik</option>
                <option value="mesleki">Mesleki</option>
                <option value="dini">Dini</option>
            </select>
        </div>
        <div class="form-grup"><button type="submit" class="dugme">Ders ekle</button></div>
    </form>
</div>

<?php foreach (['akademik', 'mesleki', 'dini'] as $tur): ?>
    <?php $grup = array_filter($aktifler, fn($d) => $d['tur'] === $tur); if (!$grup) continue; ?>
    <div class="kart">
        <h2><?= tur_adi($tur) ?> dersler</h2>
        <div class="etiket-bulutu">
            <?php foreach ($grup as $d): ?>
                <form method="post" class="etiket"
                      data-onay="&quot;<?= e($d['ad']) ?>&quot; hazır listeden kaldırılsın mı?<?= $d['kurum_sayisi'] ? " Bu dersi seçen {$d['kurum_sayisi']} kurumun listesinden de düşer." : '' ?>">
                    <?= csrf_alani() ?><input type="hidden" name="islem" value="kaldir"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                    <span><?= e($d['ad']) ?> <small class="metin-soluk">(<?= (int) $d['kurum_sayisi'] ?> kurum)</small></span>
                    <button type="submit" class="etiket-sil" aria-label="<?= e($d['ad']) ?> dersini kaldır"><?= ikon('kapat') ?></button>
                </form>
            <?php endforeach; ?>
        </div>
    </div>
<?php endforeach; ?>

<?php if ($kaldirilanlar): ?>
<div class="kart">
    <h2>Kaldırılan hazır dersler</h2>
    <p class="metin-soluk">Geri alınırsa daha önce seçmiş kurumların listesinde tekrar görünür.</p>
    <?php foreach ($kaldirilanlar as $d): ?>
        <div class="liste-satiri">
            <span><?= e($d['ad']) ?> · <?= tur_adi($d['tur']) ?></span>
            <form method="post">
                <?= csrf_alani() ?><input type="hidden" name="islem" value="geri_al"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                <button type="submit" class="dugme dugme-ikincil dugme-kucuk">Geri al</button>
            </form>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
