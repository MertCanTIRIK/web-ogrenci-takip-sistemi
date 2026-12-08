<?php
// =====================================================================
// DENEMELER (liste)
//  - Admin / yönetici : bütün denemeler, yeni deneme, silme (arşive alma)
//  - Öğretmen         : sadece kendi sınıflarının girdiği denemeler (sadece görüntüleme)
//  - Veli / öğrenci   : sadece kendi (çocuğunun) sonucu olan denemeler
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';
require_once __DIR__ . '/../cekirdek/deneme.php';

$k = rol_gerekli(['admin', 'yonetici', 'ogretmen', 'veli', 'ogrenci']);
$kid = kurum_gerekli();
$yonetici = rol_mu(['admin', 'yonetici']);

// ---------------- SİL (arşive al) - sadece admin / yönetici ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if (!$yonetici) { http_response_code(403); exit('Yetkiniz yok.'); }
    if (post('islem') === 'sil') {
        $d = deneme_getir((int) post('id'));                  // Başka kurumunsa burada durur
        sorgu("UPDATE denemeler SET durum = 'arsiv' WHERE id = ?", [$d['id']]);
        islem_kaydet('deneme_arsivlendi', "Deneme: {$d['ad']} (#{$d['id']})");
        mesaj("\"{$d['ad']}\" denemesi silindi.", 'basari');
    }
    yonlendir('sayfalar/denemeler.php');
}

// =====================================================================
// VELİ / ÖĞRENCİ
// =====================================================================
if (in_array($k['rol'], ['veli', 'ogrenci'], true)) {
    $cocuklar = $k['rol'] === 'ogrenci'
        ? [satir("SELECT id, ad, soyad, eposta FROM kullanicilar WHERE id = ?", [$k['id']])]
        : satirlar("SELECT u.id, u.ad, u.soyad, u.eposta FROM veli_ogrenci vo
                      JOIN kullanicilar u ON u.id = vo.ogrenci_id AND u.durum = 'aktif'
                     WHERE vo.veli_id = ? ORDER BY u.ad", [$k['id']]);
    $cocuk = $cocuklar[0] ?? null;
    foreach ($cocuklar as $c) if ((int) $c['id'] === (int) ($_GET['ogrenci'] ?? 0)) $cocuk = $c;   // Sadece kendi çocuğu

    $liste = [];
    if ($cocuk) {
        // GROUP BY yerine alt sorgu: hem MySQL hem MariaDB'nin katı modunda çalışır
        foreach (satirlar("SELECT d.*,
                                  (SELECT MIN(ds.sinif_id) FROM deneme_sonuclari ds
                                    WHERE ds.deneme_id = d.id AND ds.ogrenci_id = ?) AS sinif_id
                             FROM denemeler d
                            WHERE d.kurum_id = ? AND d.durum = 'aktif'
                              AND EXISTS (SELECT 1 FROM deneme_sonuclari ds2 WHERE ds2.deneme_id = d.id AND ds2.ogrenci_id = ?)
                            ORDER BY d.tarih DESC, d.id DESC", [$cocuk['id'], $kid, $cocuk['id']]) as $d) {
            $s = sinif_sonuclari($d, (int) $d['sinif_id']);
            $benim = $s['ogrenciler'][(int) $cocuk['id']] ?? null;
            $liste[] = ['deneme' => $d, 'toplam' => $benim['toplam'] ?? null, 'sira' => $benim['sira'] ?? null,
                        'katilan' => $s['katilan'], 'ortalama' => $s['genel_ort']];
        }
    }

    $sayfaBasligi = 'Denemeler';
    require __DIR__ . '/../cekirdek/ust.php';
    ?>
    <?php if (count($cocuklar) > 1): ?>
        <nav class="sekme-listesi" aria-label="Öğrenci seçimi">
            <?php foreach ($cocuklar as $c): ?>
                <a href="?ogrenci=<?= (int) $c['id'] ?>" class="sekme<?= (int) $c['id'] === (int) $cocuk['id'] ? ' aktif' : '' ?>"><?= e(kisi_adi($c)) ?></a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <div class="kart">
        <h2><?= $cocuk ? e(kisi_adi($cocuk)) . ' · ' : '' ?>Deneme sonuçları</h2>
        <?php if (!$liste): ?>
            <p class="bos-durum">Henüz sonuç girilmiş bir deneme yok.</p>
        <?php else: ?>
        <div class="tablo-kutu">
            <table class="tablo tablo-mobil-kart">
                <thead><tr><th>Deneme</th><th>Tarih</th><th>Sonuç</th><th>Sınıf ort.</th><th>Sıra</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($liste as $x): $d = $x['deneme']; $puanli = $d['tip'] === 'puanli'; ?>
                    <tr>
                        <td data-etiket="Deneme"><b><?= e($d['ad']) ?></b> <span class="rozet"><?= tur_adi($d['tur']) ?></span></td>
                        <td data-etiket="Tarih"><?= tarih_tr($d['tarih']) ?></td>
                        <td data-etiket="Sonuç"><b><?= sayi_tr($x['toplam']) ?></b> <span class="metin-kucuk"><?= $puanli ? 'puan' : 'net' ?></span></td>
                        <td data-etiket="Sınıf ort."><?= sayi_tr($x['ortalama']) ?></td>
                        <td data-etiket="Sıra"><?= $x['sira'] ? $x['sira'] . ' / ' . $x['katilan'] : '-' ?></td>
                        <td class="islem-hucre"><a class="dugme dugme-ikincil dugme-kucuk" href="<?= url('sayfalar/deneme.php?id=' . $d['id'] . '&ogrenci=' . $cocuk['id']) ?>">Detay</a></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <?php
    require __DIR__ . '/../cekirdek/alt.php';
    exit;
}

// =====================================================================
// ADMİN / YÖNETİCİ / ÖĞRETMEN
// =====================================================================
$ogretmenSarti = '';
$degerler = [$kid];
if (!$yonetici) {
    // Öğretmen: sadece kendi sınıflarından en az birinin girdiği denemeler
    $ogretmenSarti = "AND d.id IN (SELECT ds.deneme_id FROM deneme_siniflari ds
                                     JOIN sinif_ogretmenleri sg ON sg.sinif_id = ds.sinif_id AND sg.ogretmen_id = ?)";
    $degerler[] = $k['id'];
}
$denemeler = satirlar(
    "SELECT d.*,
            (SELECT GROUP_CONCAT(s.ad ORDER BY CAST(s.ad AS UNSIGNED), s.ad SEPARATOR ', ') FROM deneme_siniflari ds
               JOIN siniflar s ON s.id = ds.sinif_id WHERE ds.deneme_id = d.id) AS siniflar,
            (SELECT COUNT(DISTINCT ogrenci_id) FROM deneme_sonuclari WHERE deneme_id = d.id) AS sonuc_sayisi
       FROM denemeler d
      WHERE d.kurum_id = ? AND d.durum = 'aktif' {$ogretmenSarti}
      ORDER BY d.tarih DESC, d.id DESC
      LIMIT 300", $degerler);

$sayfaBasligi = 'Denemeler';
require __DIR__ . '/../cekirdek/ust.php';
?>

<div class="kart">
    <div class="kart-baslik">
        <h2>Denemeler (<?= count($denemeler) ?>)</h2>
        <?php if ($yonetici): ?><a href="<?= url('sayfalar/deneme_ekle.php') ?>" class="dugme">Yeni deneme</a><?php endif; ?>
    </div>

    <?php if (!$denemeler): ?>
        <p class="bos-durum"><?= $yonetici ? 'Henüz deneme yok. "Yeni deneme" ile ilk denemeyi oluşturun.' : 'Sınıflarınız için henüz deneme oluşturulmadı.' ?></p>
    <?php else: ?>
    <div class="tablo-kutu">
        <table class="tablo tablo-mobil-kart">
            <thead><tr><th>Deneme</th><th>Tarih</th><th>Tür</th><th>Sınıflar</th><th>Sonuç girilen</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($denemeler as $d): ?>
                <tr>
                    <td data-etiket="Deneme"><b><?= e($d['ad']) ?></b></td>
                    <td data-etiket="Tarih"><?= tarih_tr($d['tarih']) ?></td>
                    <td data-etiket="Tür"><span class="rozet"><?= tur_adi($d['tur']) ?></span> <span class="metin-kucuk"><?= deneme_tip_adi($d['tip']) ?></span></td>
                    <td data-etiket="Sınıflar"><?= e($d['siniflar'] ?: '-') ?></td>
                    <td data-etiket="Sonuç girilen"><?= (int) $d['sonuc_sayisi'] ?> öğrenci</td>
                    <td class="islem-hucre">
                        <a href="<?= url('sayfalar/deneme.php?id=' . $d['id']) ?>" class="dugme dugme-ikincil dugme-kucuk"><?= $yonetici ? 'Sonuçlar' : 'Görüntüle' ?></a>
                        <?php if ($yonetici): ?>
                            <a href="<?= url('sayfalar/deneme_ekle.php?id=' . $d['id']) ?>" class="dugme dugme-ikincil dugme-kucuk">Düzenle</a>
                            <form method="post" data-onay="&quot;<?= e($d['ad']) ?>&quot; denemesini gerçekten silmek istiyor musunuz?">
                                <?= csrf_alani() ?>
                                <input type="hidden" name="islem" value="sil">
                                <input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                                <button type="submit" class="dugme dugme-tehlike-cizgi dugme-kucuk">Sil</button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
