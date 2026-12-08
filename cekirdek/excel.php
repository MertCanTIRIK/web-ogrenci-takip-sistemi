<?php
// =====================================================================
// EXCEL İŞLEMLERİ (PhpSpreadsheet kütüphanesi ile)
//  - Deneme sonuç şablonu oluşturma (indirme)
//  - Doldurulmuş şablonu okuma (yükleme)
//
// Desteklenen dosyalar: .xlsx (Excel), .xls (eski Excel), .ods (LibreOffice /
// Google E-Tablolar), .csv (her program; Türkçe Excel'in ";" ayraçlı CSV'si dahil).
//
// GÜVENLİK:
//  - En fazla 2 MB, en fazla 2000 satır
//  - Dosya türü uzantıdan değil İÇERİĞİNDEN anlaşılır
//  - Dosya sunucuya KAYDEDİLMEZ (PHP'nin geçici dosyasından okunur)
//  - Formüller çalıştırılmaz, sadece değerler okunur
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }

require_once __DIR__ . '/../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/** Şablonun 2. satırındaki sütun başlıkları (okurken de aynısı beklenir). */
function excel_basliklari(array $deneme, array $dersler): array
{
    $b = ['Kayıt No', 'Ad Soyad'];
    foreach ($dersler as $d) {
        if ($deneme['tip'] === 'puanli') { $b[] = $d['ad'] . ' Puan'; }
        else { $b[] = $d['ad'] . ' D'; $b[] = $d['ad'] . ' Y'; }
    }
    return $b;
}

/**
 * Şablonu oluşturup tarayıcıya İNDİRME olarak gönderir.
 * $sonuc: sinif_sonuclari() çıktısı (mevcut sonuçlar şablona dolu gelir)
 */
function excel_sablonu_indir(array $deneme, array $dersler, array $sinif, array $sonuc): never
{
    $puanli = $deneme['tip'] === 'puanli';
    $x = new Spreadsheet();
    $sayfa = $x->getActiveSheet();
    $sayfa->setTitle('Sonuclar');
    $basliklar = excel_basliklari($deneme, $dersler);
    $sonSutun = Coordinate::stringFromColumnIndex(count($basliklar));

    // 1. satır: bu dosyanın hangi deneme / sınıfa ait olduğu (yüklemede kontrol edilir)
    $sayfa->setCellValue('A1', "Deneme: {$deneme['ad']} | Deneme No: {$deneme['id']} | Sınıf: {$sinif['ad']} | Sınıf No: {$sinif['id']} | Bu satırı ve başlıkları değiştirmeyin.");
    $sayfa->mergeCells("A1:{$sonSutun}1");
    $sayfa->getStyle('A1')->getFont()->setBold(true)->getColor()->setRGB('475569');

    // 2. satır: başlıklar (mavi zemin, beyaz kalın yazı)
    $sayfa->fromArray($basliklar, null, 'A2');
    $baslikStili = $sayfa->getStyle("A2:{$sonSutun}2");
    $baslikStili->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
    $baslikStili->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('2563EB');

    // 3. satırdan itibaren öğrenciler (varsa mevcut sonuçlarla)
    $satir = 3;
    foreach ($sonuc['ogrenciler'] as $oid => $o) {
        $degerler = [$oid, $o['ad']];
        foreach ($dersler as $d) {
            $r = $o['dersler'][(int) $d['ders_id']] ?? null;
            if ($puanli) { $degerler[] = $r ? (float) $r['puan'] : null; }
            else { $degerler[] = $r ? (int) $r['dogru'] : null; $degerler[] = $r ? (int) $r['yanlis'] : null; }
        }
        $sayfa->fromArray($degerler, null, 'A' . $satir, true);
        $satir++;
    }
    $sonSatir = max(3, $satir - 1);

    // Excel'in kendisi de hatalı girişi engellesin: D/Y için 0..soru, puan için 0..100
    $sutun = 3;
    foreach ($dersler as $d) {
        $adet = $puanli ? 1 : 2;
        for ($i = 0; $i < $adet; $i++) {
            $harf = Coordinate::stringFromColumnIndex($sutun++);
            $kural = new DataValidation();
            $kural->setType($puanli ? DataValidation::TYPE_DECIMAL : DataValidation::TYPE_WHOLE)
                  ->setOperator(DataValidation::OPERATOR_BETWEEN)
                  ->setFormula1('0')->setFormula2($puanli ? '100' : (string) (int) $d['soru_sayisi'])
                  ->setAllowBlank(true)->setShowErrorMessage(true)
                  ->setErrorTitle('Geçersiz değer')
                  ->setError($puanli ? 'Puan 0 ile 100 arasında olmalı.' : "0 ile {$d['soru_sayisi']} arasında tam sayı girin.");
            $sayfa->setDataValidation("{$harf}3:{$harf}{$sonSatir}", $kural);
        }
    }

    // Görünüm: sütun genişlikleri, ilk iki sütun ve başlıklar kaydırınca sabit kalsın
    $sayfa->getColumnDimension('A')->setWidth(10);
    $sayfa->getColumnDimension('B')->setWidth(28);
    for ($i = 3; $i <= count($basliklar); $i++) $sayfa->getColumnDimensionByColumn($i)->setWidth(14);
    $sayfa->freezePane('C3');

    // Dosya adı: Türkçe karakterli ad + her tarayıcıda çalışan düz ad
    $duzAd = 'deneme_' . $deneme['id'] . '_' . preg_replace('/[^A-Za-z0-9]+/', '_', iconv('UTF-8', 'ASCII//TRANSLIT', $sinif['ad']) ?: 'sinif') . '.xlsx';
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $duzAd . '"; filename*=UTF-8\'\'' . rawurlencode($deneme['ad'] . ' - ' . $sinif['ad'] . '.xlsx'));
    header('Cache-Control: no-store');
    IOFactory::createWriter($x, 'Xlsx')->save('php://output');
    exit;
}

/** Hücre değerini düz yazıya çevirir: 35.0 -> "35", boş -> "" */
function excel_hucre($v): string
{
    if ($v === null) return '';
    if (is_float($v) && floor($v) == $v) return (string) (int) $v;
    return trim((string) $v);
}

/**
 * Yüklenen dosyayı okur ve doğrular.
 * Dönen: [ $veri, $hatalar ]
 *   $veri = [ogrenciId => [dersId => ['dogru'=>..,'yanlis'=>..] | ['puan'=>..]]]
 */
function excel_sonuclari_oku(?array $dosya, array $deneme, array $dersler, int $sinifId, array $ogrenciAdlari): array
{
    // ---------------- DOSYA KONTROLLERİ ----------------
    if (!$dosya || ($dosya['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return [[], ['Bir dosya seçin.']];
    if (in_array($dosya['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $dosya['size'] > 2 * 1024 * 1024) {
        return [[], ['Dosya çok büyük (en fazla 2 MB).']];
    }
    if ($dosya['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($dosya['tmp_name'])) return [[], ['Dosya yüklenemedi, tekrar deneyin.']];

    $uzanti = strtolower(pathinfo((string) $dosya['name'], PATHINFO_EXTENSION));
    if (!in_array($uzanti, ['xlsx', 'xls', 'ods', 'csv'], true)) return [[], ['Sadece .xlsx, .xls, .ods veya .csv dosyası yükleyebilirsiniz.']];

    $okunacak = $dosya['tmp_name'];
    $geciciCsv = null;
    try {
        // Dosya türünü İÇERİĞİNDEN anla (uzantısı değiştirilmiş dosya kabul edilmez)
        $tur = IOFactory::identify($okunacak, ['Xlsx', 'Xls', 'Ods', 'Csv']);
        $okuyucu = IOFactory::createReader($tur);
        $okuyucu->setReadDataOnly(true);                                  // Biçim, resim, makro okunmaz
        if ($tur === 'Csv') {
            // Türkçe Windows Excel CSV'yi Windows-1254 kodlamasıyla kaydeder (ı, ş, ğ bozulur).
            // Dosya geçerli UTF-8 değilse Windows-1254'ten UTF-8'e çevrilir; baştaki BOM işareti silinir.
            $icerik = file_get_contents($okunacak);
            $icerik = preg_replace('/^\xEF\xBB\xBF/', '', $icerik);
            if (!mb_check_encoding($icerik, 'UTF-8')) $icerik = mb_convert_encoding($icerik, 'UTF-8', 'Windows-1254');
            $geciciCsv = tempnam(sys_get_temp_dir(), 'ots');
            file_put_contents($geciciCsv, $icerik);
            $okunacak = $geciciCsv;
            $okuyucu->setInputEncoding('UTF-8');
            $okuyucu->setDelimiter(null);                                 // "," veya ";" otomatik algılanır
        }
        $satirlar = $okuyucu->load($okunacak)->getActiveSheet()->toArray(null, false, false, false);
    } catch (Throwable $h) {
        return [[], ['Dosya okunamadı. Bozuk olabilir veya desteklenmeyen bir biçimde kaydedilmiş.']];
    } finally {
        if ($geciciCsv && is_file($geciciCsv)) unlink($geciciCsv);        // Geçici dosya hemen silinir
    }

    if (count($satirlar) > 2002) return [[], ['Dosyada çok fazla satır var (en fazla 2000 öğrenci).']];

    // ---------------- ŞABLON KONTROLLERİ ----------------
    $bilgi = excel_hucre($satirlar[0][0] ?? '');
    // "Deneme No: 12 | Sınıf: 9-A | Sınıf No: 3" -> Türkçe harfe bağlı kalmadan iki numarayı da bul
    if (!preg_match('/Deneme No:\s*(\d+)/', $bilgi, $m1) || !preg_match('/f No:\s*(\d+)/', $bilgi, $m2)) {
        return [[], ['Bu dosya sistemin şablonu değil. Önce "şablonu indir" ile şablonu indirip onu doldurun (1. satırı silmeyin).']];
    }
    if ((int) $m1[1] !== (int) $deneme['id']) return [[], ['Bu dosya BAŞKA bir denemeye ait. Bu denemenin şablonunu indirin.']];
    if ((int) $m2[1] !== $sinifId)            return [[], ['Bu dosya BAŞKA bir sınıfa ait. Sayfanın üstünden doğru sınıfı seçin veya bu sınıfın şablonunu indirin.']];

    $beklenen = array_map(fn($b) => mb_strtolower($b), excel_basliklari($deneme, $dersler));
    $gelen = array_map(fn($b) => mb_strtolower(excel_hucre($b)), array_slice($satirlar[1] ?? [], 0, count($beklenen)));
    if ($gelen !== $beklenen) return [[], ['Sütun başlıkları değiştirilmiş veya sırası bozulmuş. Şablonu yeniden indirin.']];

    // ---------------- SATIRLARI OKU ----------------
    $veri = []; $hatalar = []; $puanli = $deneme['tip'] === 'puanli';
    foreach (array_slice($satirlar, 2) as $i => $s) {
        $satirNo = $i + 3;                                         // Excel'deki gerçek satır numarası
        $hucreler = array_map('excel_hucre', $s);
        if (implode('', $hucreler) === '') continue;                // Boş satırı atla

        $no = $hucreler[0] ?? '';
        if (!ctype_digit($no) || !isset($ogrenciAdlari[(int) $no])) {
            $hatalar[] = "{$satirNo}. satır: Kayıt No \"{$no}\" bu sınıfta bulunamadı (Kayıt No sütununu değiştirmeyin).";
            continue;
        }
        if (isset($veri[(int) $no])) { $hatalar[] = "{$satirNo}. satır: bu öğrenci dosyada iki kez var."; continue; }

        $sutun = 2;
        foreach ($dersler as $d) {
            if ($puanli) { $veri[(int) $no][(int) $d['ders_id']] = ['puan' => $hucreler[$sutun++] ?? '']; }
            else { $veri[(int) $no][(int) $d['ders_id']] = ['dogru' => $hucreler[$sutun++] ?? '', 'yanlis' => $hucreler[$sutun++] ?? '']; }
        }
    }
    if (!$veri && !$hatalar) $hatalar[] = 'Dosyada öğrenci satırı bulunamadı.';
    return [$veri, $hatalar];
}
