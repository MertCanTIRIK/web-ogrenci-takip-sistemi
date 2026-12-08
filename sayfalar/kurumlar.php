<?php
// =====================================================================
// KURUMLAR (SADECE süper admin)
//  - Bütün kurumların listesi ve özet sayıları
//  - "Kuruma gir": süper admin o kurumun içinde admin yetkileriyle çalışır
//  - "Kurumdan çık"
//  - "Sil": kurum ARŞİVE alınır (silinmez). Arşivdeki kurumun hiçbir hesabı
//    giriş yapamaz. Kalıcı silme sadece Arşiv sayfasından yapılır.
// =====================================================================

require __DIR__ . '/../cekirdek/baslat.php';

$k = rol_gerekli([]);                   // Boş liste = sadece süper admin

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();

    switch (post('islem')) {
        // ---------- KURUMA GİR ----------
        case 'sec':
            $kurum = satir("SELECT id, ad FROM kurumlar WHERE id = ? AND durum = 'aktif'", [(int) post('id')]);
            if (!$kurum) bulunamadi();
            $_SESSION['secili_kurum_id'] = (int) $kurum['id'];
            islem_kaydet('kurum_secildi', "Süper admin \"{$kurum['ad']}\" kurumuna girdi", (int) $kurum['id']);
            mesaj("\"{$kurum['ad']}\" kurumuna girdiniz. Menüdeki bütün sayfalar artık bu kurum için çalışır.", 'basari');
            yonlendir('panel.php');

        // ---------- KURUMDAN ÇIK ----------
        case 'cik':
            unset($_SESSION['secili_kurum_id']);
            yonlendir('sayfalar/kurumlar.php');

        // ---------- SİL (arşive al) ----------
        case 'sil':
            $kurum = satir("SELECT id, ad FROM kurumlar WHERE id = ? AND durum = 'aktif'", [(int) post('id')]);
            if (!$kurum) bulunamadi();
            sorgu("UPDATE kurumlar SET durum = 'arsiv' WHERE id = ?", [$kurum['id']]);
            if ((int) ($_SESSION['secili_kurum_id'] ?? 0) === (int) $kurum['id']) unset($_SESSION['secili_kurum_id']);
            islem_kaydet('kurum_arsivlendi', "\"{$kurum['ad']}\" (#{$kurum['id']}) arşive alındı", (int) $kurum['id']);
            mesaj("\"{$kurum['ad']}\" kurumu silindi (arşive alındı). Kurumun hiçbir hesabı artık giriş yapamaz.", 'basari');
            yonlendir('sayfalar/kurumlar.php');
    }
    yonlendir('sayfalar/kurumlar.php');
}

// ---------------- LİSTE ----------------
$arama = trim((string) ($_GET['q'] ?? ''));
$sart = $arama !== '' ? "AND (ku.ad LIKE ? OR ku.eposta LIKE ?)" : '';
$degerler = $arama !== '' ? ["%{$arama}%", "%{$arama}%"] : [];

$kurumlar = satirlar(
    "SELECT ku.*,
            (SELECT CONCAT_WS(' ', ad, soyad) FROM kullanicilar WHERE kurum_id = ku.id AND rol = 'admin' AND durum <> 'arsiv' ORDER BY id LIMIT 1) AS admin_adi,
            (SELECT eposta FROM kullanicilar WHERE kurum_id = ku.id AND rol = 'admin' AND durum <> 'arsiv' ORDER BY id LIMIT 1) AS admin_eposta,
            (SELECT MAX(son_giris) FROM kullanicilar WHERE kurum_id = ku.id) AS son_hareket,
            (SELECT COUNT(*) FROM siniflar WHERE kurum_id = ku.id AND durum = 'aktif') AS sinif_sayisi,
            (SELECT COUNT(*) FROM kullanicilar WHERE kurum_id = ku.id AND rol IN ('ogretmen', 'yonetici') AND durum <> 'arsiv') AS ogretmen_sayisi,
            (SELECT COUNT(*) FROM kullanicilar WHERE kurum_id = ku.id AND rol = 'ogrenci' AND durum <> 'arsiv') AS ogrenci_sayisi
       FROM kurumlar ku
      WHERE ku.durum = 'aktif' {$sart}
      ORDER BY ku.olusturma DESC
      LIMIT 500", $degerler);

$seciliId = (int) kurum_id();

$sayfaBasligi = 'Kurumlar';
require __DIR__ . '/../cekirdek/ust.php';
?>

<div class="kart">
    <div class="kart-baslik">
        <h2>Kurumlar (<?= count($kurumlar) ?>)</h2>
        <a href="<?= url('sayfalar/arsiv.php?tur=kurum') ?>" class="dugme dugme-ikincil">Silinen kurumlar</a>
    </div>
    <form method="get" class="satir-form satir-form-kucuk arama-formu">
        <input type="text" name="q" value="<?= e($arama) ?>" placeholder="Kurum adı veya e-posta ile ara" aria-label="Ara">
        <button type="submit" class="dugme dugme-ikincil">Ara</button>
    </form>

    <?php if (!$kurumlar): ?>
        <p class="bos-durum">Kurum bulunamadı.</p>
    <?php else: ?>
    <div class="tablo-kutu">
        <table class="tablo tablo-mobil-kart">
            <thead><tr><th>Kurum</th><th>Admin</th><th>Sınıf</th><th>Öğretmen</th><th>Öğrenci</th><th>Kayıt</th><th>Son hareket</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($kurumlar as $ku): ?>
                <tr>
                    <td data-etiket="Kurum"><b><?= e($ku['ad']) ?></b><?= (int) $ku['id'] === $seciliId ? ' <span class="rozet rozet-basari">İçindesiniz</span>' : '' ?></td>
                    <td data-etiket="Admin"><?= e($ku['admin_adi'] ?: '-') ?><?php if ($ku['admin_eposta']): ?><div class="metin-kucuk"><?= e($ku['admin_eposta']) ?></div><?php endif; ?></td>
                    <td data-etiket="Sınıf"><?= (int) $ku['sinif_sayisi'] ?></td>
                    <td data-etiket="Öğretmen"><?= (int) $ku['ogretmen_sayisi'] ?></td>
                    <td data-etiket="Öğrenci"><?= (int) $ku['ogrenci_sayisi'] ?></td>
                    <td data-etiket="Kayıt"><?= tarih_tr($ku['olusturma']) ?></td>
                    <td data-etiket="Son hareket"><?= tarih_tr($ku['son_hareket'], true) ?></td>
                    <td class="islem-hucre">
                        <form method="post"><?= csrf_alani() ?><input type="hidden" name="islem" value="sec"><input type="hidden" name="id" value="<?= (int) $ku['id'] ?>">
                            <button type="submit" class="dugme dugme-kucuk">Kuruma gir</button></form>
                        <form method="post" data-onay="&quot;<?= e($ku['ad']) ?>&quot; kurumunu gerçekten silmek istiyor musunuz? Kurum arşive alınır ve kurumun hiçbir hesabı giriş yapamaz.">
                            <?= csrf_alani() ?><input type="hidden" name="islem" value="sil"><input type="hidden" name="id" value="<?= (int) $ku['id'] ?>">
                            <button type="submit" class="dugme dugme-tehlike-cizgi dugme-kucuk">Sil</button></form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../cekirdek/alt.php'; ?>
