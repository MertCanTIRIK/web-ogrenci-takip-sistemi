<?php
// =====================================================================
// KURUM İŞLEMLERİ
// Sınıf, hesap, ders, davet gibi kuruma ait ortak fonksiyonlar.
//
// KURAL: Bu dosyadaki "getir" fonksiyonları kaydı SADECE giriş yapan
// kişinin kurumunda arar. Başka kurumun kaydı istenirse "bulunamadı" der.
// Böylece adres çubuğundaki numarayı değiştirerek başka kuruma ait
// veriye ulaşmak imkânsız olur.
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }

/** Bulunamadı sayfası gösterip durur. */
function bulunamadi(): never
{
    http_response_code(404);
    exit('Kayıt bulunamadı veya bu kayda erişim yetkiniz yok.');
}

/**
 * Kurum numarasını döndürür. Süper admin henüz bir kurum seçmediyse
 * (kurum seçme 12. aşamada) panele geri gönderir.
 */
function kurum_gerekli(): int
{
    $kid = kurum_id();
    if ($kid <= 0) {
        mesaj('Bu sayfa için önce bir kurum seçmelisiniz.', 'uyari');
        yonlendir('panel.php');
    }
    return $kid;
}

/** Sınıfı getirir (sadece bu kurumun aktif sınıfları). */
function sinif_getir(int $id): array
{
    $s = satir("SELECT * FROM siniflar WHERE id = ? AND kurum_id = ? AND durum = 'aktif'", [$id, kurum_gerekli()]);
    return $s ?: bulunamadi();
}

/** Kurumdaki bir hesabı getirir (arşivdekiler hariç). */
function kurum_hesabi(int $id): array
{
    $h = satir("SELECT * FROM kullanicilar WHERE id = ? AND kurum_id = ? AND durum <> 'arsiv'", [$id, kurum_gerekli()]);
    return $h ?: bulunamadi();
}

/** Sınıfın aktif dönem numarası. */
function aktif_donem_id(int $sinifId): int
{
    return (int) deger("SELECT id FROM donemler WHERE sinif_id = ? AND aktif = 1 ORDER BY id DESC LIMIT 1", [$sinifId]);
}

/**
 * Kurumun ders listesi ("Dersler" sayfasında admin belirler):
 * hazır listeden SEÇTİĞİ dersler + kendi YAZDIĞI dersler.
 * Öğretmen, sınıf, yoklama, deneme ekranlarındaki ders seçenekleri hep buradan gelir.
 */
function ders_listesi(int $kurumId): array
{
    return satirlar("SELECT id, ad, tur, kurum_id FROM dersler
                      WHERE durum = 'aktif'
                        AND (kurum_id = ? OR id IN (SELECT ders_id FROM kurum_dersleri WHERE kurum_id = ?))
                      ORDER BY FIELD(tur, 'akademik', 'mesleki', 'dini'), ad", [$kurumId, $kurumId]);
}

/** Bu ders kurumun ders listesinde mi? (Formdan gelen ders numarasını doğrulamak için) */
function ders_kurumda_mi(int $dersId, int $kurumId): bool
{
    return in_array($dersId, array_map('intval', array_column(ders_listesi($kurumId), 'id')), true);
}

/**
 * Ders seçme kutuları (öğretmen hesabı oluşturma / düzenleme / hesap tamamlama ekranları).
 * Dersler türlerine göre gruplanır; içinde ders olmayan tür gösterilmez.
 * $secili: işaretli gelecek ders numaraları
 */
function ders_secim_kutulari(array $dersler, array $secili): string
{
    if (!$dersler) return '<p class="form-ipucu">Kurumun ders listesi henüz boş.</p>';
    $html = '';
    foreach (['akademik', 'mesleki', 'dini'] as $tur) {
        $grup = array_filter($dersler, fn($d) => $d['tur'] === $tur);
        if (!$grup) continue;
        $html .= '<fieldset class="ders-grubu"><legend>' . tur_adi($tur) . '</legend>';
        foreach ($grup as $d) {
            $isaretli = in_array((int) $d['id'], $secili, true) ? ' checked' : '';
            $html .= '<label class="onay-kutusu"><input type="checkbox" name="dersler[]" value="' . (int) $d['id'] . '"' . $isaretli . '>'
                   . '<span>' . e($d['ad']) . '</span></label>';
        }
        $html .= '</fieldset>';
    }
    return $html;
}

/** Ders türünün Türkçe adı. */
function tur_adi(string $tur): string
{
    return ['akademik' => 'Akademik', 'mesleki' => 'Mesleki', 'dini' => 'Dini'][$tur] ?? $tur;
}

/** Kişinin ekranda görünecek adı. Bilgilerini doldurmadıysa e-postası görünür. */
function kisi_adi(array $k): string
{
    $ad = trim(($k['ad'] ?? '') . ' ' . ($k['soyad'] ?? ''));
    return $ad !== '' ? $ad : $k['eposta'];
}

/**
 * Giriş yapan kişi bu hesabı yönetebilir mi (düzenleme, silme, şifre bağlantısı)?
 *  - Süper admin: herkesi
 *  - Admin: kendi kurumundaki herkesi (başka bir admini hariç)
 *  - Yönetici: sadece öğretmen, öğrenci ve veliyi (admin ve yöneticilere dokunamaz)
 */
function yonetebilir_mi(array $hedef): bool
{
    $ben = kullanici();
    if (!$ben) return false;
    if ($ben['rol'] === 'super_admin') return true;
    if ((int) $hedef['kurum_id'] !== (int) $ben['kurum_id']) return false;     // Başka kurum: asla
    if ($ben['rol'] === 'admin')    return $hedef['rol'] !== 'admin' || (int) $hedef['id'] === (int) $ben['id'];
    if ($ben['rol'] === 'yonetici') return in_array($hedef['rol'], ['ogretmen', 'ogrenci', 'veli'], true);
    return false;
}

/** Tam adres üretir (e-postadaki bağlantılar için). */
function tam_adres(string $yol): string
{
    return rtrim(ayar('site_adresi'), '/') . url($yol);
}

/**
 * Hesap oluşturma bağlantısı gönderir (48 saat geçerli).
 * Kişi bağlantıya tıklayıp bilgilerini doldurur ve şifresini belirler.
 */
function davet_gonder(array $kisi): bool
{
    $anahtar = eposta_kodu_olustur((int) $kisi['id'], 'hesap_olusturma', 48 * 60);
    $kurumAdi = deger("SELECT ad FROM kurumlar WHERE id = ?", [$kisi['kurum_id']]);
    $baglanti = tam_adres('hesap_tamamla.php?t=' . $anahtar);
    return eposta_gonder($kisi['eposta'], 'Hesabınız oluşturuldu',
        "<p>Merhaba,</p><p><b>" . e($kurumAdi) . "</b> sizin için bir <b>" . e(rol_adi($kisi['rol'])) . "</b> hesabı oluşturdu.</p>"
        . "<p>Bilgilerinizi doldurup şifrenizi belirlemek için aşağıdaki butona tıklayın:</p>"
        // Veli, çocuğuyla eşleşmek için çocuğunun bilgilerini de yazacak (hesap_tamamla.php)
        . ($kisi['rol'] === 'veli' ? '<p>Hesabınızı çocuğunuzla eşleştirmek için <b>çocuğunuzun TC kimlik numarası ve doğum tarihi</b> gerekecek.</p>' : '')
        . eposta_dugme($baglanti, 'Hesabımı oluştur')
        . '<p style="font-size:13px;color:#64748B;">Bağlantı <b>48 saat</b> geçerlidir. Giriş yaparken e-posta adresiniz, '
        . 'TC kimlik numaranız ve belirleyeceğiniz şifreyi kullanacaksınız.</p>');
}

// ---------------------------------------------------------------------
// BEKLEYEN VELİ EŞLEŞMELERİ
// Veli hesabını açtığında çocuğu henüz kendi hesabını açmamışsa, velinin
// yazdığı TC + doğum tarihi "bekleyen_eslesmeler" tablosunda bekler.
// ---------------------------------------------------------------------

/** Veli kaç gün bekler? Bu sürede hiç çocuğu eşleşmezse veli hesabı arşive alınır. */
const VELI_BEKLEME_GUN = 7;

/**
 * Öğrenci hesabını tamamlayınca (veya admin TC / doğum tarihini düzeltince) çağrılır:
 * bu öğrencinin TC'si + doğum tarihiyle bekleyen velileri bulur ve eşleştirir.
 * Kaç veli eşleştiğini döndürür.
 */
function bekleyen_eslesmeleri_bagla(int $ogrenciId): int
{
    $o = satir("SELECT id, kurum_id, tc_hash, dogum_tarihi FROM kullanicilar
                 WHERE id = ? AND rol = 'ogrenci' AND durum = 'aktif'", [$ogrenciId]);
    if (!$o || !$o['dogum_tarihi']) return 0;

    $bekleyenler = satirlar("SELECT id, veli_id FROM bekleyen_eslesmeler
                              WHERE kurum_id = ? AND tc_hash = ? AND dogum_tarihi = ?",
                            [$o['kurum_id'], $o['tc_hash'], $o['dogum_tarihi']]);
    foreach ($bekleyenler as $b) {
        sorgu("INSERT IGNORE INTO veli_ogrenci (veli_id, ogrenci_id) VALUES (?, ?)", [$b['veli_id'], $o['id']]);
        sorgu("DELETE FROM bekleyen_eslesmeler WHERE id = ?", [$b['id']]);
    }
    return count($bekleyenler);
}

/** Velinin bekleyen eşleşmeleri ve son gün (panelde ve hesap sayfasında gösterilir). */
function veli_bekleyenleri(int $veliId): array
{
    return satirlar("SELECT id, olusturma, DATE_ADD(olusturma, INTERVAL " . VELI_BEKLEME_GUN . " DAY) AS son_gun
                       FROM bekleyen_eslesmeler WHERE veli_id = ? ORDER BY olusturma", [$veliId]);
}

/**
 * Süresi dolan bekleyen eşleşmeleri temizler (her sayfa açılışında çağrılır,
 * ama yük olmasın diye en fazla 10 dakikada bir çalışır):
 *  - Velinin hiç aktif çocuğu yoksa veli hesabı ARŞİVE alınır (sadece süper admin görür,
 *    geri alabilir). Velinin bekleyen satırları silinir (geri alınınca tekrar arşivlenmesin).
 *  - Velinin başka eşleşmiş çocuğu varsa hesap kalır, sadece süresi dolan satır silinir.
 */
function bekleyen_velileri_temizle(): void
{
    $isaret = __DIR__ . '/../kayitlar/bekleyen_temizlik.zaman';   // Son çalışma zamanı bu dosyanın tarihidir
    if (is_file($isaret) && time() - filemtime($isaret) < 600) return;
    @touch($isaret);

    $dolanlar = satirlar("SELECT DISTINCT b.veli_id, b.kurum_id, u.eposta FROM bekleyen_eslesmeler b
                            JOIN kullanicilar u ON u.id = b.veli_id
                           WHERE b.olusturma < NOW() - INTERVAL " . VELI_BEKLEME_GUN . " DAY");
    foreach ($dolanlar as $d) {
        $cocukVar = deger("SELECT COUNT(*) FROM veli_ogrenci vo JOIN kullanicilar o ON o.id = vo.ogrenci_id AND o.durum <> 'arsiv'
                            WHERE vo.veli_id = ?", [$d['veli_id']]);
        if ($cocukVar) {
            sorgu("DELETE FROM bekleyen_eslesmeler WHERE veli_id = ? AND olusturma < NOW() - INTERVAL " . VELI_BEKLEME_GUN . " DAY", [$d['veli_id']]);
            continue;
        }
        sorgu("UPDATE kullanicilar SET durum = 'arsiv', arsiv_tarihi = NOW(), arsivleyen_id = NULL
                WHERE id = ? AND rol = 'veli' AND durum <> 'arsiv'", [$d['veli_id']]);
        sorgu("DELETE FROM bekleyen_eslesmeler WHERE veli_id = ?", [$d['veli_id']]);
        islem_kaydet('veli_otomatik_arsiv', "{$d['eposta']} (#{$d['veli_id']}): " . VELI_BEKLEME_GUN . ' gün içinde çocuğu hesabını açmadı', (int) $d['kurum_id']);
    }
}

/** Şifre yenileme bağlantısı gönderir (1 saat geçerli, tek kullanımlık). */
function sifre_baglantisi_gonder(array $kisi): bool
{
    $anahtar = eposta_kodu_olustur((int) $kisi['id'], 'sifre_yenileme', 60);
    $baglanti = tam_adres('sifre_yenile.php?t=' . $anahtar);
    return eposta_gonder($kisi['eposta'], 'Şifre yenileme bağlantınız',
        "<p>Merhaba,</p><p>Hesabınız için şifre yenileme bağlantısı istendi. Yeni şifrenizi belirlemek için aşağıdaki butona tıklayın:</p>"
        . eposta_dugme($baglanti, 'Şifremi yenile')
        . '<p style="font-size:13px;color:#64748B;">Bağlantı <b>1 saat</b> geçerlidir ve sadece bir kez kullanılabilir. '
        . 'Bu isteği siz yapmadıysanız kurum yöneticinize haber verin; mevcut şifreniz değişmez.</p>');
}

/**
 * E-postadaki uzun bağlantı anahtarını kontrol eder.
 * Geçerliyse (süresi dolmamış, kullanılmamış) kişiyi ve bağlantı numarasını döndürür.
 */
function baglanti_bul(string $anahtar, string $tur): ?array
{
    if (!preg_match('/^[a-f0-9]{64}$/', $anahtar)) return null;     // Biçimi bile yanlışsa veritabanına hiç sorma
    return satir("SELECT b.id AS baglanti_id, k.*
                    FROM eposta_baglantilari b
                    JOIN kullanicilar k ON k.id = b.kullanici_id AND k.durum <> 'arsiv'
                   WHERE b.token_hash = ? AND b.tur = ? AND b.kullanildi IS NULL AND b.son_gecerlilik > NOW()",
                 [hash('sha256', $anahtar), $tur]);
}

/**
 * Öğrencinin kalan borcu (aktif ücret planları - yapılan ödemeler).
 * Muhasebe 8. aşamada gelecek; fonksiyon şimdiden hazır.
 */
function ogrenci_kalan_borc(int $ogrenciId): float
{
    return (float) deger(
        "SELECT COALESCE(SUM(p.yillik_tutar + p.devreden_tutar
                    - (SELECT COALESCE(SUM(o.tutar), 0) FROM odemeler o WHERE o.plan_id = p.id AND o.durum = 'aktif')), 0)
           FROM ucret_planlari p
          WHERE p.ogrenci_id = ? AND p.durum = 'aktif'", [$ogrenciId]);
}

// ---------------------------------------------------------------------
// MUHASEBE KİMDE?
// Kurum Ayarlarında "Muhasebe ayrı panelde" seçiliyse muhasebeyi MUHASEBECİ
// yönetir ve yönetici muhasebeyi hiç görmez. Seçili değilse eskisi gibi
// admin + yönetici yönetir. Admin (ve süper admin) her durumda tam yetkilidir.
// Bütün muhasebe sayfaları bu iki fonksiyona sorar (kural tek yerde).
// ---------------------------------------------------------------------

/** Bu kurumda muhasebe ayrı panelde mi (muhasebeci var mı)? */
function muhasebe_ayri(): bool
{
    static $sonuc = null;               // Aynı sayfada tekrar tekrar veritabanına gitmesin
    if ($sonuc === null) {
        $kid = kurum_id();
        $sonuc = $kid && (bool) deger("SELECT muhasebe_ayri FROM kurumlar WHERE id = ?", [$kid]);
    }
    return $sonuc;
}

/**
 * Muhasebeyi YÖNETEN roller: ücret planı açar, ödeme girer, ödeme ve borç iptal eder.
 * (Süper admin rol_mu / rol_gerekli içinde zaten her zaman geçer.)
 */
function muhasebe_rolleri(): array
{
    return muhasebe_ayri() ? ['admin', 'muhasebeci'] : ['admin', 'yonetici'];
}

/**
 * Yanlış girilen ödemeyi iptal edebilen roller.
 * Muhasebe ayrı değilse sadece admin; ayrıysa muhasebeci de iptal eder.
 */
function odeme_iptal_rolleri(): array
{
    return muhasebe_ayri() ? ['admin', 'muhasebeci'] : ['admin'];
}

/**
 * HESABI ARŞİVE ALIR ("sil" butonunun yaptığı iş).
 * Hesap gerçekten SİLİNMEZ; gizlenir ve sadece süper admin görür.
 *  - Öğrenciyse: aktif ücret planları "iptal" olarak işaretlenir (tutarlar silinmez)
 *    ve başka aktif çocuğu kalmayan veliler de arşive alınır.
 */
function hesap_arsivle(array $hesap): void
{
    $ben = kullanici();
    db()->beginTransaction();

    sorgu("UPDATE kullanicilar SET durum = 'arsiv', arsiv_tarihi = NOW(), arsivleyen_id = ? WHERE id = ?",
          [$ben['id'], $hesap['id']]);

    if ($hesap['rol'] === 'ogrenci') {
        // Borçlar iptal edilir ama tutarlar arşivde kalır
        sorgu("UPDATE ucret_planlari SET durum = 'iptal', iptal_tarihi = NOW(), iptal_eden_id = ?
                WHERE ogrenci_id = ? AND durum = 'aktif'", [$ben['id'], $hesap['id']]);

        // Bu öğrencinin velilerinden, başka aktif çocuğu KALMAYANLARI bul...
        $yalnizVeliler = satirlar(
            "SELECT vo.veli_id FROM veli_ogrenci vo
              WHERE vo.ogrenci_id = ?
                AND NOT EXISTS (SELECT 1 FROM veli_ogrenci d
                                  JOIN kullanicilar o ON o.id = d.ogrenci_id AND o.durum <> 'arsiv'
                                 WHERE d.veli_id = vo.veli_id)", [$hesap['id']]);
        // ...ve onları da arşive al
        foreach ($yalnizVeliler as $v) {
            sorgu("UPDATE kullanicilar SET durum = 'arsiv', arsiv_tarihi = NOW(), arsivleyen_id = ?
                    WHERE id = ? AND rol = 'veli' AND durum <> 'arsiv'", [$ben['id'], $v['veli_id']]);
        }
    }
    db()->commit();
}
