<?php
// =====================================================================
// DENEME SONUÇLARI
//  - Admin / yönetici : sonuç girer (elle veya Excel), siler
//  - Öğretmen         : kendi sınıflarının sonuçlarını GÖRÜR (değiştiremez)
//  - Veli / öğrenci   : sadece kendi sonucu + sınıf ortalaması + sırası
//                       (diğer öğrencilerin adı/sonucu GÖSTERİLMEZ)
// Sonuç kaydında bir hata varsa HİÇBİRİ kaydedilmez, hatalar listelenir.
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';
require_once __DIR__ . '/../cekirdek/deneme.php';

$k = rol_gerekli(['admin', 'yonetici', 'ogretmen', 'veli', 'ogrenci']);
$kid = kurum_gerekli();
$yonetici = rol_mu(['admin', 'yonetici']);
$deneme = deneme_getir((int) ($_GET['id'] ?? 0));          // Başka kurumunsa burada durur
$dersler = deneme_dersleri($deneme['id']);
$puanli = $deneme['tip'] === 'puanli';

// =====================================================================
// VELİ / ÖĞRENCİ: sadece kendi sonucu
// =====================================================================
if (in_array($k['rol'], ['veli', 'ogrenci'], true)) {
    // Kimin sonucuna bakılabilir? Öğrenci: kendisi. Veli: SADECE kendi çocukları.
    $izinliIdler = $k['rol'] === 'ogrenci' ? [(int) $k['id']]
        : array_map('intval', array_column(satirlar("SELECT ogrenci_id FROM veli_ogrenci WHERE veli_id = ?", [$k['id']]), 'ogrenci_id'));
    $ogrenciId = (int) ($_GET['ogrenci'] ?? ($izinliIdler[0] ?? 0));
    if (!in_array($ogrenciId, $izinliIdler, true)) bulunamadi();

    $sinifId = (int) deger("SELECT sinif_id FROM deneme_sonuclari WHERE deneme_id = ? AND ogrenci_id = ? LIMIT 1", [$deneme['id'], $ogrenciId]);
    if (!$sinifId) bulunamadi();                              // Bu denemede sonucu yok
    $s = sinif_sonuclari($deneme, $sinifId);
    $ben = $s['ogrenciler'][$ogrenciId] ?? null;
    if (!$ben) bulunamadi();
    $sinifAdi = deger("SELECT ad FROM siniflar WHERE id = ?", [$sinifId]);

    $sayfaBasligi = $deneme['ad'];
    require __DIR__ . '/../cekirdek/ust.php';
    ?>
    <div class="kart kart-baslik">
        <div>
            <h2><?= e($deneme['ad']) ?></h2>
            <p class="metin-soluk"><?= e($ben['ad']) ?> · <?= e($sinifAdi) ?> · <?= tarih_tr($deneme['tarih']) ?> · <?= tur_adi($deneme['tur']) ?></p>
        </div>
        <a href="<?= url('sayfalar/denemeler.php?ogrenci=' . $ogrenciId) ?>" class="dugme dugme-ikincil">Denemelere dön</a>
    </div>

    <div class="ozet-izgara">
        <div class="ozet-kutu"><div class="etiket"><?= $puanli ? 'Ortalama puan' : 'Toplam net' ?></div><div class="sayi"><?= sayi_tr($ben['toplam']) ?></div></div>
        <div class="ozet-kutu"><div class="etiket">Sınıf ortalaması</div><div class="sayi"><?= sayi_tr($s['genel_ort']) ?></div></div>
        <div class="ozet-kutu"><div class="etiket">Sınıftaki sırası</div><div class="sayi"><?= $ben['sira'] ?> <span class="sayi-alt">/ <?= $s['katilan'] ?></span></div></div>
    </div>

    <div class="kart">
        <h2>Ders ders sonuçlar</h2>
        <div class="tablo-kutu">
            <table class="tablo tablo-mobil-kart">
                <thead><tr><th>Ders</th>
                    <?php if ($puanli): ?><th>Puan</th><?php else: ?><th>Soru</th><th>Doğru</th><th>Yanlış</th><th>Boş</th><th>Net</th><?php endif; ?>
                    <th>Sınıf ort.</th></tr></thead>
                <tbody>
                <?php foreach ($dersler as $d): $r = $ben['dersler'][(int) $d['ders_id']] ?? null; ?>
                    <tr>
                        <td data-etiket="Ders"><b><?= e($d['ad']) ?></b></td>
                        <?php if ($puanli): ?>
                            <td data-etiket="Puan"><?= $r ? sayi_tr($r['puan']) : '-' ?></td>
                        <?php else: ?>
                            <td data-etiket="Soru"><?= (int) $d['soru_sayisi'] ?></td>
                            <td data-etiket="Doğru"><?= $r ? (int) $r['dogru'] : '-' ?></td>
                            <td data-etiket="Yanlış"><?= $r ? (int) $r['yanlis'] : '-' ?></td>
                            <td data-etiket="Boş"><?= $r ? (int) $r['bos'] : '-' ?></td>
                            <td data-etiket="Net"><b><?= $r ? sayi_tr($r['net']) : '-' ?></b></td>
                        <?php endif; ?>
                        <td data-etiket="Sınıf ort."><?= sayi_tr($s['ortalamalar'][(int) $d['ders_id']] ?? null) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if (!$puanli && $deneme['yanlis_goturme']): ?>
            <p class="form-ipucu"><?= (int) $deneme['yanlis_goturme'] ?> yanlış 1 doğruyu götürür.</p>
        <?php endif; ?>
    </div>
    <?php
    require __DIR__ . '/../cekirdek/alt.php';
    exit;
}

// =====================================================================
// ADMİN / YÖNETİCİ / ÖĞRETMEN
// =====================================================================

// Görebileceği sınıflar: admin/yönetici denemenin bütün sınıflarını, öğretmen sadece kendi sınıflarını
$siniflar = deneme_siniflari($deneme['id']);
if (!$yonetici) {
    $benimSiniflarim = array_map('intval', array_column(satirlar("SELECT sinif_id FROM sinif_ogretmenleri WHERE ogretmen_id = ?", [$k['id']]), 'sinif_id'));
    $siniflar = array_values(array_filter($siniflar, fn($s) => in_array((int) $s['id'], $benimSiniflarim, true)));
    if (!$siniflar) bulunamadi();                             // Bu denemede öğretmenin sınıfı yok
}
$sinifIdleri = array_map('intval', array_column($siniflar, 'id'));
$sinifId = (int) ($_GET['sinif'] ?? ($sinifIdleri[0] ?? 0));
if (!in_array($sinifId, $sinifIdleri, true)) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { http_response_code(403); exit('Bu sınıf bu denemede yok.'); }
    $sinifId = $sinifIdleri[0] ?? 0;
}
$sinifAdi = '';
foreach ($siniflar as $s) if ((int) $s['id'] === $sinifId) $sinifAdi = $s['ad'];
$buSayfa = "sayfalar/deneme.php?id={$deneme['id']}&sinif={$sinifId}";

$hatalar = [];
$gonderilen = null;          // Hata olursa kullanıcının yazdıkları kaybolmasın

/**
 * Gelen sonuçları (elle form veya Excel) toplu kaydeder.
 * $veri: [ogrenciId => [dersId => ['dogru'=>..,'yanlis'=>..] veya ['puan'=>..]]]
 * Hata varsa hiçbiri kaydedilmez ve hata listesi döner.
 */
function toplu_kaydet(array $deneme, array $dersler, int $sinifId, array $veri, array $ogrenciAdlari, int $girenId): array
{
    $hatalar = [];
    db()->beginTransaction();
    foreach ($veri as $ogrenciId => $dersDegerleri) {
        if (!isset($ogrenciAdlari[$ogrenciId])) continue;          // Sınıfta olmayan öğrenci yok sayılır
        foreach ($dersler as $d) {
            $hata = sonuc_kaydet($deneme, $d, $sinifId, (int) $ogrenciId, (array) ($dersDegerleri[(int) $d['ders_id']] ?? []), $girenId);
            if ($hata) $hatalar[] = $ogrenciAdlari[$ogrenciId] . ' — ' . $hata;
        }
    }
    $hatalar ? db()->rollBack() : db()->commit();
    return $hatalar;
}

$sonuc = $sinifId ? sinif_sonuclari($deneme, $sinifId) : ['ogrenciler' => [], 'ortalamalar' => [], 'genel_ort' => null, 'katilan' => 0];
$ogrenciAdlari = array_map(fn($o) => $o['ad'], $sonuc['ogrenciler']);

// ---------------- KAYDET (sadece admin / yönetici) ----------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $sinifId) {
    csrf_dogrula();
    if (!$yonetici) { http_response_code(403); exit('Deneme sonucu girme yetkiniz yok.'); }

    if (post('islem') === 'kaydet') {
        $gonderilen = (array) ($_POST['sonuc'] ?? []);
        $hatalar = toplu_kaydet($deneme, $dersler, $sinifId, $gonderilen, $ogrenciAdlari, (int) $k['id']);
        if (!$hatalar) { mesaj('Sonuçlar kaydedildi.', 'basari'); yonlendir($buSayfa); }
    }

    if (post('islem') === 'excel') {
        require_once __DIR__ . '/../cekirdek/excel.php';
        [$veri, $hatalar] = excel_sonuclari_oku($_FILES['dosya'] ?? null, $deneme, $dersler, $sinifId, $ogrenciAdlari);
        if (!$hatalar) {
            $hatalar = toplu_kaydet($deneme, $dersler, $sinifId, $veri, $ogrenciAdlari, (int) $k['id']);
            if (!$hatalar) { mesaj(count($veri) . ' öğrencinin sonucu Excel dosyasından yüklendi.', 'basari'); yonlendir($buSayfa); }
        }
        array_unshift($hatalar, 'Excel dosyası YÜKLENMEDİ. Aşağıdaki hataları düzeltip tekrar yükleyin:');
    }
}

/** Formdaki bir hücrenin değeri: hata sonrası gönderilen, yoksa kayıtlı değer */
function hucre(?array $gonderilen, array $kayit, int $oid, int $did, string $alan): string
{
    if ($gonderilen !== null) return (string) ($gonderilen[$oid][$did][$alan] ?? '');
    $r = $kayit[$oid]['dersler'][$did] ?? null;
    if (!$r || $r[$alan] === null) return '';
    return $alan === 'puan' ? sayi_tr($r['puan']) : (string) (int) $r[$alan];
}

$sayfaBasligi = $deneme['ad'];
require __DIR__ . '/../cekirdek/ust.php';
?>

<!-- ================= DENEME BİLGİSİ ================= -->
<div class="kart kart-baslik">
    <div>
        <h2><?= e($deneme['ad']) ?> <span class="rozet"><?= tur_adi($deneme['tur']) ?></span></h2>
        <p class="metin-soluk">
            <?= tarih_tr($deneme['tarih']) ?> · <?= deneme_tip_adi($deneme['tip']) ?>
            <?php if (!$puanli): ?> · <?= $deneme['yanlis_goturme'] ? (int) $deneme['yanlis_goturme'] . ' yanlış 1 doğruyu götürür' : 'yanlış götürmez' ?><?php endif; ?>
            · <?= e(implode(', ', array_map(fn($d) => $d['ad'] . ($puanli ? '' : ' (' . $d['soru_sayisi'] . ')'), $dersler))) ?>
        </p>
    </div>
    <div class="dugme-grubu">
        <a href="<?= url('sayfalar/denemeler.php') ?>" class="dugme dugme-ikincil">Denemelere dön</a>
        <?php if ($yonetici): ?><a href="<?= url('sayfalar/deneme_ekle.php?id=' . $deneme['id']) ?>" class="dugme dugme-ikincil">Düzenle</a><?php endif; ?>
    </div>
</div>

<!-- Sınıf seçimi -->
<?php if (count($siniflar) > 1): ?>
    <nav class="sekme-listesi" aria-label="Sınıf">
        <?php foreach ($siniflar as $s): ?>
            <a href="?id=<?= (int) $deneme['id'] ?>&amp;sinif=<?= (int) $s['id'] ?>" class="sekme<?= (int) $s['id'] === $sinifId ? ' aktif' : '' ?>"><?= e($s['ad']) ?></a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>

<?php if ($hatalar): ?>
    <div class="mesaj mesaj-hata" role="alert"><?php foreach (array_slice($hatalar, 0, 30) as $h): ?><div><?= e($h) ?></div><?php endforeach; ?>
        <?php if (count($hatalar) > 30): ?><div>... ve <?= count($hatalar) - 30 ?> hata daha.</div><?php endif; ?></div>
<?php endif; ?>

<?php if ($yonetici && $sinifId): ?>
<!-- ================= EXCEL İLE YÜKLE ================= -->
<div class="kart">
    <h2>Excel ile toplu yükleme</h2>
    <ol class="adim-listesi">
        <li><a href="<?= url("sayfalar/deneme_excel.php?id={$deneme['id']}&sinif={$sinifId}") ?>"><b><?= e($sinifAdi) ?> şablonunu indir</b></a> (öğrenci isimleri ve ders sütunları hazır gelir).</li>
        <li>Şablonu Excel, Google E-Tablolar, Numbers veya LibreOffice ile doldurun. Başlıkları ve "Kayıt No" sütununu değiştirmeyin.</li>
        <li>Doldurduğunuz dosyayı aşağıdan yükleyin (.xlsx, .xls, .ods veya .csv, en fazla 2 MB).</li>
    </ol>
    <form method="post" enctype="multipart/form-data" class="satir-form satir-form-kucuk excel-formu">
        <?= csrf_alani() ?>
        <input type="hidden" name="islem" value="excel">
        <input type="file" name="dosya" required aria-label="Excel dosyası"
               accept=".xlsx,.xls,.ods,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel,application/vnd.oasis.opendocument.spreadsheet,text/csv">
        <button type="submit" class="dugme">Dosyayı yükle</button>
    </form>
</div>
<?php endif; ?>

<!-- ================= SONUÇ TABLOSU ================= -->
<form method="post" class="kart">
    <?= csrf_alani() ?>
    <input type="hidden" name="islem" value="kaydet">
    <div class="kart-baslik">
        <div>
            <h2><?= e($sinifAdi) ?> sonuçları</h2>
            <p class="metin-soluk"><?= $sonuc['katilan'] ?> / <?= count($sonuc['ogrenciler']) ?> öğrencinin sonucu var · Sınıf ortalaması: <b><?= sayi_tr($sonuc['genel_ort']) ?></b></p>
        </div>
        <?php if ($yonetici && $sonuc['ogrenciler']): ?><button type="submit" class="dugme">Sonuçları kaydet</button><?php endif; ?>
    </div>

    <?php if (!$sonuc['ogrenciler']): ?>
        <p class="bos-durum">Bu sınıfta öğrenci yok.</p>
    <?php else: ?>
    <?php if ($yonetici): ?>
        <p class="form-ipucu"><?= $puanli ? 'Her ders için 0-100 arası puan yazın (85,5 gibi ondalık olabilir).' : 'D = doğru, Y = yanlış. Boş ve net otomatik hesaplanır.' ?> Bir öğrencinin bütün kutularını boşaltırsanız o dersin sonucu silinir.</p>
    <?php endif; ?>
    <div class="tablo-kutu sonuc-tablo-kutu">
        <table class="tablo sonuc-tablosu">
            <thead>
                <tr>
                    <th class="sabit-sutun">Öğrenci</th>
                    <?php foreach ($dersler as $d): ?>
                        <th colspan="<?= $puanli || !$yonetici ? 1 : 2 ?>" class="ders-baslik"><?= e($d['ad']) ?><?= $puanli ? '' : ' <span class="metin-kucuk">(' . (int) $d['soru_sayisi'] . ')</span>' ?></th>
                    <?php endforeach; ?>
                    <th><?= $puanli ? 'Ort.' : 'Toplam net' ?></th><th>Sıra</th>
                </tr>
                <?php if ($yonetici && !$puanli): ?>
                <tr class="alt-baslik"><th class="sabit-sutun"></th>
                    <?php foreach ($dersler as $d): ?><th>D</th><th>Y</th><?php endforeach; ?><th></th><th></th></tr>
                <?php endif; ?>
            </thead>
            <tbody>
            <?php foreach ($sonuc['ogrenciler'] as $oid => $o): ?>
                <tr>
                    <td class="sabit-sutun"><b><?= e($o['ad']) ?></b></td>
                    <?php foreach ($dersler as $d): $did = (int) $d['ders_id']; $r = $o['dersler'][$did] ?? null; ?>
                        <?php if ($yonetici && $puanli): ?>
                            <td><input class="sonuc-giris" type="text" inputmode="decimal" name="sonuc[<?= $oid ?>][<?= $did ?>][puan]" value="<?= e(hucre($gonderilen, $sonuc['ogrenciler'], $oid, $did, 'puan')) ?>" aria-label="<?= e($o['ad'] . ' ' . $d['ad']) ?> puan"></td>
                        <?php elseif ($yonetici): ?>
                            <td><input class="sonuc-giris" type="number" min="0" max="<?= (int) $d['soru_sayisi'] ?>" inputmode="numeric" name="sonuc[<?= $oid ?>][<?= $did ?>][dogru]" value="<?= e(hucre($gonderilen, $sonuc['ogrenciler'], $oid, $did, 'dogru')) ?>" aria-label="<?= e($o['ad'] . ' ' . $d['ad']) ?> doğru"></td>
                            <td><input class="sonuc-giris" type="number" min="0" max="<?= (int) $d['soru_sayisi'] ?>" inputmode="numeric" name="sonuc[<?= $oid ?>][<?= $did ?>][yanlis]" value="<?= e(hucre($gonderilen, $sonuc['ogrenciler'], $oid, $did, 'yanlis')) ?>" aria-label="<?= e($o['ad'] . ' ' . $d['ad']) ?> yanlış"></td>
                        <?php else: ?>
                            <!-- Öğretmen: sadece görüntüleme -->
                            <td><?= $r ? ($puanli ? sayi_tr($r['puan']) : '<b>' . sayi_tr($r['net']) . '</b> <span class="metin-kucuk">' . (int) $r['dogru'] . 'D ' . (int) $r['yanlis'] . 'Y</span>') : '-' ?></td>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    <td><b><?= sayi_tr($o['toplam']) ?></b></td>
                    <td><?= $o['sira'] ?: '-' ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td class="sabit-sutun"><b>Sınıf ortalaması</b></td>
                    <?php foreach ($dersler as $d): ?>
                        <td colspan="<?= $puanli || !$yonetici ? 1 : 2 ?>"><?= sayi_tr($sonuc['ortalamalar'][(int) $d['ders_id']] ?? null) ?></td>
                    <?php endforeach; ?>
                    <td><b><?= sayi_tr($sonuc['genel_ort']) ?></b></td><td></td>
                </tr>
            </tfoot>
        </table>
    </div>
    <?php if ($yonetici): ?>
        <div class="form-alt"><span class="form-ipucu">Kaydetmeden önce kontrol edin; hatalı satır varsa hiçbir sonuç kaydedilmez.</span><button type="submit" class="dugme">Sonuçları kaydet</button></div>
    <?php endif; ?>
    <?php endif; ?>
</form>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
