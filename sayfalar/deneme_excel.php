<?php
// =====================================================================
// DENEME EXCEL ŞABLONU İNDİR (sadece admin / yönetici / süper admin)
// Kullanım: deneme_excel.php?id=DENEME&sinif=SINIF
// Deneme bu kurumun, sınıf da bu denemenin sınıfı olmalı; değilse "bulunamadı".
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';
require_once __DIR__ . '/../cekirdek/deneme.php';
require_once __DIR__ . '/../cekirdek/excel.php';

rol_gerekli(['admin', 'yonetici']);
$deneme = deneme_getir((int) ($_GET['id'] ?? 0));

$sinif = null;
foreach (deneme_siniflari($deneme['id']) as $s) {
    if ((int) $s['id'] === (int) ($_GET['sinif'] ?? 0)) $sinif = $s;
}
if (!$sinif) bulunamadi();

excel_sablonu_indir($deneme, deneme_dersleri($deneme['id']), $sinif, sinif_sonuclari($deneme, (int) $sinif['id']));
