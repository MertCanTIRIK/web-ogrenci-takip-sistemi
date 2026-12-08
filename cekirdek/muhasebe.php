<?php
// =====================================================================
// MUHASEBE İŞLEMLERİ (ortak fonksiyonlar)
//
// TERİMLER:
//  - Ücret planı : bir öğrencinin bir eğitim yılına ait ücreti ("2026-2027")
//  - Devreden    : önceki yıldan bu plana aktarılan kalan borç
//  - Toplam      : yıllık ücret + devreden
//  - Kalan       : toplam - yapılan ödemeler
//
// PARA HESABI: Ondalıklı sayılarda bilgisayar küçük yuvarlama hataları yapar
// (0,1 + 0,2 = 0,30000000004 gibi). Bu yüzden bütün hesaplar KURUŞ cinsinden
// TAM SAYI ile yapılır, ekrana yazarken TL'ye çevrilir.
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }

/** TL'yi kuruşa çevirir: 1500.5 -> 150050 */
function kurus($tl): int
{
    return (int) round(((float) $tl) * 100);
}

/** Kuruşu TL yazısına çevirir: 150050 -> "1.500,50 TL" */
function kurus_tl(int $kurus): string
{
    return para($kurus / 100);
}

/**
 * Kullanıcının yazdığı tutarı okur. Hem "100.000,50" hem "100000.50" hem "100000" kabul edilir.
 * Geçersizse null döner.
 */
function tutar_oku(string $metin): ?float
{
    $m = str_replace([' ', 'TL', 'tl', '₺'], '', trim($metin));
    if ($m === '') return null;
    if (str_contains($m, ',')) {
        $m = str_replace('.', '', $m);           // Türkçe yazım: nokta binlik ayracı
        $m = str_replace(',', '.', $m);          // virgül ondalık
    } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $m)) {
        $m = str_replace('.', '', $m);           // "100.000" veya "1.250.000": nokta binlik ayracı
    }
    if (!preg_match('/^\d+(\.\d{1,2})?$/', $m)) return null;
    $t = (float) $m;
    return ($t > 0 && $t < 100000000) ? $t : null;
}

/** Ödeme yöntemleri */
function odeme_yontemleri(): array
{
    return ['nakit' => 'Nakit', 'havale' => 'Havale / EFT', 'kredi_karti' => 'Kredi kartı', 'diger' => 'Diğer'];
}

/** Plan durumunun Türkçe adı */
function plan_durum_adi(string $d): string
{
    return ['aktif' => 'Devam ediyor', 'kapandi' => 'Kapandı', 'iptal' => 'İptal edildi'][$d] ?? $d;
}

/**
 * Muhasebesine bakılacak öğrenciyi getirir ve YETKİYİ kontrol eder.
 *  - Muhasebeyi yönetenler (muhasebe_rolleri: admin + yönetici veya admin + muhasebeci) ve süper admin:
 *    kendi kurumundaki öğrenci
 *  - Veli: SADECE kendi çocuğu
 *  - Öğrenci: SADECE kendisi
 * Yetkisiz ise "bulunamadı".
 */
function muhasebe_ogrencisi(int $ogrenciId): array
{
    $k = kullanici();
    $o = satir("SELECT id, kurum_id, ad, soyad, eposta, durum FROM kullanicilar
                 WHERE id = ? AND kurum_id = ? AND rol = 'ogrenci' AND durum <> 'arsiv'", [$ogrenciId, kurum_gerekli()]);
    if (!$o) bulunamadi();
    if ($k['rol'] === 'ogrenci' && (int) $k['id'] !== $ogrenciId) bulunamadi();
    if ($k['rol'] === 'veli' && !deger("SELECT COUNT(*) FROM veli_ogrenci WHERE veli_id = ? AND ogrenci_id = ?", [$k['id'], $ogrenciId])) bulunamadi();
    if (!in_array($k['rol'], array_merge(['super_admin', 'veli', 'ogrenci'], muhasebe_rolleri()), true)) bulunamadi();
    return $o;
}

/** Öğrencinin bütün planları (yeniden eskiye) */
function ogrenci_planlari(int $ogrenciId): array
{
    return satirlar("SELECT * FROM ucret_planlari WHERE ogrenci_id = ? ORDER BY baslangic DESC, id DESC", [$ogrenciId]);
}

/**
 * Planın özeti: toplam, ödenen, kalan (kuruş) + taksitlerin durumu.
 * Taksit durumu: ödemeler sırayla en eski taksitten başlayarak dağıtılır.
 *   odendi  : taksit tamamen karşılandı
 *   kismi   : bir kısmı ödendi
 *   gecikti : son ödeme tarihi geçti ve ödenmedi
 *   bekliyor: tarihi henüz gelmedi
 */
function plan_ozeti(array $plan): array
{
    $toplam = kurus($plan['yillik_tutar']) + kurus($plan['devreden_tutar']);
    // Sadece AKTİF ödemeler sayılır; iptal edilen (gizli) ödemeler hesaba girmez
    $odenen = kurus(deger("SELECT COALESCE(SUM(tutar), 0) FROM odemeler WHERE plan_id = ? AND durum = 'aktif'", [$plan['id']]));
    $havuz = $odenen;
    $bugun = date('Y-m-d');
    $taksitler = [];
    $gecikmis = 0;

    foreach (satirlar("SELECT * FROM taksitler WHERE plan_id = ? ORDER BY sira", [$plan['id']]) as $t) {
        $tutar = kurus($t['tutar']);
        $karsilanan = min($havuz, $tutar);
        $havuz -= $karsilanan;
        if ($karsilanan >= $tutar)                                   $durum = 'odendi';
        elseif ($plan['durum'] === 'aktif' && $t['son_odeme_tarihi'] < $bugun) { $durum = 'gecikti'; $gecikmis++; }
        elseif ($karsilanan > 0)                                     $durum = 'kismi';
        else                                                         $durum = 'bekliyor';
        $taksitler[] = $t + ['tutar_kurus' => $tutar, 'odenen_kurus' => $karsilanan, 'durum_kodu' => $durum];
    }

    return [
        'toplam'    => $toplam,
        'odenen'    => $odenen,
        'kalan'     => max(0, $toplam - $odenen),
        'taksitler' => $taksitler,
        'gecikmis'  => $gecikmis,
    ];
}

/** Taksit durumunun Türkçe adı ve rozet rengi */
function taksit_durum(string $kod): array
{
    return [
        'odendi'   => ['Ödendi', 'rozet-basari'],
        'kismi'    => ['Kısmen ödendi', 'rozet-uyari'],
        'gecikti'  => ['Gecikti', 'rozet-hata'],
        'bekliyor' => ['Bekliyor', ''],
    ][$kod] ?? [$kod, ''];
}

/**
 * Taksitleri hesaplar: toplam tutar eşit bölünür, kuruş farkı SON taksite eklenir.
 * İlk taksit verilen tarihte, sonrakiler her ay aynı gün.
 * Dönen: [[sira, tutar_tl, tarih], ...]
 */
function taksit_hesapla(int $toplamKurus, int $adet, string $ilkTarih): array
{
    $esit = intdiv($toplamKurus, $adet);
    $liste = [];
    $tarih = new DateTime($ilkTarih);
    $gun = (int) $tarih->format('d');
    for ($i = 1; $i <= $adet; $i++) {
        $tutar = $i === $adet ? $toplamKurus - $esit * ($adet - 1) : $esit;
        // Ayın gününü koru; o ayda o gün yoksa (31 Şubat gibi) ayın son günü
        $t = (new DateTime($ilkTarih))->modify('first day of +' . ($i - 1) . ' month');
        $t->setDate((int) $t->format('Y'), (int) $t->format('m'), min($gun, (int) $t->format('t')));
        $liste[] = [$i, $tutar / 100, $t->format('Y-m-d')];
    }
    return $liste;
}

/**
 * Yeni ücret planı oluşturur (taksitleriyle).
 * Öğrencinin aktif planı varsa: kalan borcu devredilir (devret=true) ve eski plan "kapandı" olur.
 * Kalan borç var ama devret=false ise hata döner (borç kaybolmasın).
 * Hata yoksa null döner.
 */
function plan_olustur(int $kurumId, int $ogrenciId, array $f, bool $devret, int $olusturanId): ?string
{
    $eski = satir("SELECT * FROM ucret_planlari WHERE ogrenci_id = ? AND durum = 'aktif' ORDER BY id DESC LIMIT 1", [$ogrenciId]);
    $devreden = 0;
    if ($eski) {
        $kalan = plan_ozeti($eski)['kalan'];
        if ($kalan > 0 && !$devret) {
            return "Önceki planda (" . $eski['ad'] . ") " . kurus_tl($kalan) . " kalan borç var. Borcu yeni plana devretmeyi seçin veya önceki planı iptal edin.";
        }
        $devreden = $devret ? $kalan : 0;
    }

    $toplam = kurus($f['tutar']) + $devreden;
    db()->beginTransaction();
    if ($eski) sorgu("UPDATE ucret_planlari SET durum = 'kapandi' WHERE id = ?", [$eski['id']]);
    sorgu("INSERT INTO ucret_planlari (kurum_id, ogrenci_id, ad, baslangic, bitis, yillik_tutar, devreden_tutar, onceki_plan_id, olusturan_id)
           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)",
          [$kurumId, $ogrenciId, $f['ad'], $f['baslangic'], $f['bitis'], $f['tutar'], $devreden / 100, $eski['id'] ?? null, $olusturanId]);
    $planId = son_id();
    foreach (taksit_hesapla($toplam, $f['taksit'], $f['ilk_taksit']) as [$sira, $tutar, $tarih]) {
        sorgu("INSERT INTO taksitler (plan_id, sira, tutar, son_odeme_tarihi) VALUES (?, ?, ?, ?)", [$planId, $sira, $tutar, $tarih]);
    }
    db()->commit();
    return null;
}

/**
 * Plan formunu doğrular. Dönen: [temiz_veri, hatalar]
 */
function plan_formu_dogrula(array $post): array
{
    $f = [
        'ad'         => trim((string) ($post['ad'] ?? '')),
        'baslangic'  => (string) ($post['baslangic'] ?? ''),
        'bitis'      => (string) ($post['bitis'] ?? ''),
        'tutar'      => tutar_oku((string) ($post['tutar'] ?? '')),
        'taksit'     => (int) ($post['taksit'] ?? 0),
        'ilk_taksit' => (string) ($post['ilk_taksit'] ?? ''),
    ];
    $h = [];
    $tarihGecerli = fn($t) => ($d = DateTime::createFromFormat('Y-m-d', $t)) && $d->format('Y-m-d') === $t;
    if (mb_strlen($f['ad']) < 2 || mb_strlen($f['ad']) > 50)              $h[] = 'Plan adı 2-50 karakter olmalı (örnek: 2026-2027).';
    if (!$tarihGecerli($f['baslangic']) || !$tarihGecerli($f['bitis']))  $h[] = 'Başlangıç ve bitiş tarihini seçin.';
    elseif ($f['bitis'] <= $f['baslangic'])                                $h[] = 'Bitiş tarihi başlangıçtan sonra olmalı.';
    if ($f['tutar'] === null)                                              $h[] = 'Yıllık ücreti geçerli bir tutar olarak yazın (örnek: 100.000 veya 100000,50).';
    if ($f['taksit'] < 1 || $f['taksit'] > 24)                             $h[] = 'Taksit sayısı 1 ile 24 arasında olmalı.';
    if (!$tarihGecerli($f['ilk_taksit']))                                  $h[] = 'İlk taksit tarihini seçin.';
    return [$f, $h];
}
