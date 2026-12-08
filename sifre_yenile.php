<?php
// =====================================================================
// ŞİFRE YENİLEME
// Admin / yönetici "Şifre bağlantısı gönder" deyince kişiye giden bağlantı
// buraya gelir. 1 saat geçerlidir ve bir kez kullanılabilir.
// Şifre değişince kişinin bütün cihazlardaki oturumları kapanır.
// =====================================================================

require __DIR__ . '/cekirdek/baslat.php';

$anahtar = (string) ($_GET['t'] ?? $_POST['t'] ?? '');
$kisi = baglanti_bul($anahtar, 'sifre_yenileme');
$hatalar = [];

if ($kisi && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    $sifre = $_POST['sifre'] ?? ''; $sifre2 = $_POST['sifre2'] ?? '';

    if (!sifre_gecerli($sifre)) $hatalar[] = 'Şifre en az 8 karakter olmalı, harf ve rakam içermeli.';
    if ($sifre !== $sifre2)     $hatalar[] = 'Şifreler birbiriyle aynı değil.';

    if (!$hatalar) {
        db()->beginTransaction();
        // Yeni şifre + kilit sıfırlama. Şifre özeti değiştiği için eski oturumlar otomatik kapanır.
        sorgu("UPDATE kullanicilar SET sifre_hash = ?, hatali_giris = 0, kilit_bitis = NULL WHERE id = ?",
              [password_hash($sifre, PASSWORD_DEFAULT), $kisi['id']]);
        sorgu("UPDATE eposta_baglantilari SET kullanildi = NOW() WHERE id = ?", [$kisi['baglanti_id']]);
        db()->commit();

        // Bu tarayıcıda başka bir hesap açıksa onu da kapat, temiz başlasın
        oturumu_kapat();
        mesaj('Şifreniz değiştirildi. Yeni şifrenizle giriş yapabilirsiniz.', 'basari');
        yonlendir('index.php');
    }
}

$sayfaBasligi = 'Şifre Yenile';
require __DIR__ . '/cekirdek/giris_ust.php';
?>

<?php if (!$kisi): ?>
    <h2>Bağlantı geçersiz</h2>
    <p class="alt-yazi">Bu bağlantının süresi dolmuş (1 saat), daha önce kullanılmış ya da hatalı. Kurumunuzdan yeni bir bağlantı göndermesini isteyin.</p>
    <a href="<?= url('index.php') ?>" class="dugme dugme-tam">Giriş ekranına git</a>
<?php else: ?>
    <h2>Yeni şifre belirleyin</h2>
    <p class="alt-yazi"><?= e($kisi['eposta']) ?></p>

    <?php if ($hatalar): ?>
        <div class="mesaj mesaj-hata" role="alert"><?php foreach ($hatalar as $h): ?><div><?= e($h) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <form method="post" action="<?= url('sifre_yenile.php') ?>" novalidate>
        <?= csrf_alani() ?>
        <input type="hidden" name="t" value="<?= e($anahtar) ?>">
        <div class="form-grup">
            <label for="sifre">Yeni şifre</label>
            <input type="password" id="sifre" name="sifre" autocomplete="new-password" required>
            <span class="form-ipucu">En az 8 karakter, harf ve rakam.</span>
        </div>
        <div class="form-grup">
            <label for="sifre2">Yeni şifre (tekrar)</label>
            <input type="password" id="sifre2" name="sifre2" autocomplete="new-password" required>
        </div>
        <button type="submit" class="dugme dugme-tam">Şifremi değiştir</button>
    </form>
<?php endif; ?>

<?php require __DIR__ . '/cekirdek/giris_alt.php'; ?>
