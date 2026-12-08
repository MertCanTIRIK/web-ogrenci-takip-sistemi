<?php
// =====================================================================
// HESAPLAR
// Kurumdaki bütün hesapların listesi (arşivdekiler hariç).
// Türe göre filtre + isim / e-posta ile arama.
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = rol_gerekli(['admin', 'yonetici']);
$kid = kurum_gerekli();

// Filtreler (adres çubuğundan gelir; sadece izin verilen değerler kabul edilir)
$roller = ['admin', 'yonetici', 'muhasebeci', 'ogretmen', 'ogrenci', 'veli'];
$secilenRol = in_array($_GET['rol'] ?? '', $roller, true) ? $_GET['rol'] : '';
$arama = trim((string) ($_GET['q'] ?? ''));

// Sorguyu parça parça kur (değerler yine ? ile güvenli şekilde eklenir)
$sartlar = ["u.kurum_id = ?", "u.durum <> 'arsiv'"];
$degerler = [$kid];
if ($secilenRol) { $sartlar[] = "u.rol = ?"; $degerler[] = $secilenRol; }
if ($arama !== '') {
    $sartlar[] = "(u.ad LIKE ? OR u.soyad LIKE ? OR u.eposta LIKE ? OR CONCAT(u.ad, ' ', u.soyad) LIKE ?)";
    $kalip = '%' . $arama . '%';
    array_push($degerler, $kalip, $kalip, $kalip, $kalip);
}

$hesaplar = satirlar(
    "SELECT u.id, u.kurum_id, u.rol, u.ad, u.soyad, u.eposta, u.durum,
            (SELECT GROUP_CONCAT(s.ad ORDER BY CAST(s.ad AS UNSIGNED), s.ad SEPARATOR ', ')
               FROM sinif_ogrencileri so JOIN siniflar s ON s.id = so.sinif_id AND s.durum = 'aktif'
              WHERE so.ogrenci_id = u.id) AS siniflari,
            (SELECT GROUP_CONCAT(d.ad ORDER BY d.ad SEPARATOR ', ')
               FROM ogretmen_dersleri od JOIN dersler d ON d.id = od.ders_id
              WHERE od.ogretmen_id = u.id) AS dersleri
       FROM kullanicilar u
      WHERE " . implode(' AND ', $sartlar) . "
      ORDER BY FIELD(u.rol, 'admin', 'yonetici', 'muhasebeci', 'ogretmen', 'ogrenci', 'veli'), u.ad, u.soyad, u.eposta
      LIMIT 500", $degerler);

// Her türden kaç hesap var (filtre düğmelerinde gösterilir)
$sayilar = [];
foreach (satirlar("SELECT rol, COUNT(*) AS sayi FROM kullanicilar WHERE kurum_id = ? AND durum <> 'arsiv' GROUP BY rol", [$kid]) as $r) {
    $sayilar[$r['rol']] = $r['sayi'];
}

$sayfaBasligi = 'Hesaplar';
require __DIR__ . '/../cekirdek/ust.php';
?>

<div class="kart">
    <div class="kart-baslik">
        <h2>Hesaplar</h2>
        <a href="<?= url('sayfalar/hesap_ekle.php') ?>" class="dugme">Yeni hesap</a>
    </div>

    <!-- Tür filtresi -->
    <nav class="sekme-listesi" aria-label="Hesap türü">
        <a href="<?= url('sayfalar/hesaplar.php') ?>" class="sekme<?= $secilenRol === '' ? ' aktif' : '' ?>">Tümü (<?= array_sum($sayilar) ?>)</a>
        <?php foreach ($roller as $r): ?>
            <a href="<?= url('sayfalar/hesaplar.php?rol=' . $r) ?>" class="sekme<?= $secilenRol === $r ? ' aktif' : '' ?>"><?= rol_adi($r) ?> (<?= (int) ($sayilar[$r] ?? 0) ?>)</a>
        <?php endforeach; ?>
    </nav>

    <!-- Arama -->
    <form method="get" class="satir-form satir-form-kucuk arama-formu">
        <?php if ($secilenRol): ?><input type="hidden" name="rol" value="<?= e($secilenRol) ?>"><?php endif; ?>
        <input type="text" name="q" value="<?= e($arama) ?>" placeholder="İsim veya e-posta ile ara" aria-label="Ara">
        <button type="submit" class="dugme dugme-ikincil">Ara</button>
    </form>

    <?php if (!$hesaplar): ?>
        <p class="bos-durum">Hesap bulunamadı.</p>
    <?php else: ?>
    <div class="tablo-kutu">
        <table class="tablo tablo-mobil-kart">
            <thead><tr><th>Ad soyad</th><th>Tür</th><th>Sınıf / ders</th><th>Durum</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($hesaplar as $h): ?>
                <tr>
                    <td data-etiket="Ad soyad">
                        <b><?= e(kisi_adi($h)) ?></b>
                        <?php if ($h['ad']): ?><div class="metin-kucuk"><?= e($h['eposta']) ?></div><?php endif; ?>
                    </td>
                    <td data-etiket="Tür"><?= e(rol_adi($h['rol'])) ?></td>
                    <td data-etiket="Sınıf / ders"><?= e($h['siniflari'] ?: ($h['dersleri'] ?: '-')) ?></td>
                    <td data-etiket="Durum"><?= $h['durum'] === 'davet' ? '<span class="rozet rozet-uyari">Bilgilerini bekliyor</span>' : '<span class="rozet rozet-basari">Aktif</span>' ?></td>
                    <td class="islem-hucre">
                        <?php if (yonetebilir_mi($h)): ?>
                            <a href="<?= url('sayfalar/hesap_duzenle.php?id=' . $h['id']) ?>" class="dugme dugme-ikincil dugme-kucuk">Yönet</a>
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
