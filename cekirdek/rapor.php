<?php
// =====================================================================
// RAPOR İŞLEMLERİ
//  - Dönem aralığı hesaplama (haftalık / aylık / yıllık)
//  - Öğrenci raporu ve sınıf raporu verileri
//  - SVG çubuk grafik (sunucuda çizilir; JavaScript ve dış kütüphane gerekmez)
//
// GÖRÜNÜRLÜK KURALLARI (diğer sayfalarla aynı):
//  - Öğretmen raporunda DEĞERLENDİRME YOKTUR (öğretmen geçmiş haftaları göremez)
//  - Velinin raporunda değerlendirme ve yoklama SADECE AKTİF DÖNEMDİR
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }
require_once __DIR__ . '/deneme.php';
require_once __DIR__ . '/muhasebe.php';

/**
 * Rapor aralığı: seçilen tarihi içeren hafta / ay / eğitim yılı.
 * Eğitim yılı 1 Eylül - 31 Ağustos kabul edilir.
 * Dönen: [baslangic, bitis, etiket]
 */
function rapor_araligi(string $tur, string $tarih): array
{
    $t = new DateTime($tarih);
    $aylar = ['', 'Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];
    if ($tur === 'hafta') {
        $bas = hafta_baslangic($tarih);
        return [$bas, date('Y-m-d', strtotime($bas . ' +6 days')), 'Hafta: ' . hafta_araligi($bas)];
    }
    if ($tur === 'ay') {
        return [$t->format('Y-m-01'), $t->format('Y-m-t'), $aylar[(int) $t->format('n')] . ' ' . $t->format('Y')];
    }
    $yil = (int) $t->format('Y') - ((int) $t->format('n') < 9 ? 1 : 0);
    return ["{$yil}-09-01", ($yil + 1) . '-08-31', "{$yil}-" . ($yil + 1) . ' eğitim yılı'];
}

/**
 * Öğrenci raporu.
 * $secenek: ['degerlendirme' => bool, 'aciklamalar' => bool, 'aktif_donem' => bool, 'muhasebe' => bool]
 */
function ogrenci_raporu(array $ogrenci, string $bas, string $bit, array $secenek): array
{
    $oid = (int) $ogrenci['id'];
    $donemSarti = !empty($secenek['aktif_donem']) ? "AND donem_id IN (SELECT id FROM donemler WHERE aktif = 1)" : '';
    $r = ['degerlendirme' => null, 'yoklama' => null, 'denemeler' => [], 'muhasebe' => null];

    // ---------- DEĞERLENDİRME ----------
    if (!empty($secenek['degerlendirme'])) {
        $satirlar = satirlar("SELECT d.hafta, d.puan, d.aciklama, u.ad, u.soyad FROM degerlendirmeler d
                               LEFT JOIN kullanicilar u ON u.id = d.yazan_id
                              WHERE d.ogrenci_id = ? AND d.hafta BETWEEN ? AND ? {$donemSarti}
                              ORDER BY d.hafta, d.id", [$oid, hafta_baslangic($bas), $bit]);
        $haftalik = [];
        foreach ($satirlar as $s) $haftalik[$s['hafta']][] = (int) $s['puan'];
        $r['degerlendirme'] = [
            'ortalama' => $satirlar ? round(array_sum(array_column($satirlar, 'puan')) / count($satirlar), 1) : null,
            'adet'     => count($satirlar),
            'haftalik' => array_map(fn($p) => round(array_sum($p) / count($p), 1), $haftalik),
            'aciklamalar' => !empty($secenek['aciklamalar']) ? array_values(array_filter($satirlar, fn($s) => $s['aciklama'])) : [],
        ];
    }

    // ---------- YOKLAMA ----------
    $yok = ['var' => 0, 'yok' => 0, 'gec' => 0, 'izinli' => 0];
    foreach (satirlar("SELECT yd.durum, COUNT(*) AS sayi FROM yoklama_detaylari yd
                         JOIN yoklamalar y ON y.id = yd.yoklama_id
                        WHERE yd.ogrenci_id = ? AND y.tarih BETWEEN ? AND ? " . str_replace('donem_id', 'y.donem_id', $donemSarti) . "
                        GROUP BY yd.durum", [$oid, $bas, $bit]) as $s) $yok[$s['durum']] = (int) $s['sayi'];
    $r['yoklama'] = $yok + ['toplam' => array_sum($yok)];

    // ---------- DENEMELER ----------
    foreach (satirlar("SELECT d.*, (SELECT MIN(sinif_id) FROM deneme_sonuclari WHERE deneme_id = d.id AND ogrenci_id = ?) AS sinif_id
                         FROM denemeler d
                        WHERE d.durum = 'aktif' AND d.tarih BETWEEN ? AND ?
                          AND EXISTS (SELECT 1 FROM deneme_sonuclari WHERE deneme_id = d.id AND ogrenci_id = ?)
                        ORDER BY d.tarih, d.id", [$oid, $bas, $bit, $oid]) as $d) {
        $s = sinif_sonuclari($d, (int) $d['sinif_id']);
        $ben = $s['ogrenciler'][$oid] ?? null;
        $r['denemeler'][] = ['ad' => $d['ad'], 'tarih' => $d['tarih'], 'tip' => $d['tip'],
                             'toplam' => $ben['toplam'] ?? null, 'sira' => $ben['sira'] ?? null,
                             'katilan' => $s['katilan'], 'sinif_ort' => $s['genel_ort']];
    }

    // ---------- MUHASEBE (aktif planlar) ----------
    if (!empty($secenek['muhasebe'])) {
        $m = ['toplam' => 0, 'odenen' => 0, 'kalan' => 0, 'gecikmis' => 0];
        foreach (satirlar("SELECT * FROM ucret_planlari WHERE ogrenci_id = ? AND durum = 'aktif'", [$oid]) as $p) {
            $oz = plan_ozeti($p);
            foreach (['toplam', 'odenen', 'kalan', 'gecikmis'] as $a) $m[$a] += $oz[$a];
        }
        $r['muhasebe'] = $m;
    }
    return $r;
}

/**
 * Sınıf raporu: her öğrenci için değerlendirme ortalaması, devamsızlık ve deneme ortalaması.
 * $degerlendirmeDahil: öğretmen için false
 */
function sinif_raporu(array $sinif, string $bas, string $bit, bool $degerlendirmeDahil): array
{
    $sid = (int) $sinif['id'];
    $ogrenciler = satirlar("SELECT u.id, u.ad, u.soyad, u.eposta FROM sinif_ogrencileri so
                              JOIN kullanicilar u ON u.id = so.ogrenci_id AND u.durum <> 'arsiv'
                             WHERE so.sinif_id = ? ORDER BY u.ad, u.soyad", [$sid]);

    // Bu sınıfın bu aralıktaki denemeleri ve öğrenci toplamları
    $denemeler = [];
    foreach (satirlar("SELECT d.* FROM denemeler d JOIN deneme_siniflari ds ON ds.deneme_id = d.id AND ds.sinif_id = ?
                        WHERE d.durum = 'aktif' AND d.tarih BETWEEN ? AND ? ORDER BY d.tarih, d.id", [$sid, $bas, $bit]) as $d) {
        $denemeler[] = ['deneme' => $d, 'sonuc' => sinif_sonuclari($d, $sid)];
    }

    $liste = [];
    foreach ($ogrenciler as $o) {
        $oid = (int) $o['id'];
        $deg = $degerlendirmeDahil ? satir("SELECT AVG(puan) AS ort, COUNT(*) AS adet FROM degerlendirmeler
                                             WHERE ogrenci_id = ? AND sinif_id = ? AND hafta BETWEEN ? AND ?", [$oid, $sid, hafta_baslangic($bas), $bit]) : null;
        $yk = satir("SELECT COUNT(*) AS toplam, SUM(yd.durum = 'yok') AS yok, SUM(yd.durum = 'gec') AS gec
                       FROM yoklama_detaylari yd JOIN yoklamalar y ON y.id = yd.yoklama_id
                      WHERE yd.ogrenci_id = ? AND y.sinif_id = ? AND y.tarih BETWEEN ? AND ?", [$oid, $sid, $bas, $bit]);
        // Net (testli) ve puan (puanlı) farklı ölçülerdir; ortalamaları AYRI hesaplanır
        $netler = []; $puanlar = [];
        foreach ($denemeler as $x) {
            $t = $x['sonuc']['ogrenciler'][$oid]['toplam'] ?? null;
            if ($t === null) continue;
            if ($x['deneme']['tip'] === 'puanli') $puanlar[] = $t; else $netler[] = $t;
        }
        $ort = fn(array $a) => $a ? round(array_sum($a) / count($a), 2) : null;
        $liste[] = [
            'ad'        => kisi_adi($o),
            'deg_ort'   => $deg && $deg['adet'] ? round((float) $deg['ort'], 1) : null,
            'ders'      => (int) $yk['toplam'],
            'yok'       => (int) $yk['yok'],
            'gec'       => (int) $yk['gec'],
            'net_ort'   => $ort($netler),
            'puan_ort'  => $ort($puanlar),
            'deneme_adet' => count($netler) + count($puanlar),
        ];
    }

    // Sınıfın kendisine yapılan değerlendirmeler (sınıf geneli)
    $sinifDeg = $degerlendirmeDahil ? satirlar("SELECT d.hafta, d.puan, d.aciklama, u.ad, u.soyad FROM degerlendirmeler d
                                                 LEFT JOIN kullanicilar u ON u.id = d.yazan_id
                                                WHERE d.sinif_id = ? AND d.ogrenci_id IS NULL AND d.hafta BETWEEN ? AND ?
                                                ORDER BY d.hafta", [$sid, hafta_baslangic($bas), $bit]) : [];

    $ortalama = fn(string $alan) => ($v = array_filter(array_column($liste, $alan), fn($x) => $x !== null)) ? round(array_sum($v) / count($v), 1) : null;
    return [
        'ogrenciler' => $liste,
        'denemeler'  => array_map(fn($x) => ['ad' => $x['deneme']['ad'], 'tarih' => $x['deneme']['tarih'], 'tip' => $x['deneme']['tip'],
                                             'ort' => $x['sonuc']['genel_ort'], 'katilan' => $x['sonuc']['katilan']], $denemeler),
        'sinif_deg'  => $sinifDeg,
        'ozet'       => ['deg_ort' => $ortalama('deg_ort'), 'net_ort' => $ortalama('net_ort'), 'puan_ort' => $ortalama('puan_ort'),
                         'yok' => array_sum(array_column($liste, 'yok')), 'ders' => array_sum(array_column($liste, 'ders'))],
    ];
}

/**
 * SVG çubuk grafik. $veri: [etiket => değer]. $enFazla: üst sınır (ör. 100).
 * Renkler CSS'ten gelir (temaya uyar); PDF için fill özniteliği yedek renk olarak durur.
 */
function svg_cubuk_grafik(array $veri, float $enFazla, string $baslik): string
{
    if (!$veri) return '';
    // $sol = 48 ve $ust = 28: telefonda yazılar büyüdüğünde (20-22px) eksendeki "100" ve
    // tam dolu (100) çubuğun üstündeki değer grafiğin kenarından taşıp kesilmesin
    $genislik = 640; $yukseklik = 220; $alt = 40; $ust = 28; $sol = 48;
    $alan = $genislik - $sol - 10;
    $adim = $alan / count($veri);
    $cubuk = min(48, $adim * 0.6);
    // Yazı sıklığı: çubuk çoksa (ör. yıllık raporda 36 hafta) yazılar üst üste binmesin.
    // Telefonda yazı ~11 birim/karakter genişliğinde; "100,0" veya "28.09" için ~72 birim + aralık gerekir.
    $her = max(1, (int) ceil(90 / $adim));                              // Her kaçıncı çubuğun yazısı gösterilsin
    $karakter = max(5, min(14, (int) floor($adim * $her / 11) - 1));    // Alt yazı en fazla kaç karakter
    // Gösterilmeyen değerler kaybolmaz: çubuğun üstüne gelince (title) görünür.
    // Kenardaki yazılar grafikten taşmasın / eksen yazısının üstüne binmesin: ortası içeri kaydırılır.
    // ($karGen: telefondaki büyük yazıda bir karakterin yaklaşık genişliği)
    $icerde = fn(float $orta, string $yazi, float $karGen) =>
        round(min(max($orta, $sol + mb_strlen($yazi) * $karGen / 2 + 2), $genislik - mb_strlen($yazi) * $karGen / 2 - 2), 1);
    $svg = '<svg class="grafik" viewBox="0 0 ' . $genislik . ' ' . $yukseklik . '" role="img" aria-label="' . e($baslik) . '" xmlns="http://www.w3.org/2000/svg">';
    // Yatay kılavuz çizgileri (0, %50, %100)
    foreach ([0, 0.5, 1] as $oran) {
        $y = $ust + ($yukseklik - $alt - $ust) * (1 - $oran);
        $svg .= '<line class="grafik-cizgi" x1="' . $sol . '" y1="' . $y . '" x2="' . $genislik . '" y2="' . $y . '" stroke="#CBD5E1" stroke-width="1"/>';
        $svg .= '<text class="grafik-yazi" x="' . ($sol - 6) . '" y="' . ($y + 4) . '" text-anchor="end" font-size="11" fill="#64748B">' . round($enFazla * $oran) . '</text>';
    }
    $i = 0;
    foreach ($veri as $etiket => $deger) {
        $h = $enFazla > 0 ? max(0, min(1, $deger / $enFazla)) * ($yukseklik - $alt - $ust) : 0;
        $x = $sol + $adim * $i + ($adim - $cubuk) / 2;
        $y = $yukseklik - $alt - $h;
        $svg .= '<rect class="grafik-cubuk" x="' . round($x, 1) . '" y="' . round($y, 1) . '" width="' . round($cubuk, 1) . '" height="' . round($h, 1) . '" rx="4" fill="#2563EB"><title>' . e($etiket . ': ' . $deger) . '</title></rect>';
        if ($i % $her === 0) {
            $degerYazi = sayi_tr($deger);
            $altYazi = mb_strimwidth((string) $etiket, 0, $karakter, '…');
            // Değer yazısı sadece her çubuğun yazısı sığıyorsa; sık grafikte komşu çubukların üstüne biniyordu
            if ($her === 1) {
                $svg .= '<text class="grafik-deger" x="' . $icerde($x + $cubuk / 2, $degerYazi, 13) . '" y="' . round($y - 4, 1) . '" text-anchor="middle" font-size="11" fill="#0F172A">' . e($degerYazi) . '</text>';
            }
            $svg .= '<text class="grafik-yazi" x="' . $icerde($x + $cubuk / 2, $altYazi, 12) . '" y="' . ($yukseklik - $alt + 22) . '" text-anchor="middle" font-size="10.5" fill="#64748B">' . e($altYazi) . '</text>';
        }
        $i++;
    }
    return $svg . '</svg>';
}
