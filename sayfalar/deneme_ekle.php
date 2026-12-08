<?php
// =====================================================================
// DENEME OLUŞTUR / DÜZENLE (sadece admin / yönetici / süper admin)
//  - Testli: her ders için soru sayısı (boş bırakılan ders denemeye girmez)
//  - Puanlı: dersler onay kutusuyla seçilir
//  - Sonuç girilmiş denemede dersler, soru sayıları, tip ve götürme KİLİTLİDİR
//    (yoksa girilmiş sonuçlar anlamsız hale gelir). Ad, tarih, sınıf eklemek serbesttir.
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';
require_once __DIR__ . '/../cekirdek/deneme.php';

$k = rol_gerekli(['admin', 'yonetici']);
$kid = kurum_gerekli();

$deneme = !empty($_GET['id']) ? deneme_getir((int) $_GET['id']) : null;     // Düzenleme mi?
$sonucVar = $deneme && deger("SELECT COUNT(*) FROM deneme_sonuclari WHERE deneme_id = ?", [$deneme['id']]) > 0;

$tumSiniflar = satirlar("SELECT id, ad FROM siniflar WHERE kurum_id = ? AND durum = 'aktif' ORDER BY CAST(ad AS UNSIGNED), ad", [$kid]);
$tumDersler = ders_listesi($kid);

// Formun başlangıç değerleri (düzenlemede mevcut deneme, yenide boş)
$f = [
    'ad'      => $deneme['ad'] ?? '',
    'tarih'   => $deneme['tarih'] ?? date('Y-m-d'),
    'tur'     => $deneme['tur'] ?? 'akademik',
    'tip'     => $deneme['tip'] ?? 'testli',
    'goturme' => (string) ($deneme['yanlis_goturme'] ?? '4'),
    'siniflar'=> $deneme ? array_map('intval', array_column(deneme_siniflari($deneme['id']), 'id')) : [],
    'soru'    => [],      // dersId => soru sayısı
];
if ($deneme) foreach (deneme_dersleri($deneme['id']) as $d) $f['soru'][(int) $d['ders_id']] = (int) $d['soru_sayisi'] ?: 1;
// Sonucu olan sınıflar denemeden çıkarılamaz
$kilitliSiniflar = $deneme ? array_map('intval', array_column(satirlar("SELECT DISTINCT sinif_id FROM deneme_sonuclari WHERE deneme_id = ?", [$deneme['id']]), 'sinif_id')) : [];

$hatalar = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $gecerliSinif = array_map('intval', array_column($tumSiniflar, 'id'));
    $gecerliDers  = array_map('intval', array_column($tumDersler, 'id'));

    $f['ad']    = post('ad');
    $f['tarih'] = post('tarih');
    // Sadece bu kurumun sınıfları kabul edilir; sonucu olan sınıflar her zaman kalır
    $f['siniflar'] = array_values(array_unique(array_merge(
        array_intersect(array_map('intval', (array) ($_POST['siniflar'] ?? [])), $gecerliSinif), $kilitliSiniflar)));

    if (!$sonucVar) {
        $f['tur']     = post('tur');
        $f['tip']     = post('tip');
        $f['goturme'] = post('goturme');
        $f['soru']    = [];
        if ($f['tip'] === 'puanli') {
            foreach ((array) ($_POST['puanli_ders'] ?? []) as $dersId) {
                if (in_array((int) $dersId, $gecerliDers, true)) $f['soru'][(int) $dersId] = 0;
            }
        } else {
            foreach ((array) ($_POST['soru'] ?? []) as $dersId => $sayi) {
                $sayi = trim((string) $sayi);
                if ($sayi === '' || !in_array((int) $dersId, $gecerliDers, true)) continue;
                if (!ctype_digit($sayi) || (int) $sayi < 1 || (int) $sayi > 200) { $hatalar[] = 'Soru sayıları 1 ile 200 arasında tam sayı olmalı.'; continue; }
                $f['soru'][(int) $dersId] = (int) $sayi;
            }
        }
    }

    // ---------------- KONTROLLER ----------------
    if (mb_strlen($f['ad']) < 2 || mb_strlen($f['ad']) > 150)                     $hatalar[] = 'Deneme adı 2-150 karakter olmalı.';
    $dt = DateTime::createFromFormat('Y-m-d', $f['tarih']);
    if (!$dt || $dt->format('Y-m-d') !== $f['tarih'])                             $hatalar[] = 'Geçerli bir tarih seçin.';
    if (!in_array($f['tur'], ['akademik', 'mesleki', 'dini'], true))            $hatalar[] = 'Deneme türü seçin.';
    if (!in_array($f['tip'], ['testli', 'puanli'], true))                       $hatalar[] = 'Deneme tipi seçin.';
    if (!in_array($f['goturme'], ['0', '3', '4'], true))                         $hatalar[] = 'Yanlış götürme seçimi geçersiz.';
    if (!$f['siniflar'])                                                          $hatalar[] = 'En az bir sınıf seçin.';
    if (!$f['soru'])                                                              $hatalar[] = $f['tip'] === 'puanli' ? 'En az bir ders seçin.' : 'En az bir dersin soru sayısını girin.';

    // ---------------- KAYDET ----------------
    if (!$hatalar) {
        db()->beginTransaction();
        if ($deneme) {
            sorgu("UPDATE denemeler SET ad = ?, tarih = ?, hafta = ?, tur = ?, tip = ?, yanlis_goturme = ? WHERE id = ?",
                  [$f['ad'], $f['tarih'], hafta_baslangic($f['tarih']), $f['tur'], $f['tip'], (int) $f['goturme'], $deneme['id']]);
            $denemeId = (int) $deneme['id'];
        } else {
            sorgu("INSERT INTO denemeler (kurum_id, ad, tur, tip, yanlis_goturme, tarih, hafta, olusturan_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?)",
                  [$kid, $f['ad'], $f['tur'], $f['tip'], (int) $f['goturme'], $f['tarih'], hafta_baslangic($f['tarih']), $k['id']]);
            $denemeId = son_id();
        }
        // Sınıflar: hepsini sil, seçilenleri yeniden ekle
        sorgu("DELETE FROM deneme_siniflari WHERE deneme_id = ?", [$denemeId]);
        foreach ($f['siniflar'] as $sid) sorgu("INSERT INTO deneme_siniflari (deneme_id, sinif_id) VALUES (?, ?)", [$denemeId, $sid]);
        // Dersler: sadece sonuç yoksa değiştirilebilir
        if (!$sonucVar) {
            sorgu("DELETE FROM deneme_dersleri WHERE deneme_id = ?", [$denemeId]);
            foreach ($f['soru'] as $dersId => $sayi) {
                sorgu("INSERT INTO deneme_dersleri (deneme_id, ders_id, soru_sayisi) VALUES (?, ?, ?)",
                      [$denemeId, $dersId, $f['tip'] === 'puanli' ? null : $sayi]);
            }
        }
        db()->commit();
        mesaj($deneme ? 'Deneme güncellendi.' : 'Deneme oluşturuldu. Şimdi sonuçları girebilirsiniz.', 'basari');
        yonlendir('sayfalar/deneme.php?id=' . $denemeId);
    }
}

$sayfaBasligi = $deneme ? 'Denemeyi Düzenle' : 'Yeni Deneme';
require __DIR__ . '/../cekirdek/ust.php';
?>

<form method="post" class="kart kart-dar" novalidate>
    <?= csrf_alani() ?>
    <h2><?= $deneme ? 'Denemeyi düzenle' : 'Yeni deneme' ?></h2>

    <?php if ($hatalar): ?>
        <div class="mesaj mesaj-hata" role="alert"><?php foreach (array_unique($hatalar) as $h): ?><div><?= e($h) ?></div><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if ($sonucVar): ?>
        <div class="mesaj mesaj-uyari">Bu denemeye sonuç girildiği için tip, dersler ve soru sayıları değiştirilemez.</div>
    <?php endif; ?>

    <div class="form-satir">
        <div class="form-grup">
            <label for="ad">Deneme adı</label>
            <input type="text" id="ad" name="ad" value="<?= e($f['ad']) ?>" maxlength="150" placeholder="TYT Deneme 3" required>
        </div>
        <div class="form-grup">
            <label for="tarih">Tarih</label>
            <input type="date" id="tarih" name="tarih" value="<?= e($f['tarih']) ?>" required>
        </div>
    </div>

    <div class="form-satir">
        <div class="form-grup">
            <label for="tur">Tür</label>
            <select id="tur" name="tur" <?= $sonucVar ? 'disabled' : '' ?>>
                <?php foreach (['akademik', 'mesleki', 'dini'] as $t): ?>
                    <option value="<?= $t ?>" <?= $f['tur'] === $t ? 'selected' : '' ?>><?= tur_adi($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-grup">
            <label for="tip">Tip</label>
            <select id="tip" name="tip" data-tip-secici <?= $sonucVar ? 'disabled' : '' ?>>
                <option value="testli" <?= $f['tip'] === 'testli' ? 'selected' : '' ?>>Testli (doğru / yanlış)</option>
                <option value="puanli" <?= $f['tip'] === 'puanli' ? 'selected' : '' ?>>Puanlı (0-100, sözlü vb.)</option>
            </select>
        </div>
        <div class="form-grup" data-tip-alan="testli">
            <label for="goturme">Yanlış götürme</label>
            <select id="goturme" name="goturme" <?= $sonucVar ? 'disabled' : '' ?>>
                <option value="4" <?= $f['goturme'] === '4' ? 'selected' : '' ?>>4 yanlış 1 doğruyu götürür</option>
                <option value="3" <?= $f['goturme'] === '3' ? 'selected' : '' ?>>3 yanlış 1 doğruyu götürür</option>
                <option value="0" <?= $f['goturme'] === '0' ? 'selected' : '' ?>>Yanlış doğruyu götürmez</option>
            </select>
        </div>
    </div>

    <!-- SINIFLAR -->
    <div class="form-grup">
        <label>Denemeye girecek sınıflar</label>
        <?php if (!$tumSiniflar): ?>
            <p class="metin-soluk">Önce bir sınıf oluşturun.</p>
        <?php else: ?>
        <fieldset class="ders-grubu">
            <legend>Sınıflar</legend>
            <?php foreach ($tumSiniflar as $s): $kilit = in_array((int) $s['id'], $kilitliSiniflar, true); ?>
                <label class="onay-kutusu">
                    <input type="checkbox" name="siniflar[]" value="<?= (int) $s['id'] ?>" <?= in_array((int) $s['id'], $f['siniflar'], true) ? 'checked' : '' ?> <?= $kilit ? 'disabled' : '' ?>>
                    <span><?= e($s['ad']) ?><?= $kilit ? ' <span class="metin-kucuk">(sonuç var)</span>' : '' ?></span>
                </label>
            <?php endforeach; ?>
        </fieldset>
        <?php endif; ?>
    </div>

    <!-- DERSLER -->
    <div class="form-grup">
        <label>Dersler</label>
        <span class="form-ipucu" data-tip-alan="testli">Denemedeki derslerin soru sayısını yazın. Boş bıraktığınız ders denemeye girmez.</span>
        <span class="form-ipucu" data-tip-alan="puanli">Puan verilecek dersleri işaretleyin.</span>
        <?php foreach (['akademik', 'mesleki', 'dini'] as $tur): ?>
            <?php if (!array_filter($tumDersler, fn($d) => $d['tur'] === $tur)) continue;   // Kurumda bu türde ders yoksa grubu gösterme ?>
            <fieldset class="ders-grubu ders-grubu-soru">
                <legend><?= tur_adi($tur) ?></legend>
                <?php foreach ($tumDersler as $d): if ($d['tur'] !== $tur) continue; $id = (int) $d['id']; $secili = isset($f['soru'][$id]); ?>
                    <div class="soru-satiri">
                        <!-- Testli: soru sayısı -->
                        <label data-tip-alan="testli" class="soru-giris">
                            <span><?= e($d['ad']) ?></span>
                            <input type="number" name="soru[<?= $id ?>]" min="1" max="200" inputmode="numeric" placeholder="soru"
                                   value="<?= $secili && $f['tip'] === 'testli' ? (int) $f['soru'][$id] : '' ?>" <?= $sonucVar ? 'disabled' : '' ?>>
                        </label>
                        <!-- Puanlı: onay kutusu -->
                        <label data-tip-alan="puanli" class="onay-kutusu">
                            <input type="checkbox" name="puanli_ders[]" value="<?= $id ?>" <?= $secili ? 'checked' : '' ?> <?= $sonucVar ? 'disabled' : '' ?>>
                            <span><?= e($d['ad']) ?></span>
                        </label>
                    </div>
                <?php endforeach; ?>
            </fieldset>
        <?php endforeach; ?>
    </div>

    <div class="dugme-grubu">
        <button type="submit" class="dugme"><?= $deneme ? 'Kaydet' : 'Denemeyi oluştur' ?></button>
        <a href="<?= url($deneme ? 'sayfalar/deneme.php?id=' . $deneme['id'] : 'sayfalar/denemeler.php') ?>" class="dugme dugme-ikincil">Vazgeç</a>
    </div>
</form>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
