<?php
// =====================================================================
// DUYURULAR
//  - Yazabilir : süper admin, admin, yönetici (tüm kurum veya sınıf), öğretmen (sadece kendi sınıfları)
//  - Hedef     : herkes / sadece veliler / sadece öğrenciler
//  - Haftalık  : duyurular haftaya bağlıdır. Veli ve öğrenci BU HAFTAYI görür;
//                yazabilenler eski haftalara da bakabilir. Eski duyurular silinmez.
//  - Silme     : yazan kişi kendi duyurusunu, admin / yönetici hepsini silebilir (arşive alınır)
//  Kim neyi görür: cekirdek/duyuru.php -> gorunen_duyurular()
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';
require_once __DIR__ . '/../cekirdek/duyuru.php';

$k = rol_gerekli(['admin', 'yonetici', 'ogretmen', 'veli', 'ogrenci']);
$kid = kurum_gerekli();
$yonetici = rol_mu(['admin', 'yonetici']);
$yazabilir = rol_mu(['admin', 'yonetici', 'ogretmen']);
$buHafta = hafta_baslangic();

// Hangi hafta? Veli / öğrenci her zaman bu hafta; yazabilenler eski haftalara bakabilir
$hafta = $buHafta;
if ($yazabilir && preg_match('/^\d{4}-\d{2}-\d{2}$/', $_GET['hafta'] ?? '')) {
    $hafta = min(hafta_baslangic($_GET['hafta']), $buHafta);
}

// Duyuru yapılabilecek sınıflar: admin/yönetici hepsi, öğretmen sadece derse girdikleri
$siniflar = !$yazabilir ? [] : ($yonetici
    ? satirlar("SELECT id, ad FROM siniflar WHERE kurum_id = ? AND durum = 'aktif' ORDER BY CAST(ad AS UNSIGNED), ad", [$kid])
    : satirlar("SELECT DISTINCT s.id, s.ad FROM siniflar s JOIN sinif_ogretmenleri sg ON sg.sinif_id = s.id AND sg.ogretmen_id = ?
                 WHERE s.kurum_id = ? AND s.durum = 'aktif' ORDER BY CAST(s.ad AS UNSIGNED), s.ad", [$k['id'], $kid]));
$sinifIdleri = array_map('intval', array_column($siniflar, 'id'));

$f = ['baslik' => '', 'metin' => '', 'hedef' => 'herkes', 'kapsam' => $yonetici ? 'kurum' : (string) ($sinifIdleri[0] ?? '')];
$hatalar = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if (!$yazabilir) { http_response_code(403); exit('Duyuru yapma yetkiniz yok.'); }

    // ---------------- DUYURU EKLE ----------------
    if (post('islem') === 'ekle') {
        $f = ['baslik' => post('baslik'), 'metin' => post('metin'), 'hedef' => post('hedef'), 'kapsam' => post('kapsam')];
        if (mb_strlen($f['baslik']) < 2 || mb_strlen($f['baslik']) > 150) $hatalar[] = 'Başlık 2-150 karakter olmalı.';
        if (mb_strlen($f['metin']) < 2 || mb_strlen($f['metin']) > 3000)  $hatalar[] = 'Duyuru metni 2-3000 karakter olmalı.';
        if (!in_array($f['hedef'], ['herkes', 'veli', 'ogrenci'], true))   $hatalar[] = 'Duyurunun kime yapılacağını seçin.';

        // Kapsam: "kurum" sadece admin/yönetici; sınıf ise izinli sınıflardan biri olmalı
        $sinifId = null;
        if ($f['kapsam'] === 'kurum') {
            if (!$yonetici) $hatalar[] = 'Tüm kuruma duyuru yapma yetkiniz yok; bir sınıf seçin.';
        } elseif (in_array((int) $f['kapsam'], $sinifIdleri, true)) {
            $sinifId = (int) $f['kapsam'];
        } else {
            $hatalar[] = 'Duyurunun yapılacağı sınıfı seçin.';
        }

        if (!$hatalar) {
            sorgu("INSERT INTO duyurular (kurum_id, sinif_id, yazan_id, hedef, baslik, metin, hafta) VALUES (?, ?, ?, ?, ?, ?, ?)",
                  [$kid, $sinifId, $k['id'], $f['hedef'], $f['baslik'], $f['metin'], $buHafta]);
            mesaj('Duyuru yayınlandı.', 'basari');
            yonlendir('sayfalar/duyurular.php');
        }
    }

    // ---------------- DUYURU SİL (arşive al) ----------------
    if (post('islem') === 'sil') {
        $d = satir("SELECT * FROM duyurular WHERE id = ? AND kurum_id = ? AND durum = 'aktif'", [(int) post('id'), $kid]);
        if (!$d) bulunamadi();
        // Yazan kişi kendi duyurusunu, admin / yönetici hepsini silebilir
        if (!$yonetici && (int) $d['yazan_id'] !== (int) $k['id']) { http_response_code(403); exit('Bu duyuruyu silme yetkiniz yok.'); }
        sorgu("UPDATE duyurular SET durum = 'arsiv' WHERE id = ?", [$d['id']]);
        mesaj('Duyuru silindi.', 'basari');
        yonlendir('sayfalar/duyurular.php?hafta=' . $d['hafta']);
    }
}

$duyurular = gorunen_duyurular($k, $kid, $hafta);

$sayfaBasligi = 'Duyurular';
require __DIR__ . '/../cekirdek/ust.php';
?>

<?php if ($yazabilir && $hafta === $buHafta): ?>
<!-- ================= YENİ DUYURU ================= -->
<details class="kart acilir"<?= $hatalar ? ' open' : '' ?>>
    <summary><h2>Yeni duyuru</h2></summary>
    <?php if ($hatalar): ?>
        <div class="mesaj mesaj-hata" role="alert"><?php foreach ($hatalar as $h): ?><div><?= e($h) ?></div><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if (!$yonetici && !$siniflar): ?>
        <p class="metin-soluk">Duyuru yapabilmek için bir sınıfa atanmış olmanız gerekir.</p>
    <?php else: ?>
    <form method="post" novalidate>
        <?= csrf_alani() ?>
        <input type="hidden" name="islem" value="ekle">
        <div class="form-grup"><label for="baslik">Başlık</label>
            <input type="text" id="baslik" name="baslik" value="<?= e($f['baslik']) ?>" maxlength="150" placeholder="Veli toplantısı" required></div>
        <div class="form-grup"><label for="metin">Duyuru</label>
            <textarea id="metin" name="metin" maxlength="3000" rows="5" required><?= e($f['metin']) ?></textarea></div>
        <div class="form-satir">
            <div class="form-grup"><label for="kapsam">Nereye</label>
                <select id="kapsam" name="kapsam">
                    <?php if ($yonetici): ?><option value="kurum" <?= $f['kapsam'] === 'kurum' ? 'selected' : '' ?>>Tüm kurum</option><?php endif; ?>
                    <?php foreach ($siniflar as $s): ?><option value="<?= (int) $s['id'] ?>" <?= $f['kapsam'] === (string) $s['id'] ? 'selected' : '' ?>><?= e($s['ad']) ?> sınıfı</option><?php endforeach; ?>
                </select></div>
            <div class="form-grup"><label for="hedef">Kime</label>
                <select id="hedef" name="hedef">
                    <?php foreach (['herkes', 'veli', 'ogrenci'] as $h): ?><option value="<?= $h ?>" <?= $f['hedef'] === $h ? 'selected' : '' ?>><?= duyuru_hedef_adi($h) ?></option><?php endforeach; ?>
                </select></div>
        </div>
        <button type="submit" class="dugme">Duyuruyu yayınla</button>
    </form>
    <?php endif; ?>
</details>
<?php endif; ?>

<!-- ================= DUYURU LİSTESİ ================= -->
<div class="kart">
    <div class="kart-baslik">
        <h2><?= $hafta === $buHafta ? 'Bu haftanın duyuruları' : 'Duyurular' ?> · <?= hafta_araligi($hafta) ?></h2>
        <?php if ($yazabilir): ?>
            <div class="dugme-grubu">
                <a class="dugme dugme-ikincil dugme-kucuk" href="?hafta=<?= date('Y-m-d', strtotime($hafta . ' -7 days')) ?>">‹ Önceki hafta</a>
                <?php if ($hafta < $buHafta): ?><a class="dugme dugme-ikincil dugme-kucuk" href="?hafta=<?= date('Y-m-d', strtotime($hafta . ' +7 days')) ?>">Sonraki hafta ›</a><?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (!$duyurular): ?>
        <p class="bos-durum"><?= $hafta === $buHafta ? 'Bu hafta henüz duyuru yok.' : 'Bu hafta duyuru yapılmamış.' ?></p>
    <?php endif; ?>

    <?php foreach ($duyurular as $d): ?>
        <article class="duyuru">
            <div class="duyuru-ust">
                <h3><?= e($d['baslik']) ?></h3>
                <?php if ($yazabilir && ($yonetici || (int) $d['yazan_id'] === (int) $k['id'])): ?>
                    <form method="post" data-onay="Bu duyuruyu gerçekten silmek istiyor musunuz?">
                        <?= csrf_alani() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
                        <button type="submit" class="dugme dugme-ikincil dugme-kucuk">Sil</button>
                    </form>
                <?php endif; ?>
            </div>
            <div class="duyuru-bilgi">
                <span class="rozet"><?= $d['sinif_id'] ? e($d['sinif_adi']) . ' sınıfı' : 'Tüm kurum' ?></span>
                <?php if ($yazabilir): ?><span class="rozet rozet-uyari"><?= e(duyuru_hedef_adi($d['hedef'])) ?></span><?php endif; ?>
                <span class="metin-kucuk"><?= e(trim($d['yazan_ad'] . ' ' . $d['yazan_soyad']) ?: 'Kurum yönetimi') ?><?= $d['yazan_rol'] ? ' (' . e(rol_adi($d['yazan_rol'])) . ')' : '' ?> · <?= tarih_tr($d['olusturma'], true) ?></span>
            </div>
            <p class="duyuru-metin"><?= nl2br(e($d['metin'])) ?></p>
        </article>
    <?php endforeach; ?>
</div>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
