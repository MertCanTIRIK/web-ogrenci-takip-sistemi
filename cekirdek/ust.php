<?php
// =====================================================================
// SAYFA ÜSTÜ (panel düzeni)
// Kullanım (bir sayfanın içinde):
//     $sayfaBasligi = 'Sınıflar';
//     require __DIR__ . '/../cekirdek/ust.php';
//     ... sayfanın içeriği ...
//     require __DIR__ . '/../cekirdek/alt.php';
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }

$k = giris_gerekli();                               // Panel sayfaları giriş ister
$menu = require __DIR__ . '/menu.php';
$suankiSayfa = $_SERVER['SCRIPT_NAME'] ?? '';
$menuDar = ($_COOKIE['ots_menu'] ?? '') === 'dar';  // Masaüstünde menü daraltılmış mı (çerezde hatırlanır)
$mod = sayfa_modu();
// Oturum güvenliği: her açılan sayfaya sırayla numara (sayfa kapanınca nabiz.php bu numarayla
// "en son sayfa mı kapandı?" diye bakar). data-sayfa ve data-oturum-sn uygulama.js içindir.
$_SESSION['sayfa_no'] = (int) ($_SESSION['sayfa_no'] ?? 0) + 1;

// Süper admin: içine girdiği kurum (yoksa menüde sadece Ana Sayfa, Kurumlar, Arşiv görünür)
$superAdmin = $k['rol'] === 'super_admin';
$seciliKurum = $superAdmin && kurum_id() ? satir("SELECT id, ad FROM kurumlar WHERE id = ?", [kurum_id()]) : null;
if ($superAdmin && !$seciliKurum) {
    $menu = array_values(array_filter($menu, fn($m) => $m[1] === 'panel.php' || $m[3] === []));
}
?>
<!doctype html>
<html lang="tr" data-kok="<?= e(url()) ?>" data-tema="<?= sayfa_temasi() ?>"<?= $mod ? ' data-mod="' . e($mod) . '"' : '' ?><?= $menuDar ? ' class="menu-dar"' : '' ?>
      data-sayfa="<?= (int) $_SESSION['sayfa_no'] ?>" data-oturum-sn="<?= (int) ayar('oturum_suresi_dk') * 60 ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf" content="<?= csrf_anahtari() ?>">
    <title><?= e(($sayfaBasligi ?? 'Panel') . ' - ' . ayar('site_adi')) ?></title>
    <link rel="stylesheet" href="<?= url('varliklar/stil.css?v=27') ?>">
    <!-- tema.js KÜÇÜK ve sayfa çizilmeden önce çalışır: mod seçilmemişse cihazın ayarına bakar (beyaz parlama olmasın diye) -->
    <script src="<?= url('varliklar/tema.js?v=1') ?>"></script>
    <script src="<?= url('varliklar/uygulama.js?v=11') ?>" defer></script>
</head>
<body>

<!-- ============ SOL MENÜ ============ -->
<aside class="yan-menu" id="yanMenu">
    <div class="yan-menu-ust">
        <a href="<?= url('panel.php') ?>" class="logo">
            <span class="logo-isaret">ÖT</span>
            <span class="logo-yazi"><?= e(ayar('site_adi')) ?></span>
        </a>
        <!-- Telefonda menüyü kapatma düğmesi -->
        <button type="button" class="ikon-dugme sadece-mobil" data-menu-kapat aria-label="Menüyü kapat"><?= ikon('kapat') ?></button>
    </div>

    <nav class="yan-menu-liste" aria-label="Ana menü">
        <?php foreach ($menu as [$baslik, $adres, $ikonAdi, $roller]): ?>
            <?php if (!rol_mu($roller)) continue;   // Yetkisi olmayan madde hiç gösterilmez ?>
            <a href="<?= url($adres) ?>"
               class="menu-madde<?= str_ends_with($suankiSayfa, $adres) ? ' aktif' : '' ?>"
               title="<?= e($baslik) ?>">
                <?= ikon($ikonAdi) ?><span><?= e($baslik) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="yan-menu-alt">
        <a href="<?= url('sayfalar/hesap_ayarlari.php') ?>" class="menu-madde" title="Hesap Ayarları">
            <?= ikon('ayar') ?><span>Hesap Ayarları</span>
        </a>
        <a href="<?= url('cikis.php?a=' . csrf_anahtari()) ?>" class="menu-madde" title="Çıkış">
            <?= ikon('cikis') ?><span>Çıkış</span>
        </a>
        <!-- Masaüstünde menüyü daralt / genişlet -->
        <button type="button" class="menu-madde daralt-dugmesi sadece-masaustu" data-menu-daralt title="Menüyü daralt">
            <?= ikon('daralt') ?><span>Menüyü daralt</span>
        </button>
    </div>
</aside>

<!-- Telefonda menü açıkken arkadaki karartma; tıklanınca menü kapanır -->
<div class="menu-karartma" data-menu-kapat></div>

<!-- ============ ANA ALAN ============ -->
<div class="ana-alan">
    <header class="ust-cubuk">
        <button type="button" class="ikon-dugme sadece-mobil" data-menu-ac aria-label="Menüyü aç"><?= ikon('menu') ?></button>
        <h1 class="sayfa-basligi"><?= e($sayfaBasligi ?? 'Panel') ?></h1>

        <div class="ust-cubuk-sag">
            <!-- Açık / koyu mod düğmesi. Seçim hesaba kaydedilir -->
            <button type="button" class="ikon-dugme" data-mod-degistir aria-label="Açık / koyu mod">
                <span class="mod-ikon-ay"><?= ikon('ay') ?></span>
                <span class="mod-ikon-gunes"><?= ikon('gunes') ?></span>
            </button>
            <div class="kullanici-kutusu">
                <span class="kullanici-adi"><?= e(trim(($k['ad'] ?? '') . ' ' . ($k['soyad'] ?? ''))) ?></span>
                <span class="rol-etiketi"><?= e(rol_adi($k['rol'])) ?></span>
            </div>
        </div>
    </header>

    <?php if (gorunum_aktif()): ?>
    <div class="ust-serit ust-serit-uyari">
        <span><b><?= e(trim(($k['ad'] ?? '') . ' ' . ($k['soyad'] ?? ''))) ?></b> (<?= e(rol_adi($k['rol'])) ?>) olarak görüntülüyorsunuz.</span>
        <form method="post" action="<?= url('sayfalar/gorunum.php') ?>"><?= csrf_alani() ?><input type="hidden" name="islem" value="b">
            <button type="submit" class="dugme dugme-kucuk">Kendi hesabıma dön</button></form>
    </div>
    <?php endif; ?>

    <?php if ($seciliKurum): ?>
    <!-- Süper admin bir kurumun içindeyken: hangi kurumda olduğunu gösteren şerit -->
    <div class="ust-serit">
        <span><b><?= e($seciliKurum['ad']) ?></b> kurumundasınız. Bu kurumda admin yetkileriyle işlem yapıyorsunuz.</span>
        <form method="post" action="<?= url('sayfalar/kurumlar.php') ?>"><?= csrf_alani() ?><input type="hidden" name="islem" value="cik">
            <button type="submit" class="dugme dugme-ikincil dugme-kucuk">Kurumdan çık</button></form>
    </div>
    <?php endif; ?>

    <!-- Hareketsizlik uyarısı: oturum kapanmadan 1 dk önce görünür (uygulama.js) -->
    <div class="oturum-uyari" id="oturumUyari" role="alert" hidden>
        Bir süredir işlem yapmadınız. Güvenliğiniz için oturumunuz <b>1 dakika içinde</b> kapanacak.
        Devam etmek için sayfada herhangi bir yere dokunun.
    </div>

    <main class="icerik">
        <?= mesajlari_goster() ?>
