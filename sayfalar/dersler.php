<?php
// =====================================================================
// DERSLER (kurumun ders seçenekleri)
// Admin, kurumunda okutulan dersleri burada belirler:
//  - Hazır listeden (süper adminin listesi) tıklayarak seçer
//  - Listede olmayan dersi kendisi yazar
//  - Kullanmadığı dersi listeden çıkarır
// Öğretmen hesabı açma, hesap tamamlama (e-postadaki bağlantı), sınıfa öğretmen
// atama, yoklama ve deneme ekranlarında SADECE bu listedeki dersler görünür.
// Yeni kurumun listesi boş başlar.
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = rol_gerekli(['admin']);
$kid = kurum_gerekli();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();

    // ---------- HAZIR LİSTEDEN SEÇ (birden fazla) ----------
    if (post('islem') === 'hazir_ekle') {
        $eklenen = 0;
        foreach (array_map('intval', (array) ($_POST['dersler'] ?? [])) as $dersId) {
            // Sadece hazır listedeki (kurum_id NULL) aktif dersler kabul edilir
            if (!deger("SELECT COUNT(*) FROM dersler WHERE id = ? AND kurum_id IS NULL AND durum = 'aktif'", [$dersId])) continue;
            $eklenen += sorgu("INSERT IGNORE INTO kurum_dersleri (kurum_id, ders_id) VALUES (?, ?)", [$kid, $dersId])->rowCount();
        }
        mesaj($eklenen ? "{$eklenen} ders listenize eklendi." : 'Hiç ders seçmediniz.', $eklenen ? 'basari' : 'uyari');
    }

    // ---------- KENDİ DERSİNİ YAZ ----------
    if (post('islem') === 'ekle') {
        $ad = post('ad'); $tur = post('tur');
        // Hazır listede aynı adda ders var mı? Varsa yeni ders açmak yerine onu seçeriz
        $hazir = deger("SELECT id FROM dersler WHERE ad = ? AND kurum_id IS NULL AND durum = 'aktif'", [$ad]);
        if (mb_strlen($ad) < 2 || mb_strlen($ad) > 80 || !in_array($tur, ['akademik', 'mesleki', 'dini'], true)) {
            mesaj('Ders adı 2-80 karakter olmalı ve tür seçilmeli.', 'hata');
        } elseif (in_array(mb_strtolower($ad), array_map('mb_strtolower', array_column(ders_listesi($kid), 'ad')), true)) {
            mesaj("\"{$ad}\" dersi zaten listenizde var.", 'hata');
        } elseif ($hazir) {
            sorgu("INSERT IGNORE INTO kurum_dersleri (kurum_id, ders_id) VALUES (?, ?)", [$kid, $hazir]);
            mesaj("\"{$ad}\" hazır listede vardı, listenize eklendi.", 'basari');
        } else {
            sorgu("INSERT INTO dersler (kurum_id, ad, tur) VALUES (?, ?, ?)", [$kid, $ad, $tur]);
            mesaj("\"{$ad}\" dersi eklendi.", 'basari');
        }
    }

    // ---------- LİSTEDEN ÇIKAR ----------
    // Hazır ders: sadece bu kurumun seçiminden çıkar (başka kurumları etkilemez)
    // Kurumun yazdığı ders: arşive alınır (eski yoklama / deneme kayıtları bozulmaz)
    // İki durumda da bu dersi veren öğretmenlerin ders listesinden çıkar.
    if (post('islem') === 'cikar') {
        $dersId = (int) post('id');
        if (!ders_kurumda_mi($dersId, $kid)) bulunamadi();      // Başka kurumun dersi / uydurma numara
        db()->beginTransaction();
        sorgu("DELETE FROM kurum_dersleri WHERE kurum_id = ? AND ders_id = ?", [$kid, $dersId]);
        sorgu("UPDATE dersler SET durum = 'arsiv' WHERE id = ? AND kurum_id = ?", [$dersId, $kid]);
        sorgu("DELETE od FROM ogretmen_dersleri od JOIN kullanicilar u ON u.id = od.ogretmen_id
                WHERE od.ders_id = ? AND u.kurum_id = ?", [$dersId, $kid]);
        db()->commit();
        mesaj('Ders listenizden çıkarıldı.', 'basari');
    }
    yonlendir('sayfalar/dersler.php');
}

// ---------------- VERİLER ----------------
$dersler = ders_listesi($kid);
$secili = array_map('intval', array_column($dersler, 'id'));

// Hazır listede olup kurumun henüz seçmediği dersler
$hazirlar = array_values(array_filter(
    satirlar("SELECT id, ad, tur, kurum_id FROM dersler WHERE kurum_id IS NULL AND durum = 'aktif'
               ORDER BY FIELD(tur, 'akademik', 'mesleki', 'dini'), ad"),
    fn($d) => !in_array((int) $d['id'], $secili, true)));

// Her dersi kaç öğretmen veriyor? (Çıkarma onayında uyarı için)
$ogretmenSayisi = [];
foreach (satirlar("SELECT od.ders_id, COUNT(*) AS sayi FROM ogretmen_dersleri od
                     JOIN kullanicilar u ON u.id = od.ogretmen_id AND u.kurum_id = ? AND u.durum <> 'arsiv'
                    GROUP BY od.ders_id", [$kid]) as $s) {
    $ogretmenSayisi[(int) $s['ders_id']] = (int) $s['sayi'];
}

$sayfaBasligi = 'Ders Seçenekleri';
require __DIR__ . '/../cekirdek/ust.php';
?>

<!-- ================= KURUMUN DERS LİSTESİ ================= -->
<div class="kart">
    <h2>Kurumunuzun dersleri (<?= count($dersler) ?>)</h2>
    <p class="metin-soluk">Öğretmen hesabı açarken, öğretmen kendi hesabını tamamlarken ve sınıflara öğretmen atarken sadece bu dersler görünür.</p>
    <?php if (!$dersler): ?>
        <p class="bos-durum">Henüz ders yok. Aşağıdan hazır listeden seçin veya kendiniz yazın.</p>
    <?php endif; ?>
    <?php foreach (['akademik', 'mesleki', 'dini'] as $tur): ?>
        <?php $grup = array_filter($dersler, fn($d) => $d['tur'] === $tur); if (!$grup) continue; ?>
        <h3><?= tur_adi($tur) ?></h3>
        <div class="etiket-bulutu">
            <?php foreach ($grup as $d): $sayi = $ogretmenSayisi[(int) $d['id']] ?? 0; ?>
                <form method="post" class="etiket<?= $d['kurum_id'] ? ' etiket-kurum' : '' ?>"
                      data-onay="&quot;<?= e($d['ad']) ?>&quot; listenizden çıkarılsın mı?<?= $sayi ? " Bu dersi veren {$sayi} öğretmenin ders listesinden de çıkar (sınıf atamaları kalır)." : '' ?>">
                    <?= csrf_alani() ?><input type="hidden" name="islem" value="cikar"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                    <span><?= e($d['ad']) ?></span>
                    <button type="submit" class="etiket-sil" aria-label="<?= e($d['ad']) ?> dersini listeden çıkar"><?= ikon('kapat') ?></button>
                </form>
            <?php endforeach; ?>
        </div>
    <?php endforeach; ?>
    <?php if ($dersler): ?>
        <p class="metin-soluk">Renkli olanlar sizin yazdığınız derslerdir; diğerleri hazır listeden seçtikleriniz.</p>
    <?php endif; ?>
</div>

<!-- ================= HAZIR LİSTEDEN SEÇ ================= -->
<div class="kart">
    <h2>Hazır listeden seçin</h2>
    <?php if (!$hazirlar): ?>
        <p class="bos-durum">Hazır listedeki bütün dersler listenizde.</p>
    <?php else: ?>
        <form method="post">
            <?= csrf_alani() ?>
            <input type="hidden" name="islem" value="hazir_ekle">
            <?= ders_secim_kutulari($hazirlar, []) ?>
            <button type="submit" class="dugme">Seçilenleri listeme ekle</button>
        </form>
    <?php endif; ?>
</div>

<!-- ================= KENDİ DERSİNİ YAZ ================= -->
<div class="kart">
    <h2>Listede olmayan bir ders yazın</h2>
    <form method="post" class="satir-form">
        <?= csrf_alani() ?>
        <input type="hidden" name="islem" value="ekle">
        <div class="form-grup">
            <label for="ad">Ders adı</label>
            <input type="text" id="ad" name="ad" maxlength="80" placeholder="Robotik Kodlama" required>
        </div>
        <div class="form-grup">
            <label for="tur">Tür</label>
            <select id="tur" name="tur">
                <option value="akademik">Akademik</option>
                <option value="mesleki">Mesleki</option>
                <option value="dini">Dini</option>
            </select>
        </div>
        <div class="form-grup"><button type="submit" class="dugme">Ders ekle</button></div>
    </form>
</div>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
