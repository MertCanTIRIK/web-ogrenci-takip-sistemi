<?php
// =====================================================================
// GİRİŞ EKRANI
// Her zaman sistemin ana teması (1 = Okyanus mavisi) ile açılır.
// Giriş: e-posta + TC + şifre. 5 hatalı denemede hesap 10 dakika kilitlenir.
// =====================================================================

require __DIR__ . '/cekirdek/baslat.php';

// Zaten giriş yapmışsa doğrudan panele gönder
if (kullanici()) yonlendir('panel.php');

$girilenEposta = '';   // Hatalı girişte e-posta kutusu boşalmasın diye

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();

    $eposta = mb_strtolower(post('eposta'));
    $tc     = preg_replace('/\D/', '', post('tc'));   // Sadece rakamları al
    $sifre  = $_POST['sifre'] ?? '';
    $girilenEposta = $eposta;

    if ($eposta === '' || $tc === '' || $sifre === '') {
        mesaj('Lütfen bütün alanları doldurun.', 'hata');
    } else {
        // Hesabı bul (aktif veya doğrulama bekleyen; arşivdeki hesaplar giriş yapamaz)
        $h = satir(
            "SELECT k.id, k.rol, k.durum, k.tc_hash, k.sifre_hash, k.hatali_giris, k.mod_tercihi,
                    k.kilit_bitis > NOW() AS kilitli,
                    CEIL(TIMESTAMPDIFF(SECOND, NOW(), k.kilit_bitis) / 60) AS kalan_dk,
                    ku.durum AS kurum_durum
               FROM kullanicilar k
               LEFT JOIN kurumlar ku ON ku.id = k.kurum_id
              WHERE k.aktif_eposta = ?",
            [$eposta]
        );

        // Hesap yoksa bile şifre kontrolü yapılır: cevap süresi aynı olsun,
        // saldırgan süreye bakarak "bu e-posta kayıtlı mı" anlayamasın.
        $kontrolHash = $h['sifre_hash'] ?? password_hash('sahte-sifre', PASSWORD_DEFAULT);
        $sifreDogru = password_verify($sifre, $kontrolHash);
        $tcDogru    = $h && $h['tc_hash'] && hash_equals($h['tc_hash'], tc_hash($tc));

        if ($h && $h['kilitli']) {
            // --- Hesap kilitli ---
            mesaj("Çok fazla hatalı deneme yapıldı. Hesap {$h['kalan_dk']} dakika sonra tekrar açılacak.", 'hata');

        } elseif (!$h || !$sifreDogru || !$tcDogru) {
            // --- Bilgiler hatalı: sayacı artır, sınıra gelince kilitle ---
            if ($h) {
                $yeniSayi = $h['hatali_giris'] + 1;
                if ($yeniSayi >= ayar('max_hatali_giris')) {
                    sorgu("UPDATE kullanicilar SET hatali_giris = 0, kilit_bitis = DATE_ADD(NOW(), INTERVAL ? MINUTE) WHERE id = ?",
                          [ayar('kilit_suresi_dk'), $h['id']]);
                    mesaj('Çok fazla hatalı deneme yapıldı. Hesap ' . ayar('kilit_suresi_dk') . ' dakika kilitlendi.', 'hata');
                } else {
                    sorgu("UPDATE kullanicilar SET hatali_giris = ? WHERE id = ?", [$yeniSayi, $h['id']]);
                    mesaj('E-posta, TC kimlik numarası veya şifre hatalı.', 'hata');
                }
            } else {
                mesaj('E-posta, TC kimlik numarası veya şifre hatalı.', 'hata');
            }

        } elseif ($h['kurum_durum'] === 'arsiv') {
            // --- Kurum kapatılmış ---
            mesaj('Kurumunuzun hesabı kapatılmıştır.', 'hata');

        } elseif ($h['durum'] === 'davet') {
            // --- Kurum sahibi kaydolmuş ama e-postasını doğrulamamış: yeni kod gönder ---
            $_SESSION['dogrulama_id'] = $h['id'];
            $kod = eposta_kodu_olustur($h['id'], 'kayit_kodu', 15, true);
            dogrulama_kodu_gonder($eposta, null, $kod);
            mesaj('E-postanız henüz doğrulanmamış. Yeni bir doğrulama kodu gönderildi.', 'bilgi');
            yonlendir('dogrula.php');

        } else {
            // --- GİRİŞ BAŞARILI ---
            // Hesap ilk kez giriş yapıyorsa, giriş ekranında seçilen açık/koyu modu hesaba aktar
            $cerezMod = in_array($_COOKIE['ots_mod'] ?? '', ['acik', 'koyu'], true) ? $_COOKIE['ots_mod'] : null;
            sorgu("UPDATE kullanicilar
                      SET hatali_giris = 0, kilit_bitis = NULL, son_giris = NOW(),
                          mod_tercihi = COALESCE(mod_tercihi, ?)
                    WHERE id = ?", [$cerezMod, $h['id']]);
            oturumu_ac($h['id']);
            yonlendir('panel.php');
        }
    }
}

$sayfaBasligi = 'Giriş';
require __DIR__ . '/cekirdek/giris_ust.php';
?>
<h2>Giriş yap</h2>
<p class="alt-yazi">Hesap bilgilerinizi girin.</p>

<form method="post" action="<?= url('index.php') ?>" novalidate>
    <?= csrf_alani() ?>

    <div class="form-grup">
        <label for="eposta">E-posta</label>
        <input type="email" id="eposta" name="eposta" value="<?= e($girilenEposta) ?>" autocomplete="username" placeholder="ornek@eposta.com" required>
    </div>

    <div class="form-grup">
        <label for="tc">TC kimlik numarası</label>
        <!-- inputmode="numeric": telefonda sadece rakam klavyesi açılır -->
        <input type="text" id="tc" name="tc" inputmode="numeric" maxlength="11" autocomplete="off" placeholder="11 haneli" required>
    </div>

    <div class="form-grup">
        <label for="sifre">Şifre</label>
        <input type="password" id="sifre" name="sifre" autocomplete="current-password" required>
    </div>

    <button type="submit" class="dugme dugme-tam">Giriş yap</button>
</form>

<p class="giris-not">Şifrenizi unuttuysanız kurum yöneticinize başvurun.</p>
<p class="giris-not">Kurumunuzu sisteme kaydetmek mi istiyorsunuz? <a href="<?= url('kayit.php') ?>">Kurum kaydı oluştur</a></p>
<?php require __DIR__ . '/cekirdek/giris_alt.php'; ?>
