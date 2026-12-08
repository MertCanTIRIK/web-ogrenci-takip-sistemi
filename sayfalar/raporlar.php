<?php
// =====================================================================
// RAPORLAR (haftalık / aylık / yıllık; öğrenci veya sınıf bazlı; PDF)
//  - Admin / yönetici : bütün sınıflar ve öğrenciler, her şey dahil
//                       (muhasebe ayrı paneldeyse yöneticinin raporunda muhasebe YOK)
//  - Öğretmen         : sadece kendi sınıfları; DEĞERLENDİRME YOK, muhasebe yok
//  - Veli             : sadece kendi çocuğu; değerlendirme ve yoklama sadece aktif dönem
//  Öğrenci bu sayfayı AÇAMAZ.
//  Adresteki sınıf / öğrenci numarası SADECE izinli listedeyse kabul edilir.
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';
require_once __DIR__ . '/../cekirdek/rapor.php';

$k = rol_gerekli(['admin', 'yonetici', 'ogretmen', 'veli']);
$kid = kurum_gerekli();
$rol = $k['rol'];
$yonetici = rol_mu(['admin', 'yonetici']);

// ---------------- SEÇİMLER ----------------
$donem = in_array($_GET['donem'] ?? '', ['hafta', 'ay', 'yil'], true) ? $_GET['donem'] : 'ay';
$tarih = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['tarih'] ?? '') && strtotime($_GET['tarih']) ? $_GET['tarih'] : date('Y-m-d');
$tur = ($rol !== 'veli' && ($_GET['tur'] ?? '') === 'sinif') ? 'sinif' : 'ogrenci';
[$bas, $bit, $donemEtiketi] = rapor_araligi($donem, $tarih);

// İzinli sınıflar ve öğrenciler (role göre)
if ($rol === 'veli') {
    $siniflar = [];
    $sinif = null;                       // Veli sınıf raporu alamaz
    $ogrenciler = satirlar("SELECT u.id, u.ad, u.soyad, u.eposta FROM veli_ogrenci vo
                              JOIN kullanicilar u ON u.id = vo.ogrenci_id AND u.durum = 'aktif'
                             WHERE vo.veli_id = ? ORDER BY u.ad", [$k['id']]);
} else {
    $siniflar = $yonetici
        ? satirlar("SELECT id, ad FROM siniflar WHERE kurum_id = ? AND durum = 'aktif' ORDER BY CAST(ad AS UNSIGNED), ad", [$kid])
        : satirlar("SELECT DISTINCT s.id, s.ad FROM siniflar s JOIN sinif_ogretmenleri sg ON sg.sinif_id = s.id AND sg.ogretmen_id = ?
                     WHERE s.kurum_id = ? AND s.durum = 'aktif' ORDER BY CAST(s.ad AS UNSIGNED), s.ad", [$k['id'], $kid]);
    $sinif = null;
    foreach ($siniflar as $s) if ((int) $s['id'] === (int) ($_GET['sinif'] ?? 0)) $sinif = $s;
    $sinif = $sinif ?? ($siniflar[0] ?? null);
    $ogrenciler = $sinif ? satirlar("SELECT u.id, u.ad, u.soyad, u.eposta FROM sinif_ogrencileri so
                                       JOIN kullanicilar u ON u.id = so.ogrenci_id AND u.durum <> 'arsiv'
                                      WHERE so.sinif_id = ? ORDER BY u.ad, u.soyad", [$sinif['id']]) : [];
}
$ogrenci = null;
foreach ($ogrenciler as $o) if ((int) $o['id'] === (int) ($_GET['ogrenci'] ?? 0)) $ogrenci = $o;
$ogrenci = $ogrenci ?? ($ogrenciler[0] ?? null);

// ---------------- RAPOR VERİSİ ----------------
$veri = null;
if ($tur === 'ogrenci' && $ogrenci) {
    $veri = ogrenci_raporu($ogrenci, $bas, $bit, [
        'degerlendirme' => $rol !== 'ogretmen',
        'aciklamalar'   => $rol !== 'ogretmen',
        'aktif_donem'   => $rol === 'veli',
        // Muhasebe: öğretmen görmez; muhasebe ayrı paneldeyse yönetici de görmez
        'muhasebe'      => $rol !== 'ogretmen' && !($rol === 'yonetici' && muhasebe_ayri()),
    ]);
} elseif ($tur === 'sinif' && !empty($sinif)) {
    $veri = sinif_raporu($sinif, $bas, $bit, $rol !== 'ogretmen');
}
$kurumAdi = deger("SELECT ad FROM kurumlar WHERE id = ?", [$kid]);
$raporBasligi = $tur === 'sinif' ? 'Sınıf raporu: ' . ($sinif['ad'] ?? '') : 'Öğrenci raporu: ' . ($ogrenci ? kisi_adi($ogrenci) : '');

/** Rapor gövdesi (ekranda ve PDF'te aynı içerik) */
function rapor_govdesi(string $tur, ?array $veri, bool $pdf): string
{
    if (!$veri) return '<p class="bos-durum">Rapor için öğrenci veya sınıf bulunamadı.</p>';
    ob_start();
    if ($tur === 'ogrenci'):
        $d = $veri['degerlendirme']; $y = $veri['yoklama']; $m = $veri['muhasebe']; ?>
        <div class="ozet-izgara">
            <?php if ($d !== null): ?><div class="ozet-kutu"><div class="etiket">Değerlendirme ortalaması</div><div class="sayi"><?= $d['ortalama'] !== null ? sayi_tr($d['ortalama']) : '-' ?></div><div class="metin-kucuk"><?= $d['adet'] ?> değerlendirme</div></div><?php endif; ?>
            <div class="ozet-kutu"><div class="etiket">Devamsızlık</div><div class="sayi sayi-hata"><?= $y['yok'] ?></div><div class="metin-kucuk"><?= $y['toplam'] ?> dersin <?= $y['yok'] ?>'inde yok, <?= $y['gec'] ?> geç, <?= $y['izinli'] ?> izinli</div></div>
            <div class="ozet-kutu"><div class="etiket">Deneme sayısı</div><div class="sayi"><?= count($veri['denemeler']) ?></div></div>
            <?php if ($m !== null): ?><div class="ozet-kutu"><div class="etiket">Kalan borç</div><div class="sayi sayi-para sayi-uyari"><?= kurus_tl($m['kalan']) ?></div><div class="metin-kucuk"><?= $m['gecikmis'] ? $m['gecikmis'] . ' taksit gecikti' : 'Geciken taksit yok' ?></div></div><?php endif; ?>
        </div>

        <?php if ($d !== null && $d['haftalik'] && !$pdf): ?>
            <h3>Haftalık değerlendirme ortalaması</h3>
            <?= svg_cubuk_grafik(array_combine(array_map(fn($h) => date('d.m', strtotime($h)), array_keys($d['haftalik'])), $d['haftalik']), 100, 'Haftalık değerlendirme ortalaması') ?>
        <?php endif; ?>

        <h3>Denemeler</h3>
        <?php if (!$veri['denemeler']): ?><p class="metin-soluk">Bu dönemde deneme yok.</p><?php else: ?>
        <table class="tablo tablo-mobil-kart"><thead><tr><th>Deneme</th><th>Tarih</th><th>Sonuç</th><th>Sınıf ort.</th><th>Sıra</th></tr></thead><tbody>
        <?php foreach ($veri['denemeler'] as $x): ?>
            <tr><td data-etiket="Deneme"><?= e($x['ad']) ?></td><td data-etiket="Tarih"><?= tarih_tr($x['tarih']) ?></td>
                <td data-etiket="Sonuç"><b><?= sayi_tr($x['toplam']) ?></b> <?= $x['tip'] === 'puanli' ? 'puan' : 'net' ?></td>
                <td data-etiket="Sınıf ort."><?= sayi_tr($x['sinif_ort']) ?></td><td data-etiket="Sıra"><?= $x['sira'] ? $x['sira'] . ' / ' . $x['katilan'] : '-' ?></td></tr>
        <?php endforeach; ?></tbody></table><?php endif; ?>

        <?php if ($d !== null && $d['aciklamalar']): ?>
            <h3>Öğretmen açıklamaları</h3>
            <?php foreach ($d['aciklamalar'] as $a): ?>
                <div class="deger-kart"><div class="deger-ust"><b><?= e(trim($a['ad'] . ' ' . $a['soyad']) ?: 'Silinmiş kullanıcı') ?> · <?= hafta_araligi($a['hafta']) ?></b><span class="puan-rozeti <?= puan_sinifi((int) $a['puan']) ?>"><?= (int) $a['puan'] ?></span></div>
                    <p class="deger-metin"><?= nl2br(e($a['aciklama'])) ?></p></div>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php else:
        $o = $veri['ozet']; ?>
        <div class="ozet-izgara">
            <?php if ($o['deg_ort'] !== null || $veri['sinif_deg']): ?><div class="ozet-kutu"><div class="etiket">Değerlendirme ortalaması</div><div class="sayi"><?= $o['deg_ort'] !== null ? sayi_tr($o['deg_ort']) : '-' ?></div></div><?php endif; ?>
            <div class="ozet-kutu"><div class="etiket">Deneme net ortalaması</div><div class="sayi"><?= $o['net_ort'] !== null ? sayi_tr($o['net_ort']) : '-' ?></div><div class="metin-kucuk">Testli denemeler</div></div>
            <?php if ($o['puan_ort'] !== null): ?><div class="ozet-kutu"><div class="etiket">Deneme puan ortalaması</div><div class="sayi"><?= sayi_tr($o['puan_ort']) ?></div><div class="metin-kucuk">Puanlı denemeler</div></div><?php endif; ?>
            <div class="ozet-kutu"><div class="etiket">Toplam devamsızlık</div><div class="sayi sayi-hata"><?= $o['yok'] ?></div><div class="metin-kucuk"><?= $o['ders'] ?> ders kaydında</div></div>
            <div class="ozet-kutu"><div class="etiket">Öğrenci</div><div class="sayi"><?= count($veri['ogrenciler']) ?></div></div>
        </div>

        <?php $grafik = array_filter(array_column($veri['ogrenciler'], 'net_ort', 'ad'), fn($v) => $v !== null);
        if ($grafik && !$pdf): ?>
            <h3>Öğrencilerin deneme net ortalaması</h3>
            <?= svg_cubuk_grafik($grafik, max(1, ceil(max($grafik) / 10) * 10), 'Öğrencilerin deneme net ortalaması') ?>
        <?php endif; ?>

        <h3>Öğrenciler</h3>
        <table class="tablo tablo-mobil-kart"><thead><tr><th>Öğrenci</th><?php if ($o['deg_ort'] !== null || $veri['sinif_deg']): ?><th>Değ. ort.</th><?php endif; ?><th>Yok / Ders</th><th>Geç</th><th>Net ort.</th><?php if ($o['puan_ort'] !== null): ?><th>Puan ort.</th><?php endif; ?></tr></thead><tbody>
        <?php foreach ($veri['ogrenciler'] as $x): ?>
            <tr><td data-etiket="Öğrenci"><b><?= e($x['ad']) ?></b></td>
                <?php if ($o['deg_ort'] !== null || $veri['sinif_deg']): ?><td data-etiket="Değ. ort."><?= $x['deg_ort'] !== null ? '<span class="puan-rozeti ' . puan_sinifi((int) round($x['deg_ort'])) . '">' . sayi_tr($x['deg_ort']) . '</span>' : '-' ?></td><?php endif; ?>
                <td data-etiket="Yok / Ders"><?= $x['yok'] ?> / <?= $x['ders'] ?></td><td data-etiket="Geç"><?= $x['gec'] ?></td>
                <td data-etiket="Net ort."><?= sayi_tr($x['net_ort']) ?></td>
                <?php if ($o['puan_ort'] !== null): ?><td data-etiket="Puan ort."><?= sayi_tr($x['puan_ort']) ?></td><?php endif; ?></tr>
        <?php endforeach; ?></tbody></table>

        <?php if ($veri['denemeler']): ?>
            <h3>Denemeler</h3>
            <table class="tablo tablo-mobil-kart"><thead><tr><th>Deneme</th><th>Tarih</th><th>Sınıf ort.</th><th>Katılan</th></tr></thead><tbody>
            <?php foreach ($veri['denemeler'] as $x): ?>
                <tr><td data-etiket="Deneme"><?= e($x['ad']) ?></td><td data-etiket="Tarih"><?= tarih_tr($x['tarih']) ?></td>
                    <td data-etiket="Sınıf ort."><?= sayi_tr($x['ort']) ?> <?= $x['tip'] === 'puanli' ? 'puan' : 'net' ?></td><td data-etiket="Katılan"><?= $x['katilan'] ?></td></tr>
            <?php endforeach; ?></tbody></table>
        <?php endif; ?>

        <?php if ($veri['sinif_deg']): ?>
            <h3>Sınıf değerlendirmeleri</h3>
            <?php foreach ($veri['sinif_deg'] as $a): ?>
                <div class="deger-kart deger-kart-sinif"><div class="deger-ust"><b><?= e(trim($a['ad'] . ' ' . $a['soyad'])) ?> · <?= hafta_araligi($a['hafta']) ?></b><span class="puan-rozeti <?= puan_sinifi((int) $a['puan']) ?>"><?= (int) $a['puan'] ?></span></div>
                    <?php if ($a['aciklama']): ?><p class="deger-metin"><?= nl2br(e($a['aciklama'])) ?></p><?php endif; ?></div>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endif;
    return ob_get_clean();
}

// ---------------- PDF ----------------
if (!empty($_GET['pdf'])) {
    require_once __DIR__ . '/../vendor/autoload.php';
    $govde = rapor_govdesi($tur, $veri, true);
    $html = '<!doctype html><html lang="tr"><head><meta charset="utf-8"><style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5px; color: #0F172A; }
        .ust { border-bottom: 2px solid #2563EB; padding-bottom: 8px; margin-bottom: 12px; }
        .kurum { font-size: 15px; font-weight: bold; color: #2563EB; } h1 { font-size: 17px; margin: 4px 0; }
        h3 { font-size: 12.5px; margin: 16px 0 6px; padding: 4px 8px; background: #EFF6FF; border-left: 3px solid #2563EB; }
        .ozet-izgara { width: 100%; } .ozet-kutu { display: inline-block; width: 22%; margin: 0 1% 8px 0; padding: 8px; border: 1px solid #E2E8F0; vertical-align: top; }
        .etiket { color: #64748B; font-size: 9.5px; } .sayi { font-size: 15px; font-weight: bold; color: #2563EB; } .sayi-hata { color: #B91C1C; } .sayi-uyari { color: #A16207; }
        .metin-kucuk, .metin-soluk { color: #64748B; font-size: 9px; }
        table { width: 100%; border-collapse: collapse; } th { background: #F1F5F9; text-align: left; padding: 5px; font-size: 9.5px; } td { padding: 5px; border-bottom: 1px solid #E2E8F0; }
        .deger-kart { border: 1px solid #E2E8F0; padding: 6px 8px; margin-bottom: 6px; } .deger-metin { margin: 4px 0 0; }
        .puan-rozeti { font-weight: bold; } .puan-iyi { color: #15803D; } .puan-orta { color: #A16207; } .puan-dusuk { color: #B91C1C; }
        .alt { margin-top: 20px; color: #94A3B8; font-size: 9px; }
    </style></head><body>'
        . '<div class="ust"><div class="kurum">' . e($kurumAdi) . '</div><h1>' . e($raporBasligi) . '</h1>'
        . '<div class="metin-soluk">' . e($donemEtiketi) . ' (' . tarih_tr($bas) . ' – ' . tarih_tr($bit) . ') · Oluşturma: ' . date('d.m.Y H:i') . '</div></div>'
        . $govde . '<div class="alt">Bu rapor ' . e(ayar('site_adi')) . ' tarafından otomatik oluşturulmuştur.</div></body></html>';

    $secenek = new Dompdf\Options();
    $secenek->set('defaultFont', 'DejaVu Sans');
    $secenek->set('isRemoteEnabled', false);
    $pdf = new Dompdf\Dompdf($secenek);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4');
    $pdf->render();
    $ad = 'rapor_' . preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT', $raporBasligi) ?: 'rapor') . '_' . $bas . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $ad . '"');
    header('Cache-Control: no-store');
    echo $pdf->output();
    exit;
}

$sayfaBasligi = 'Raporlar';
require __DIR__ . '/../cekirdek/ust.php';
$pdfAdresi = '?' . http_build_query(['tur' => $tur, 'donem' => $donem, 'tarih' => $tarih, 'sinif' => $sinif['id'] ?? null, 'ogrenci' => $ogrenci['id'] ?? null, 'pdf' => 1]);
?>

<!-- ================= SEÇİMLER ================= -->
<form method="get" class="kart rapor-secim">
    <div class="form-satir">
        <?php if ($rol !== 'veli'): ?>
            <div class="form-grup"><label for="tur">Rapor</label>
                <select id="tur" name="tur" data-otomatik-gonder>
                    <option value="ogrenci" <?= $tur === 'ogrenci' ? 'selected' : '' ?>>Öğrenci raporu</option>
                    <option value="sinif" <?= $tur === 'sinif' ? 'selected' : '' ?>>Sınıf raporu</option>
                </select></div>
            <div class="form-grup"><label for="sinif">Sınıf</label>
                <select id="sinif" name="sinif" data-otomatik-gonder>
                    <?php foreach ($siniflar as $s): ?><option value="<?= (int) $s['id'] ?>" <?= (int) $s['id'] === (int) ($sinif['id'] ?? 0) ? 'selected' : '' ?>><?= e($s['ad']) ?></option><?php endforeach; ?>
                </select></div>
        <?php endif; ?>
        <?php if ($tur === 'ogrenci'): ?>
            <div class="form-grup"><label for="ogrenci">Öğrenci</label>
                <select id="ogrenci" name="ogrenci" data-otomatik-gonder>
                    <?php foreach ($ogrenciler as $o): ?><option value="<?= (int) $o['id'] ?>" <?= (int) $o['id'] === (int) ($ogrenci['id'] ?? 0) ? 'selected' : '' ?>><?= e(kisi_adi($o)) ?></option><?php endforeach; ?>
                </select></div>
        <?php endif; ?>
    </div>
    <div class="form-satir">
        <div class="form-grup"><label for="donem">Dönem</label>
            <select id="donem" name="donem" data-otomatik-gonder>
                <option value="hafta" <?= $donem === 'hafta' ? 'selected' : '' ?>>Haftalık</option>
                <option value="ay" <?= $donem === 'ay' ? 'selected' : '' ?>>Aylık</option>
                <option value="yil" <?= $donem === 'yil' ? 'selected' : '' ?>>Yıllık (eğitim yılı)</option>
            </select></div>
        <div class="form-grup"><label for="tarih">Tarih</label><input type="date" id="tarih" name="tarih" value="<?= e($tarih) ?>" data-otomatik-gonder></div>
        <div class="form-grup form-grup-dugme"><button type="submit" class="dugme dugme-ikincil">Raporu göster</button></div>
    </div>
</form>

<!-- ================= RAPOR ================= -->
<div class="kart">
    <div class="kart-baslik">
        <div>
            <h2><?= e($raporBasligi) ?></h2>
            <p class="metin-soluk"><?= e($donemEtiketi) ?> · <?= tarih_tr($bas) ?> – <?= tarih_tr($bit) ?>
                <?= $rol === 'ogretmen' ? ' · Öğretmen raporunda değerlendirmeler yer almaz.' : '' ?>
                <?= $rol === 'veli' ? ' · Değerlendirme ve yoklama içinde bulunulan dönemi kapsar.' : '' ?></p>
        </div>
        <?php if ($veri): ?><a class="dugme" href="<?= e($pdfAdresi) ?>">PDF indir</a><?php endif; ?>
    </div>
    <?= rapor_govdesi($tur, $veri, false) ?>
</div>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
