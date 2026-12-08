<?php
// =====================================================================
// ÇIKIŞ
// Oturumu tamamen kapatır ve giriş ekranına döner.
// Bağlantıda CSRF anahtarı istenir: başka bir site kullanıcıyı
// habersizce çıkış yaptıramasın.
// =====================================================================

require __DIR__ . '/cekirdek/baslat.php';

if (kullanici() && hash_equals(csrf_anahtari(), (string) ($_GET['a'] ?? ''))) {
    oturumu_kapat();                         // Oturumu siler ve yeni boş oturum açar
    mesaj('Çıkış yapıldı.', 'basari');
}
yonlendir('index.php');
