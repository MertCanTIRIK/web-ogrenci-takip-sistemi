<?php
// =====================================================================
// SÜPER ADMIN OLUŞTURMA / ŞİFRE SIFIRLAMA ARACI
// SADECE KOMUT SATIRINDAN çalışır (tarayıcıdan açılamaz).
//
// Kullanım (proje klasöründe):
//     C:\xampp\php\php.exe araclar\super_admin_olustur.php
//
// - Hiç süper admin yoksa: yeni süper admin hesabı oluşturur.
// - Varsa: o hesabın şifresini sıfırlar (şifreni unutursan bununla değiştirirsin).
// =====================================================================

// Tarayıcıdan çalıştırılmaya çalışılırsa dur
if (PHP_SAPI !== 'cli') { http_response_code(403); exit('Bu araç sadece komut satırından çalışır.'); }

// Komut satırında oturum/başlık işlemleri gereksiz; sadece gerekli dosyaları yükle
define('UYGULAMA', true);
require __DIR__ . '/../cekirdek/yardimci.php';
require __DIR__ . '/../cekirdek/veritabani.php';
require __DIR__ . '/../cekirdek/guvenlik.php';
date_default_timezone_set(ayar('saat_dilimi'));

/** Kullanıcıdan bir satır yazı ister. */
function sor(string $soru): string
{
    echo $soru . ': ';
    return trim((string) fgets(STDIN));
}

/** Şifre ister ve kurallara uyana kadar tekrar sorar. */
function sifre_sor(): string
{
    while (true) {
        $s1 = sor('Şifre (en az 10 karakter, harf ve rakam)');
        $s2 = sor('Şifre (tekrar)');
        if ($s1 !== $s2)                                                       { echo "  ! Şifreler aynı değil.\n"; continue; }
        if (strlen($s1) < 10 || !preg_match('/[A-Za-z]/', $s1) || !preg_match('/[0-9]/', $s1)) { echo "  ! Şifre kurallara uymuyor.\n"; continue; }
        return $s1;
    }
}

echo "\n=== SÜPER ADMIN ARACI ===\n";
echo "(Uyarı: yazdığınız şifre ekranda görünecek. Kimse ekranınıza bakmıyorken çalıştırın.)\n\n";

$mevcut = satir("SELECT id, eposta FROM kullanicilar WHERE rol = 'super_admin' AND durum = 'aktif' LIMIT 1");

if ($mevcut) {
    // ---------------- ŞİFRE SIFIRLAMA ----------------
    echo "Süper admin hesabı zaten var: {$mevcut['eposta']}\n";
    if (mb_strtolower(sor('Şifresini sıfırlamak istiyor musunuz? (evet/hayir)')) !== 'evet') exit("İptal edildi.\n");
    $sifre = sifre_sor();
    sorgu("UPDATE kullanicilar SET sifre_hash = ?, hatali_giris = 0, kilit_bitis = NULL WHERE id = ?",
          [password_hash($sifre, PASSWORD_DEFAULT), $mevcut['id']]);
    sorgu("INSERT INTO islem_kayitlari (kullanici_id, islem, detay) VALUES (?, 'super_admin_sifre_sifirlandi', 'Komut satırı aracı ile')", [$mevcut['id']]);
    exit("\nŞifre güncellendi. Artık yeni şifrenizle giriş yapabilirsiniz.\n");
}

// ---------------- YENİ SÜPER ADMIN ----------------
$ad    = sor('Ad');
$soyad = sor('Soyad');
do { $eposta = mb_strtolower(sor('E-posta')); } while (!filter_var($eposta, FILTER_VALIDATE_EMAIL) && print("  ! Geçersiz e-posta.\n"));
do { $tc = preg_replace('/\D/', '', sor('TC kimlik numarası')); } while (!tc_gecerli($tc) && print("  ! Geçersiz TC.\n"));

if (deger("SELECT COUNT(*) FROM kullanicilar WHERE aktif_eposta = ?", [$eposta])) {
    exit("\n! Bu e-posta başka bir hesapta kullanılıyor. Farklı bir e-posta ile tekrar deneyin.\n");
}
$sifre = sifre_sor();

sorgu("INSERT INTO kullanicilar (kurum_id, rol, ad, soyad, eposta, tc_sifreli, tc_hash, sifre_hash, durum)
       VALUES (NULL, 'super_admin', ?, ?, ?, ?, ?, ?, 'aktif')",
      [$ad, $soyad, $eposta, tc_sifrele($tc), tc_hash($tc), password_hash($sifre, PASSWORD_DEFAULT)]);

echo "\nSüper admin hesabı oluşturuldu.\nGiriş: {$eposta} + TC + şifre ile http://localhost:8000 adresinden giriş yapabilirsiniz.\n";
