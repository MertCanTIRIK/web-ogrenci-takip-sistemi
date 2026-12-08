<?php
// =====================================================================
// TEMA / MOD KAYDET
// Açık-koyu düğmesine basılınca (veya Hesap Ayarlarında tema seçilince)
// JavaScript buraya arka planda istek gönderir; seçim HESABA kaydedilir.
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = giris_gerekli();                       // Giriş yapmamış biri kaydedemez
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
csrf_dogrula();                             // Sahte isteklere karşı
if (gorunum_aktif()) { http_response_code(204); exit; }

// Açık / koyu mod geldiyse kaydet (sadece izin verilen iki değer kabul edilir)
$mod = post('mod');
if (in_array($mod, ['acik', 'koyu'], true)) {
    sorgu("UPDATE kullanicilar SET mod_tercihi = ? WHERE id = ?", [$mod, $k['id']]);
}

// Tema numarası geldiyse kaydet (sadece 1-6 arası kabul edilir)
$tema = (int) post('tema');
if ($tema >= 1 && $tema <= 6) {
    sorgu("UPDATE kullanicilar SET tema = ? WHERE id = ?", [$tema, $k['id']]);
}

http_response_code(204);                    // "Tamam, içerik yok" cevabı
