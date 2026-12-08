<?php
// =====================================================================
// KURUM KAYDI
// Siteye SADECE kurum sahibi (okul müdürü vb.) buradan kayıt olur.
// Diğer bütün hesapları (öğretmen, öğrenci, veli...) admin oluşturur.
// Kayıttan sonra e-postaya 6 haneli doğrulama kodu gider.
// =====================================================================

require __DIR__ . '/cekirdek/baslat.php';

if (kullanici()) yonlendir('panel.php');

// Form alanları (hata olursa kullanıcının yazdıkları kaybolmasın diye saklanır)
$f = ['kurum_adi' => '', 'ad' => '', 'soyad' => '', 'dogum_tarihi' => '', 'telefon' => '', 'eposta' => ''];
$hatalar = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();

    foreach ($f as $alan => $_) $f[$alan] = post($alan);
    $f['eposta']  = mb_strtolower($f['eposta']);
    $f['telefon'] = preg_replace('/\D/', '', $f['telefon']);     // Sadece rakamlar
    $tc     = preg_replace('/\D/', '', post('tc'));
    $sifre  = $_POST['sifre']  ?? '';
    $sifre2 = $_POST['sifre2'] ?? '';

    // ---------------- KONTROLLER ----------------
    if (mb_strlen($f['kurum_adi']) < 2 || mb_strlen($f['kurum_adi']) > 150) $hatalar[] = 'Kurum adı 2-150 karakter olmalı.';
    if (mb_strlen($f['ad']) < 2 || mb_strlen($f['ad']) > 60)               $hatalar[] = 'Ad 2-60 karakter olmalı.';
    if (mb_strlen($f['soyad']) < 2 || mb_strlen($f['soyad']) > 60)         $hatalar[] = 'Soyad 2-60 karakter olmalı.';

    $dt = DateTime::createFromFormat('Y-m-d', $f['dogum_tarihi']);
    if (!$dt || $dt->format('Y-m-d') !== $f['dogum_tarihi'] || $dt > new DateTime('-18 years')) {
        $hatalar[] = 'Geçerli bir doğum tarihi girin (kurum sahibi 18 yaşından büyük olmalı).';
    }
    if (!preg_match('/^0?5[0-9]{9}$/', $f['telefon']))       $hatalar[] = 'Geçerli bir cep telefonu girin (5XX XXX XX XX).';
    if (!filter_var($f['eposta'], FILTER_VALIDATE_EMAIL))     $hatalar[] = 'Geçerli bir e-posta adresi girin.';
    if (!tc_gecerli($tc))                                      $hatalar[] = 'TC kimlik numarası geçersiz.';
    if (!sifre_gecerli($sifre))                                $hatalar[] = 'Şifre en az 8 karakter olmalı, harf ve rakam içermeli.';
    if ($sifre !== $sifre2)                                    $hatalar[] = 'Şifreler birbiriyle aynı değil.';
    if (empty($_POST['sozlesme']))                             $hatalar[] = 'Kayıt olmak için kullanıcı sözleşmesini onaylamanız gerekir.';

    // Bu e-posta başka bir hesapta kullanılıyor mu?
    if (!$hatalar && deger("SELECT COUNT(*) FROM kullanicilar WHERE aktif_eposta = ?", [$f['eposta']])) {
        $hatalar[] = 'Bu e-posta adresi zaten kullanılıyor. Daha önce kayıt olduysanız giriş ekranından giriş yapın.';
    }

    // ---------------- KAYIT ----------------
    if (!$hatalar) {
        try {
            db()->beginTransaction();       // İkisi birden kaydedilsin ya da hiçbiri (yarım kayıt olmasın)

            sorgu("INSERT INTO kurumlar (ad, telefon, eposta) VALUES (?, ?, ?)",
                  [$f['kurum_adi'], $f['telefon'], $f['eposta']]);
            $kurumId = son_id();

            sorgu("INSERT INTO kullanicilar
                     (kurum_id, rol, ad, soyad, dogum_tarihi, telefon, eposta, tc_sifreli, tc_hash, sifre_hash,
                      durum, sozlesme_onay_tarihi, sozlesme_surumu, sozlesme_ip)
                   VALUES (?, 'admin', ?, ?, ?, ?, ?, ?, ?, ?, 'davet', NOW(), ?, ?)",
                  [$kurumId, $f['ad'], $f['soyad'], $f['dogum_tarihi'], $f['telefon'], $f['eposta'],
                   tc_sifrele($tc), tc_hash($tc), password_hash($sifre, PASSWORD_DEFAULT),
                   ayar('sozlesme_surumu'), $_SERVER['REMOTE_ADDR'] ?? null]);
            $kullaniciId = son_id();

            db()->commit();
        } catch (PDOException $hata) {
            db()->rollBack();
            // 23000 = aynı anda aynı e-posta ile kayıt (çok nadir)
            if ($hata->getCode() == 23000) {
                $hatalar[] = 'Bu e-posta adresi zaten kullanılıyor.';
            } else {
                throw $hata;
            }
        }

        if (!$hatalar) {
            // 6 haneli kodu üret ve gönder (15 dakika geçerli)
            $kod = eposta_kodu_olustur($kullaniciId, 'kayit_kodu', 15, true);
            dogrulama_kodu_gonder($f['eposta'], $f['ad'], $kod);

            $_SESSION['dogrulama_id'] = $kullaniciId;
            mesaj('Kaydınız alındı. E-postanıza gönderilen 6 haneli kodu girin.', 'basari');
            yonlendir('dogrula.php');
        }
    }
}

$sayfaBasligi = 'Kurum Kaydı';
$genisKutu = true;
require __DIR__ . '/cekirdek/giris_ust.php';
?>
<h2>Kurum kaydı oluştur</h2>
<p class="alt-yazi">Kurumunuzu sisteme kaydedin. Öğretmen, öğrenci ve veli hesaplarını daha sonra panelinizden oluşturacaksınız.</p>

<?php if ($hatalar): ?>
    <div class="mesaj mesaj-hata" role="alert">
        <?php foreach ($hatalar as $h): ?><div><?= e($h) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<form method="post" action="<?= url('kayit.php') ?>" novalidate>
    <?= csrf_alani() ?>

    <div class="form-grup">
        <label for="kurum_adi">Eğitim kurumunun adı</label>
        <input type="text" id="kurum_adi" name="kurum_adi" value="<?= e($f['kurum_adi']) ?>" maxlength="150" placeholder="Atatürk Anadolu Lisesi" required>
    </div>

    <div class="form-satir">
        <div class="form-grup">
            <label for="ad">Ad</label>
            <input type="text" id="ad" name="ad" value="<?= e($f['ad']) ?>" maxlength="60" autocomplete="given-name" required>
        </div>
        <div class="form-grup">
            <label for="soyad">Soyad</label>
            <input type="text" id="soyad" name="soyad" value="<?= e($f['soyad']) ?>" maxlength="60" autocomplete="family-name" required>
        </div>
    </div>

    <div class="form-satir">
        <div class="form-grup">
            <label for="dogum_tarihi">Doğum tarihi</label>
            <input type="date" id="dogum_tarihi" name="dogum_tarihi" value="<?= e($f['dogum_tarihi']) ?>" required>
        </div>
        <div class="form-grup">
            <label for="telefon">Cep telefonu</label>
            <input type="tel" id="telefon" name="telefon" value="<?= e($f['telefon']) ?>" inputmode="numeric" maxlength="11" placeholder="5XX XXX XX XX" autocomplete="tel" required>
        </div>
    </div>

    <div class="form-satir">
        <div class="form-grup">
            <label for="eposta">E-posta</label>
            <input type="email" id="eposta" name="eposta" value="<?= e($f['eposta']) ?>" autocomplete="email" placeholder="ornek@eposta.com" required>
        </div>
        <div class="form-grup">
            <label for="tc">TC kimlik numarası</label>
            <input type="text" id="tc" name="tc" inputmode="numeric" maxlength="11" autocomplete="off" placeholder="11 haneli" required>
            <span class="form-ipucu">Giriş yaparken kullanılacak.</span>
        </div>
    </div>

    <div class="form-satir">
        <div class="form-grup">
            <label for="sifre">Şifre</label>
            <input type="password" id="sifre" name="sifre" autocomplete="new-password" required>
            <span class="form-ipucu">En az 8 karakter, harf ve rakam.</span>
        </div>
        <div class="form-grup">
            <label for="sifre2">Şifre (tekrar)</label>
            <input type="password" id="sifre2" name="sifre2" autocomplete="new-password" required>
        </div>
    </div>

    <div class="form-grup">
        <label class="onay-kutusu">
            <input type="checkbox" name="sozlesme" value="1">
            <span><a href="<?= url('sozlesme.php#sozlesme') ?>" target="_blank" rel="noopener">Kullanıcı Sözleşmesi</a>'ni okudum ve kabul ediyorum;
                <a href="<?= url('sozlesme.php#kvkk') ?>" target="_blank" rel="noopener">KVKK Aydınlatma Metni</a>'ni okudum.</span>
        </label>
        <span class="form-ipucu">Önemli: Proje sahibi, sistemdeki bütün bilgi ve verileri görebilir, düzenleyebilir, silebilir ve ekleyebilir.</span>
    </div>

    <button type="submit" class="dugme dugme-tam">Kaydı oluştur</button>
</form>

<p class="giris-not">Zaten hesabınız var mı? <a href="<?= url('index.php') ?>">Giriş yap</a></p>
<?php require __DIR__ . '/cekirdek/giris_alt.php'; ?>
