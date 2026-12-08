<?php
// =====================================================================
// MUHASEBE PDF (Dompdf kütüphanesi ile)
//  ?ogrenci=ID&tur=taksit&plan=PLAN  -> o planın taksit planı
//  ?ogrenci=ID&tur=rapor&plan=PLAN   -> tek yılın muhasebe raporu
//  ?ogrenci=ID&tur=rapor             -> TÜM ZAMANLAR muhasebe raporu
// Kim indirebilir: muhasebe sayfasıyla aynı kural (muhasebe_ogrencisi).
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';
require_once __DIR__ . '/../cekirdek/muhasebe.php';
require_once __DIR__ . '/../vendor/autoload.php';

rol_gerekli(array_merge(muhasebe_rolleri(), ['veli', 'ogrenci']));
$ogr = muhasebe_ogrencisi((int) ($_GET['ogrenci'] ?? 0));        // Yetkisizse burada durur
$tur = ($_GET['tur'] ?? '') === 'taksit' ? 'taksit' : 'rapor';

// Hangi planlar? (plan verildiyse SADECE bu öğrencinin o planı)
$planlar = ogrenci_planlari((int) $ogr['id']);
if (!empty($_GET['plan'])) {
    $planlar = array_values(array_filter($planlar, fn($p) => (int) $p['id'] === (int) $_GET['plan']));
    if (!$planlar) bulunamadi();
} elseif ($tur === 'taksit') {
    bulunamadi();                                                 // Taksit planı için plan seçilmeli
}
$planlar = array_reverse($planlar);                               // Raporda eskiden yeniye

$kurumAdi = deger("SELECT ad FROM kurumlar WHERE id = ?", [$ogr['kurum_id']]);
$baslik = $tur === 'taksit' ? 'Taksit Planı' : (count($planlar) === 1 && !empty($_GET['plan']) ? 'Muhasebe Raporu (' . $planlar[0]['ad'] . ')' : 'Muhasebe Raporu (Tüm Zamanlar)');

// ---------------- PDF İÇERİĞİ (HTML) ----------------
ob_start();
?>
<!doctype html>
<html lang="tr"><head><meta charset="utf-8">
<style>
    /* DejaVu Sans: Dompdf ile gelen, Türkçe karakterleri (ğ, ş, İ, ı) eksiksiz gösteren yazı tipi */
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5px; color: #0F172A; }
    .ust { border-bottom: 2px solid #2563EB; padding-bottom: 8px; margin-bottom: 14px; }
    .kurum { font-size: 15px; font-weight: bold; color: #2563EB; }
    h1 { font-size: 17px; margin: 4px 0 2px; }
    .bilgi { color: #64748B; }
    h2 { font-size: 13px; margin: 18px 0 6px; padding: 5px 8px; background: #EFF6FF; border-left: 3px solid #2563EB; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
    th { background: #F1F5F9; text-align: left; padding: 5px 6px; border-bottom: 1px solid #CBD5E1; font-size: 9.5px; }
    td { padding: 5px 6px; border-bottom: 1px solid #E2E8F0; }
    .sag { text-align: right; }
    .ozet td { border: 0; padding: 2px 6px; }
    .ozet td.deger { text-align: right; font-weight: bold; }
    .odendi { color: #15803D; } .gecikti { color: #B91C1C; font-weight: bold; } .kismi { color: #A16207; }
    .alt { margin-top: 24px; color: #94A3B8; font-size: 9px; border-top: 1px solid #E2E8F0; padding-top: 6px; }
</style></head><body>

<div class="ust">
    <div class="kurum"><?= e($kurumAdi) ?></div>
    <h1><?= e($baslik) ?></h1>
    <div class="bilgi">Öğrenci: <b><?= e(kisi_adi($ogr)) ?></b> · Oluşturma: <?= date('d.m.Y H:i') ?></div>
</div>

<?php if (!$planlar): ?><p>Ücret planı bulunmuyor.</p><?php endif; ?>

<?php $genelToplam = $genelOdenen = 0;
foreach ($planlar as $p): $oz = plan_ozeti($p);
    if ($p['durum'] !== 'iptal') { $genelOdenen += $oz['odenen']; } ?>
    <h2><?= e($p['ad']) ?> — <?= tarih_tr($p['baslangic']) ?> / <?= tarih_tr($p['bitis']) ?> (<?= e(plan_durum_adi($p['durum'])) ?>)</h2>
    <table class="ozet">
        <tr><td>Yıllık ücret</td><td class="deger"><?= para((float) $p['yillik_tutar']) ?></td>
            <td>Önceki yıldan devreden</td><td class="deger"><?= para((float) $p['devreden_tutar']) ?></td></tr>
        <tr><td>Toplam</td><td class="deger"><?= kurus_tl($oz['toplam']) ?></td>
            <td>Ödenen</td><td class="deger"><?= kurus_tl($oz['odenen']) ?></td></tr>
        <tr><td><?= $p['durum'] === 'iptal' ? 'İptal edilen borç' : ($p['durum'] === 'kapandi' ? 'Sonraki yıla devredilen' : 'Kalan') ?></td>
            <td class="deger"><?= kurus_tl($oz['kalan']) ?></td>
            <td><?= $p['durum'] === 'iptal' ? 'İptal tarihi' : '' ?></td><td class="deger"><?= $p['durum'] === 'iptal' ? tarih_tr($p['iptal_tarihi']) : '' ?></td></tr>
    </table>

    <table>
        <tr><th>Taksit</th><th>Son ödeme tarihi</th><th class="sag">Tutar</th><th class="sag">Ödenen</th><th>Durum</th></tr>
        <?php foreach ($oz['taksitler'] as $t): [$durumAdi] = taksit_durum($t['durum_kodu']); ?>
            <tr><td><?= (int) $t['sira'] ?></td><td><?= tarih_tr($t['son_odeme_tarihi']) ?></td>
                <td class="sag"><?= kurus_tl($t['tutar_kurus']) ?></td><td class="sag"><?= kurus_tl($t['odenen_kurus']) ?></td>
                <td class="<?= e($t['durum_kodu']) ?>"><?= e($durumAdi) ?></td></tr>
        <?php endforeach; ?>
    </table>

    <?php if ($tur === 'rapor'): $odemeler = satirlar("SELECT * FROM odemeler WHERE plan_id = ? AND durum = 'aktif' ORDER BY odeme_tarihi, id", [$p['id']]); ?>
        <table>
            <tr><th>Ödeme tarihi</th><th class="sag">Tutar</th><th>Yöntem</th><th>Açıklama</th></tr>
            <?php foreach ($odemeler as $o): ?>
                <tr><td><?= tarih_tr($o['odeme_tarihi']) ?></td><td class="sag"><?= para((float) $o['tutar']) ?></td>
                    <td><?= e(odeme_yontemleri()[$o['yontem']] ?? $o['yontem']) ?></td><td><?= e($o['aciklama'] ?? '') ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$odemeler): ?><tr><td colspan="4">Ödeme yok.</td></tr><?php endif; ?>
        </table>
    <?php endif; ?>
<?php endforeach; ?>

<?php if ($tur === 'rapor' && count($planlar) > 1): ?>
    <h2>Genel toplam</h2>
    <table class="ozet"><tr><td>Bütün yıllarda yapılan toplam ödeme</td><td class="deger"><?= kurus_tl($genelOdenen) ?></td></tr></table>
<?php endif; ?>

<div class="alt">Bu belge <?= e(ayar('site_adi')) ?> tarafından otomatik oluşturulmuştur. Resmi makbuz yerine geçmez.</div>
</body></html>
<?php
$html = ob_get_clean();

// ---------------- PDF OLUŞTUR VE İNDİR ----------------
$secenek = new Dompdf\Options();
$secenek->set('defaultFont', 'DejaVu Sans');
$secenek->set('isRemoteEnabled', false);          // Güvenlik: PDF içine internetten dosya çekilemez
$pdf = new Dompdf\Dompdf($secenek);
$pdf->loadHtml($html, 'UTF-8');
$pdf->setPaper('A4');
$pdf->render();

$dosyaAdi = ($tur === 'taksit' ? 'taksit_plani_' : 'muhasebe_raporu_') . preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT', kisi_adi($ogr)) ?: 'ogrenci') . '.pdf';
header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $dosyaAdi . '"');
header('Cache-Control: no-store');
echo $pdf->output();
