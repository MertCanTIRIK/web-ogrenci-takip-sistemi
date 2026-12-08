<?php
// =====================================================================
// MENÜ
// Sol menüdeki maddeler ve her maddeyi HANGİ ROLLERİN görebileceği.
// Süper admin hepsini görür (rol_mu fonksiyonu bunu otomatik sağlar).
//
// ÖNEMLİ: Menüde görünmemek tek başına güvenlik DEĞİLDİR.
// Her sayfa ayrıca kendi en üst satırında rol_gerekli() ile kontrol yapar.
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }

return [
    // [ başlık,          adres,                        ikon,      görebilecek roller ]
    ['Ana Sayfa',        'panel.php',                   'ana',     ['admin','yonetici','ogretmen','veli','ogrenci','muhasebeci']],
    ['Kurumlar',         'sayfalar/kurumlar.php',       'kurum',   []],                                   // Sadece süper admin
    ['Hazır Dersler',    'sayfalar/hazir_dersler.php',  'kitap',   []],                                   // Sadece süper admin (ortak ders listesi)
    ['Sınıflar',         'sayfalar/siniflar.php',       'sinif',   ['admin','yonetici','ogretmen']],
    ['Hesaplar',         'sayfalar/hesaplar.php',       'kisiler', ['admin','yonetici']],
    ['Ders Seçenekleri', 'sayfalar/dersler.php',        'kitap',   ['admin']],
    ['Değerlendirme',    'sayfalar/degerlendirme.php',  'yildiz',  ['admin','yonetici','ogretmen','veli']],
    ['Yoklama',          'sayfalar/yoklama.php',        'yoklama', ['admin','yonetici','ogretmen','veli','ogrenci']],
    ['Denemeler',        'sayfalar/denemeler.php',      'deneme',  ['admin','yonetici','ogretmen','veli','ogrenci']],
    // Muhasebe: kurum ayarına göre admin+yönetici VEYA admin+muhasebeci (bkz. cekirdek/kurum.php)
    ['Muhasebe',         'sayfalar/muhasebe.php',       'para',    array_merge(muhasebe_rolleri(), ['veli','ogrenci'])],
    ['Duyurular',        'sayfalar/duyurular.php',      'duyuru',  ['admin','yonetici','ogretmen','veli','ogrenci']],
    ['Raporlar',         'sayfalar/raporlar.php',       'rapor',   ['admin','yonetici','ogretmen','veli']],
    ['Arşiv',            'sayfalar/arsiv.php',          'arsiv',   []],                                   // Sadece süper admin
    ['Kurum Ayarları',   'sayfalar/kurum_ayarlari.php', 'ayar',    ['admin']],
];
