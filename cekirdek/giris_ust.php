<?php
// =====================================================================
// GİRİŞ DÜZENİ - ÜST
// Giriş yapılmadan açılan sayfaların (giriş, kurum kaydı, doğrulama,
// sözleşme) ortak düzeni. Her zaman tema 1 (Okyanus mavisi).
// Kullanım:
//     $sayfaBasligi = 'Giriş';
//     $genisKutu = true;   // (isteğe bağlı) kayıt formu gibi geniş formlar için
//     $metinSayfasi = true;// (isteğe bağlı) uzun metin (sözleşme): sol tanıtım paneli yok, metin ortada kart içinde
//     require __DIR__ . '/cekirdek/giris_ust.php';
//     ... form ...
//     require __DIR__ . '/cekirdek/giris_alt.php';
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }

$mod = sayfa_modu();   // Açık/koyu seçimi çerezden okunur
// Giriş yapmış biri bu düzende sayfa açtıysa (sözleşme sayfası) oturum güvenliği burada da çalışsın
// (sayfa numarası + nabız; ayrıntı: cekirdek/ust.php ve sayfalar/nabiz.php)
$girisli = kullanici();
if ($girisli) $_SESSION['sayfa_no'] = (int) ($_SESSION['sayfa_no'] ?? 0) + 1;
?>
<!doctype html>
<html lang="tr" data-kok="<?= e(url()) ?>" data-tema="1"<?= $mod ? ' data-mod="' . e($mod) . '"' : '' ?><?= $girisli ? ' data-sayfa="' . (int) $_SESSION['sayfa_no'] . '" data-oturum-sn="' . (int) ayar('oturum_suresi_dk') * 60 . '"' : '' ?>>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <?php if ($girisli): ?><meta name="csrf" content="<?= csrf_anahtari() ?>"><?php endif; ?>
    <title><?= e(($sayfaBasligi ?? 'Giriş') . ' - ' . ayar('site_adi')) ?></title>
    <link rel="stylesheet" href="<?= url('varliklar/stil.css?v=27') ?>">
    <script src="<?= url('varliklar/tema.js?v=1') ?>"></script>
    <script src="<?= url('varliklar/uygulama.js?v=11') ?>" defer></script>
</head>
<body>
<div class="giris-sayfa<?= !empty($metinSayfasi) ? ' giris-sayfa-metin' : '' ?>">

    <?php if (empty($metinSayfasi)): ?>
    <!-- SOL: Tanıtım bölümü (telefonda gizlenir; metin sayfalarında hiç yok) -->
    <section class="giris-tanitim">
        <a href="<?= url('index.php') ?>" class="logo">
            <span class="logo-isaret">ÖT</span>
            <span class="logo-yazi"><?= e(ayar('site_adi')) ?></span>
        </a>
        <div>
            <h1>Öğrencilerinizi tek ekrandan takip edin.</h1>
            <p>Haftalık değerlendirme, yoklama, deneme sonuçları ve muhasebe; öğretmen, veli ve öğrenci için ayrı panellerde.</p>
            <ul>
                <li>Haftalık 0-100 değerlendirme ve öğretmen notları</li>
                <li>Ders bazlı yoklama ve deneme sonuçları</li>
                <li>Taksitli ücret takibi ve PDF raporlar</li>
            </ul>
        </div>
        <!-- Alt bilgi: proje sahibi + telif + sözleşme bağlantısı -->
        <small>Proje sahibi: <b>Mert Can Tırık</b><br>
            &copy; <?= date('Y') ?> <?= e(ayar('site_adi')) ?> · <a href="<?= url('sozlesme.php') ?>">Kullanıcı Sözleşmesi ve KVKK</a></small>
    </section>
    <?php endif; ?>

    <!-- SAĞ: Form alanı -->
    <section class="giris-form-alani">
        <!-- Açık / koyu mod düğmesi (seçim tarayıcıda hatırlanır) -->
        <button type="button" class="ikon-dugme giris-mod-dugmesi" data-mod-degistir aria-label="Açık / koyu mod">
            <span class="mod-ikon-ay"><?= ikon('ay') ?></span>
            <span class="mod-ikon-gunes"><?= ikon('gunes') ?></span>
        </button>

        <div class="giris-kutu<?= !empty($metinSayfasi) ? ' metin-kutu' : (!empty($genisKutu) ? ' giris-kutu-genis' : '') ?>">
            <!-- Telefonda (ve metin sayfalarında) tanıtım bölümü olmadığı için logo burada gösterilir -->
            <a href="<?= url('index.php') ?>" class="logo giris-mobil-logo">
                <span class="logo-isaret">ÖT</span>
                <span class="logo-yazi"><?= e(ayar('site_adi')) ?></span>
            </a>
            <?= mesajlari_goster() ?>
