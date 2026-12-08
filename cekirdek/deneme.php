<?php
// =====================================================================
// DENEME İŞLEMLERİ (ortak fonksiyonlar)
// Deneme sayfaları bu dosyayı require_once ile yükler.
//
// TERİMLER:
//  - Testli deneme : her dersin soru sayısı vardır; doğru / yanlış girilir,
//                    boş ve net sistem tarafından hesaplanır.
//  - Puanlı deneme : (sözlü, mesleki, dini sınavlar) her ders için 0-100 puan girilir.
//  - Yanlış götürme: kaç yanlışın bir doğruyu götürdüğü (4, 3 ya da 0 = götürmez).
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }

/** Denemeyi getirir (SADECE bu kurumun aktif denemeleri; başka kurumunki "bulunamadı"). */
function deneme_getir(int $id): array
{
    $d = satir("SELECT * FROM denemeler WHERE id = ? AND kurum_id = ? AND durum = 'aktif'", [$id, kurum_gerekli()]);
    return $d ?: bulunamadi();
}

/** Denemenin dersleri (sıralı): [id, ders_id, ad, soru_sayisi] */
function deneme_dersleri(int $denemeId): array
{
    return satirlar("SELECT dd.id, dd.ders_id, d.ad, dd.soru_sayisi
                       FROM deneme_dersleri dd JOIN dersler d ON d.id = dd.ders_id
                      WHERE dd.deneme_id = ? ORDER BY dd.id", [$denemeId]);
}

/** Denemenin uygulandığı aktif sınıflar: [id, ad] */
function deneme_siniflari(int $denemeId): array
{
    return satirlar("SELECT s.id, s.ad FROM deneme_siniflari ds
                       JOIN siniflar s ON s.id = ds.sinif_id AND s.durum = 'aktif'
                      WHERE ds.deneme_id = ? ORDER BY CAST(s.ad AS UNSIGNED), s.ad", [$denemeId]);
}

/** Net hesaplar: doğru - yanlış / götürme (götürme 0 ise yanlış düşülmez). */
function net_hesapla(int $dogru, int $yanlis, int $goturme): float
{
    return round($goturme > 0 ? $dogru - $yanlis / $goturme : $dogru, 2);
}

/** Deneme türü / tipi Türkçe adı */
function deneme_tip_adi(string $tip): string
{
    return $tip === 'puanli' ? 'Puanlı' : 'Testli';
}

/** Sayıyı Türkçe biçimde yazar: 12.5 -> "12,5", 12.0 -> "12" */
function sayi_tr($sayi): string
{
    if ($sayi === null || $sayi === '') return '-';
    $s = number_format((float) $sayi, 2, ',', '');
    return rtrim(rtrim($s, '0'), ',');
}

/**
 * Bir sınıfın bu denemedeki bütün sonuçları.
 * Dönen yapı:
 *  [
 *    'ogrenciler' => [ ogrenciId => ['ad'=>..., 'dersler'=>[dersId => satır], 'toplam'=>float|null, 'sira'=>int|null] ],
 *    'ortalamalar'=> [ dersId => float ],   // ders ortalaması (testli: net, puanlı: puan)
 *    'genel_ort'  => float|null             // öğrenci toplamlarının ortalaması
 *  ]
 * Toplam: testlide netlerin TOPLAMI, puanlıda puanların ORTALAMASI.
 */
function sinif_sonuclari(array $deneme, int $sinifId): array
{
    $puanli = $deneme['tip'] === 'puanli';

    // Sınıfın şu anki öğrencileri (arşivdekiler hariç)
    $ogrenciler = [];
    foreach (satirlar("SELECT u.id, u.ad, u.soyad, u.eposta FROM sinif_ogrencileri so
                         JOIN kullanicilar u ON u.id = so.ogrenci_id AND u.durum <> 'arsiv'
                        WHERE so.sinif_id = ? ORDER BY u.ad, u.soyad", [$sinifId]) as $o) {
        $ogrenciler[(int) $o['id']] = ['ad' => kisi_adi($o), 'dersler' => [], 'toplam' => null, 'sira' => null];
    }

    // Kayıtlı sonuçlar
    foreach (satirlar("SELECT ogrenci_id, ders_id, dogru, yanlis, bos, net, puan FROM deneme_sonuclari
                        WHERE deneme_id = ? AND sinif_id = ?", [$deneme['id'], $sinifId]) as $r) {
        if (isset($ogrenciler[(int) $r['ogrenci_id']])) {
            $ogrenciler[(int) $r['ogrenci_id']]['dersler'][(int) $r['ders_id']] = $r;
        }
    }

    // Öğrenci toplamları
    $dersToplam = []; $dersSayi = [];
    foreach ($ogrenciler as $id => $o) {
        if (!$o['dersler']) continue;
        $degerler = [];
        foreach ($o['dersler'] as $dersId => $r) {
            $v = (float) ($puanli ? $r['puan'] : $r['net']);
            $degerler[] = $v;
            $dersToplam[$dersId] = ($dersToplam[$dersId] ?? 0) + $v;
            $dersSayi[$dersId] = ($dersSayi[$dersId] ?? 0) + 1;
        }
        $ogrenciler[$id]['toplam'] = round($puanli ? array_sum($degerler) / count($degerler) : array_sum($degerler), 2);
    }

    // Sıralama: toplamı yüksek olan önde; eşitlerde aynı sıra (1, 2, 2, 4 ...)
    $toplamlar = array_filter(array_column($ogrenciler, 'toplam', null), fn($t) => $t !== null);
    rsort($toplamlar);
    foreach ($ogrenciler as $id => $o) {
        if ($o['toplam'] !== null) $ogrenciler[$id]['sira'] = array_search($o['toplam'], $toplamlar, true) + 1;
    }

    $ortalamalar = [];
    foreach ($dersToplam as $dersId => $t) $ortalamalar[$dersId] = round($t / $dersSayi[$dersId], 2);

    return [
        'ogrenciler'  => $ogrenciler,
        'ortalamalar' => $ortalamalar,
        'genel_ort'   => $toplamlar ? round(array_sum($toplamlar) / count($toplamlar), 2) : null,
        'katilan'     => count($toplamlar),
    ];
}

/**
 * Bir öğrencinin sonuç satırını doğrular ve kaydeder.
 * $deger: testli için ['dogru'=>.., 'yanlis'=>..], puanlı için ['puan'=>..]
 * Hata varsa hata metni döner, sorun yoksa null. Hepsi boşsa kaydı siler.
 */
function sonuc_kaydet(array $deneme, array $ders, int $sinifId, int $ogrenciId, array $deger, int $girenId): ?string
{
    $puanli = $deneme['tip'] === 'puanli';
    $bos = fn($v) => trim((string) $v) === '';

    // Hücreler boşsa: varsa eski sonucu sil (yanlış girilen sonuç kaldırılabilsin)
    if ($puanli ? $bos($deger['puan'] ?? '') : ($bos($deger['dogru'] ?? '') && $bos($deger['yanlis'] ?? ''))) {
        sorgu("DELETE FROM deneme_sonuclari WHERE deneme_id = ? AND ogrenci_id = ? AND ders_id = ?", [$deneme['id'], $ogrenciId, $ders['ders_id']]);
        return null;
    }

    if ($puanli) {
        $p = str_replace(',', '.', trim((string) $deger['puan']));       // "85,5" de kabul edilsin
        if (!is_numeric($p) || $p < 0 || $p > 100) return "{$ders['ad']}: puan 0 ile 100 arasında olmalı.";
        $dogru = $yanlis = $bosSayi = $net = null;
        $puan = round((float) $p, 2);
    } else {
        $d = trim((string) ($deger['dogru'] ?? '')); $y = trim((string) ($deger['yanlis'] ?? ''));
        if ($d === '') $d = '0';
        if ($y === '') $y = '0';
        if (!ctype_digit($d) || !ctype_digit($y)) return "{$ders['ad']}: doğru ve yanlış sayısı 0 veya pozitif tam sayı olmalı.";
        $dogru = (int) $d; $yanlis = (int) $y; $soru = (int) $ders['soru_sayisi'];
        if ($dogru + $yanlis > $soru) return "{$ders['ad']}: doğru + yanlış ({$dogru} + {$yanlis}) soru sayısını ({$soru}) geçemez.";
        $bosSayi = $soru - $dogru - $yanlis;
        $net = net_hesapla($dogru, $yanlis, (int) $deneme['yanlis_goturme']);
        $puan = null;
    }

    sorgu("INSERT INTO deneme_sonuclari (deneme_id, sinif_id, ogrenci_id, ders_id, dogru, yanlis, bos, net, puan, giren_id)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
           ON DUPLICATE KEY UPDATE sinif_id = VALUES(sinif_id), dogru = VALUES(dogru), yanlis = VALUES(yanlis),
                                   bos = VALUES(bos), net = VALUES(net), puan = VALUES(puan), giren_id = VALUES(giren_id)",
          [$deneme['id'], $sinifId, $ogrenciId, $ders['ders_id'], $dogru, $yanlis, $bosSayi, $net, $puan, $girenId]);
    return null;
}
