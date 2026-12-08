<?php
// =====================================================================
// ÖĞRENCİ MUHASEBESİ (detay)
//  - Herkes (yetkisi olan): planlar, taksitler, ödeme geçmişi, PDF'ler
//  - Admin / yönetici: yeni plan, ödeme ekleme, plan iptali
//  Kim görebilir: cekirdek/muhasebe.php -> muhasebe_ogrencisi()
//  Ödemeler HİÇBİR ZAMAN silinmez. İptal edilen planın tutarları da silinmez.
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';
require_once __DIR__ . '/../cekirdek/muhasebe.php';

$k = rol_gerekli(array_merge(muhasebe_rolleri(), ['veli', 'ogrenci']));
$kid = kurum_gerekli();
$ogr = muhasebe_ogrencisi((int) ($_GET['id'] ?? 0));       // Yetkisizse burada durur
$yetkili = rol_mu(muhasebe_rolleri());                     // Plan / ödeme girebilir mi? (veli ve öğrenci sadece görür)
$buSayfa = 'sayfalar/muhasebe_ogrenci.php?id=' . $ogr['id'];
$hatalar = [];
$planForm = ['ad' => '', 'baslangic' => '', 'bitis' => '', 'tutar' => '', 'taksit' => '10', 'ilk_taksit' => ''];

/** Bu öğrencinin AKTİF planını getirir (başka öğrencinin planı olamaz) */
$aktifPlanGetir = function (int $planId) use ($ogr): array {
    $p = satir("SELECT * FROM ucret_planlari WHERE id = ? AND ogrenci_id = ? AND durum = 'aktif'", [$planId, $ogr['id']]);
    return $p ?: bulunamadi();
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if (!$yetkili) { http_response_code(403); exit('Muhasebe kaydı girme yetkiniz yok.'); }

    switch (post('islem')) {
        // ---------------- YENİ PLAN ----------------
        case 'plan':
            [$f, $hatalar] = plan_formu_dogrula($_POST);
            $planForm = array_merge($planForm, array_map(fn($v) => is_string($v) ? trim($v) : '', $_POST));
            if (!$hatalar) {
                $hata = plan_olustur($kid, (int) $ogr['id'], $f, !empty($_POST['devret']), (int) $k['id']);
                if ($hata) { $hatalar[] = $hata; break; }
                islem_kaydet('ucret_plani_olusturuldu', kisi_adi($ogr) . " (#{$ogr['id']}): {$f['ad']}, " . para($f['tutar']));
                mesaj("\"{$f['ad']}\" ücret planı oluşturuldu.", 'basari');
                yonlendir($buSayfa);
            }
            break;

        // ---------------- ÖDEME EKLE ----------------
        case 'odeme':
            $plan = $aktifPlanGetir((int) post('plan_id'));
            $tutar = tutar_oku(post('tutar'));
            $tarih = post('tarih');
            $yontem = post('yontem');
            $aciklama = mb_substr(post('aciklama'), 0, 255);
            $kalan = plan_ozeti($plan)['kalan'];
            $dt = DateTime::createFromFormat('Y-m-d', $tarih);

            if ($tutar === null)                                       $hatalar[] = 'Ödeme tutarını geçerli bir sayı olarak yazın (örnek: 5.000 veya 5000,50).';
            elseif (kurus($tutar) > $kalan)                            $hatalar[] = 'Ödeme tutarı (' . para($tutar) . ') kalan borçtan (' . kurus_tl($kalan) . ') fazla olamaz.';
            if (!$dt || $dt->format('Y-m-d') !== $tarih)               $hatalar[] = 'Ödeme tarihini seçin.';
            elseif ($tarih > date('Y-m-d'))                            $hatalar[] = 'İleri tarihli ödeme girilemez.';
            if (!isset(odeme_yontemleri()[$yontem]))                   $hatalar[] = 'Ödeme yöntemini seçin.';

            if (!$hatalar) {
                sorgu("INSERT INTO odemeler (kurum_id, plan_id, tutar, odeme_tarihi, yontem, aciklama, giren_id) VALUES (?, ?, ?, ?, ?, NULLIF(?, ''), ?)",
                      [$kid, $plan['id'], $tutar, $tarih, $yontem, $aciklama, $k['id']]);
                islem_kaydet('odeme_eklendi', kisi_adi($ogr) . " (#{$ogr['id']}): " . para($tutar) . " ({$plan['ad']})");
                mesaj(para($tutar) . ' ödeme kaydedildi.', 'basari');
                yonlendir($buSayfa);
            }
            break;

        // ---------------- ÖDEMEYİ İPTAL ET (admin + süper admin; muhasebe ayrıysa muhasebeci de) ----------------
        // Yanlış girilen ödeme silinmez: "iptal" olur, herkesten gizlenir, hesaplardan düşer.
        // Kayıt veritabanında kalır; sadece süper admin görür.
        case 'odeme_iptal':
            if (!rol_mu(odeme_iptal_rolleri())) { http_response_code(403); exit('Ödeme iptal etme yetkiniz yok.'); }
            $odeme = satir("SELECT o.* FROM odemeler o JOIN ucret_planlari p ON p.id = o.plan_id
                             WHERE o.id = ? AND p.ogrenci_id = ? AND o.durum = 'aktif'", [(int) post('odeme_id'), $ogr['id']]);
            if (!$odeme) bulunamadi();                          // Başka öğrencinin ödemesi olamaz
            sorgu("UPDATE odemeler SET durum = 'iptal', iptal_tarihi = NOW(), iptal_eden_id = ? WHERE id = ?", [$k['id'], $odeme['id']]);
            islem_kaydet('odeme_iptal', kisi_adi($ogr) . " (#{$ogr['id']}): " . para((float) $odeme['tutar']) . ' ödeme iptal edildi (ödeme #' . $odeme['id'] . ')');
            mesaj(para((float) $odeme['tutar']) . ' tutarındaki ödeme iptal edildi.', 'basari');
            yonlendir($buSayfa);

        // ---------------- PLANI İPTAL ET (borç iptali; tutarlar silinmez) ----------------
        case 'plan_iptal':
            $plan = $aktifPlanGetir((int) post('plan_id'));
            sorgu("UPDATE ucret_planlari SET durum = 'iptal', iptal_tarihi = NOW(), iptal_eden_id = ? WHERE id = ?", [$k['id'], $plan['id']]);
            islem_kaydet('borc_iptal', kisi_adi($ogr) . " (#{$ogr['id']}): {$plan['ad']} planı iptal edildi, kalan " . kurus_tl(plan_ozeti($plan)['kalan']));
            mesaj("\"{$plan['ad']}\" planı iptal edildi. Kayıtları silinmedi.", 'basari');
            yonlendir($buSayfa);
    }
}

// ---------------- VERİLER ----------------
$planlar = ogrenci_planlari((int) $ogr['id']);
$ozetler = [];
$odemeler = [];
foreach ($planlar as $p) {
    $ozetler[$p['id']] = plan_ozeti($p);
    // İptal edilen ödemeleri SADECE süper admin görür (rol_mu([]) yalnızca süper adminde doğrudur)
    $iptalSarti = rol_mu([]) ? '' : "AND o.durum = 'aktif'";
    $odemeler[$p['id']] = satirlar("SELECT o.*, u.ad AS giren_ad, u.soyad AS giren_soyad FROM odemeler o
                                     LEFT JOIN kullanicilar u ON u.id = o.giren_id
                                    WHERE o.plan_id = ? {$iptalSarti} ORDER BY o.odeme_tarihi DESC, o.id DESC", [$p['id']]);
}
$aktifPlan = null;
foreach ($planlar as $p) if ($p['durum'] === 'aktif') { $aktifPlan = $p; break; }
$aktifKalan = $aktifPlan ? $ozetler[$aktifPlan['id']]['kalan'] : 0;

$sayfaBasligi = 'Muhasebe: ' . kisi_adi($ogr);
require __DIR__ . '/../cekirdek/ust.php';
?>

<div class="kart kart-baslik">
    <div>
        <h2><?= e(kisi_adi($ogr)) ?></h2>
        <p class="metin-soluk"><?= count($planlar) ?> ücret planı</p>
    </div>
    <div class="dugme-grubu">
        <?php if ($planlar): ?>
            <a class="dugme dugme-ikincil" href="<?= url('sayfalar/muhasebe_pdf.php?ogrenci=' . $ogr['id'] . '&tur=rapor') ?>">Tüm zamanlar raporu (PDF)</a>
        <?php endif; ?>
        <?php if ($yetkili): ?><a class="dugme dugme-ikincil" href="<?= url('sayfalar/muhasebe.php') ?>">Muhasebeye dön</a><?php endif; ?>
    </div>
</div>

<?php if ($hatalar): ?>
    <div class="mesaj mesaj-hata" role="alert"><?php foreach ($hatalar as $h): ?><div><?= e($h) ?></div><?php endforeach; ?></div>
<?php endif; ?>

<?php if ($yetkili): ?>
<!-- ================= YENİ PLAN (admin / yönetici) ================= -->
<details class="kart acilir"<?= (post('islem') === 'plan' && $hatalar) || !$planlar ? ' open' : '' ?>>
    <summary><h2>Yeni ücret planı</h2></summary>
    <?php if ($aktifPlan): ?>
        <p class="mesaj mesaj-bilgi">Yeni plan açılınca mevcut "<?= e($aktifPlan['ad']) ?>" planı kapanır.
            <?= $aktifKalan > 0 ? 'Kalan ' . kurus_tl($aktifKalan) . ' borç devredilebilir.' : '' ?></p>
    <?php endif; ?>
    <form method="post" novalidate>
        <?= csrf_alani() ?>
        <input type="hidden" name="islem" value="plan">
        <div class="form-satir">
            <div class="form-grup"><label for="p_ad">Plan adı</label><input type="text" id="p_ad" name="ad" value="<?= e($planForm['ad']) ?>" maxlength="50" placeholder="2026-2027"></div>
            <div class="form-grup"><label for="p_tutar">Yıllık ücret (TL)</label><input type="text" id="p_tutar" name="tutar" value="<?= e($planForm['tutar']) ?>" inputmode="decimal" placeholder="100.000"></div>
        </div>
        <div class="form-satir">
            <div class="form-grup"><label for="p_bas">Eğitim yılı başlangıcı</label><input type="date" id="p_bas" name="baslangic" value="<?= e($planForm['baslangic']) ?>"></div>
            <div class="form-grup"><label for="p_bit">Eğitim yılı bitişi</label><input type="date" id="p_bit" name="bitis" value="<?= e($planForm['bitis']) ?>"></div>
        </div>
        <div class="form-satir">
            <div class="form-grup"><label for="p_taksit">Taksit sayısı</label><input type="number" id="p_taksit" name="taksit" value="<?= e($planForm['taksit']) ?>" min="1" max="24" inputmode="numeric"></div>
            <div class="form-grup"><label for="p_ilk">İlk taksit tarihi</label><input type="date" id="p_ilk" name="ilk_taksit" value="<?= e($planForm['ilk_taksit']) ?>"></div>
        </div>
        <?php if ($aktifKalan > 0): ?>
            <div class="form-grup"><label class="onay-kutusu"><input type="checkbox" name="devret" value="1" checked>
                <span>Önceki plandan kalan <b><?= kurus_tl($aktifKalan) ?></b> borcu yeni plana devret</span></label></div>
        <?php endif; ?>
        <button type="submit" class="dugme">Planı oluştur</button>
    </form>
</details>
<?php endif; ?>

<?php if (!$planlar): ?>
    <div class="kart"><p class="bos-durum">Bu öğrenci için henüz ücret planı yok.</p></div>
<?php endif; ?>

<!-- ================= PLANLAR (yeniden eskiye) ================= -->
<?php foreach ($planlar as $p): $oz = $ozetler[$p['id']]; ?>
<div class="kart plan-karti plan-<?= e($p['durum']) ?>">
    <div class="kart-baslik">
        <div>
            <h2><?= e($p['ad']) ?>
                <span class="rozet <?= $p['durum'] === 'aktif' ? '' : ($p['durum'] === 'iptal' ? 'rozet-hata' : 'rozet-basari') ?>"><?= plan_durum_adi($p['durum']) ?></span></h2>
            <p class="metin-soluk"><?= tarih_tr($p['baslangic']) ?> – <?= tarih_tr($p['bitis']) ?>
                <?= $p['durum'] === 'iptal' ? ' · İptal: ' . tarih_tr($p['iptal_tarihi']) : '' ?></p>
        </div>
        <div class="dugme-grubu">
            <a class="dugme dugme-ikincil dugme-kucuk" href="<?= url('sayfalar/muhasebe_pdf.php?ogrenci=' . $ogr['id'] . '&tur=taksit&plan=' . $p['id']) ?>">Taksit planı (PDF)</a>
            <a class="dugme dugme-ikincil dugme-kucuk" href="<?= url('sayfalar/muhasebe_pdf.php?ogrenci=' . $ogr['id'] . '&tur=rapor&plan=' . $p['id']) ?>">Yıllık rapor (PDF)</a>
        </div>
    </div>

    <!-- Rakamlar -->
    <div class="para-ozet">
        <div><span>Yıllık ücret</span><b><?= para((float) $p['yillik_tutar']) ?></b></div>
        <?php if ((float) $p['devreden_tutar'] > 0): ?><div><span>Önceki yıldan devreden</span><b><?= para((float) $p['devreden_tutar']) ?></b></div><?php endif; ?>
        <div><span>Toplam</span><b><?= kurus_tl($oz['toplam']) ?></b></div>
        <div><span>Ödenen</span><b class="metin-basari"><?= kurus_tl($oz['odenen']) ?></b></div>
        <div><span><?= $p['durum'] === 'iptal' ? 'İptal edilen borç' : 'Kalan' ?></span><b class="<?= $oz['kalan'] ? 'metin-uyari' : 'metin-basari' ?>"><?= kurus_tl($oz['kalan']) ?></b></div>
    </div>
    <progress class="odeme-cubugu" max="<?= max(1, $oz['toplam']) ?>" value="<?= $oz['odenen'] ?>" aria-label="Ödenen oran"></progress>

    <div class="iki-sutun">
        <!-- Taksitler -->
        <div>
            <h3>Taksitler</h3>
            <div class="tablo-kutu">
                <table class="tablo tablo-mobil-kart">
                    <thead><tr><th>#</th><th>Son ödeme</th><th>Tutar</th><th>Ödenen</th><th>Durum</th></tr></thead>
                    <tbody>
                    <?php foreach ($oz['taksitler'] as $t): [$durumAdi, $durumRenk] = taksit_durum($t['durum_kodu']); ?>
                        <tr>
                            <td data-etiket="Taksit"><?= (int) $t['sira'] ?></td>
                            <td data-etiket="Son ödeme"><?= tarih_tr($t['son_odeme_tarihi']) ?></td>
                            <td data-etiket="Tutar"><?= kurus_tl($t['tutar_kurus']) ?></td>
                            <td data-etiket="Ödenen"><?= kurus_tl($t['odenen_kurus']) ?></td>
                            <td data-etiket="Durum"><span class="rozet <?= $durumRenk ?>"><?= $durumAdi ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Ödemeler -->
        <div>
            <h3>Ödeme geçmişi</h3>
            <?php if (!$odemeler[$p['id']]): ?><p class="metin-soluk">Henüz ödeme yok.</p><?php endif; ?>
            <?php foreach ($odemeler[$p['id']] as $o): $iptal = $o['durum'] === 'iptal'; ?>
                <div class="liste-satiri<?= $iptal ? ' odeme-iptal' : '' ?>">
                    <span><b><?= para((float) $o['tutar']) ?></b> · <?= tarih_tr($o['odeme_tarihi']) ?> · <?= e(odeme_yontemleri()[$o['yontem']] ?? $o['yontem']) ?>
                        <?php if ($iptal): ?> <span class="rozet rozet-hata">İptal edildi · <?= tarih_tr($o['iptal_tarihi'], true) ?></span><?php endif; ?>
                        <?php if ($o['aciklama']): ?><br><span class="metin-kucuk"><?= e($o['aciklama']) ?></span><?php endif; ?></span>
                    <span class="liste-sag">
                        <?php if ($yetkili): ?><span class="metin-kucuk"><?= e(trim($o['giren_ad'] . ' ' . $o['giren_soyad'])) ?></span><?php endif; ?>
                        <?php if (!$iptal && rol_mu(odeme_iptal_rolleri())): ?>
                            <form method="post" data-onay="<?= e(para((float) $o['tutar'])) ?> tutarındaki ödemeyi gerçekten iptal etmek istiyor musunuz? Ödeme listeden kalkar ve hesaplardan düşer.">
                                <?= csrf_alani() ?><input type="hidden" name="islem" value="odeme_iptal"><input type="hidden" name="odeme_id" value="<?= (int) $o['id'] ?>">
                                <button type="submit" class="dugme dugme-ikincil dugme-kucuk">İptal et</button>
                            </form>
                        <?php endif; ?>
                    </span>
                </div>
            <?php endforeach; ?>

            <?php if ($yetkili && $p['durum'] === 'aktif' && $oz['kalan'] > 0): ?>
                <!-- Ödeme ekle -->
                <form method="post" class="odeme-formu" novalidate>
                    <?= csrf_alani() ?>
                    <input type="hidden" name="islem" value="odeme">
                    <input type="hidden" name="plan_id" value="<?= (int) $p['id'] ?>">
                    <h3>Ödeme ekle</h3>
                    <div class="form-satir">
                        <div class="form-grup"><label for="o_tutar<?= $p['id'] ?>">Tutar (TL)</label><input type="text" id="o_tutar<?= $p['id'] ?>" name="tutar" inputmode="decimal" placeholder="<?= e(number_format(($oz['taksitler'][0]['tutar_kurus'] ?? 0) / 100, 2, ',', '.')) ?>"></div>
                        <div class="form-grup"><label for="o_tarih<?= $p['id'] ?>">Tarih</label><input type="date" id="o_tarih<?= $p['id'] ?>" name="tarih" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
                    </div>
                    <div class="form-satir">
                        <div class="form-grup"><label for="o_yontem<?= $p['id'] ?>">Yöntem</label>
                            <select id="o_yontem<?= $p['id'] ?>" name="yontem"><?php foreach (odeme_yontemleri() as $kod => $ad): ?><option value="<?= $kod ?>"><?= $ad ?></option><?php endforeach; ?></select></div>
                        <div class="form-grup"><label for="o_aciklama<?= $p['id'] ?>">Açıklama (isteğe bağlı)</label><input type="text" id="o_aciklama<?= $p['id'] ?>" name="aciklama" maxlength="255" placeholder="Makbuz no, 3. taksit vb."></div>
                    </div>
                    <button type="submit" class="dugme">Ödemeyi kaydet</button>
                </form>
            <?php endif; ?>

            <?php if ($yetkili && $p['durum'] === 'aktif'): ?>
                <form method="post" data-onay="&quot;<?= e($p['ad']) ?>&quot; planını gerçekten iptal etmek istiyor musunuz? Kalan <?= e(kurus_tl($oz['kalan'])) ?> borç iptal edilir (kayıtlar silinmez).">
                    <?= csrf_alani() ?><input type="hidden" name="islem" value="plan_iptal"><input type="hidden" name="plan_id" value="<?= (int) $p['id'] ?>">
                    <button type="submit" class="dugme dugme-tehlike-cizgi dugme-kucuk plan-iptal-dugmesi">Planı iptal et</button>
                </form>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
