<?php
// =====================================================================
// E-POSTA DOĞRULAMA
// Kurum sahibi kayıttan sonra e-postasına gelen 6 haneli kodu buraya girer.
// Kod doğruysa hesap ve kurum aktif olur, doğrudan panele girilir.
// =====================================================================

require __DIR__ . '/cekirdek/baslat.php';

// Bu sayfaya sadece kayıt (veya doğrulanmamış giriş) sonrası gelinebilir
$kullaniciId = (int) ($_SESSION['dogrulama_id'] ?? 0);
$h = $kullaniciId ? satir("SELECT id, ad, eposta FROM kullanicilar WHERE id = ? AND durum = 'davet' AND rol = 'admin'", [$kullaniciId]) : null;
if (!$h) {
    unset($_SESSION['dogrulama_id']);
    yonlendir('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();

    if (post('islem') === 'tekrar') {
        // ---------- KODU TEKRAR GÖNDER (dakikada en fazla 1 kez) ----------
        $sonKod = deger("SELECT TIMESTAMPDIFF(SECOND, MAX(olusturma), NOW()) FROM eposta_baglantilari
                          WHERE kullanici_id = ? AND tur = 'kayit_kodu'", [$h['id']]);
        if ($sonKod !== null && $sonKod < 60) {
            mesaj('Yeni kod istemeden önce ' . (60 - $sonKod) . ' saniye bekleyin.', 'uyari');
        } else {
            $kod = eposta_kodu_olustur($h['id'], 'kayit_kodu', 15, true);
            dogrulama_kodu_gonder($h['eposta'], $h['ad'], $kod);
            mesaj('Yeni kod e-postanıza gönderildi.', 'basari');
        }
        yonlendir('dogrula.php');
    }

    // ---------- KODU KONTROL ET ----------
    $kod = preg_replace('/\D/', '', post('kod'));
    $sonuc = eposta_kodu_kontrol($h['id'], 'kayit_kodu', $kod);

    if ($sonuc === 'tamam') {
        sorgu("UPDATE kullanicilar SET durum = 'aktif', son_giris = NOW() WHERE id = ?", [$h['id']]);
        unset($_SESSION['dogrulama_id']);
        oturumu_ac($h['id']);
        mesaj('Hoş geldiniz! Kurum kaydınız tamamlandı. İlk iş olarak sınıflarınızı oluşturabilirsiniz.', 'basari');
        yonlendir('panel.php');
    }

    $hataMetni = [
        'hatali'       => 'Kod hatalı. Lütfen tekrar deneyin.',
        'suresi_doldu' => 'Kodun süresi dolmuş. Yeni kod isteyin.',
        'cok_deneme'   => 'Çok fazla hatalı deneme yapıldı. Yeni kod isteyin.',
        'yok'          => 'Geçerli bir kod bulunamadı. Yeni kod isteyin.',
    ];
    mesaj($hataMetni[$sonuc] ?? 'Bir hata oluştu.', 'hata');
    yonlendir('dogrula.php');
}

// E-postanın bir kısmını gizleyerek göster: ali.veli@gmail.com -> al****@gmail.com
[$kisim, $alan] = explode('@', $h['eposta']);
$gizliEposta = mb_substr($kisim, 0, 2) . str_repeat('*', max(2, mb_strlen($kisim) - 2)) . '@' . $alan;

$sayfaBasligi = 'E-posta Doğrulama';
require __DIR__ . '/cekirdek/giris_ust.php';
?>
<h2>E-postanızı doğrulayın</h2>
<p class="alt-yazi"><b><?= e($gizliEposta) ?></b> adresine 6 haneli bir kod gönderdik.</p>

<form method="post" action="<?= url('dogrula.php') ?>" novalidate>
    <?= csrf_alani() ?>
    <div class="form-grup">
        <label for="kod">Doğrulama kodu</label>
        <input type="text" id="kod" name="kod" inputmode="numeric" maxlength="6" autocomplete="one-time-code" placeholder="000000" class="kod-kutusu" required autofocus>
    </div>
    <button type="submit" class="dugme dugme-tam">Doğrula</button>
</form>

<!-- Ayrı form: kodu tekrar gönder -->
<form method="post" action="<?= url('dogrula.php') ?>" class="giris-not">
    <?= csrf_alani() ?>
    <input type="hidden" name="islem" value="tekrar">
    Kod gelmedi mi? <button type="submit" class="baglanti-dugme">Kodu tekrar gönder</button>
</form>
<p class="giris-not">Spam / gereksiz klasörünü de kontrol edin.</p>
<?php require __DIR__ . '/cekirdek/giris_alt.php'; ?>
