<?php
// =====================================================================
// HESAP TAMAMLAMA
// Admin / yönetici hesap açınca kişiye giden e-postadaki bağlantı buraya gelir.
// Kişi bilgilerini doldurur, şifresini belirler, sözleşmeyi onaylar.
// Bağlantı 48 saat geçerlidir ve bir kez kullanılabilir.
// Öğretmen (ve yönetici) burada girdiği dersleri de seçer: seçenekler kurumun
// ders listesinden gelir (admin "Dersler" sayfasında belirler); admin hesabı
// açarken işaretlediği dersler seçili gelir. Admin sonradan değiştirebilir.
// Veli burada çocuğunun TC'si + doğum tarihini yazar (en fazla 2 çocuk; fazlasını
// admin veli hesabından bağlar):
//  - Çocuk hesabını açmışsa ve ikisi de tutuyorsa -> hemen eşleşir
//  - Çocuk hesabını açmış ama doğum tarihi tutmuyorsa -> hata (yanlış bilgi);
//    başkasının çocuğunu tahminle eklemeyi önlemek için 5 hatalı denemede bağlantı kapanır
//  - Çocuk henüz hesabını açmamışsa -> veli hesabı açılır, eşleşme BEKLEMEYE alınır;
//    çocuk 7 gün içinde hesabını açınca otomatik eşleşir, açmazsa veli hesabı arşive gider
//    (cekirdek/kurum.php: bekleyen_eslesmeleri_bagla, bekleyen_velileri_temizle)
// Öğrenci burada hesabını tamamlayınca, onu bekleyen veliler otomatik eşleşir.
// =====================================================================

require __DIR__ . '/cekirdek/baslat.php';

$anahtar = (string) ($_GET['t'] ?? $_POST['t'] ?? '');
$kisi = baglanti_bul($anahtar, 'hesap_olusturma');
$f = ['ad' => '', 'soyad' => '', 'dogum_tarihi' => '', 'telefon' => ''];
$hatalar = [];

// Ders seçimi sadece öğretmen ve yönetici hesaplarında var
$dersSecimi = $kisi && in_array($kisi['rol'], ['ogretmen', 'yonetici'], true);
$dersler = $dersSecimi ? ders_listesi((int) $kisi['kurum_id']) : [];
$seciliDersler = $dersSecimi
    ? array_map('intval', array_column(satirlar("SELECT ders_id FROM ogretmen_dersleri WHERE ogretmen_id = ?", [$kisi['id']]), 'ders_id'))
    : [];

// Veli: çocuk bilgileri (2 satır; ilki zorunlu, ikincisi isteğe bağlı)
$veliMi = $kisi && $kisi['rol'] === 'veli';
$cocukTc = ['', '']; $cocukDogum = ['', ''];
// Admin daha önce bir çocuk bağladıysa (eski düzen) çocuk yazmak zorunlu değildir
$bagliCocuklar = $veliMi ? satirlar("SELECT u.ad, u.soyad, u.eposta FROM veli_ogrenci vo JOIN kullanicilar u ON u.id = vo.ogrenci_id
                                      WHERE vo.veli_id = ? AND u.durum <> 'arsiv'", [$kisi['id']]) : [];
$bulunanCocuklar = [];          // Eşleşen öğrenci numaraları
$bekleyenCocuklar = [];         // Henüz hesabını açmamış çocuklar: [tc_hash, dogum_tarihi]

if ($kisi && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();

    foreach ($f as $alan => $_) $f[$alan] = post($alan);
    // Seçilen dersler: sadece kurumun ders listesindekiler kabul edilir
    if ($dersSecimi) {
        $seciliDersler = array_values(array_intersect(array_map('intval', (array) ($_POST['dersler'] ?? [])),
                                                      array_map('intval', array_column($dersler, 'id'))));
    }
    $f['telefon'] = preg_replace('/\D/', '', $f['telefon']);
    $sifre = $_POST['sifre'] ?? ''; $sifre2 = $_POST['sifre2'] ?? '';

    if (mb_strlen($f['ad']) < 2 || mb_strlen($f['ad']) > 60)       $hatalar[] = 'Ad 2-60 karakter olmalı.';
    if (mb_strlen($f['soyad']) < 2 || mb_strlen($f['soyad']) > 60) $hatalar[] = 'Soyad 2-60 karakter olmalı.';
    $dt = DateTime::createFromFormat('Y-m-d', $f['dogum_tarihi']);
    if (!$dt || $dt->format('Y-m-d') !== $f['dogum_tarihi'] || $dt > new DateTime()) $hatalar[] = 'Geçerli bir doğum tarihi girin.';
    if ($f['telefon'] !== '' && !preg_match('/^0?5[0-9]{9}$/', $f['telefon'])) $hatalar[] = 'Geçerli bir cep telefonu girin.';
    if (!sifre_gecerli($sifre))                                    $hatalar[] = 'Şifre en az 8 karakter olmalı, harf ve rakam içermeli.';
    if ($sifre !== $sifre2)                                        $hatalar[] = 'Şifreler birbiriyle aynı değil.';
    // Öğretmen en az bir ders seçmeli (kurumun listesi boşsa seçemez, o zaman zorlanmaz)
    if ($kisi['rol'] === 'ogretmen' && $dersler && !$seciliDersler) $hatalar[] = 'Girdiğiniz en az bir dersi seçin.';
    if (empty($_POST['sozlesme']))                                 $hatalar[] = 'Hesabınızı açmak için kullanıcı sözleşmesini onaylamanız gerekir.';

    // ---------------- VELİ: ÇOCUK EŞLEŞTİRME ----------------
    if ($veliMi) {
        $tutmadi = false;           // Yazılan bilgilerle öğrenci bulunamadı mı? (deneme sayılır)
        foreach ([0, 1] as $i) {
            $cocukTc[$i]    = preg_replace('/\D/', '', (string) ($_POST['cocuk_tc'][$i] ?? ''));
            $cocukDogum[$i] = (string) ($_POST['cocuk_dogum'][$i] ?? '');
            $no = $i + 1;
            if ($cocukTc[$i] === '' && $cocukDogum[$i] === '') {
                // Boş satır: sadece 1. çocuk zorunlu (zaten bağlı çocuğu yoksa)
                if ($i === 0 && !$bagliCocuklar) $hatalar[] = 'Çocuğunuzun TC kimlik numarasını ve doğum tarihini yazın.';
                continue;
            }
            if (!tc_gecerli($cocukTc[$i]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $cocukDogum[$i])) {
                $hatalar[] = "{$no}. çocuk: TC kimlik numarasını ve doğum tarihini eksiksiz yazın.";
                continue;
            }
            // Aynı kurumda, TC'si VE doğum tarihi tutan öğrenci
            $ogrenciId = deger("SELECT id FROM kullanicilar
                                 WHERE kurum_id = ? AND rol = 'ogrenci' AND durum <> 'arsiv' AND tc_hash = ? AND dogum_tarihi = ?",
                               [$kisi['kurum_id'], tc_hash($cocukTc[$i]), $cocukDogum[$i]]);
            // Bu TC ile hesabını AÇMIŞ (aktif) öğrenci var mı?
            $aktifVar = deger("SELECT COUNT(*) FROM kullanicilar
                                WHERE kurum_id = ? AND rol = 'ogrenci' AND durum = 'aktif' AND tc_hash = ?",
                              [$kisi['kurum_id'], tc_hash($cocukTc[$i])]);
            if ($ogrenciId) {
                $bulunanCocuklar[] = (int) $ogrenciId;                          // 1) Tuttu: hemen eşleşir
            } elseif ($aktifVar) {
                // 2) Çocuk hesabını açmış ama doğum tarihi tutmuyor: yanlış bilgi
                $hatalar[] = "{$no}. çocuk: Bu TC kimlik numarası ve doğum tarihi kurumdaki kayıtla eşleşmedi. Bilgileri kontrol edin.";
                $tutmadi = true;
            } else {
                // 3) Çocuk henüz hesabını açmamış: beklemeye al (açınca otomatik eşleşir)
                $bekleyenCocuklar[] = [tc_hash($cocukTc[$i]), $cocukDogum[$i]];
            }
        }
        // Hatalı deneme sayacı: 5. hatada bağlantı kapanır, kurumdan yeni bağlantı istenir
        if ($tutmadi) {
            sorgu("UPDATE eposta_baglantilari SET deneme_sayisi = deneme_sayisi + 1 WHERE id = ?", [$kisi['baglanti_id']]);
            if (deger("SELECT deneme_sayisi FROM eposta_baglantilari WHERE id = ?", [$kisi['baglanti_id']]) >= 5) {
                sorgu("UPDATE eposta_baglantilari SET kullanildi = NOW() WHERE id = ?", [$kisi['baglanti_id']]);
                mesaj('Çok fazla hatalı deneme yapıldığı için bağlantı kapatıldı. Kurumunuzdan yeni bağlantı isteyin.', 'hata');
                yonlendir('index.php');
            }
        }
    }

    if (!$hatalar) {
        db()->beginTransaction();
        sorgu("UPDATE kullanicilar
                  SET ad = ?, soyad = ?, dogum_tarihi = ?, telefon = NULLIF(?, ''), sifre_hash = ?, durum = 'aktif',
                      sozlesme_onay_tarihi = NOW(), sozlesme_surumu = ?, sozlesme_ip = ?
                WHERE id = ? AND durum = 'davet'",
              [$f['ad'], $f['soyad'], $f['dogum_tarihi'], $f['telefon'], password_hash($sifre, PASSWORD_DEFAULT),
               ayar('sozlesme_surumu'), $_SERVER['REMOTE_ADDR'] ?? null, $kisi['id']]);
        // Dersler: önceki seçimi (admin'in işaretledikleri) sil, kişinin son seçimini kaydet
        if ($dersSecimi) {
            sorgu("DELETE FROM ogretmen_dersleri WHERE ogretmen_id = ?", [$kisi['id']]);
            foreach ($seciliDersler as $dersId) sorgu("INSERT INTO ogretmen_dersleri (ogretmen_id, ders_id) VALUES (?, ?)", [$kisi['id'], $dersId]);
        }
        // Veli: bulunan çocuklarla eşleştir, hesabını açmamış çocukları beklemeye al
        foreach ($bulunanCocuklar as $ogrenciId) {
            sorgu("INSERT IGNORE INTO veli_ogrenci (veli_id, ogrenci_id) VALUES (?, ?)", [$kisi['id'], $ogrenciId]);
        }
        foreach ($bekleyenCocuklar as [$tcOzeti, $dogum]) {
            sorgu("INSERT IGNORE INTO bekleyen_eslesmeler (veli_id, kurum_id, tc_hash, dogum_tarihi) VALUES (?, ?, ?, ?)",
                  [$kisi['id'], $kisi['kurum_id'], $tcOzeti, $dogum]);
        }
        // Öğrenci: hesabını açmasını bekleyen velisi varsa şimdi eşleşir
        if ($kisi['rol'] === 'ogrenci') bekleyen_eslesmeleri_bagla((int) $kisi['id']);
        sorgu("UPDATE eposta_baglantilari SET kullanildi = NOW() WHERE id = ?", [$kisi['baglanti_id']]);   // Bağlantı bir daha kullanılamaz
        db()->commit();

        mesaj('Hesabınız hazır. E-posta, TC kimlik numarası ve şifrenizle giriş yapabilirsiniz.', 'basari');
        // Veli: çocuğu henüz hesabını açmadıysa son uyarı
        if ($bekleyenCocuklar) {
            $sonGun = date('d.m.Y', strtotime('+' . VELI_BEKLEME_GUN . ' days'));
            mesaj($bulunanCocuklar || $bagliCocuklar
                ? "Çocuğunuzun biri henüz kendi hesabını açmamış. Hesabını açtığında otomatik olarak sizinle eşleşecek."
                : "Uyarı: Çocuğunuz henüz kendi hesabını açmamış. Çocuğunuz {$sonGun} tarihine kadar (" . VELI_BEKLEME_GUN . " gün içinde) "
                  . 'hesabını açmazsa hesabınız silinecektir. Hesabını açtığında otomatik olarak sizinle eşleşecek.', 'uyari');
        }
        yonlendir('index.php');
    }
}

$sayfaBasligi = 'Hesabını Tamamla';
$genisKutu = true;
require __DIR__ . '/cekirdek/giris_ust.php';
?>

<?php if (!$kisi): ?>
    <h2>Bağlantı geçersiz</h2>
    <p class="alt-yazi">Bu bağlantının süresi dolmuş, daha önce kullanılmış ya da hatalı. Kurumunuzdan yeni bir bağlantı göndermesini isteyin.</p>
    <a href="<?= url('index.php') ?>" class="dugme dugme-tam">Giriş ekranına git</a>
<?php else: ?>
    <h2>Hesabınızı tamamlayın</h2>
    <p class="alt-yazi"><b><?= e(rol_adi($kisi['rol'])) ?></b> hesabınız için bilgilerinizi doldurun ve şifrenizi belirleyin.</p>

    <?php if ($hatalar): ?>
        <div class="mesaj mesaj-hata" role="alert"><?php foreach ($hatalar as $h): ?><div><?= e($h) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <form method="post" action="<?= url('hesap_tamamla.php') ?>" novalidate>
        <?= csrf_alani() ?>
        <input type="hidden" name="t" value="<?= e($anahtar) ?>">

        <div class="form-grup">
            <label>E-posta</label>
            <input type="email" value="<?= e($kisi['eposta']) ?>" disabled>
        </div>
        <div class="form-satir">
            <div class="form-grup"><label for="ad">Ad</label><input type="text" id="ad" name="ad" value="<?= e($f['ad']) ?>" maxlength="60" autocomplete="given-name" required></div>
            <div class="form-grup"><label for="soyad">Soyad</label><input type="text" id="soyad" name="soyad" value="<?= e($f['soyad']) ?>" maxlength="60" autocomplete="family-name" required></div>
        </div>
        <div class="form-satir">
            <div class="form-grup"><label for="dogum_tarihi">Doğum tarihi</label><input type="date" id="dogum_tarihi" name="dogum_tarihi" value="<?= e($f['dogum_tarihi']) ?>" required></div>
            <div class="form-grup"><label for="telefon">Cep telefonu (isteğe bağlı)</label><input type="tel" id="telefon" name="telefon" value="<?= e($f['telefon']) ?>" inputmode="numeric" maxlength="11" autocomplete="tel"></div>
        </div>
        <div class="form-satir">
            <div class="form-grup">
                <label for="sifre">Şifre</label>
                <input type="password" id="sifre" name="sifre" autocomplete="new-password" required>
                <span class="form-ipucu">En az 8 karakter, harf ve rakam.</span>
            </div>
            <div class="form-grup"><label for="sifre2">Şifre (tekrar)</label><input type="password" id="sifre2" name="sifre2" autocomplete="new-password" required></div>
        </div>

        <?php if ($veliMi): ?>
        <!-- Veli: çocuğunun TC + doğum tarihi (ikisi de tutarsa eşleşir) -->
        <div class="form-grup">
            <label>Çocuğunuzun bilgileri</label>
            <?php if ($bagliCocuklar): ?>
                <span class="form-ipucu">Hesabınıza bağlı: <b><?= e(implode(', ', array_map('kisi_adi', $bagliCocuklar))) ?></b>. Başka çocuğunuz varsa aşağıya yazabilirsiniz.</span>
            <?php endif; ?>
            <?php foreach ([0, 1] as $i): ?>
                <fieldset class="ders-grubu cocuk-grubu">
                    <legend><?= $i + 1 ?>. çocuk<?= $i === 1 || $bagliCocuklar ? ' (varsa)' : '' ?></legend>
                    <div class="form-satir">
                        <div class="form-grup">
                            <label for="cocuk_tc_<?= $i ?>">TC kimlik numarası</label>
                            <input type="text" id="cocuk_tc_<?= $i ?>" name="cocuk_tc[]" value="<?= e($cocukTc[$i]) ?>" inputmode="numeric" maxlength="11" autocomplete="off">
                        </div>
                        <div class="form-grup">
                            <label for="cocuk_dogum_<?= $i ?>">Doğum tarihi</label>
                            <input type="date" id="cocuk_dogum_<?= $i ?>" name="cocuk_dogum[]" value="<?= e($cocukDogum[$i]) ?>">
                        </div>
                    </div>
                </fieldset>
            <?php endforeach; ?>
            <span class="form-ipucu">TC ve doğum tarihi kurumdaki kayıtla tutarsa hesabınız çocuğunuzla otomatik eşleşir.
                Çocuğunuz henüz kendi hesabını açmadıysa, açtığı anda eşleşirsiniz (<?= VELI_BEKLEME_GUN ?> gün içinde açması gerekir).
                Daha fazla çocuğunuz varsa kurumunuz ekleyebilir.</span>
        </div>
        <?php endif; ?>

        <?php if ($dersSecimi): ?>
        <!-- Öğretmen / yönetici: girdiği dersler (kurumun ders listesinden) -->
        <div class="form-grup">
            <label>Girdiğiniz dersler<?= $kisi['rol'] === 'yonetici' ? ' (varsa)' : '' ?></label>
            <?= ders_secim_kutulari($dersler, $seciliDersler) ?>
            <span class="form-ipucu">Listede dersiniz yoksa kurumunuzdan eklemesini isteyin; dersleriniz sonradan kurum tarafından değiştirilebilir.</span>
        </div>
        <?php endif; ?>

        <div class="form-grup">
            <label class="onay-kutusu">
                <input type="checkbox" name="sozlesme" value="1">
                <span><a href="<?= url('sozlesme.php#sozlesme') ?>" target="_blank" rel="noopener">Kullanıcı Sözleşmesi</a>'ni okudum ve kabul ediyorum;
                    <a href="<?= url('sozlesme.php#kvkk') ?>" target="_blank" rel="noopener">KVKK Aydınlatma Metni</a>'ni okudum.</span>
            </label>
            <span class="form-ipucu">Önemli: Proje sahibi, sistemdeki bütün bilgi ve verileri görebilir, düzenleyebilir, silebilir ve ekleyebilir.</span>
        </div>

        <button type="submit" class="dugme dugme-tam">Hesabımı oluştur</button>
    </form>
    <p class="giris-not">Giriş yaparken e-posta, TC kimlik numarası ve bu şifreyi kullanacaksınız.</p>
<?php endif; ?>

<?php require __DIR__ . '/cekirdek/giris_alt.php'; ?>
