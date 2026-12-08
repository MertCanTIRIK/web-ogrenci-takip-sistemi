<?php
// =====================================================================
// E-POSTA GÖNDERME
// - Ayarlardaki Gmail bilgileri DOLUYSA: PHPMailer ile gerçekten gönderir.
// - BOŞSA (geliştirme aşaması): e-postayı kayitlar/epostalar.log dosyasına
//   yazar. Böylece Gmail bağlamadan da kayıt/doğrulama test edilebilir.
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }

/**
 * E-postayı (HTML'siz düz yazı olarak) kayitlar/epostalar.log dosyasına yazar.
 * Sadece geliştirme sırasında kullanılır; kayitlar/ klasörü tarayıcıya kapalıdır.
 */
function eposta_gunluge_yaz(string $alici, string $konu, string $htmlIcerik): void
{
    $klasor = __DIR__ . '/../kayitlar';
    if (!is_dir($klasor)) mkdir($klasor, 0700, true);
    // Bağlantılar düz yazıda görünsün diye <a href="..."> içindeki adresler ayrıca yazılır
    preg_match_all('/href="([^"]+)"/', $htmlIcerik, $b);
    $kayit = "==== " . date('d.m.Y H:i:s') . " ====\n"
           . "Kime : {$alici}\nKonu : {$konu}\n"
           . trim(preg_replace('/\n\s*\n+/', "\n", strip_tags(str_replace(['<br>', '</p>', '</div>'], "\n", $htmlIcerik)))) . "\n"
           . (empty($b[1]) ? '' : "Bağlantı: " . html_entity_decode($b[1][0]) . "\n") . "\n";
    file_put_contents($klasor . '/epostalar.log', $kayit, FILE_APPEND | LOCK_EX);
}

/**
 * E-posta gönderir. Başarılıysa true döner.
 * Örnek: eposta_gonder('ali@ornek.com', 'Doğrulama kodu', '<p>Kodunuz: 123456</p>');
 */
function eposta_gonder(string $alici, string $konu, string $htmlIcerik): bool
{
    $a = ayar();

    // --- Gmail ayarlanmamışsa: dosyaya yaz (sadece geliştirme modunda) ---
    if (empty($a['smtp_kullanici']) || empty($a['smtp_sifre'])) {
        if (!$a['gelistirme']) return false;          // Yayında dosyaya yazmak YOK
        eposta_gunluge_yaz($alici, $konu, $htmlIcerik);
        return true;
    }

    // --- TEST: Gmail ayarlı olsa da kopyası dosyaya yazılsın mı? (sadece geliştirme modunda) ---
    if ($a['gelistirme'] && !empty($a['eposta_kopyasi_kaydet'])) {
        eposta_gunluge_yaz($alici, $konu, $htmlIcerik);
    }

    // --- Gmail ayarlıysa: PHPMailer ile gönder ---
    $otoYukleyici = __DIR__ . '/../vendor/autoload.php';    // Composer'ın oluşturduğu dosya
    if (!is_file($otoYukleyici)) return false;
    require_once $otoYukleyici;

    $posta = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $posta->isSMTP();
        $posta->Host       = $a['smtp_sunucu'];
        $posta->Port       = $a['smtp_port'];
        $posta->SMTPAuth   = true;
        $posta->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;   // Şifreli bağlantı
        $posta->Username   = trim($a['smtp_kullanici']);
        // Google şifreyi "abcd efgh ..." diye gruplu gösterir; boşluklu yapıştırılsa da çalışsın diye boşlukları sil
        $posta->Password   = preg_replace('/\s+/', '', $a['smtp_sifre']);
        $posta->CharSet    = 'UTF-8';                                             // Türkçe karakterler bozulmasın

        $posta->setFrom($a['smtp_kullanici'], $a['smtp_gonderen_adi']);
        $posta->addAddress($alici);
        $posta->isHTML(true);
        $posta->Subject = $konu;
        $posta->Body    = eposta_sablonu($konu, $htmlIcerik);
        $posta->AltBody = strip_tags($htmlIcerik);                                // HTML göstermeyen programlar için

        $posta->send();
        return true;
    } catch (Throwable $hata) {
        error_log('E-posta gönderilemedi: ' . $hata->getMessage());              // Hatayı sunucu günlüğüne yaz, ekrana değil
        return false;
    }
}

/**
 * E-postaların ortak görünümü.
 * NOT: E-posta programları (Gmail, Outlook) modern CSS'i desteklemez. Bu yüzden
 * düzen TABLO ile kurulur ve bütün stiller etiketlerin içine (style="...") yazılır.
 * Renkler sitenin ana teması (Okyanus mavisi) ile aynıdır.
 */
function eposta_sablonu(string $baslik, string $icerik): string
{
    $site = e(ayar('site_adi'));
    $yil  = date('Y');
    $b    = e($baslik);
    return <<<HTML
<!doctype html>
<html lang="tr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:0;background:#F1F5F9;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F1F5F9;padding:32px 12px;">
  <tr><td align="center">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;font-family:Arial,Helvetica,sans-serif;color:#0F172A;">

      <!-- ÜST BANT: logo işareti + site adı -->
      <tr><td style="background:#0F172A;border-radius:14px 14px 0 0;padding:22px 28px;">
        <table role="presentation" cellpadding="0" cellspacing="0"><tr>
          <td style="background:#2563EB;color:#FFFFFF;font-weight:bold;font-size:15px;width:40px;height:40px;text-align:center;border-radius:10px;">ÖT</td>
          <td style="padding-left:12px;color:#F1F5F9;font-size:17px;font-weight:bold;">{$site}</td>
        </tr></table>
      </td></tr>

      <!-- İÇERİK KARTI -->
      <tr><td style="background:#FFFFFF;padding:32px 28px 28px;border-left:1px solid #E2E8F0;border-right:1px solid #E2E8F0;">
        <h1 style="margin:0 0 16px;font-size:21px;line-height:1.3;color:#0F172A;">{$b}</h1>
        <div style="font-size:15px;line-height:1.65;color:#334155;">{$icerik}</div>
      </td></tr>

      <!-- ALT BİLGİ -->
      <tr><td style="background:#F8FAFC;border:1px solid #E2E8F0;border-top:0;border-radius:0 0 14px 14px;padding:18px 28px;font-size:12px;line-height:1.6;color:#64748B;">
        Bu e-posta {$site} tarafından otomatik gönderilmiştir, lütfen yanıtlamayın.<br>
        Bu işlemi siz yapmadıysanız bu e-postayı dikkate almayın veya kurumunuza haber verin.
      </td></tr>

      <tr><td style="text-align:center;padding:16px;font-size:11px;color:#94A3B8;">&copy; {$yil} {$site}</td></tr>
    </table>
  </td></tr>
</table>
</body></html>
HTML;
}

/**
 * E-posta içinde büyük, tıklanabilir buton + altında düz bağlantı
 * (buton görünmeyen e-posta programları için).
 */
function eposta_dugme(string $adres, string $yazi): string
{
    $a = e($adres);
    return '<table role="presentation" cellpadding="0" cellspacing="0" style="margin:24px 0 8px;"><tr>'
         . '<td style="background:#2563EB;border-radius:10px;">'
         . '<a href="' . $a . '" style="display:inline-block;padding:14px 28px;color:#FFFFFF;font-weight:bold;font-size:15px;text-decoration:none;">' . e($yazi) . '</a>'
         . '</td></tr></table>'
         . '<p style="font-size:12px;color:#64748B;margin:12px 0 0;">Buton çalışmazsa bu bağlantıyı tarayıcınıza yapıştırın:<br>'
         . '<a href="' . $a . '" style="color:#2563EB;word-break:break-all;">' . $a . '</a></p>';
}

/**
 * Kurum kaydı doğrulama kodu e-postası (kayıt, tekrar gönder ve doğrulanmamış giriş
 * aynı e-postayı kullanır; metin tek yerden değişsin diye burada).
 */
function dogrulama_kodu_gonder(string $eposta, ?string $ad, string $kod): bool
{
    $selam = $ad ? 'Merhaba ' . e($ad) . ',' : 'Merhaba,';
    return eposta_gonder($eposta, 'E-posta doğrulama kodunuz',
        "<p>{$selam}</p><p>Kurum kaydınızı tamamlamak için aşağıdaki kodu doğrulama ekranına girin:</p>"
        . eposta_kod($kod)
        . '<p style="font-size:13px;color:#64748B;">Kod <b>15 dakika</b> geçerlidir. Kodu kimseyle paylaşmayın.</p>');
}

/** Doğrulama kodu kutusu: büyük, aralıklı rakamlar. */
function eposta_kod(string $kod): string
{
    return '<div style="margin:20px 0;padding:18px;background:#EFF6FF;border:1px dashed #93C5FD;border-radius:12px;'
         . 'text-align:center;font-size:32px;font-weight:bold;letter-spacing:10px;color:#1D4ED8;font-family:Consolas,Menlo,monospace;">'
         . e($kod) . '</div>';
}
