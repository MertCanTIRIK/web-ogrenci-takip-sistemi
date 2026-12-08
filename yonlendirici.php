<?php
// =====================================================================
// GELİŞTİRME SUNUCUSU YÖNLENDİRİCİSİ
// SADECE kendi bilgisayarımızda (php -S ile) kullanılır.
// Yayındaki hostingde bu işi .htaccess dosyası yapar.
//
// Görevi: tarayıcıdan SADECE açılması gereken dosyalara izin vermek.
// "Yasak listesi" yerine "İZİN LİSTESİ" kullanılır: listede olmayan her adres
// reddedilir. Böylece Windows'un adres hileleri (sondaki nokta "veritabani./",
// çift eğik çizgi "//", "::$DATA" gibi) gizli dosyalara ulaşamaz.
// =====================================================================

$yol = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');

// İzin verilen adresler (sadece küçük harf, rakam, alt çizgi ve tire; ".." veya "." ile başlayan parça olamaz)
$izinli = preg_match('#^/$#', $yol)                                                          // Ana adres -> index.php
       || (preg_match('#^/[a-z_]+\.php$#', $yol) && $yol !== '/yonlendirici.php')           // Kök klasördeki sayfalar
       || preg_match('#^/sayfalar/[a-z_]+\.php$#', $yol)                                     // Panel sayfaları
       || preg_match('#^/varliklar/([a-z0-9_-]+/)*[a-z0-9_-]+\.(css|js|woff2|png|jpg|svg|ico|webp)$#', $yol);   // Stil, yazı tipi, resim

if (!$izinli) {
    http_response_code(404);           // "Yasak" yerine "yok" demek, neyin var olduğunu da gizler
    exit('Sayfa bulunamadı.');
}

// İzin verilen adresi normal şekilde sun
return false;
