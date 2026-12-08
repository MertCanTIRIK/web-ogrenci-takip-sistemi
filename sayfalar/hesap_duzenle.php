<?php
// =====================================================================
// HESAP YÖNETİMİ
// Tek bir hesabı düzenleme, bağlantı gönderme, yönetici yapma, silme.
// Kim kimi yönetebilir: cekirdek/kurum.php -> yonetebilir_mi()
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = rol_gerekli(['admin', 'yonetici']);
$kid = kurum_gerekli();
$h = kurum_hesabi((int) ($_GET['id'] ?? 0));            // Başka kurumun hesabıysa burada durur
if (!yonetebilir_mi($h)) { http_response_code(403); exit('Bu hesabı yönetme yetkiniz yok.'); }

$buSayfa = 'sayfalar/hesap_duzenle.php?id=' . $h['id'];
$kendisiMi = (int) $h['id'] === (int) $k['id'];
$ogretmenMi = in_array($h['rol'], ['ogretmen', 'yonetici'], true);
$dersler = ders_listesi($kid);
$hatalar = [];
$borcOnayiGerekli = null;       // Öğrencinin borcu varsa silmeden önce ikinci onay

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();

    switch (post('islem')) {

        // ---------------- BİLGİLERİ KAYDET ----------------
        case 'kaydet':
            $ad = post('ad'); $soyad = post('soyad');
            $telefon = preg_replace('/\D/', '', post('telefon'));
            $dogum = post('dogum_tarihi');
            $eposta = mb_strtolower(post('eposta'));
            $yeniTc = preg_replace('/\D/', '', post('tc'));     // Boş bırakılırsa TC değişmez

            if ($h['durum'] === 'aktif' && (mb_strlen($ad) < 2 || mb_strlen($soyad) < 2)) $hatalar[] = 'Ad ve soyad en az 2 karakter olmalı.';
            if ($telefon !== '' && !preg_match('/^0?5[0-9]{9}$/', $telefon))  $hatalar[] = 'Geçerli bir cep telefonu girin.';
            if ($dogum !== '' && !DateTime::createFromFormat('Y-m-d', $dogum)) $hatalar[] = 'Geçerli bir doğum tarihi girin.';
            if (!filter_var($eposta, FILTER_VALIDATE_EMAIL))                 $hatalar[] = 'Geçerli bir e-posta girin.';
            if ($yeniTc !== '' && !tc_gecerli($yeniTc))                       $hatalar[] = 'TC kimlik numarası geçersiz.';
            if (!$hatalar && $eposta !== $h['eposta']
                && deger("SELECT COUNT(*) FROM kullanicilar WHERE aktif_eposta = ? AND id <> ?", [$eposta, $h['id']])) {
                $hatalar[] = 'Bu e-posta başka bir hesapta kullanılıyor.';
            }
            if (!$hatalar && $yeniTc !== '' && $h['rol'] === 'ogrenci'
                && deger("SELECT COUNT(*) FROM kullanicilar WHERE kurum_id = ? AND rol = 'ogrenci' AND tc_hash = ? AND durum <> 'arsiv' AND id <> ?", [$kid, tc_hash($yeniTc), $h['id']])) {
                $hatalar[] = 'Bu TC ile kurumunuzda başka bir öğrenci var.';
            }

            if (!$hatalar) {
                sorgu("UPDATE kullanicilar SET ad = NULLIF(?, ''), soyad = NULLIF(?, ''), telefon = NULLIF(?, ''),
                              dogum_tarihi = NULLIF(?, ''), eposta = ? WHERE id = ?",
                      [$ad, $soyad, $telefon, $dogum, $eposta, $h['id']]);
                if ($yeniTc !== '') {
                    sorgu("UPDATE kullanicilar SET tc_sifreli = ?, tc_hash = ? WHERE id = ?", [tc_sifrele($yeniTc), tc_hash($yeniTc), $h['id']]);
                }
                // Öğretmenin dersleri: önce hepsini sil, seçilenleri yeniden ekle
                if ($ogretmenMi) {
                    $secilen = array_intersect(array_map('intval', (array) ($_POST['dersler'] ?? [])), array_column($dersler, 'id'));
                    sorgu("DELETE FROM ogretmen_dersleri WHERE ogretmen_id = ?", [$h['id']]);
                    foreach ($secilen as $dersId) sorgu("INSERT INTO ogretmen_dersleri (ogretmen_id, ders_id) VALUES (?, ?)", [$h['id'], $dersId]);
                }
                // Öğrencinin TC / doğum tarihi düzeltildiyse, onu bekleyen veli şimdi eşleşebilir
                $eslesen = $h['rol'] === 'ogrenci' ? bekleyen_eslesmeleri_bagla((int) $h['id']) : 0;
                mesaj('Bilgiler kaydedildi.' . ($eslesen ? " Bekleyen {$eslesen} veli bu öğrenciyle eşleşti." : ''), 'basari');
                yonlendir($buSayfa);
            }
            break;

        // ---------------- BAĞLANTI GÖNDER ----------------
        case 'davet':
            if ($h['durum'] !== 'davet') break;
            // Gönderilemezse mesaj kırmızı (hata) çıksın
            $gitti = davet_gonder($h);
            mesaj($gitti ? 'Davet bağlantısı tekrar gönderildi.' : 'E-posta gönderilemedi, biraz sonra tekrar deneyin.', $gitti ? 'basari' : 'hata');
            yonlendir($buSayfa);

        case 'sifre':
            if ($h['durum'] !== 'aktif') break;
            $gitti = sifre_baglantisi_gonder($h);
            mesaj($gitti ? 'Şifre yenileme bağlantısı e-postasına gönderildi (1 saat geçerli).' : 'E-posta gönderilemedi, biraz sonra tekrar deneyin.', $gitti ? 'basari' : 'hata');
            yonlendir($buSayfa);

        // ---------------- YÖNETİCİ YAP (sadece admin, sadece öğretmene) ----------------
        case 'yonetici_yap':
            if (!rol_mu(['admin']) || $h['rol'] !== 'ogretmen') { http_response_code(403); exit('Yetkiniz yok.'); }
            sorgu("UPDATE kullanicilar SET rol = 'yonetici' WHERE id = ?", [$h['id']]);
            islem_kaydet('yonetici_atandi', kisi_adi($h) . " (#{$h['id']}) yönetici yapıldı");
            mesaj(kisi_adi($h) . ' artık yönetici. Bir sonraki sayfa açılışında yönetici panelini görecek.', 'basari');
            yonlendir($buSayfa);

        // ---------------- VELİYE ÇOCUK EKLE / ÇIKAR ----------------
        case 'cocuk_ekle':
            if ($h['rol'] !== 'veli') break;
            $tc = preg_replace('/\D/', '', post('ogrenci_tc'));
            $o = tc_gecerli($tc) ? satir("SELECT id, ad, soyad, eposta FROM kullanicilar WHERE kurum_id = ? AND rol = 'ogrenci' AND tc_hash = ? AND durum <> 'arsiv'", [$kid, tc_hash($tc)]) : null;
            if (!$o) { mesaj('Bu TC ile kurumunuzda öğrenci bulunamadı.', 'hata'); yonlendir($buSayfa); }
            sorgu("INSERT IGNORE INTO veli_ogrenci (veli_id, ogrenci_id) VALUES (?, ?)", [$h['id'], $o['id']]);
            mesaj(kisi_adi($o) . ' bu veliye bağlandı.', 'basari');
            yonlendir($buSayfa);

        case 'cocuk_cikar':
            sorgu("DELETE FROM veli_ogrenci WHERE veli_id = ? AND ogrenci_id = ?", [$h['id'], (int) post('ogrenci_id')]);
            mesaj('Eşleşme kaldırıldı.', 'basari');
            yonlendir($buSayfa);

        // ---------------- SİL (ARŞİVE AL) ----------------
        case 'sil':
            if ($kendisiMi) { mesaj('Kendi hesabınızı silemezsiniz.', 'hata'); yonlendir($buSayfa); }
            // Öğrencinin borcu varsa ve henüz ikinci onay verilmediyse, uyarı göster
            if ($h['rol'] === 'ogrenci' && !post('borc_onay')) {
                $borc = ogrenci_kalan_borc((int) $h['id']);
                if ($borc > 0) { $borcOnayiGerekli = $borc; break; }
            }
            hesap_arsivle($h);
            islem_kaydet('hesap_arsivlendi', rol_adi($h['rol']) . ': ' . kisi_adi($h) . " (#{$h['id']})");
            mesaj(kisi_adi($h) . ' hesabı silindi.', 'basari');
            yonlendir('sayfalar/hesaplar.php');
    }
}

// ---------------- SAYFA VERİLERİ ----------------
$tc = tc_coz($h['tc_sifreli']);
// Süper admin TC'nin tamamını görür, diğerleri kısmen gizli görür
$tcGoster = rol_mu([]) ? $tc : (strlen($tc) === 11 ? substr($tc, 0, 3) . '******' . substr($tc, -2) : '-');

$secilenDersler = $ogretmenMi ? array_map('intval', array_column(satirlar("SELECT ders_id FROM ogretmen_dersleri WHERE ogretmen_id = ?", [$h['id']]), 'ders_id')) : [];

$bekleyenler = $h['rol'] === 'veli' ? veli_bekleyenleri((int) $h['id']) : [];     // Hesabını açmasını beklediği çocuklar
$cocuklar = $h['rol'] === 'veli' ? satirlar("SELECT u.id, u.ad, u.soyad, u.eposta FROM veli_ogrenci vo JOIN kullanicilar u ON u.id = vo.ogrenci_id AND u.durum <> 'arsiv' WHERE vo.veli_id = ?", [$h['id']]) : [];
$veliler  = $h['rol'] === 'ogrenci' ? satirlar("SELECT u.id, u.ad, u.soyad, u.eposta, u.durum FROM veli_ogrenci vo JOIN kullanicilar u ON u.id = vo.veli_id AND u.durum <> 'arsiv' WHERE vo.ogrenci_id = ?", [$h['id']]) : [];
$siniflari = $h['rol'] === 'ogrenci' ? satirlar("SELECT s.id, s.ad FROM sinif_ogrencileri so JOIN siniflar s ON s.id = so.sinif_id AND s.durum = 'aktif' WHERE so.ogrenci_id = ? ORDER BY CAST(s.ad AS UNSIGNED), s.ad", [$h['id']]) : [];

$sayfaBasligi = 'Hesap: ' . kisi_adi($h);
require __DIR__ . '/../cekirdek/ust.php';
?>

<?php if ($borcOnayiGerekli !== null): ?>
    <!-- ================= BORÇ UYARISI (ikinci onay) ================= -->
    <div class="kart kart-uyari">
        <h2>Bu öğrencinin borcu var</h2>
        <p><b><?= e(kisi_adi($h)) ?></b> öğrencisinin <b><?= para($borcOnayiGerekli) ?></b> muhasebe borcu var.
           Yine de öğrenciyi silip muhasebe borcunu iptal etmek istiyor musunuz?</p>
        <p class="metin-soluk">Borç kaydı silinmez; "iptal edildi" olarak arşivde saklanır.</p>
        <div class="dugme-grubu">
            <form method="post">
                <?= csrf_alani() ?>
                <input type="hidden" name="islem" value="sil">
                <input type="hidden" name="borc_onay" value="1">
                <button type="submit" class="dugme dugme-tehlike">Evet, sil ve borcu iptal et</button>
            </form>
            <a href="<?= url($buSayfa) ?>" class="dugme dugme-ikincil">Hayır, vazgeç</a>
        </div>
    </div>
<?php endif; ?>

<!-- ================= ÖZET ================= -->
<div class="kart kart-baslik">
    <div>
        <h2><?= e(kisi_adi($h)) ?> <span class="rozet"><?= e(rol_adi($h['rol'])) ?></span></h2>
        <p class="metin-soluk">
            <?= $h['durum'] === 'davet' ? '<span class="rozet rozet-uyari">Bilgilerini bekliyor</span>' : '<span class="rozet rozet-basari">Aktif</span>' ?>
            · TC: <?= e($tcGoster) ?>
            <?php if ($siniflari): ?> · Sınıf: <?= e(implode(', ', array_column($siniflari, 'ad'))) ?><?php endif; ?>
        </p>
    </div>
    <a href="<?= url('sayfalar/hesaplar.php') ?>" class="dugme dugme-ikincil">Hesaplara dön</a>
</div>

<div class="iki-sutun">
    <!-- ================= BİLGİLER ================= -->
    <div class="kart">
        <h2>Bilgiler</h2>
        <?php if ($hatalar): ?>
            <div class="mesaj mesaj-hata" role="alert"><?php foreach ($hatalar as $x): ?><div><?= e($x) ?></div><?php endforeach; ?></div>
        <?php endif; ?>
        <form method="post" novalidate>
            <?= csrf_alani() ?>
            <input type="hidden" name="islem" value="kaydet">
            <div class="form-satir">
                <div class="form-grup"><label for="ad">Ad</label><input type="text" id="ad" name="ad" value="<?= e($h['ad']) ?>" maxlength="60"></div>
                <div class="form-grup"><label for="soyad">Soyad</label><input type="text" id="soyad" name="soyad" value="<?= e($h['soyad']) ?>" maxlength="60"></div>
            </div>
            <div class="form-satir">
                <div class="form-grup"><label for="telefon">Telefon</label><input type="tel" id="telefon" name="telefon" value="<?= e($h['telefon']) ?>" inputmode="numeric" maxlength="11"></div>
                <div class="form-grup"><label for="dogum_tarihi">Doğum tarihi</label><input type="date" id="dogum_tarihi" name="dogum_tarihi" value="<?= e($h['dogum_tarihi']) ?>"></div>
            </div>
            <div class="form-satir">
                <div class="form-grup"><label for="eposta">E-posta</label><input type="email" id="eposta" name="eposta" value="<?= e($h['eposta']) ?>"></div>
                <div class="form-grup"><label for="tc">Yeni TC (değiştirmek için)</label><input type="text" id="tc" name="tc" inputmode="numeric" maxlength="11" autocomplete="off" placeholder="Boş bırakırsanız değişmez"></div>
            </div>

            <?php if ($ogretmenMi): ?>
            <div class="form-grup">
                <label>Girdiği dersler</label>
                <?= ders_secim_kutulari($dersler, $secilenDersler) ?>
            </div>
            <?php endif; ?>

            <button type="submit" class="dugme">Kaydet</button>
        </form>
    </div>

    <div>
        <!-- ================= İŞLEMLER ================= -->
        <div class="kart">
            <h2>İşlemler</h2>
            <div class="dikey-dugmeler">
                <?php if ($h['durum'] === 'davet'): ?>
                    <form method="post"><?= csrf_alani() ?><input type="hidden" name="islem" value="davet">
                        <button type="submit" class="dugme dugme-ikincil dugme-tam">Davet bağlantısını tekrar gönder</button></form>
                <?php else: ?>
                    <form method="post" data-onay="Bu kişiye şifre yenileme bağlantısı gönderilsin mi?"><?= csrf_alani() ?><input type="hidden" name="islem" value="sifre">
                        <button type="submit" class="dugme dugme-ikincil dugme-tam">Şifre bağlantısı gönder</button></form>
                <?php endif; ?>

                <?php if (rol_mu(['admin']) && $h['rol'] === 'ogretmen'): ?>
                    <form method="post" data-onay="<?= e(kisi_adi($h)) ?> yönetici yapılsın mı? Yöneticilik geri alınamaz (gerekirse hesap silinir).">
                        <?= csrf_alani() ?><input type="hidden" name="islem" value="yonetici_yap">
                        <button type="submit" class="dugme dugme-ikincil dugme-tam">Yönetici yap</button></form>
                <?php endif; ?>

                <?php if (rol_mu([]) && $h['durum'] === 'aktif' && !gorunum_aktif()): ?>
                    <form method="post" action="<?= url('sayfalar/gorunum.php') ?>"><?= csrf_alani() ?><input type="hidden" name="islem" value="a"><input type="hidden" name="id" value="<?= (int) $h['id'] ?>">
                        <button type="submit" class="dugme dugme-ikincil dugme-tam">Bu hesaba geç</button></form>
                <?php endif; ?>

                <?php if (!$kendisiMi): ?>
                    <form method="post" data-onay="Bu hesabı gerçekten silmek istiyor musunuz?"><?= csrf_alani() ?><input type="hidden" name="islem" value="sil">
                        <button type="submit" class="dugme dugme-tehlike-cizgi dugme-tam">Hesabı sil</button></form>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($h['rol'] === 'veli'): ?>
        <!-- ================= VELİNİN ÇOCUKLARI ================= -->
        <div class="kart">
            <h2>Öğrencileri</h2>
            <?php foreach ($cocuklar as $c): ?>
                <div class="liste-satiri">
                    <span><?= e(kisi_adi($c)) ?></span>
                    <form method="post" data-onay="Bu eşleşme kaldırılsın mı?"><?= csrf_alani() ?>
                        <input type="hidden" name="islem" value="cocuk_cikar"><input type="hidden" name="ogrenci_id" value="<?= (int) $c['id'] ?>">
                        <button type="submit" class="dugme dugme-ikincil dugme-kucuk">Kaldır</button></form>
                </div>
            <?php endforeach; ?>
            <?php foreach ($bekleyenler as $b): ?>
                <!-- Velinin yazdığı ama henüz hesabını açmamış çocuk -->
                <div class="liste-satiri">
                    <span class="metin-soluk">Çocuğunun hesabını açması bekleniyor · son gün <?= tarih_tr($b['son_gun']) ?></span>
                    <span class="rozet rozet-uyari">Bekliyor</span>
                </div>
            <?php endforeach; ?>
            <?php if ($bekleyenler && !$cocuklar): ?>
                <p class="form-ipucu">Son güne kadar çocuğu hesabını açmazsa bu veli hesabı arşive alınır. Öğrenciyi aşağıdan TC ile bağlarsanız hesap kalır.</p>
            <?php endif; ?>
            <form method="post" class="satir-form satir-form-kucuk">
                <?= csrf_alani() ?><input type="hidden" name="islem" value="cocuk_ekle">
                <input type="text" name="ogrenci_tc" inputmode="numeric" maxlength="11" placeholder="Öğrencinin TC'si" aria-label="Öğrencinin TC'si">
                <button type="submit" class="dugme dugme-ikincil">Öğrenci bağla</button>
            </form>
        </div>
        <?php endif; ?>

        <?php if ($h['rol'] === 'ogrenci'): ?>
        <!-- ================= ÖĞRENCİNİN VELİLERİ ================= -->
        <div class="kart">
            <h2>Velileri</h2>
            <?php if (!$veliler): ?><p class="metin-soluk">Henüz veli eklenmedi.</p><?php endif; ?>
            <?php foreach ($veliler as $v): ?>
                <div class="liste-satiri">
                    <span><?= e(kisi_adi($v)) ?></span>
                    <a href="<?= url('sayfalar/hesap_duzenle.php?id=' . $v['id']) ?>" class="dugme dugme-ikincil dugme-kucuk">Yönet</a>
                </div>
            <?php endforeach; ?>
            <a href="<?= url('sayfalar/hesap_ekle.php?rol=veli') ?>" class="dugme dugme-ikincil dugme-tam">Veli hesabı oluştur</a>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
