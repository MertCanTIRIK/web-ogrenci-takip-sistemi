<?php
// =====================================================================
// KULLANICI SÖZLEŞMESİ VE KVKK AYDINLATMA METNİ
// - Herkese açıktır (kayıt ekranındaki "Sözleşmeyi gör" buraya gelir).
// - Giriş yapmış ama sözleşmenin GÜNCEL sürümünü onaylamamış kullanıcı
//   buraya yönlendirilir; sayfanın altında onay kutusu çıkar.
// Metin değişirse cekirdek/ayarlar.php içindeki 'sozlesme_surumu' ve
// 'sozlesme_tarihi' güncellenmeli (herkes bir sonraki girişte yeniden onaylar).
// Yayından önce bir avukata kontrol ettirilmesi önerilir.
// =====================================================================

require __DIR__ . '/cekirdek/baslat.php';

$k = kullanici();                                        // Giriş yapılmamış olabilir (herkese açık sayfa)
$onayGerekli = $k && sozlesme_onayi_gerekli($k);

// ---------------- YENİ SÜRÜMÜ ONAYLA ----------------
if ($onayGerekli && $_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_dogrula();
    if (empty($_POST['sozlesme'])) {
        mesaj('Devam etmek için kutuyu işaretlemeniz gerekir.', 'hata');
        yonlendir('sozlesme.php#onay');
    }
    sorgu("UPDATE kullanicilar SET sozlesme_onay_tarihi = NOW(), sozlesme_surumu = ?, sozlesme_ip = ? WHERE id = ?",
          [ayar('sozlesme_surumu'), $_SERVER['REMOTE_ADDR'] ?? null, $k['id']]);
    islem_kaydet('sozlesme_onaylandi', 'Sürüm ' . ayar('sozlesme_surumu'));
    mesaj('Teşekkürler, sözleşmenin güncel sürümü onaylandı.', 'basari');
    yonlendir('panel.php');
}

// Metinde kullanılan bilgiler (boşsa yer tutucu görünür; yayından önce ayarlar.php'den doldurulur)
$site  = e(ayar('site_adi'));
$sahip = e(ayar('proje_sahibi') ?: '[Proje sahibinin adı soyadı / unvanı]');
$adres = e(ayar('proje_sahibi_adres') ?: '[Proje sahibinin adresi]');
$posta = e(ayar('iletisim_eposta') ?: '[İletişim e-posta adresi]');

$sayfaBasligi = 'Kullanıcı Sözleşmesi ve KVKK';
$metinSayfasi = true;        // Sol tanıtım paneli yok, metin ortada (cekirdek/giris_ust.php)
require __DIR__ . '/cekirdek/giris_ust.php';
?>
<div class="metin-sayfa">
    <h2>Kullanıcı Sözleşmesi ve KVKK Aydınlatma Metni</h2>
    <p class="alt-yazi">Sürüm <?= e(ayar('sozlesme_surumu')) ?> · Yürürlük tarihi: <?= e(ayar('sozlesme_tarihi')) ?></p>

    <!-- Örnek metin uyarısı: bu sözleşme ve KVKK metni gerçek bir hukuki metin değildir -->
    <div class="mesaj mesaj-uyari"><b>ÖRNEK METİNDİR:</b> Bu sayfadaki sözleşme ve KVKK aydınlatma metni yalnızca projenin nasıl çalıştığını göstermek için hazırlanmış örnek metinlerdir. Hiçbir hukuki bağlayıcılığı yoktur ve herhangi bir kişi ya da kurum adına taahhüt ifade etmez. Gerçek kullanımda bir hukukçuya hazırlatılmalıdır.</div>

    <?php if ($onayGerekli): ?>
        <div class="mesaj mesaj-uyari">Kullanıcı sözleşmesi güncellendi. Platformu kullanmaya devam etmek için metni okuyup
            sayfanın altından <a href="#onay">onaylamanız</a> gerekir.</div>
    <?php endif; ?>

    <!-- İçindekiler: iki ana bölüme hızlı geçiş -->
    <nav class="icindekiler" aria-label="İçindekiler">
        <a href="#sozlesme">A) Kullanıcı Sözleşmesi</a>
        <a href="#kvkk">B) KVKK Aydınlatma Metni</a>
    </nav>

    <!-- ================================================================
         A) KULLANICI SÖZLEŞMESİ
         ================================================================ -->
    <h2 id="sozlesme" class="metin-bolum">A) Kullanıcı Sözleşmesi</h2>

    <h3>1. Taraflar ve tanımlar</h3>
    <p>Bu sözleşme; <?= $site ?> platformunun sahibi <b><?= $sahip ?></b> (<?= $adres ?>) ile Platformu kullanan
       eğitim kurumu ve kurum adına hesap açılan bütün kullanıcılar arasında kurulmuştur.</p>
    <ul>
        <li><b>Platform:</b> <?= $site ?> adlı web uygulaması ve ona bağlı bütün sayfa ve hizmetler.</li>
        <li><b>Proje Sahibi:</b> Platformun sahibi ve işleteni olan <?= $sahip ?>.</li>
        <li><b>Kurum:</b> Platforma kayıt olan okul, dershane, kurs, yurt veya benzeri eğitim kurumu.</li>
        <li><b>Kurum Yetkilisi:</b> Kurum adına kayıt olan kişi (admin) ve onun yetkilendirdiği yöneticiler.</li>
        <li><b>Kullanıcı:</b> Platformda hesabı bulunan herkes (kurum yetkilisi, yönetici, muhasebeci, öğretmen, veli, öğrenci).</li>
        <li><b>Veri:</b> Platforma girilen, Platformda oluşan veya Platform üzerinden indirilen her türlü bilgi.</li>
    </ul>

    <h3>2. Sözleşmenin konusu ve kabulü</h3>
    <p>Bu sözleşme, Platformun kullanım koşullarını ve tarafların hak ve yükümlülüklerini düzenler. Kullanıcı, kayıt
       veya hesap tamamlama sırasında onay kutusunu işaretleyerek bu sözleşmenin tamamını okuduğunu, anladığını ve
       kabul ettiğini beyan eder. Onay tarihi, sözleşme sürümü ve IP adresi kayıt altına alınır.</p>

    <h3>3. Hesaplar ve hesap güvenliği</h3>
    <ul>
        <li>Kurum adına yalnızca kurum yetkilisi kayıt olabilir. Diğer bütün hesapları Kurum açar.</li>
        <li>Giriş e-posta adresi, T.C. kimlik numarası ve şifre ile yapılır. Kullanıcı bu bilgileri kimseyle
            paylaşmamakla ve şifresini güvenli tutmakla yükümlüdür.</li>
        <li>Hesap bilgilerinin paylaşılmasından veya kullanıcının kendi kusurundan doğan sonuçlardan Proje Sahibi
            sorumlu değildir.</li>
        <li>Art arda hatalı giriş denemelerinde hesap geçici olarak kilitlenir. Şifre yenileme bağlantısını kurum
            yetkilisi gönderir.</li>
        <li>Kullanıcı, hesabının izinsiz kullanıldığını fark ederse durumu derhal Kuruma bildirir.</li>
    </ul>

    <h3>4. Kurumun yükümlülükleri</h3>
    <ul>
        <li>Kurum, Platforma girdiği öğrenci, veli ve personel verilerinin <b>veri sorumlusudur</b>. Bu verilerin
            hukuka uygun olarak toplanmasından, doğruluğundan ve güncel tutulmasından Kurum sorumludur.</li>
        <li>Kurum; ilgili kişilere 6698 sayılı Kişisel Verilerin Korunması Kanunu (KVKK) kapsamında aydınlatma
            yapmak ve gerekli hâllerde açık rızalarını almakla yükümlüdür. <b>18 yaşından küçük öğrenciler için veli
            veya vasinin izni Kurum tarafından alınır</b>; Kurum, öğrenci hesabı oluşturduğunda bu izni almış sayılır.</li>
        <li>Kurum, Platformdaki yetkileri (yönetici, öğretmen vb.) yalnızca gerçekten ihtiyacı olan kişilere verir;
            kurumdan ayrılan kişinin hesabını gecikmeden siler.</li>
        <li>Kurum, mevzuat gereği yapması gereken başka kayıt ve bildirimlerden (ör. gerekiyorsa VERBİS kaydı)
            kendisi sorumludur.</li>
    </ul>

    <h3>5. Yasak kullanımlar</h3>
    <p>Kullanıcı aşağıdakileri yapamaz. Aksi hâlde hesap uyarı yapılmadan askıya alınabilir veya silinebilir; doğan
       zararlardan kullanıcı sorumludur.</p>
    <ul>
        <li>Yetkisi olmayan verilere, hesaplara veya sistemlere erişmeye çalışmak.</li>
        <li>Platformun güvenliğini test etmek, açık aramak, yazılımı kopyalamak veya tersine mühendislik yapmak.</li>
        <li>Otomatik araçlarla toplu veri çekmek veya Platforma aşırı yük bindirmek.</li>
        <li>Zararlı yazılım, hakaret, tehdit, ayrımcılık veya hukuka aykırı içerik yüklemek.</li>
        <li>Başkasının kimlik bilgileriyle hesap açmak veya giriş yapmak.</li>
        <li>Açıklama alanlarına gereksiz kişisel veri, özellikle <b>sağlık, din, siyasi görüş gibi özel nitelikli
            veriler</b> yazmak.</li>
    </ul>

    <h3>6. Proje Sahibinin yetkileri</h3>
    <p class="metin-vurgu"><b>Proje Sahibi, Platformdaki bütün kurumlara, hesaplara, bilgilere ve verilere erişebilir;
       bunları görebilir, düzenleyebilir, ekleyebilir, arşive alabilir ve silebilir. Proje Sahibi, gerektiğinde
       herhangi bir hesaba o hesabın yetkileriyle erişebilir ve o hesap üzerinden işlem yapabilir.</b></p>
    <p>Bu yetkiler; teknik destek, hata giderme, güvenlik, kötüye kullanımın önlenmesi, hizmetin sürdürülmesi ve
       geliştirilmesi ile yasal yükümlülüklerin yerine getirilmesi amaçlarıyla kullanılır. Proje Sahibi ayrıca:</p>
    <ul>
        <li>Platformun özelliklerini, tasarımını ve işleyişini önceden bildirmeksizin değiştirebilir, yeni özellik
            ekleyebilir veya mevcut özellikleri kaldırabilir.</li>
        <li>Bu sözleşmeye aykırı davranan veya ücret yükümlülüğünü yerine getirmeyen Kurumun ya da kullanıcının
            hesabını askıya alabilir, kapatabilir.</li>
        <li>Verileri kimliği belirlenemeyecek şekilde anonimleştirerek istatistik ve hizmet geliştirme amacıyla
            kullanabilir.</li>
    </ul>

    <h3>7. Ücretlendirme</h3>
    <ul>
        <li>Platformun Kurum tarafından kullanım ücreti ve ödeme koşulları Proje Sahibi ile Kurum arasında ayrıca
            belirlenir. Veli, öğrenci ve öğretmenlerden Platform için ücret alınmaz.</li>
        <li>Ödemenin zamanında yapılmaması hâlinde Proje Sahibi, Kurumun erişimini ödeme yapılana kadar
            durdurabilir. Bu sürede veriler silinmez.</li>
        <li><b>Platformun muhasebe bölümü yalnızca takip amaçlıdır.</b> Buradaki kayıtlar ve indirilen belgeler
            fatura, makbuz veya resmî mali belge yerine geçmez; Kurumun vergi ve muhasebe yükümlülükleri Kuruma aittir.</li>
    </ul>

    <h3>8. Hizmetin sunulması</h3>
    <ul>
        <li>Platform "olduğu gibi" ve "mevcut hâliyle" sunulur. Proje Sahibi, Platformun kesintisiz veya hatasız
            çalışacağını garanti etmez.</li>
        <li>Bakım, güncelleme, güvenlik veya altyapı sağlayıcılarından (sunucu, internet, e-posta hizmeti)
            kaynaklanan kesintiler olabilir.</li>
        <li>Proje Sahibi verileri korumak için makul teknik tedbirleri alır. Kurumun önemli kayıtlarını Platformun
            sunduğu PDF / Excel indirme imkânlarıyla ayrıca saklaması tavsiye edilir.</li>
        <li>Platformun gönderdiği e-postaların alıcıya ulaşması e-posta hizmet sağlayıcılarına bağlıdır;
            ulaşmamasından Proje Sahibi sorumlu tutulamaz.</li>
    </ul>

    <h3>9. Sorumluluğun sınırlandırılması</h3>
    <ul>
        <li>Proje Sahibi; Kurum veya kullanıcıların Platforma girdiği verilerin içeriğinden, doğruluğundan ve bu
            verilere dayanarak alınan kararlardan sorumlu değildir.</li>
        <li>Proje Sahibi; kâr kaybı, itibar kaybı, veri kaybı, iş kesintisi gibi dolaylı zararlardan ve üçüncü
            kişilerin (ör. sunucu ve e-posta sağlayıcıları) eylemlerinden doğan zararlardan sorumlu değildir.</li>
        <li>Proje Sahibinin bu sözleşmeden doğan toplam sorumluluğu, her durumda, zararın doğduğu tarihten önceki
            12 ay içinde ilgili Kurumun Proje Sahibine ödediği toplam ücretle sınırlıdır.</li>
        <li>Bu maddedeki sınırlamalar, kanunen sorumluluğun sınırlandırılamadığı hâllerde (ağır kusur, kast ve
            emredici kanun hükümleri) uygulanmaz.</li>
    </ul>

    <h3>10. Fikri mülkiyet</h3>
    <p>Platformun yazılımı, tasarımı, logosu, adı ve bütün içeriği Proje Sahibine aittir. Bu sözleşme Kuruma ve
       kullanıcılara yalnızca Platformu kullanma hakkı verir; yazılımın kopyalanması, çoğaltılması, satılması veya
       başka bir ürüne dönüştürülmesi yasaktır. Kurumun girdiği verilerin sahipliği Kurumda kalır; Kurum, bu
       verilerin hizmetin sunulması için Proje Sahibi tarafından işlenmesine izin verir.</p>

    <h3>11. Silme, arşiv ve saklama</h3>
    <ul>
        <li>Platformda "silinen" hesaplar, sınıflar, kurumlar ve iptal edilen ödemeler kalıcı olarak silinmez;
            diğer kullanıcılardan gizlenerek arşivde saklanır.</li>
        <li>Arşivdeki verileri yalnızca Proje Sahibi görebilir, geri alabilir veya kalıcı olarak silebilir.</li>
        <li>Sözleşme sona erdiğinde veriler, yasal saklama süreleri boyunca saklanır; bu sürelerin sonunda silinir,
            yok edilir veya anonim hâle getirilir.</li>
    </ul>

    <h3>12. Sözleşmenin süresi ve sona ermesi</h3>
    <p>Sözleşme, kullanıcının onay verdiği tarihte başlar ve hesap kapatılana kadar devam eder. Kurum, kullanımını
       dilediği zaman sona erdirebilir. Proje Sahibi, sözleşmeye aykırılık hâlinde derhal; diğer hâllerde 30 gün önceden
       bildirimde bulunarak sözleşmeyi sona erdirebilir. Sona ermeden önce doğmuş ücret alacakları ve bu sözleşmenin
       sorumluluk, fikri mülkiyet ve saklama hükümleri sona ermeden sonra da geçerlidir.</p>

    <h3>13. Sözleşmenin değiştirilmesi</h3>
    <p>Proje Sahibi bu sözleşmeyi ve aydınlatma metnini güncelleyebilir. Güncellenen metin yeni bir sürüm numarası ve
       yürürlük tarihi ile yayımlanır; kullanıcı bir sonraki girişinde yeni sürümü onaylamadan Platformu kullanamaz.
       Onay vermeyen kullanıcı Platformu kullanmayı bırakabilir.</p>

    <h3>14. Bildirimler ve delil</h3>
    <p>Taraflar arasındaki bildirimler, kullanıcının Platformda kayıtlı e-posta adresine veya Platform içinden yapılır.
       Kullanıcı, e-posta adresini güncel tutmakla yükümlüdür. Taraflar, Platformun sunucu kayıtlarının, işlem
       kayıtlarının ve elektronik yazışmaların bu sözleşmeden doğan uyuşmazlıklarda delil olarak kullanılabileceğini
       kabul eder.</p>

    <h3>15. Uygulanacak hukuk ve yetkili mahkeme</h3>
    <p>Bu sözleşmeye Türkiye Cumhuriyeti hukuku uygulanır. Tacir veya kamu tüzel kişisi olan taraflar arasındaki
       uyuşmazlıklarda Proje Sahibinin yerleşim yerindeki mahkemeler ve icra daireleri yetkilidir. Tüketici sıfatını
       taşıyan kullanıcılar bakımından kanunun öngördüğü yetki kuralları ve tüketici hakem heyetlerine başvuru hakkı
       saklıdır.</p>

    <h3>16. Yürürlük</h3>
    <p>Bu sözleşme 16 maddeden oluşur ve kullanıcının elektronik ortamda onay vermesiyle yürürlüğe girer.</p>

    <!-- ================================================================
         B) KVKK AYDINLATMA METNİ
         ================================================================ -->
    <h2 id="kvkk" class="metin-bolum">B) KVKK Aydınlatma Metni</h2>
    <p>Bu metin, 6698 sayılı Kişisel Verilerin Korunması Kanunu'nun 10. maddesi uyarınca, Platformda işlenen kişisel
       veriler hakkında sizi bilgilendirmek amacıyla hazırlanmıştır.</p>

    <h3>1. Veri sorumlusu</h3>
    <ul>
        <li><b>Öğrenci, veli, öğretmen, yönetici ve muhasebeci verileri bakımından</b> veri sorumlusu, hesabınızı açan
            <b>eğitim kurumudur</b>. <?= $site ?>, bu verileri Kurum adına ve Kurumun talimatıyla işleyen
            <b>veri işleyen</b> konumundadır.</li>
        <li><b>Kurum yetkilisinin kayıt bilgileri ile Platformun güvenlik kayıtları bakımından</b> veri sorumlusu
            Proje Sahibi <?= $sahip ?>'dir.</li>
    </ul>

    <h3>2. İşlenen kişisel veriler</h3>
    <div class="tablo-kutu">
    <table class="tablo tablo-mobil-kart">
        <thead><tr><th>Veri kategorisi</th><th>Veriler</th></tr></thead>
        <tbody>
            <tr><td data-etiket="Kategori">Kimlik</td><td data-etiket="Veriler">Ad, soyad, T.C. kimlik numarası (şifrelenmiş olarak), doğum tarihi</td></tr>
            <tr><td data-etiket="Kategori">İletişim</td><td data-etiket="Veriler">E-posta adresi, cep telefonu, kurum adresi</td></tr>
            <tr><td data-etiket="Kategori">Eğitim</td><td data-etiket="Veriler">Kurum, sınıf ve dönem bilgisi, öğretmenlerin verdiği dersler ve girdiği sınıflar, haftalık değerlendirme puanları ve açıklamaları, yoklama kayıtları, deneme sınavı sonuçları, raporlar</td></tr>
            <tr><td data-etiket="Kategori">Finans</td><td data-etiket="Veriler">Ücret planı, taksitler, ödeme tutarları ve tarihleri</td></tr>
            <tr><td data-etiket="Kategori">Aile / yakınlık</td><td data-etiket="Veriler">Veli ile öğrenci arasındaki bağlantı</td></tr>
            <tr><td data-etiket="Kategori">İşlem güvenliği</td><td data-etiket="Veriler">IP adresi, giriş zamanları, hatalı giriş denemeleri, işlem kayıtları, sözleşme onay kaydı, şifrenin geri çözülemez özeti</td></tr>
            <tr><td data-etiket="Kategori">Tercihler</td><td data-etiket="Veriler">Seçilen tema ve görünüm ayarları</td></tr>
        </tbody>
    </table>
    </div>
    <p><b>Özel nitelikli veriler:</b> Platformda özel nitelikli kişisel veri (sağlık, din, siyasi görüş vb.) toplanması
       amaçlanmaz. Ancak Kuran kursu gibi dini eğitim veren kurumlarda, kişinin o kuruma veya sınıfa kayıtlı olması
       dolaylı olarak dini inanca ilişkin bilgi niteliği taşıyabilir. Bu durumda gerekli açık rızanın alınmasından
       Kurum sorumludur.</p>

    <h3>3. İşleme amaçları</h3>
    <ul>
        <li>Kullanıcı hesaplarının oluşturulması, kimlik doğrulama ve giriş güvenliğinin sağlanması</li>
        <li>Öğrencilerin eğitim sürecinin (değerlendirme, yoklama, deneme sonuçları) takibi ve raporlanması</li>
        <li>Veli ve öğrencilerin kendileriyle ilgili bilgilere erişebilmesi, duyuruların iletilmesi</li>
        <li>Ücret, taksit ve ödeme takibinin yapılması</li>
        <li>Hesap oluşturma, doğrulama ve şifre bağlantılarının e-posta ile gönderilmesi</li>
        <li>Bilgi güvenliğinin sağlanması, kötüye kullanımın önlenmesi, teknik destek ve hizmetin geliştirilmesi</li>
        <li>Yasal yükümlülüklerin yerine getirilmesi ve yetkili mercilerin taleplerinin karşılanması</li>
    </ul>

    <h3>4. Hukuki sebepler</h3>
    <p>Kişisel verileriniz KVKK'nın 5. maddesinin 2. fıkrasında yer alan şu sebeplere dayanılarak işlenir:</p>
    <ul>
        <li>Bir sözleşmenin kurulması veya ifasıyla doğrudan ilgili olması (eğitim hizmeti ve Platform kullanımı)</li>
        <li>Veri sorumlusunun hukuki yükümlülüğünü yerine getirebilmesi</li>
        <li>Bir hakkın tesisi, kullanılması veya korunması</li>
        <li>İlgili kişinin temel hak ve özgürlüklerine zarar vermemek kaydıyla veri sorumlusunun meşru menfaati
            (ör. güvenlik kayıtları)</li>
    </ul>
    <p>Özel nitelikli kişisel veriler, yalnızca KVKK'nın 6. maddesindeki şartlarla (ör. açık rıza) işlenir.</p>

    <h3>5. Toplama yöntemi</h3>
    <p>Kişisel veriler; Kurum yetkilileri ve öğretmenler tarafından Platforma girilmesi, Excel dosyası ile yüklenmesi,
       kullanıcının kendi hesabını tamamlarken doldurduğu formlar ve Platformun otomatik olarak tuttuğu güvenlik
       kayıtları aracılığıyla, elektronik ortamda toplanır.</p>

    <h3>6. Kişisel verilerin aktarılması</h3>
    <ul>
        <li><b>Kurum içinde:</b> Veriler yalnızca rolün gerektirdiği kişilere gösterilir. Örneğin veli yalnızca kendi
            çocuğunun, öğrenci yalnızca kendi bilgilerini görür; öğretmen yalnızca kendi sınıflarına erişir.</li>
        <li><b>Proje Sahibine:</b> Sözleşmenin 6. maddesinde belirtilen amaçlarla.</li>
        <li><b>Hizmet sağlayıcılara:</b> Platformun barındırıldığı sunucu (hosting) sağlayıcısına ve e-posta gönderim
            hizmeti sağlayıcısına, yalnızca hizmetin sunulması için gereken ölçüde. E-posta hizmet sağlayıcısının
            sunucuları yurt dışında bulunabilir; bu durumda aktarım KVKK'nın 9. maddesindeki şartlara uygun olarak yapılır.</li>
        <li><b>Yetkili kamu kurum ve kuruluşlarına:</b> Kanunen yetkili mercilerin talebi hâlinde.</li>
    </ul>

    <h3>7. Saklama süresi</h3>
    <p>Kişisel veriler, Kurumun Platformu kullandığı süre boyunca ve sonrasında ilgili mevzuatta öngörülen süreler ile
       olası uyuşmazlıklarda zamanaşımı süreleri boyunca saklanır. Bu sürelerin sonunda silinir, yok edilir veya anonim
       hâle getirilir. Platformda "silinen" kayıtlar bu süre boyunca arşivde, erişime kapalı şekilde tutulur.</p>

    <h3>8. Güvenlik tedbirleri</h3>
    <p>Şifreler geri çözülemez şekilde özetlenerek, T.C. kimlik numaraları şifrelenerek saklanır. Her kurumun verisi
       diğer kurumlardan ayrılmıştır; erişim rol bazlı yetkilerle sınırlandırılır, önemli işlemler kayıt altına alınır
       ve bağlantılar şifreli (HTTPS) olarak kurulur.</p>

    <h3>9. Haklarınız (KVKK madde 11)</h3>
    <p>Herkes, veri sorumlusuna başvurarak kendisiyle ilgili:</p>
    <ul>
        <li>Kişisel veri işlenip işlenmediğini öğrenme, işlenmişse buna ilişkin bilgi talep etme,</li>
        <li>İşlenme amacını ve bunların amacına uygun kullanılıp kullanılmadığını öğrenme,</li>
        <li>Yurt içinde veya yurt dışında aktarıldığı üçüncü kişileri bilme,</li>
        <li>Eksik veya yanlış işlenmişse düzeltilmesini isteme,</li>
        <li>KVKK'nın 7. maddesindeki şartlar çerçevesinde silinmesini veya yok edilmesini isteme,</li>
        <li>Düzeltme, silme veya yok etme işlemlerinin verilerin aktarıldığı üçüncü kişilere bildirilmesini isteme,</li>
        <li>İşlenen verilerin münhasıran otomatik sistemlerle analiz edilmesi suretiyle aleyhine bir sonuç ortaya
            çıkmasına itiraz etme,</li>
        <li>Kanuna aykırı işleme sebebiyle zarara uğraması hâlinde zararın giderilmesini talep etme</li>
    </ul>
    <p>haklarına sahiptir.</p>

    <h3>10. Başvuru</h3>
    <p>Haklarınıza ilişkin taleplerinizi öncelikle hesabınızı açan <b>Kuruma</b> iletmeniz gerekir. Kurum yetkilisi
       kayıt bilgileri ve Platform güvenlik kayıtları ile ilgili talepler için Proje Sahibine <b><?= $posta ?></b>
       adresinden veya <?= $adres ?> adresine yazılı olarak başvurabilirsiniz. Başvurular en geç 30 gün içinde ücretsiz
       olarak sonuçlandırılır. Başvurunuzun reddedilmesi veya cevabı yetersiz bulmanız hâlinde Kişisel Verileri Koruma
       Kurulu'na şikâyette bulunabilirsiniz.</p>

    <!-- Örnek metin uyarısı: bu sözleşme ve KVKK metni gerçek bir hukuki metin değildir -->
    <div class="mesaj mesaj-uyari"><b>ÖRNEK METİNDİR:</b> Bu sayfadaki sözleşme ve KVKK aydınlatma metni yalnızca projenin nasıl çalıştığını göstermek için hazırlanmış örnek metinlerdir. Hiçbir hukuki bağlayıcılığı yoktur ve herhangi bir kişi ya da kurum adına taahhüt ifade etmez. Gerçek kullanımda bir hukukçuya hazırlatılmalıdır.</div>

    <?php if ($onayGerekli): ?>
    <!-- ================= YENİ SÜRÜM ONAYI (sadece giriş yapmış ve onaylamamış kişiye) ================= -->
    <form method="post" id="onay" class="onay-formu">
        <?= csrf_alani() ?>
        <label class="onay-kutusu">
            <input type="checkbox" name="sozlesme" value="1">
            <span>Kullanıcı Sözleşmesi'nin <?= e(ayar('sozlesme_surumu')) ?> sürümünü okudum ve kabul ediyorum;
                KVKK Aydınlatma Metni'ni okudum.</span>
        </label>
        <button type="submit" class="dugme dugme-tam">Onayla ve devam et</button>
        <p class="giris-not">Kabul etmiyorsanız <a href="<?= url('cikis.php?a=' . csrf_anahtari()) ?>">çıkış yapın</a>.</p>
    </form>
    <?php else: ?>
        <p class="giris-not"><a href="<?= url($k ? 'panel.php' : 'index.php') ?>"><?= $k ? 'Panele dön' : 'Giriş ekranına dön' ?></a></p>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/cekirdek/giris_alt.php'; ?>
