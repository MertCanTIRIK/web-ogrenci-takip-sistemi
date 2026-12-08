<?php
// =====================================================================
// YARDIMCI FONKSİYONLAR
// Her sayfada işe yarayan küçük fonksiyonlar.
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }

/**
 * Ayar okur. Örnek: ayar('site_adi')
 * Parametre verilmezse bütün ayarları döndürür.
 */
function ayar(?string $anahtar = null)
{
    static $ayarlar = null;
    if ($ayarlar === null) {
        // Proje yeni indirildiyse ayarlar.php henüz yoktur (GitHub'a yüklenmez): ne yapılacağını söyle
        if (!is_file(__DIR__ . '/ayarlar.php')) {
            http_response_code(500);
            exit('Kurulum eksik: cekirdek/ayarlar.ornek.php dosyasını cekirdek/ayarlar.php adıyla kopyalayıp kendi bilgilerinizi yazın.');
        }
        $ayarlar = require __DIR__ . '/ayarlar.php';
    }
    return $anahtar === null ? $ayarlar : ($ayarlar[$anahtar] ?? null);
}

/**
 * Site içi adres üretir. Örnek: url('panel.php') -> /panel.php
 * Bütün bağlantılar buradan geçer; site ileride bir alt klasöre taşınırsa
 * sadece ayarlardaki 'kok_yol' değiştirilir.
 */
function url(string $yol = ''): string
{
    return rtrim(ayar('kok_yol') ?? '', '/') . '/' . ltrim($yol, '/');
}

/** Başka bir sayfaya gönderir ve bu sayfayı durdurur. */
function yonlendir(string $adres): never
{
    // Oturum güvenliği: Chrome, form gönderiminden sonraki yönlendirmede "yenileme" başlığını
    // (Cache-Control: max-age=0) taşır. F5 sanılmasın diye yönlendirme zamanı not edilir
    // (bkz. guvenlik.php -> sayfa_yenilendi_mi).
    if (session_status() === PHP_SESSION_ACTIVE) $_SESSION['yonlendirme_zamani'] = time();
    header('Location: ' . url($adres));
    exit;
}

/**
 * Bir sonraki sayfada gösterilecek bilgi mesajı bırakır.
 * tur: basari (yeşil), hata (kırmızı), uyari (sarı), bilgi (mavi)
 * Örnek: mesaj('Sınıf eklendi.', 'basari');
 */
function mesaj(string $metin, string $tur = 'bilgi'): void
{
    $_SESSION['mesajlar'][] = ['metin' => $metin, 'tur' => $tur];
}

/** Bekleyen mesajları ekrana basar ve siler (bir kez görünürler). */
function mesajlari_goster(): string
{
    $html = '';
    foreach ($_SESSION['mesajlar'] ?? [] as $m) {
        $html .= '<div class="mesaj mesaj-' . e($m['tur']) . '" role="alert">' . e($m['metin']) . '</div>';
    }
    unset($_SESSION['mesajlar']);
    return $html;
}

/** Formdan gelen değeri temiz şekilde alır (başındaki/sonundaki boşluklar silinir). */
function post(string $alan): string
{
    $deger = $_POST[$alan] ?? '';
    return is_string($deger) ? trim($deger) : '';
}

/** Verilen tarihin haftasının PAZARTESİ gününü döndürür (Y-m-d). Haftalık kayıtlar bununla tutulur. */
function hafta_baslangic(?string $tarih = null): string
{
    $t = new DateTime($tarih ?? 'now');
    $t->modify('monday this week');
    return $t->format('Y-m-d');
}

/** Haftanın aralığını yazar: 2026-10-19 -> "19.10 – 25.10.2026" */
function hafta_araligi(string $pazartesi): string
{
    $bas = strtotime($pazartesi);
    return date('d.m', $bas) . ' – ' . date('d.m.Y', strtotime('+6 days', $bas));
}

/** Tarihi Türkçe biçimde gösterir: 2026-10-21 -> 21.10.2026 */
function tarih_tr(?string $tarih, bool $saatli = false): string
{
    if (!$tarih) return '-';
    return date($saatli ? 'd.m.Y H:i' : 'd.m.Y', strtotime($tarih));
}

/** Para biçimi: 20000 -> 20.000,00 TL */
function para(float $tutar): string
{
    return number_format($tutar, 2, ',', '.') . ' TL';
}

/**
 * Puanın renk sınıfı (CSS): 85 ve üstü yeşil, 60-84 sarı, 60 altı kırmızı.
 * Örnek: <span class="puan-rozeti <?= puan_sinifi(72) ?>">72</span>
 */
function puan_sinifi(int $puan): string
{
    return $puan >= 85 ? 'puan-iyi' : ($puan >= 60 ? 'puan-orta' : 'puan-dusuk');
}

/** Seçilebilir temalar (numara => ad). Renkleri varliklar/stil.css içinde tanımlı. */
function tema_listesi(): array
{
    return [
        1 => 'Okyanus mavisi',
        2 => 'Akademi moru',
        3 => 'İndigo',
        4 => 'Gece mavisi ve turkuaz',
        5 => 'Lavanta',
        6 => 'Lacivert ve altın',
    ];
}

/** Rol kodunu ekranda gösterilecek Türkçe isme çevirir. */
function rol_adi(string $rol): string
{
    return [
        'super_admin' => 'Süper Admin',
        'admin'       => 'Admin',
        'yonetici'    => 'Yönetici',
        'ogretmen'    => 'Öğretmen',
        'veli'        => 'Veli',
        'ogrenci'     => 'Öğrenci',
        'muhasebeci'  => 'Muhasebeci',
    ][$rol] ?? $rol;
}

/**
 * Menü ve butonlar için küçük çizgi ikonlar (SVG).
 * İkon fontu yerine bunu kullanıyoruz: ekstra dosya inmez, site hafif kalır.
 */
function ikon(string $ad): string
{
    // Her ikonun çizim yolu (24x24 kutu içinde)
    $yollar = [
        'ana'        => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/>',
        'sinif'      => '<path d="M3 21h18"/><path d="M5 21V7l7-4 7 4v14"/><path d="M9 21v-6h6v6"/>',
        'kisiler'    => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0"/><path d="M16 4.5a3.5 3.5 0 0 1 0 7"/><path d="M18 14a6.5 6.5 0 0 1 3.5 6"/>',
        'yildiz'     => '<path d="M12 3l2.8 5.7 6.2.9-4.5 4.4 1 6.2L12 17.3 6.5 20.2l1-6.2L3 9.6l6.2-.9z"/>',
        'yoklama'    => '<rect x="4" y="4" width="16" height="17" rx="2"/><path d="M8 2v4M16 2v4M4 10h16"/><path d="M9 15l2 2 4-4"/>',
        'deneme'     => '<path d="M6 3h9l4 4v14H6z"/><path d="M14 3v5h5"/><path d="M9 13h7M9 17h5"/>',
        'para'       => '<rect x="2.5" y="6" width="19" height="13" rx="2"/><circle cx="12" cy="12.5" r="2.5"/><path d="M6 9.5v.01M18 15.5v.01"/>',
        'duyuru'     => '<path d="M4 10v4h3l6 4V6L7 10z"/><path d="M17 9a4 4 0 0 1 0 6"/>',
        'rapor'      => '<path d="M4 20V4"/><path d="M4 20h16"/><path d="M8 16v-4M12 16V8M16 16v-6"/>',
        'kitap'      => '<path d="M4 5a2 2 0 0 1 2-2h13v16H6a2 2 0 0 0-2 2z"/><path d="M4 19V5"/>',
        'arsiv'      => '<rect x="3" y="4" width="18" height="5" rx="1"/><path d="M5 9v11h14V9"/><path d="M10 13h4"/>',
        'kurum'      => '<path d="M3 21h18"/><path d="M4 21V9h16v12"/><path d="M12 3l9 6H3z"/><path d="M8 13v4M12 13v4M16 13v4"/>',
        'ayar'       => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>',
        'cikis'      => '<path d="M15 4h4v16h-4"/><path d="M10 8l-4 4 4 4"/><path d="M6 12h10"/>',
        'menu'       => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'kapat'      => '<path d="M6 6l12 12M18 6L6 18"/>',
        'gunes'      => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M2 12h2M20 12h2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
        'ay'         => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>',
        'daralt'     => '<path d="M15 6l-6 6 6 6"/>',
        'goz'        => '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/>',
    ];
    $yol = $yollar[$ad] ?? '';
    return '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" '
         . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $yol . '</svg>';
}
