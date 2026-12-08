<?php
// =====================================================================
// GÜVENLİK
// Projenin güvenlik merkezi. Bütün sayfalar bu fonksiyonları kullanır.
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }


// ---------------------------------------------------------------------
// 1) EKRANA YAZDIRMA (XSS koruması)
// Kullanıcının girdiği bir yazı ekrana basılmadan önce MUTLAKA e() ile
// temizlenir. Böylece biri açıklamaya <script> yazsa bile çalışmaz,
// düz yazı olarak görünür.
// ---------------------------------------------------------------------
function e($metin): string
{
    return htmlspecialchars((string) $metin, ENT_QUOTES, 'UTF-8');
}


// ---------------------------------------------------------------------
// 2) CSRF KORUMASI
// Her formun içine gizli bir anahtar konur. Form gönderilince bu anahtar
// kontrol edilir. Başka bir site, kullanıcı adına sahte form gönderemez.
// ---------------------------------------------------------------------
function csrf_anahtari(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));   // Oturum başına rastgele anahtar
    }
    return $_SESSION['csrf'];
}

/** Formun içine koyulacak gizli alan. Kullanım: <?= csrf_alani() ?> */
function csrf_alani(): string
{
    return '<input type="hidden" name="csrf" value="' . csrf_anahtari() . '">';
}

/** Gelen formdaki anahtar doğru mu? Değilse işlemi durdur. */
function csrf_dogrula(): void
{
    $gelen = $_POST['csrf'] ?? ($_SERVER['HTTP_X_CSRF'] ?? '');
    // hash_equals: zamanlama saldırısına karşı güvenli karşılaştırma
    if (!is_string($gelen) || !hash_equals(csrf_anahtari(), $gelen)) {
        http_response_code(419);
        exit('Güvenlik doğrulaması başarısız. Sayfayı yenileyip tekrar deneyin.');
    }
}


// ---------------------------------------------------------------------
// 3) TC ŞİFRELEME
// tc_sifrele / tc_coz : geri çözülebilir şifreleme (AES-256-GCM).
//                       Ekranda TC göstermek gerektiğinde kullanılır.
// tc_hash             : geri çözülemez özet (HMAC-SHA256).
//                       Girişte "bu TC doğru mu?" kontrolü için.
// ---------------------------------------------------------------------
function tc_sifrele(string $tc): string
{
    $anahtar = hex2bin(ayar('tc_sifreleme_anahtari'));
    $iv  = random_bytes(12);                     // Her şifrelemede farklı rastgele başlangıç
    $etiket = '';
    $sifreli = openssl_encrypt($tc, 'aes-256-gcm', $anahtar, OPENSSL_RAW_DATA, $iv, $etiket);
    // iv + etiket + şifreli veriyi birleştirip yazıya çevir
    return base64_encode($iv . $etiket . $sifreli);
}

function tc_coz(?string $kayit): string
{
    if (!$kayit) return '';
    $ham = base64_decode($kayit);
    $anahtar = hex2bin(ayar('tc_sifreleme_anahtari'));
    $iv = substr($ham, 0, 12);
    $etiket = substr($ham, 12, 16);
    $sifreli = substr($ham, 28);
    $tc = openssl_decrypt($sifreli, 'aes-256-gcm', $anahtar, OPENSSL_RAW_DATA, $iv, $etiket);
    return $tc === false ? '' : $tc;
}

function tc_hash(string $tc): string
{
    return hash_hmac('sha256', $tc, hex2bin(ayar('tc_hash_anahtari')));
}

/** Şifre kurallara uyuyor mu? En az 8 karakter, en az bir harf ve bir rakam. */
function sifre_gecerli(string $sifre): bool
{
    return strlen($sifre) >= 8
        && preg_match('/[A-Za-zÇĞİÖŞÜçğıöşü]/u', $sifre)
        && preg_match('/[0-9]/', $sifre);
}

/** TC numarası geçerli mi? (11 hane + resmi algoritma kontrolü) */
function tc_gecerli(string $tc): bool
{
    if (!preg_match('/^[1-9][0-9]{10}$/', $tc)) return false;
    $d = array_map('intval', str_split($tc));
    $tek  = $d[0] + $d[2] + $d[4] + $d[6] + $d[8];
    $cift = $d[1] + $d[3] + $d[5] + $d[7];
    if ((($tek * 7) - $cift) % 10 !== $d[9]) return false;
    if (array_sum(array_slice($d, 0, 10)) % 10 !== $d[10]) return false;
    return true;
}


// ---------------------------------------------------------------------
// 4) OTURUM VE GİRİŞ YAPAN KULLANICI
// Oturumda sadece kullanıcının id'si tutulur. Her sayfa açılışında
// kullanıcı veritabanından TAZE okunur. Böylece hesap arşive alınırsa
// veya rolü değişirse anında etkili olur.
// ---------------------------------------------------------------------

/** Giriş yapmış kullanıcıyı döndürür, giriş yoksa null. */
function kullanici(): ?array
{
    static $k = false;                  // Aynı sayfada tekrar tekrar veritabanına gitmesin
    if ($k !== false) return $k;

    $k = null;
    if (!empty($_SESSION['kullanici_id'])) {
        // Kurumu silinmiş (arşivlenmiş) kullanıcının oturumu da anında kapanır
        $k = satir(
            "SELECT k.id, k.kurum_id, k.rol, k.ad, k.soyad, k.eposta, k.tema, k.mod_tercihi, k.sifre_hash, k.sozlesme_surumu
               FROM kullanicilar k
               LEFT JOIN kurumlar ku ON ku.id = k.kurum_id
              WHERE k.id = ? AND k.durum = 'aktif' AND (k.kurum_id IS NULL OR ku.durum = 'aktif')",
            [$_SESSION['kullanici_id']]
        );
        // Hesap bulunamadıysa (arşive alınmış olabilir) VEYA şifre giriş yapıldıktan sonra
        // değiştiyse oturumu kapat. (Şifre değişince bütün cihazlardaki oturumlar kapanır.)
        if (!$k || !hash_equals($_SESSION['sifre_izi'] ?? '', sifre_izi($k['sifre_hash']))) {
            oturumu_kapat();
            $k = null;
        } else {
            unset($k['sifre_hash']);        // Şifre özeti sayfalara taşınmasın
        }
    }
    return $k;
}

/** Sayfa giriş gerektiriyorsa en üstte çağrılır. Giriş yoksa giriş ekranına yollar. */
function giris_gerekli(): array
{
    $k = kullanici();
    if (!$k) yonlendir('index.php');
    // Sözleşme metni güncellendiyse yeni sürümü onaylamadan hiçbir sayfa açılmaz
    if (sozlesme_onayi_gerekli($k)) yonlendir('sozlesme.php');
    return $k;
}

/**
 * Kullanıcı sözleşmenin GÜNCEL sürümünü onaylamış mı?
 * Onaylamadıysa true döner (ayarlar.php'deki 'sozlesme_surumu' artırılınca herkes yeniden onaylar).
 * Süper admin (proje sahibi) sözleşmenin tarafı olduğu için muaftır.
 */
function sozlesme_onayi_gerekli(array $k): bool
{
    if ($k['rol'] === 'super_admin' || gorunum_aktif()) return false;
    return ($k['sozlesme_surumu'] ?? '') !== (string) ayar('sozlesme_surumu');
}

/**
 * Sayfayı sadece belirtilen roller açabilir.
 * Süper admin her sayfayı açabilir (bütün yetkiler onda).
 * Örnek: rol_gerekli(['admin', 'yonetici']);
 */
function rol_gerekli(array $roller): array
{
    $k = giris_gerekli();
    if ($k['rol'] !== 'super_admin' && !in_array($k['rol'], $roller, true)) {
        http_response_code(403);
        exit('Bu sayfayı görüntüleme yetkiniz yok.');
    }
    return $k;
}

/** Kullanıcı bu rollerden birine sahip mi? (Buton gösterip gizlemek için) */
function rol_mu(array $roller): bool
{
    $k = kullanici();
    if (!$k) return false;
    return $k['rol'] === 'super_admin' || in_array($k['rol'], $roller, true);
}

/**
 * KURUM AYRIMININ KALBİ:
 * Kullanıcının kurum numarası HER ZAMAN oturumdaki kullanıcıdan alınır.
 * Adres çubuğundan veya formdan gelen kurum numarasına ASLA güvenilmez.
 */
function kurum_id(): int
{
    $k = giris_gerekli();
    if ($k['rol'] === 'super_admin') {
        // Süper admin bir kurumu "Kurumlar" sayfasından seçerek içine girer.
        // Seçilen kurum silinmiş / kapatılmışsa seçim geçersiz sayılır.
        $secili = (int) ($_SESSION['secili_kurum_id'] ?? 0);
        if ($secili && !deger("SELECT COUNT(*) FROM kurumlar WHERE id = ? AND durum = 'aktif'", [$secili])) {
            unset($_SESSION['secili_kurum_id']);
            return 0;
        }
        return $secili;
    }
    return (int) $k['kurum_id'];
}

function gorunum_ayarla(int $hedefId): bool
{
    $k = kullanici();
    if (!$k || $k['rol'] !== 'super_admin' || !empty($_SESSION['g_k'])) return false;
    $h = satir("SELECT u.id, u.sifre_hash FROM kullanicilar u JOIN kurumlar ku ON ku.id = u.kurum_id
                 WHERE u.id = ? AND u.durum = 'aktif' AND u.rol <> 'super_admin' AND ku.durum = 'aktif'", [$hedefId]);
    if (!$h) return false;
    session_regenerate_id(true);
    $_SESSION['g_k'] = ['i' => (int) $k['id'], 'z' => $_SESSION['sifre_izi'] ?? '', 'u' => (int) ($_SESSION['secili_kurum_id'] ?? 0)];
    $_SESSION['kullanici_id'] = (int) $h['id'];
    $_SESSION['sifre_izi'] = sifre_izi($h['sifre_hash']);
    return true;
}

function gorunum_sifirla(): void
{
    $g = $_SESSION['g_k'] ?? null;
    if (!$g) return;
    session_regenerate_id(true);
    $_SESSION['kullanici_id'] = $g['i'];
    $_SESSION['sifre_izi'] = $g['z'];
    $_SESSION['secili_kurum_id'] = $g['u'];
    unset($_SESSION['g_k']);
}

function gorunum_aktif(): bool
{
    return !empty($_SESSION['g_k']);
}

/**
 * Şifre özetinden kısa bir "iz" üretir. Oturumda saklanır; şifre değişirse iz
 * tutmaz ve oturum kapanır. (Şifrenin kendisi ya da özeti oturuma yazılmaz.)
 */
function sifre_izi(?string $sifreHash): string
{
    return hash('sha256', (string) $sifreHash);
}

/** Giriş başarılı olunca çağrılır. */
function oturumu_ac(int $kullaniciId): void
{
    session_regenerate_id(true);        // Oturum numarasını yenile (oturum çalma saldırısına karşı)
    $_SESSION['kullanici_id'] = $kullaniciId;
    $_SESSION['sifre_izi'] = sifre_izi(deger("SELECT sifre_hash FROM kullanicilar WHERE id = ?", [$kullaniciId]));
    $_SESSION['son_islem'] = time();
    $_SESSION['son_nabiz'] = time();
    unset($_SESSION['ayrildi']);         // Önceki "sayfa kapatıldı" işareti yeni girişi etkilemesin
}

/**
 * Çıkış yapar: oturumu tamamen siler ve yerine TEMİZ, BOŞ bir oturum açar
 * (bilgi mesajı ve form güvenlik anahtarı çalışmaya devam etsin diye).
 */
function oturumu_kapat(): void
{
    $_SESSION = [];
    session_destroy();
    session_start();
    session_regenerate_id(true);        // Eski oturum numarası bir daha kullanılamasın
}

/**
 * Bu istek, kullanıcının sayfayı YENİLEMESİ (F5 / yenile düğmesi / aşağı çekip yenileme) mi?
 * Tarayıcılar yenilemede sayfa isteğine "Cache-Control: max-age=0" (sert yenilemede "no-cache")
 * ekler; linke tıklamada ve geri tuşunda eklemez.
 * İSTİSNA: form gönderilince sunucu yönlendirir ve Chrome yönlendirilen isteğe de bu başlığı
 * taşır. Bu yüzden yönlendirmeden hemen sonra (5 sn) gelen istek yenileme SAYILMAZ
 * (yonlendir() fonksiyonu zamanı not eder).
 * Sadece sayfa açılışlarına (GET, gezinme) bakılır; arka plan istekleri etkilenmez.
 */
function sayfa_yenilendi_mi(): bool
{
    $yonlendirme = $_SESSION['yonlendirme_zamani'] ?? 0;
    unset($_SESSION['yonlendirme_zamani']);                            // Sadece bir sonraki istek için geçerli
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') return false;
    $mod = $_SERVER['HTTP_SEC_FETCH_MODE'] ?? 'navigate';            // Eski tarayıcılar bu başlığı göndermez
    if ($mod !== 'navigate') return false;
    $onbellek = strtolower($_SERVER['HTTP_CACHE_CONTROL'] ?? '');
    if (!str_contains($onbellek, 'max-age=0') && !str_contains($onbellek, 'no-cache')) return false;
    return time() - $yonlendirme > 5;                                  // Yönlendirmenin devamıysa yenileme değil
}

/**
 * OTURUM GÜVENLİĞİ - her istekte kontrol edilir. İki durumda oturum kapanır:
 *  1) Hareketsizlik: 'oturum_suresi_dk' (5 dk) boyunca hiçbir işlem yoksa.
 *     Açık sayfa fare/klavye/dokunma olduğunda bunu sayfalar/nabiz.php ile bildirir.
 *  2) Sayfa kapatıldı: EN SON açılan sayfa kapanırken "ayrıldı" bildirdiyse
 *     (sekme / tarayıcı kapatıldı). Sonraki ilk istekte -> tekrar giriş istenir,
 *     sekme hemen geri açılsa veya geçmişten açılsa bile.
 *  3) Hiç açık sayfa kalmadı: açık sayfalar 30 sn'de bir nabız gönderir. 100 sn boyunca
 *     hiçbir sayfadan nabız gelmediyse bütün sayfalar kapanmıştır (ayrıldı bildirimi
 *     ağ sorunu / tarayıcı çökmesi gibi nedenlerle gelmemiş olsa bile) -> tekrar giriş.
 *  4) Sayfa yenilendi (F5): tarayıcı yenilemede "Cache-Control: max-age=0" (veya no-cache)
 *     başlığı gönderir -> tekrar giriş. (Başlığı göndermeyen tarayıcı için uygulama.js de
 *     sayfa açılınca "yenilendim mi?" diye bakar ve çıkış yapar.)
 * Nabız isteği (NABIZ sabiti) "işlem" sayılmaz: süreyi kendisi uzatmaz, kapanınca 401 döner.
 */
function oturum_zaman_asimi(): void
{
    if (empty($_SESSION['kullanici_id'])) return;
    $nabiz = defined('NABIZ');
    $kapandi = 'Sayfa kapatıldığı için güvenliğiniz gereği oturumunuz kapatıldı. Lütfen tekrar giriş yapın.';
    $sebep = null;

    if (isset($_SESSION['son_islem']) && time() - $_SESSION['son_islem'] > ayar('oturum_suresi_dk') * 60) {
        $sebep = 'Uzun süre işlem yapmadığınız için güvenliğiniz gereği oturumunuz kapatıldı.';
    } elseif (!$nabiz && !empty($_SESSION['ayrildi'])) {
        $sebep = $kapandi;
    } elseif (!$nabiz && isset($_SESSION['son_nabiz']) && time() - $_SESSION['son_nabiz'] > 100) {
        $sebep = $kapandi;
    } elseif (!$nabiz && sayfa_yenilendi_mi()) {
        $sebep = 'Sayfa yenilendiği için güvenliğiniz gereği oturumunuz kapatıldı. Lütfen tekrar giriş yapın.';
    }

    if ($sebep) {
        oturumu_kapat();
        mesaj($sebep, 'uyari');
        if ($nabiz) { http_response_code(401); exit; }   // Arka plan isteği: sayfa kendisi girişe yönlenir
        yonlendir('index.php');
    }
    if (!$nabiz) {
        $_SESSION['son_islem'] = time();
        $_SESSION['son_nabiz'] = time();     // Sayfa açılışı da "sayfa açık" demektir
    }
}


// ---------------------------------------------------------------------
// 5) İŞLEM KAYDI (güvenlik günlüğü)
// Önemli işlemleri kim, ne zaman, hangi IP'den yaptı kaydeder.
// ---------------------------------------------------------------------
function islem_kaydet(string $islem, string $detay = '', ?int $kurumId = null): void
{
    $k = kullanici();
    sorgu(
        "INSERT INTO islem_kayitlari (kurum_id, kullanici_id, islem, detay, ip) VALUES (?, ?, ?, ?, ?)",
        [$kurumId ?? ($k['kurum_id'] ?? null), $k['id'] ?? null, $islem, $detay, $_SERVER['REMOTE_ADDR'] ?? null]
    );
}


// ---------------------------------------------------------------------
// 6) E-POSTA KODLARI VE BAĞLANTILARI
// Kodun kendisi veritabanına YAZILMAZ, sadece özeti (sha256) yazılır.
// Veritabanı çalınsa bile kodlar kullanılamaz.
// ---------------------------------------------------------------------

/**
 * Yeni kod/bağlantı üretir ve kaydeder. Kişinin aynı türdeki ESKİ kodları iptal edilir.
 * $sayisal = true  -> 6 haneli kod (kayıt doğrulama)
 * $sayisal = false -> 64 karakterlik uzun bağlantı anahtarı (hesap oluşturma, şifre)
 * Kodun düz halini döndürür (e-postaya bu yazılır).
 */
function eposta_kodu_olustur(int $kullaniciId, string $tur, int $gecerlilikDk, bool $sayisal = false): string
{
    // Eski kullanılmamış kodları geçersiz yap
    sorgu("UPDATE eposta_baglantilari SET kullanildi = NOW()
            WHERE kullanici_id = ? AND tur = ? AND kullanildi IS NULL", [$kullaniciId, $tur]);

    $kod = $sayisal
        ? str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT)   // 000000 - 999999
        : bin2hex(random_bytes(32));

    sorgu("INSERT INTO eposta_baglantilari (kullanici_id, tur, token_hash, son_gecerlilik)
           VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))",
          [$kullaniciId, $tur, hash('sha256', $kod), $gecerlilikDk]);
    return $kod;
}

/**
 * 6 haneli kodu kontrol eder.
 * Dönen değer: 'tamam', 'hatali', 'suresi_doldu', 'cok_deneme', 'yok'
 */
function eposta_kodu_kontrol(int $kullaniciId, string $tur, string $kod): string
{
    $kayit = satir("SELECT id, token_hash, deneme_sayisi, son_gecerlilik < NOW() AS doldu
                      FROM eposta_baglantilari
                     WHERE kullanici_id = ? AND tur = ? AND kullanildi IS NULL
                     ORDER BY id DESC LIMIT 1", [$kullaniciId, $tur]);

    if (!$kayit)                       return 'yok';
    if ($kayit['doldu'])               return 'suresi_doldu';
    if ($kayit['deneme_sayisi'] >= 5)  return 'cok_deneme';      // Tahmin saldırısına karşı

    if (hash_equals($kayit['token_hash'], hash('sha256', $kod))) {
        sorgu("UPDATE eposta_baglantilari SET kullanildi = NOW() WHERE id = ?", [$kayit['id']]);
        return 'tamam';
    }
    sorgu("UPDATE eposta_baglantilari SET deneme_sayisi = deneme_sayisi + 1 WHERE id = ?", [$kayit['id']]);
    return 'hatali';
}


// ---------------------------------------------------------------------
// 7) GÜVENLİK BAŞLIKLARI
// Tarayıcıya "bu siteyi şu kurallarla çalıştır" der.
// ---------------------------------------------------------------------
function guvenlik_basliklari(): void
{
    header('X-Frame-Options: DENY');                      // Site başka sitenin içine gömülemez
    header('X-Content-Type-Options: nosniff');            // Tarayıcı dosya türünü tahmin etmeye çalışmaz
    header('Referrer-Policy: same-origin');               // Adres bilgisi başka sitelere gitmez
    // İçerik güvenlik politikası: sadece kendi sitemizden dosya yüklenebilir.
    // Biri sayfaya kötü niyetli kod sokmayı başarsa bile çalışmaz.
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; "
         . "style-src 'self'; script-src 'self'; font-src 'self'; "
         . "form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
}
