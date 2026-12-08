<?php
// =====================================================================
// BAŞLAT
// Her sayfanın EN ÜSTÜNDE çağrılır:  require __DIR__ . '/cekirdek/baslat.php';
// Ayarları, veritabanını, güvenlik fonksiyonlarını yükler ve oturumu açar.
// =====================================================================

// Bu sabit tanımlı değilse çekirdek dosyaları çalışmaz (doğrudan açılmaya karşı kilit)
define('UYGULAMA', true);

// Ortak dosyaları yükle
require_once __DIR__ . '/yardimci.php';
require_once __DIR__ . '/veritabani.php';
require_once __DIR__ . '/guvenlik.php';
require_once __DIR__ . '/eposta.php';
require_once __DIR__ . '/kurum.php';

// --- Hata gösterimi ---
// Geliştirirken hatalar ekranda görünsün, yayında ASLA görünmesin
// (hata mesajları saldırgana bilgi verir).
if (ayar('gelistirme')) {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

date_default_timezone_set(ayar('saat_dilimi'));

// --- Güvenli oturum (session) ayarları ---
$httpsMi = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('ots_oturum');                  // Varsayılan "PHPSESSID" yerine kendi adımız
session_set_cookie_params([
    'lifetime' => 0,                         // Tarayıcı kapanınca oturum çerezi silinir
    'path'     => '/',
    'secure'   => $httpsMi,                  // HTTPS'te çerez sadece şifreli bağlantıyla gider
    'httponly' => true,                      // JavaScript oturum çerezine erişemez (çalınmaya karşı)
    'samesite' => 'Lax',                     // Başka sitelerden gelen isteklerde çerez gitmez
]);
ini_set('session.use_strict_mode', '1');     // Uydurma oturum numaraları kabul edilmez
session_start();

guvenlik_basliklari();
bekleyen_velileri_temizle();     // 7 günde çocuğu eşleşmeyen velileri arşive al (10 dk'da bir çalışır)
oturum_zaman_asimi();


// ---------------------------------------------------------------------
// TEMA BİLGİSİ
// Sayfa tarayıcıya gönderilmeden ÖNCE tema belirlenir, böylece
// sayfa açılırken "beyaz parlama" olmaz.
// ---------------------------------------------------------------------

/** Kullanılacak tema numarası (1-6). Giriş yapılmadıysa her zaman 1 (Okyanus mavisi). */
function sayfa_temasi(): int
{
    $k = kullanici();
    return $k ? (int) $k['tema'] : 1;
}

/**
 * Açık / koyu mod.
 * - Giriş yapılmışsa: hesabın kayıtlı tercihi
 * - Hesabın tercihi yoksa veya giriş yapılmadıysa: tarayıcı çerezi (giriş ekranında seçilen)
 * - O da yoksa: boş döner, tema.js cihazın kendi ayarına bakar
 */
function sayfa_modu(): string
{
    $k = kullanici();
    if ($k && $k['mod_tercihi']) return $k['mod_tercihi'];
    $cerez = $_COOKIE['ots_mod'] ?? '';
    return in_array($cerez, ['acik', 'koyu'], true) ? $cerez : '';
}
