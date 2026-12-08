<?php
// =====================================================================
// KURUM AYARLARI (sadece admin ve süper admin)
// Kurum adı, telefonu, günlük ders sayısı (yoklama bu sayıya göre alınır)
// ve "muhasebe ayrı panelde" seçeneği.
// Yönetici bu sayfayı AÇAMAZ.
//
// Muhasebe ayrı panelde:
//   Kapalı (varsayılan): muhasebeyi admin + yönetici yönetir.
//   Açık             : kuruma MUHASEBECİ hesabı açılabilir; muhasebeyi admin + muhasebeci
//                      yönetir, yönetici muhasebeyi hiç görmez. (Kural: cekirdek/kurum.php)
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = rol_gerekli(['admin']);
$kid = kurum_gerekli();
$kurum = satir("SELECT * FROM kurumlar WHERE id = ?", [$kid]);
$hatalar = [];

// Aktif muhasebeci hesabı sayısı (seçenek kapatılırken uyarı için)
$muhasebeciSayisi = (int) deger("SELECT COUNT(*) FROM kullanicilar WHERE kurum_id = ? AND rol = 'muhasebeci' AND durum <> 'arsiv'", [$kid]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $ad = post('ad');
    $telefon = preg_replace('/\D/', '', post('telefon'));
    $dersSayisi = (int) post('gunluk_ders_sayisi');
    $muhasebeAyri = !empty($_POST['muhasebe_ayri']) ? 1 : 0;

    if (mb_strlen($ad) < 2 || mb_strlen($ad) > 150)               $hatalar[] = 'Kurum adı 2-150 karakter olmalı.';
    if ($telefon !== '' && !preg_match('/^0?[0-9]{10}$/', $telefon)) $hatalar[] = 'Geçerli bir telefon girin.';
    if ($dersSayisi < 1 || $dersSayisi > 16)                       $hatalar[] = 'Günlük ders sayısı 1 ile 16 arasında olmalı.';

    if (!$hatalar) {
        sorgu("UPDATE kurumlar SET ad = ?, telefon = NULLIF(?, ''), gunluk_ders_sayisi = ?, muhasebe_ayri = ? WHERE id = ?",
              [$ad, $telefon, $dersSayisi, $muhasebeAyri, $kid]);
        // Seçenek değiştiyse kayıt altına al (para işini kimin yönettiği önemli bir değişiklik)
        if ($muhasebeAyri !== (int) $kurum['muhasebe_ayri']) {
            islem_kaydet('muhasebe_ayari', $muhasebeAyri ? 'Muhasebe ayrı panele alındı (muhasebeci)' : 'Muhasebe tekrar admin + yöneticiye verildi');
        }
        mesaj('Kurum ayarları kaydedildi.', 'basari');
        if (!$muhasebeAyri && $muhasebeciSayisi) {
            mesaj("Muhasebe artık ayrı panelde değil: {$muhasebeciSayisi} muhasebeci hesabı muhasebeye erişemez. Gerekmiyorsa bu hesapları Hesaplar sayfasından silebilirsiniz.", 'uyari');
        }
        if ($muhasebeAyri && !(int) $kurum['muhasebe_ayri']) {
            mesaj('Muhasebeci hesabını Hesaplar → Yeni hesap → "Muhasebeci" seçerek açabilirsiniz.', 'bilgi');
        }
        yonlendir('sayfalar/kurum_ayarlari.php');
    }
    $kurum = array_merge($kurum, ['ad' => $ad, 'telefon' => $telefon, 'gunluk_ders_sayisi' => $dersSayisi, 'muhasebe_ayri' => $muhasebeAyri]);
}

$sayfaBasligi = 'Kurum Ayarları';
require __DIR__ . '/../cekirdek/ust.php';
?>

<div class="kart kart-dar">
    <h2>Kurum bilgileri</h2>
    <?php if ($hatalar): ?>
        <div class="mesaj mesaj-hata" role="alert"><?php foreach ($hatalar as $h): ?><div><?= e($h) ?></div><?php endforeach; ?></div>
    <?php endif; ?>
    <form method="post" novalidate>
        <?= csrf_alani() ?>
        <div class="form-grup"><label for="ad">Kurum adı</label><input type="text" id="ad" name="ad" value="<?= e($kurum['ad']) ?>" maxlength="150" required></div>
        <div class="form-grup"><label for="telefon">Telefon</label><input type="tel" id="telefon" name="telefon" value="<?= e($kurum['telefon']) ?>" inputmode="numeric" maxlength="11"></div>
        <div class="form-grup">
            <label for="gunluk_ders_sayisi">Günlük ders sayısı</label>
            <input type="number" id="gunluk_ders_sayisi" name="gunluk_ders_sayisi" value="<?= (int) $kurum['gunluk_ders_sayisi'] ?>" min="1" max="16" required>
            <span class="form-ipucu">Öğretmenler yoklama alırken 1'den bu sayıya kadar ders saati seçebilir.</span>
        </div>

        <!-- Muhasebe ayrı panelde: muhasebeci rolünü açar -->
        <div class="form-grup">
            <label class="onay-kutusu">
                <input type="checkbox" name="muhasebe_ayri" value="1" <?= (int) $kurum['muhasebe_ayri'] ? 'checked' : '' ?>>
                <span><b>Muhasebe ayrı panelde yönetilsin (muhasebeci)</b></span>
            </label>
            <span class="form-ipucu">Açıkken kurumunuza muhasebeci hesabı açabilirsiniz. Muhasebeyi siz ve muhasebeci yönetirsiniz;
                yöneticiler muhasebeyi göremez. Kapalıyken muhasebeyi siz ve yöneticiler yönetirsiniz.</span>
            <?php if ($muhasebeciSayisi): ?>
                <span class="form-ipucu">Kurumunuzda <?= $muhasebeciSayisi ?> muhasebeci hesabı var.</span>
            <?php endif; ?>
        </div>

        <button type="submit" class="dugme">Kaydet</button>
    </form>
</div>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
