<?php
// =====================================================================
// NABIZ - oturum güvenliği için arka plan isteği
// Giriş yapılmış her açık sayfa (varliklar/uygulama.js, 7. bölüm) buraya istek gönderir:
//   "nabiz"   : 30 saniyede bir. Kullanıcı bu arada fare/klavye/dokunma kullandıysa
//               etkin=1 gelir ve 5 dakikalık süre yenilenir.
//   "kontrol" : sayfadaki sayaç bitince "oturum hâlâ açık mı?" sorusu.
//   "gorunur" : kullanıcı sekmeye geri dönünce.
//   "geri"    : sayfa tarayıcının geri/ileri önbelleğinden açılınca.
//   "ayrildi" : sayfa kapanırken veya başka adrese geçilirken (navigator.sendBeacon).
//   "yenilendi": sayfa F5 ile açıldı ama sunucu bunu fark etmedi (yedek kontrol) -> çıkış.
//
// "Ayrıldı" kuralı:
//   Her açılan sayfaya sırayla bir numara verilir (cekirdek/ust.php). Site içinde
//   başka sayfaya geçince / F5 / geri tuşunda tarayıcı ÖNCE yeni sayfayı ister, eski
//   sayfa SONRA kapanır; eski sayfanın numarası artık en son numara olmadığı için
//   dikkate alınmaz. En son açılan sayfa kapandıysa (sekme veya tarayıcı kapatıldı)
//   işaret konur ve sonraki ilk istekte oturum kapanır (cekirdek/guvenlik.php).
//   Başka bir sekme hâlâ açıksa onun nabzı işareti kaldırır, oturum devam eder.
//
// Cevap: {"kalan": saniye}  (oturumun kapanmasına kalan süre)
//        oturum kapandıysa 401 (sayfa giriş ekranına yönlenir)
// =====================================================================

define('NABIZ', true);              // Bu istek tek başına "işlem" sayılmaz (süreyi uzatmaz)
require __DIR__ . '/../cekirdek/baslat.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
if (!kullanici()) { http_response_code(401); exit; }
csrf_dogrula();

$sayfa = (int) post('sayfa');
$islem = post('islem');

// ---------------- SAYFA YENİLENDİ (F5) ----------------
// Sunucu yenilemeyi başlıktan yakalayamadıysa sayfa kendisi bildirir -> çıkış
if ($islem === 'yenilendi') {
    oturumu_kapat();
    mesaj('Sayfa yenilendiği için güvenliğiniz gereği oturumunuz kapatıldı. Lütfen tekrar giriş yapın.', 'uyari');
    http_response_code(401);
    exit;
}

// ---------------- SAYFA KAPANIYOR ----------------
if ($islem === 'ayrildi') {
    if ($sayfa === (int) ($_SESSION['sayfa_no'] ?? 0)) $_SESSION['ayrildi'] = time();
    http_response_code(204);
    exit;
}

// ---------------- AÇIK SAYFADAN GELEN İSTEK ----------------
if (!empty($_SESSION['ayrildi'])) {
    // Geri tuşuyla önbellekten açılan sayfa: ayrılıştan hemen sonra (3 sn) ise site içi
    // geri gidiştir; daha sonra ise sayfa kapatılıp tekrar açılmıştır -> çıkış
    if ($islem === 'geri' && time() - $_SESSION['ayrildi'] > 3) {
        oturumu_kapat();
        mesaj('Sayfa kapatıldığı için güvenliğiniz gereği oturumunuz kapatıldı. Lütfen tekrar giriş yapın.', 'uyari');
        http_response_code(401);
        exit;
    }
    // Hâlâ açık bir sayfa var: işareti kaldır, "en son sayfa" artık bu sayfa
    unset($_SESSION['ayrildi']);
    $_SESSION['sayfa_no'] = $sayfa;
}

$_SESSION['son_nabiz'] = time();        // En az bir sayfa açık (bkz. guvenlik.php kural 3)
// Kullanıcı son nabızdan beri bir şey yaptıysa süre baştan başlar
if (post('etkin') === '1') $_SESSION['son_islem'] = time();

$sure = ayar('oturum_suresi_dk') * 60;
header('Content-Type: application/json; charset=utf-8');
echo json_encode(['kalan' => max(0, $sure - (time() - (int) ($_SESSION['son_islem'] ?? time())))]);
