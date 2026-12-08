<?php
// =====================================================================
// ANA SAYFA (PANEL)
// Giriş yapınca açılan ilk sayfa. Her rol kendine göre özet görür.
// =====================================================================

require __DIR__ . '/cekirdek/baslat.php';

$k = giris_gerekli();
$rol = $k['rol'];

// ---------------- ROLE GÖRE ÖZET SAYILAR ----------------
$ozet = [];   // [ etiket => sayı ]

$superAdminKurumsuz = $rol === 'super_admin' && !kurum_id();

if ($superAdminKurumsuz) {
    // Süper admin (henüz bir kuruma girmedi): bütün platform
    $ozet = [
        'Kurum'     => deger("SELECT COUNT(*) FROM kurumlar WHERE durum = 'aktif'"),
        'Kullanıcı' => deger("SELECT COUNT(*) FROM kullanicilar WHERE durum = 'aktif' AND rol <> 'super_admin'"),
        'Öğrenci'   => deger("SELECT COUNT(*) FROM kullanicilar WHERE durum = 'aktif' AND rol = 'ogrenci'"),
        'Arşivdeki hesap' => deger("SELECT COUNT(*) FROM kullanicilar WHERE durum = 'arsiv'"),
    ];
    $sonKurumlar = satirlar("SELECT id, ad, olusturma FROM kurumlar WHERE durum = 'aktif' ORDER BY olusturma DESC LIMIT 5");

} elseif (in_array($rol, ['admin', 'yonetici', 'super_admin'], true)) {
    // Admin / yönetici (veya bir kuruma girmiş süper admin): SADECE o kurum
    // Admin / yönetici: SADECE kendi kurumu (kurum_id oturumdan gelir)
    $kid = kurum_id();
    $kisiSay = fn(string $r) => deger("SELECT COUNT(*) FROM kullanicilar WHERE kurum_id = ? AND rol = ? AND durum <> 'arsiv'", [$kid, $r]);
    $ozet = [
        'Sınıf'    => deger("SELECT COUNT(*) FROM siniflar WHERE kurum_id = ? AND durum = 'aktif'", [$kid]),
        'Öğretmen' => $kisiSay('ogretmen'),
        'Öğrenci'  => $kisiSay('ogrenci'),
        'Veli'     => $kisiSay('veli'),
    ];

} elseif ($rol === 'muhasebeci') {
    // Muhasebeci: kurumun borç özeti (sadece muhasebe ayrı paneldeyse; değilse aşağıda bilgi kartı çıkar)
    if (muhasebe_ayri()) {
        $kid = (int) $k['kurum_id'];
        // Öğrenci başına kalan borç = aktif planların (yıllık + devreden) toplamı - aktif ödemeler
        $borclar = satirlar("SELECT p.ogrenci_id,
                                    SUM(p.yillik_tutar + p.devreden_tutar
                                        - (SELECT COALESCE(SUM(o.tutar), 0) FROM odemeler o WHERE o.plan_id = p.id AND o.durum = 'aktif')) AS kalan
                               FROM ucret_planlari p JOIN kullanicilar u ON u.id = p.ogrenci_id AND u.durum <> 'arsiv'
                              WHERE p.kurum_id = ? AND p.durum = 'aktif'
                              GROUP BY p.ogrenci_id", [$kid]);
        $ozet = [
            'Öğrenci'               => deger("SELECT COUNT(*) FROM kullanicilar WHERE kurum_id = ? AND rol = 'ogrenci' AND durum <> 'arsiv'", [$kid]),
            'Ücret planı olan'      => count($borclar),
            'Borcu olan öğrenci'    => count(array_filter($borclar, fn($b) => (float) $b['kalan'] > 0)),
        ];
        $toplamAlacak = array_sum(array_map(fn($b) => max(0, (float) $b['kalan']), $borclar));
    }

} elseif ($rol === 'ogretmen') {
    $ozet = [
        'Sınıfım' => deger("SELECT COUNT(DISTINCT so.sinif_id) FROM sinif_ogretmenleri so
                             JOIN siniflar s ON s.id = so.sinif_id AND s.durum = 'aktif'
                            WHERE so.ogretmen_id = ?", [$k['id']]),
    ];

} elseif ($rol === 'veli') {
    $ozet = ['Öğrencim' => deger("SELECT COUNT(*) FROM veli_ogrenci vo
                                   JOIN kullanicilar o ON o.id = vo.ogrenci_id AND o.durum = 'aktif'
                                  WHERE vo.veli_id = ?", [$k['id']])];
    // Hesabını henüz açmamış çocuk(lar): uyarı gösterilecek
    $veliBekleyen = veli_bekleyenleri((int) $k['id']);

} elseif ($rol === 'ogrenci') {
    $ozet = ['Sınıfım' => deger("SELECT COUNT(*) FROM sinif_ogrencileri so
                                  JOIN siniflar s ON s.id = so.sinif_id AND s.durum = 'aktif'
                                 WHERE so.ogrenci_id = ?", [$k['id']])];
}

// Kurum adı (süper admin için içine girdiği kurum)
$kurumAdi = kurum_id() ? deger("SELECT ad FROM kurumlar WHERE id = ?", [kurum_id()]) : null;

// Veli, öğrenci ve öğretmen için bu haftanın son 3 duyurusu (görme kuralı cekirdek/duyuru.php'de)
$sonDuyurular = [];
if (in_array($rol, ['veli', 'ogrenci', 'ogretmen'], true)) {
    require_once __DIR__ . '/cekirdek/duyuru.php';
    $sonDuyurular = gorunen_duyurular($k, (int) $k['kurum_id'], hafta_baslangic(), 3);
}

$sayfaBasligi = 'Ana Sayfa';
require __DIR__ . '/cekirdek/ust.php';
?>

<div class="kart">
    <h2>Hoş geldiniz, <?= e($k['ad']) ?></h2>
    <p class="metin-soluk"><?= $kurumAdi ? e($kurumAdi) . ' · ' : '' ?><?= e(rol_adi($rol)) ?> paneli</p>
</div>

<?php if (!empty($veliBekleyen)): ?>
    <!-- Veli: çocuğu henüz hesabını açmadı (bkz. hesap_tamamla.php, cekirdek/kurum.php) -->
    <div class="mesaj mesaj-uyari" role="alert">
        <?php if (($ozet['Öğrencim'] ?? 0) == 0): ?>
            Çocuğunuz henüz kendi hesabını açmadı. <b><?= tarih_tr($veliBekleyen[0]['son_gun']) ?></b> tarihine kadar açmazsa
            hesabınız silinecektir. Çocuğunuz hesabını açtığında otomatik olarak sizinle eşleşecek.
        <?php else: ?>
            Çocuklarınızdan biri henüz kendi hesabını açmadı. Hesabını açtığında otomatik olarak sizinle eşleşecek.
        <?php endif; ?>
    </div>
<?php endif; ?>

<div class="ozet-izgara">
    <?php foreach ($ozet as $etiket => $sayi): ?>
        <div class="ozet-kutu">
            <div class="etiket"><?= e($etiket) ?></div>
            <div class="sayi"><?= (int) $sayi ?></div>
        </div>
    <?php endforeach; ?>
</div>

<?php if ($superAdminKurumsuz): ?>
    <!-- Süper admin: kurum seçmeden önce -->
    <div class="kart">
        <div class="kart-baslik">
            <h2>Son kayıt olan kurumlar</h2>
            <a href="<?= url('sayfalar/kurumlar.php') ?>" class="dugme">Bütün kurumlar</a>
        </div>
        <p class="metin-soluk">Bir kurumun sınıflarını, hesaplarını, muhasebesini görmek ve işlem yapmak için Kurumlar sayfasından "Kuruma gir" deyin.</p>
        <?php foreach ($sonKurumlar as $ku): ?>
            <div class="liste-satiri"><span><b><?= e($ku['ad']) ?></b> · <?= tarih_tr($ku['olusturma']) ?></span></div>
        <?php endforeach; ?>
        <?php if (!$sonKurumlar): ?><p class="bos-durum">Henüz kurum yok.</p><?php endif; ?>
    </div>
<?php endif; ?>

<?php if (in_array($rol, ['veli', 'ogrenci', 'ogretmen'], true)): ?>
    <!-- Bu haftanın son duyuruları -->
    <div class="kart">
        <div class="kart-baslik">
            <h2>Bu haftanın duyuruları</h2>
            <a href="<?= url('sayfalar/duyurular.php') ?>" class="dugme dugme-ikincil dugme-kucuk">Tüm duyurular</a>
        </div>
        <?php if (!$sonDuyurular): ?><p class="metin-soluk">Bu hafta henüz duyuru yok.</p><?php endif; ?>
        <?php foreach ($sonDuyurular as $d): ?>
            <article class="duyuru duyuru-kisa">
                <h3><?= e($d['baslik']) ?></h3>
                <div class="duyuru-bilgi"><span class="rozet"><?= $d['sinif_id'] ? e($d['sinif_adi']) . ' sınıfı' : 'Tüm kurum' ?></span>
                    <span class="metin-kucuk"><?= tarih_tr($d['olusturma'], true) ?></span></div>
                <p class="duyuru-metin"><?= nl2br(e(mb_strimwidth($d['metin'], 0, 220, '…'))) ?></p>
            </article>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if ($rol === 'muhasebeci'): ?>
    <!-- Muhasebeci: muhasebeye hızlı geçiş (muhasebe ayrı değilse erişimi yok) -->
    <div class="kart">
        <?php if (muhasebe_ayri()): ?>
            <div class="kart-baslik">
                <h2>Toplam kalan alacak: <?= para($toplamAlacak) ?></h2>
                <a href="<?= url('sayfalar/muhasebe.php') ?>" class="dugme">Muhasebeye git</a>
            </div>
            <p class="metin-soluk">Ücret planı açmak, ödeme girmek ve PDF almak için Muhasebe sayfasını kullanın.</p>
        <?php else: ?>
            <h2>Muhasebe şu anda kapalı</h2>
            <p class="metin-soluk">Kurumunuz muhasebeyi ayrı panelde yönetmiyor. Erişim için kurum yöneticinize (admin) başvurun.</p>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($rol === 'admin' && ($ozet['Sınıf'] ?? 0) == 0): ?>
    <!-- Yeni kurum: hiç sınıf yoksa başlangıç adımlarını göster -->
    <div class="kart">
        <h2>Başlangıç adımları</h2>
        <ol class="adim-listesi">
            <li><b>Kurumunuzda okutulan dersleri seçin</b> (hazır listeden veya kendiniz yazarak). <a href="<?= url('sayfalar/dersler.php') ?>">Ders Seçenekleri</a></li>
            <li><b>Sınıflarınızı oluşturun</b> (9-A, Seviye 1 gibi). <a href="<?= url('sayfalar/siniflar.php') ?>">Sınıflar</a></li>
            <li><b>Öğretmen, öğrenci ve veli hesaplarını açın.</b> Kişilere e-postayla kayıt bağlantısı gider.</li>
            <li><b>Öğretmenleri sınıflara ve derslere atayın.</b></li>
            <li><b>Günlük ders sayısını ayarlayın</b> (yoklama için). <a href="<?= url('sayfalar/kurum_ayarlari.php') ?>">Kurum Ayarları</a></li>
        </ol>
    </div>
<?php endif; ?>

<?php require __DIR__ . '/cekirdek/alt.php'; ?>
