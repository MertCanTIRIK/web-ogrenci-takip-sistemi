<?php
// =====================================================================
// DUYURU İŞLEMLERİ (ortak)
// "Bu kişi hangi duyuruları görebilir?" kuralı TEK YERDE burada.
// Hem duyurular sayfası hem panel ana sayfası bu fonksiyonu kullanır.
//
// GÖRME KURALI:
//  - Admin / yönetici / süper admin : kurumdaki bütün duyurular
//  - Öğretmen : tüm kuruma yapılanlar + derse girdiği sınıflarınkiler + kendi yazdıkları
//  - Veli     : hedefi "herkes" veya "veli" olan; tüm kuruma veya çocuğunun sınıfına yapılanlar
//  - Öğrenci  : hedefi "herkes" veya "öğrenci" olan; tüm kuruma veya kendi sınıfına yapılanlar
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }

/** Hedef kodunun Türkçe adı */
function duyuru_hedef_adi(string $h): string
{
    return ['herkes' => 'Veliler ve öğrenciler', 'veli' => 'Sadece veliler', 'ogrenci' => 'Sadece öğrenciler'][$h] ?? $h;
}

/**
 * Kişinin görebileceği aktif duyurular (verilen hafta için, yeniden eskiye).
 * $limit verilirse en fazla o kadar döner.
 */
function gorunen_duyurular(array $k, int $kurumId, string $hafta, int $limit = 200): array
{
    $sart = '';
    $degerler = [$kurumId, $hafta];

    if ($k['rol'] === 'ogretmen') {
        $sart = "AND (d.sinif_id IS NULL OR d.yazan_id = ?
                      OR d.sinif_id IN (SELECT sinif_id FROM sinif_ogretmenleri WHERE ogretmen_id = ?))";
        array_push($degerler, $k['id'], $k['id']);
    } elseif ($k['rol'] === 'veli') {
        $sart = "AND d.hedef IN ('herkes', 'veli')
                 AND (d.sinif_id IS NULL OR d.sinif_id IN (
                        SELECT so.sinif_id FROM veli_ogrenci vo
                          JOIN kullanicilar o ON o.id = vo.ogrenci_id AND o.durum = 'aktif'
                          JOIN sinif_ogrencileri so ON so.ogrenci_id = o.id
                         WHERE vo.veli_id = ?))";
        $degerler[] = $k['id'];
    } elseif ($k['rol'] === 'ogrenci') {
        $sart = "AND d.hedef IN ('herkes', 'ogrenci')
                 AND (d.sinif_id IS NULL OR d.sinif_id IN (SELECT sinif_id FROM sinif_ogrencileri WHERE ogrenci_id = ?))";
        $degerler[] = $k['id'];
    }
    // Admin / yönetici / süper admin: ek şart yok (kurumun hepsi)

    return satirlar(
        "SELECT d.*, s.ad AS sinif_adi, u.ad AS yazan_ad, u.soyad AS yazan_soyad, u.rol AS yazan_rol
           FROM duyurular d
           LEFT JOIN siniflar s ON s.id = d.sinif_id
           LEFT JOIN kullanicilar u ON u.id = d.yazan_id
          WHERE d.kurum_id = ? AND d.hafta = ? AND d.durum = 'aktif' {$sart}
          ORDER BY d.olusturma DESC, d.id DESC
          LIMIT " . (int) $limit, $degerler);
}
