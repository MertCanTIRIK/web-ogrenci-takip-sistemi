<?php
// =====================================================================
// HESAP AYARLARI (her rol)
// - Tema seçimi (6 tema) ve açık/koyu mod: hesaba kaydedilir
// - Şifre değiştirme (eski şifre + yeni şifre iki kez)
// - Hesap bilgileri özeti
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = giris_gerekli();
$hatalar = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if (gorunum_aktif()) yonlendir('sayfalar/hesap_ayarlari.php');

    // ---------------- TEMA ----------------
    if (post('islem') === 'tema') {
        $tema = (int) post('tema');
        if (isset(tema_listesi()[$tema])) {
            sorgu("UPDATE kullanicilar SET tema = ? WHERE id = ?", [$tema, $k['id']]);
            mesaj('"' . tema_listesi()[$tema] . '" teması seçildi.', 'basari');
        }
        yonlendir('sayfalar/hesap_ayarlari.php');
    }

    // ---------------- ŞİFRE DEĞİŞTİR ----------------
    if (post('islem') === 'sifre') {
        $eski = $_POST['eski_sifre'] ?? ''; $yeni = $_POST['yeni_sifre'] ?? ''; $yeni2 = $_POST['yeni_sifre2'] ?? '';
        $mevcutHash = deger("SELECT sifre_hash FROM kullanicilar WHERE id = ?", [$k['id']]);

        if (!password_verify($eski, (string) $mevcutHash)) $hatalar[] = 'Mevcut şifreniz hatalı.';
        if (!sifre_gecerli($yeni))                          $hatalar[] = 'Yeni şifre en az 8 karakter olmalı, harf ve rakam içermeli.';
        if ($yeni !== $yeni2)                               $hatalar[] = 'Yeni şifreler birbiriyle aynı değil.';
        if ($eski !== '' && $eski === $yeni)                $hatalar[] = 'Yeni şifre eskisiyle aynı olamaz.';

        if (!$hatalar) {
            $yeniHash = password_hash($yeni, PASSWORD_DEFAULT);
            sorgu("UPDATE kullanicilar SET sifre_hash = ? WHERE id = ?", [$yeniHash, $k['id']]);
            // Bu oturum açık kalsın (iz güncellenir), DİĞER cihazlardaki oturumlar kapanır
            $_SESSION['sifre_izi'] = sifre_izi($yeniHash);
            session_regenerate_id(true);
            mesaj('Şifreniz değiştirildi. Diğer cihazlardaki oturumlarınız kapatıldı.', 'basari');
            yonlendir('sayfalar/hesap_ayarlari.php');
        }
    }
}

$bilgi = satir("SELECT u.ad, u.soyad, u.eposta, u.telefon, u.dogum_tarihi, u.rol, u.son_giris, ku.ad AS kurum
                  FROM kullanicilar u LEFT JOIN kurumlar ku ON ku.id = u.kurum_id WHERE u.id = ?", [$k['id']]);

$sayfaBasligi = 'Hesap Ayarları';
require __DIR__ . '/../cekirdek/ust.php';
?>

<!-- ================= TEMA ================= -->
<div class="kart">
    <h2>Tema</h2>
    <p class="metin-soluk">Seçtiğiniz tema hesabınıza kaydedilir; hangi cihazdan girerseniz girin aynı görünür. Açık / koyu mod için sağ üstteki düğmeyi kullanın.</p>
    <div class="tema-izgara">
        <?php foreach (tema_listesi() as $no => $ad): ?>
            <form method="post">
                <?= csrf_alani() ?>
                <input type="hidden" name="islem" value="tema">
                <input type="hidden" name="tema" value="<?= $no ?>">
                <button type="submit" class="tema-karti<?= (int) $k['tema'] === $no ? ' secili' : '' ?>" aria-pressed="<?= (int) $k['tema'] === $no ? 'true' : 'false' ?>">
                    <!-- Küçük önizleme: menü rengi + ana renk -->
                    <span class="tema-onizleme tema-onizleme-<?= $no ?>"><span></span><span></span></span>
                    <span class="tema-adi"><?= e($ad) ?></span>
                    <?php if ((int) $k['tema'] === $no): ?><span class="rozet">Seçili</span><?php endif; ?>
                </button>
            </form>
        <?php endforeach; ?>
    </div>
</div>

<div class="iki-sutun">
    <!-- ================= ŞİFRE ================= -->
    <div class="kart">
        <h2>Şifre değiştir</h2>
        <?php if ($hatalar): ?>
            <div class="mesaj mesaj-hata" role="alert"><?php foreach ($hatalar as $h): ?><div><?= e($h) ?></div><?php endforeach; ?></div>
        <?php endif; ?>
        <form method="post" novalidate>
            <?= csrf_alani() ?>
            <input type="hidden" name="islem" value="sifre">
            <div class="form-grup"><label for="eski_sifre">Mevcut şifre</label><input type="password" id="eski_sifre" name="eski_sifre" autocomplete="current-password" required></div>
            <div class="form-grup">
                <label for="yeni_sifre">Yeni şifre</label><input type="password" id="yeni_sifre" name="yeni_sifre" autocomplete="new-password" required>
                <span class="form-ipucu">En az 8 karakter, harf ve rakam.</span>
            </div>
            <div class="form-grup"><label for="yeni_sifre2">Yeni şifre (tekrar)</label><input type="password" id="yeni_sifre2" name="yeni_sifre2" autocomplete="new-password" required></div>
            <button type="submit" class="dugme">Şifreyi değiştir</button>
        </form>
    </div>

    <!-- ================= BİLGİLER ================= -->
    <div class="kart">
        <h2>Bilgilerim</h2>
        <dl class="bilgi-listesi">
            <dt>Ad soyad</dt><dd><?= e(trim($bilgi['ad'] . ' ' . $bilgi['soyad'])) ?></dd>
            <dt>Hesap türü</dt><dd><?= e(rol_adi($bilgi['rol'])) ?></dd>
            <?php if ($bilgi['kurum']): ?><dt>Kurum</dt><dd><?= e($bilgi['kurum']) ?></dd><?php endif; ?>
            <dt>E-posta</dt><dd><?= e($bilgi['eposta']) ?></dd>
            <dt>Telefon</dt><dd><?= e($bilgi['telefon'] ?: '-') ?></dd>
            <dt>Doğum tarihi</dt><dd><?= tarih_tr($bilgi['dogum_tarihi']) ?></dd>
            <dt>Son giriş</dt><dd><?= tarih_tr($bilgi['son_giris'], true) ?></dd>
        </dl>
        <p class="metin-soluk">Bilgilerinizde değişiklik için kurum yöneticinize başvurun.</p>
    </div>
</div>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
