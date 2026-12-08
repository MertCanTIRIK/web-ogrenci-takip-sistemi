<?php
// =====================================================================
// HESAP OLUŞTUR
// Admin / yönetici sadece TC ve e-posta girer. Kişiye davet bağlantısı
// gider; kişi bilgilerini ve şifresini kendisi doldurur.
//  - Veli: admin sadece velinin TC ve e-postasını girer. Veli e-postadaki bağlantıda
//    çocuğunun TC'si + doğum tarihini yazar, ikisi de tutarsa sistem eşleştirir
//    (hesap_tamamla.php). Admin, veli hesabının "Hesap" sayfasından da öğrenci bağlayabilir.
//  - Öğretmen: girdiği dersler seçilebilir (birden fazla olabilir). İsteğe bağlıdır;
//    boş bırakılırsa öğretmen e-postadaki bağlantıdan kendisi seçer (hesap_tamamla.php).
//    Seçenekler kurumun ders listesinden gelir (Dersler sayfası).
//  - Sınıfın içinden açılırsa (?sinif=5) öğrenci o sınıfa eklenir.
//  - Muhasebeci: sadece admin açar, sadece muhasebe ayrı paneldeyse.
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = rol_gerekli(['admin', 'yonetici']);
$kid = kurum_gerekli();

// Hangi hesap türlerini açabilir? (Yönetici, yönetici hesabı açamaz)
$izinliRoller = rol_mu(['admin']) ? ['ogrenci', 'veli', 'ogretmen', 'yonetici'] : ['ogrenci', 'veli', 'ogretmen'];
// Muhasebeci: SADECE admin açar ve sadece "muhasebe ayrı panelde" seçiliyse (Kurum Ayarları)
if (rol_mu(['admin']) && muhasebe_ayri()) $izinliRoller[] = 'muhasebeci';

// Sınıfın içinden mi gelindi?
$sinif = !empty($_GET['sinif']) ? sinif_getir((int) $_GET['sinif']) : null;
$dersler = ders_listesi($kid);

$f = ['rol' => $_GET['rol'] ?? 'ogrenci', 'eposta' => '', 'tc' => '', 'dersler' => []];
$hatalar = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();

    $f['rol']        = post('rol');
    $f['eposta']     = mb_strtolower(post('eposta'));
    $f['tc']         = preg_replace('/\D/', '', post('tc'));
    // Seçilen dersler: sadece bu kurumun kullanabileceği derslerden olanlar kabul edilir
    $gecerliDersIdleri = array_column($dersler, 'id');
    $f['dersler'] = array_values(array_intersect(array_map('intval', (array) ($_POST['dersler'] ?? [])), $gecerliDersIdleri));

    // ---------------- KONTROLLER ----------------
    if (!in_array($f['rol'], $izinliRoller, true))           $hatalar[] = 'Bu hesap türünü oluşturma yetkiniz yok.';
    if (!filter_var($f['eposta'], FILTER_VALIDATE_EMAIL))    $hatalar[] = 'Geçerli bir e-posta adresi girin.';
    if (!tc_gecerli($f['tc']))                                $hatalar[] = 'TC kimlik numarası geçersiz.';
    // Öğretmen açılıyor ama kurumun hiç dersi yok: öğretmen de seçemeyeceği için önce ders listesi gerekli
    if ($f['rol'] === 'ogretmen' && !$dersler)               $hatalar[] = 'Öğretmen hesabı açmadan önce "Dersler" sayfasından kurumunuzun derslerini ekleyin.';

    // Öğrenci: aynı TC ile bu kurumda başka öğrenci var mı?
    if (!$hatalar && $f['rol'] === 'ogrenci'
        && deger("SELECT COUNT(*) FROM kullanicilar WHERE kurum_id = ? AND rol = 'ogrenci' AND tc_hash = ? AND durum <> 'arsiv'", [$kid, tc_hash($f['tc'])])) {
        $hatalar[] = 'Bu TC kimlik numarasıyla kurumunuzda zaten bir öğrenci var.';
    }

    // E-posta başka bir hesapta kullanılıyor mu?
    if (!$hatalar) {
        $mevcut = satir("SELECT id, kurum_id, rol, tc_hash FROM kullanicilar WHERE aktif_eposta = ?", [$f['eposta']]);

        // ÖZEL DURUM: Bu veli zaten kayıtlı (ikinci çocuğu için tekrar ekleniyor):
        // yeni hesap açılmaz, veli hesabının sayfasına gidilir; oradan öğrenci bağlanır
        if ($mevcut && $f['rol'] === 'veli' && $mevcut['rol'] === 'veli'
            && (int) $mevcut['kurum_id'] === $kid && hash_equals((string) $mevcut['tc_hash'], tc_hash($f['tc']))) {
            mesaj('Bu veli zaten kayıtlı. İkinci çocuğunu bağlamak için "Öğrenciler" bölümüne çocuğun TC\'sini yazın.', 'uyari');
            yonlendir('sayfalar/hesap_duzenle.php?id=' . $mevcut['id']);
        }
        if ($mevcut) $hatalar[] = 'Bu e-posta adresi başka bir hesapta kullanılıyor.';
    }

    // ---------------- KAYIT ----------------
    if (!$hatalar) {
        db()->beginTransaction();

        sorgu("INSERT INTO kullanicilar (kurum_id, rol, eposta, tc_sifreli, tc_hash, durum, olusturan_id)
               VALUES (?, ?, ?, ?, ?, 'davet', ?)",
              [$kid, $f['rol'], $f['eposta'], tc_sifrele($f['tc']), tc_hash($f['tc']), $k['id']]);
        $yeniId = son_id();

        if ($f['rol'] === 'ogrenci' && $sinif) {
            sorgu("INSERT INTO sinif_ogrencileri (sinif_id, ogrenci_id) VALUES (?, ?)", [$sinif['id'], $yeniId]);
        }
        foreach ($f['dersler'] as $dersId) {
            if (in_array($f['rol'], ['ogretmen', 'yonetici'], true)) {
                sorgu("INSERT INTO ogretmen_dersleri (ogretmen_id, ders_id) VALUES (?, ?)", [$yeniId, $dersId]);
            }
        }
        db()->commit();

        // Davet e-postası
        $yeni = satir("SELECT id, kurum_id, rol, eposta FROM kullanicilar WHERE id = ?", [$yeniId]);
        $gitti = davet_gonder($yeni);
        mesaj(rol_adi($f['rol']) . ' hesabı oluşturuldu. '
              . ($gitti ? 'Bilgilerini doldurması için e-postasına bağlantı gönderildi.' : 'E-POSTA GÖNDERİLEMEDİ, hesap listesinden tekrar gönderin.'),
              $gitti ? 'basari' : 'uyari');
        yonlendir($sinif ? 'sayfalar/sinif.php?id=' . $sinif['id'] : 'sayfalar/hesaplar.php');
    }
}

$sayfaBasligi = 'Hesap Oluştur';
require __DIR__ . '/../cekirdek/ust.php';
?>

<div class="kart kart-dar">
    <h2>Yeni hesap<?= $sinif ? ' · ' . e($sinif['ad']) : '' ?></h2>
    <p class="metin-soluk">Sadece TC ve e-posta girin. Kişiye bir bağlantı gönderilecek; bilgilerini ve şifresini kendisi belirleyecek.</p>

    <?php if ($hatalar): ?>
        <div class="mesaj mesaj-hata" role="alert"><?php foreach ($hatalar as $h): ?><div><?= e($h) ?></div><?php endforeach; ?></div>
    <?php endif; ?>

    <form method="post" novalidate>
        <?= csrf_alani() ?>

        <div class="form-grup">
            <label for="rol">Hesap türü</label>
            <select id="rol" name="rol" data-rol-secici>
                <?php foreach ($izinliRoller as $r): ?>
                    <option value="<?= $r ?>" <?= $f['rol'] === $r ? 'selected' : '' ?>><?= rol_adi($r) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="form-satir">
            <div class="form-grup">
                <label for="tc">TC kimlik numarası</label>
                <input type="text" id="tc" name="tc" value="<?= e($f['tc']) ?>" inputmode="numeric" maxlength="11" autocomplete="off" required>
            </div>
            <div class="form-grup">
                <label for="eposta">E-posta</label>
                <input type="email" id="eposta" name="eposta" value="<?= e($f['eposta']) ?>" autocomplete="off" required>
            </div>
        </div>

        <!-- Sadece VELİ seçilince görünür -->
        <p class="form-ipucu" data-rol-alan="veli">Veli, e-postasına gelen bağlantıda çocuğunun TC kimlik numarası ve doğum tarihini yazar;
            ikisi de tutarsa sistem çocuğuyla otomatik eşleştirir. Öğrenci henüz hesabını açmadıysa, açtığı anda eşleşir;
            <?= VELI_BEKLEME_GUN ?> gün içinde açmazsa veli hesabı arşive alınır.</p>

        <!-- Sadece ÖĞRETMEN / YÖNETİCİ seçilince görünür -->
        <div class="form-grup" data-rol-alan="ogretmen yonetici">
            <label>Girdiği dersler (isteğe bağlı)</label>
            <?= ders_secim_kutulari($dersler, $f['dersler']) ?>
            <span class="form-ipucu">Boş bırakırsanız kişi e-postadaki bağlantıdan derslerini kendisi seçer; işaretledikleriniz orada seçili gelir.
                <?php if (rol_mu(['admin'])): ?>Listede olmayan ders için <a href="<?= url('sayfalar/dersler.php') ?>">Dersler</a> sayfasına gidin.<?php else: ?>Listede olmayan ders için kurum adminine başvurun.<?php endif; ?></span>
        </div>

        <?php if ($sinif): ?>
            <p class="form-ipucu" data-rol-alan="ogrenci">Öğrenci otomatik olarak <b><?= e($sinif['ad']) ?></b> sınıfına eklenecek.</p>
        <?php endif; ?>

        <div class="dugme-grubu">
            <button type="submit" class="dugme">Hesabı oluştur ve bağlantı gönder</button>
            <a href="<?= url($sinif ? 'sayfalar/sinif.php?id=' . $sinif['id'] : 'sayfalar/hesaplar.php') ?>" class="dugme dugme-ikincil">Vazgeç</a>
        </div>
    </form>
</div>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
