<?php
// =====================================================================
// AYARLAR - ÖRNEK DOSYA
// Bu dosyayı aynı klasöre "ayarlar.php" adıyla KOPYALAYIN ve kendi
// bilgilerinizi yazın. (ayarlar.php GitHub'a yüklenmez, bkz. .gitignore)
//
// Gizli anahtarlar için rastgele değer üretmek (komut satırında):
//   php -r "echo bin2hex(random_bytes(32));"
//
// !!! UYARI: Doldurduğunuz ayarlar.php dosyasında gizli anahtarlar olur.
// !!! Kimseyle paylaşmayın, internete (GitHub vb.) yüklemeyin.
// =====================================================================

// Bu dosya tarayıcıdan doğrudan açılırsa hiçbir şey göstermeden dur.
// (UYGULAMA sabiti sadece cekirdek/baslat.php içinde tanımlanır.)
if (!defined('UYGULAMA')) { http_response_code(403); exit; }

return [

    // --- GENEL ---
    'site_adi'    => 'Öğrenci Takip Sistemi',
    'site_adresi' => 'http://localhost:8000',   // Yayında: https://alanadin.com
    'kok_yol'     => '',                        // Site alan adının kökündeyse boş kalır. Alt klasördeyse: '/klasoradi'
    'gelistirme'  => true,                      // true = hatalar ekranda görünür. YAYINDA MUTLAKA false YAP!
    'saat_dilimi' => 'Europe/Istanbul',

    // --- VERİTABANI ---
    'db_sunucu'   => 'localhost',
    'db_adi'      => 'ogrenci_takip_sistemi_web_veritabani',
    'db_kullanici'=> 'root',                    // XAMPP'ta varsayılan kullanıcı
    'db_sifre'    => '',                        // XAMPP'ta varsayılan şifre boştur. Yayında güçlü bir şifre olacak

    // --- GİZLİ ANAHTARLAR (TC şifreleme) ---
    // Bu anahtarlar DEĞİŞİRSE kayıtlı TC'ler okunamaz hale gelir. Asla değiştirme, yedeğini al.
    'tc_sifreleme_anahtari' => 'BURAYA_RASTGELE_UZUN_ANAHTAR_YAZIN',
    'tc_hash_anahtari'      => 'BURAYA_BASKA_RASTGELE_UZUN_ANAHTAR_YAZIN',

    // --- SÖZLEŞME ---
    // Sözleşme metni değişirse bu numarayı artır (1.0 -> 1.1). Kimin hangi sürümü onayladığı kaydedilir.
    'sozlesme_surumu' => '1.0',
    'sozlesme_tarihi' => '27.10.2026',          // Metnin yürürlük tarihi (sürüm artınca bunu da güncelle)

    // --- PROJE SAHİBİ BİLGİLERİ (sözleşme ve KVKK metninde görünür) ---
    // YAYINDAN ÖNCE DOLDUR. Boş kalırsa metinde köşeli parantezli yer tutucu görünür.
    'proje_sahibi'       => '',                 // Ad soyad veya şirket unvanı
    'proje_sahibi_adres' => '',                 // Tebligat adresi
    'iletisim_eposta'    => '',                 // KVKK başvuruları ve destek için e-posta

    // --- GİRİŞ GÜVENLİĞİ ---
    'max_hatali_giris'   => 5,      // Kaç hatalı denemeden sonra kilitlensin
    'kilit_suresi_dk'    => 10,     // Kaç dakika kilitli kalsın
    'oturum_suresi_dk'   => 2,      // Hiçbir şey yapılmazsa (fare/klavye/dokunma yok) kaç dakika sonra otomatik çıkış

    // --- E-POSTA (Gmail SMTP) - 3. aşamada doldurulacak ---
    'smtp_sunucu'  => 'smtp.gmail.com',
    'smtp_port'    => 587,
    'smtp_kullanici' => '',          // Gmail adresin
    'smtp_sifre'     => '',          // Gmail "Uygulama Şifresi" (16 haneli). Normal şifren DEĞİL
    'smtp_gonderen_adi' => 'Öğrenci Takip Sistemi',

    // TEST İÇİN: true ise gönderilen e-postaların bir kopyası kayitlar/epostalar.log dosyasına da yazılır.
    // Sadece geliştirme modunda çalışır. Normalde false kalmalı.
    'eposta_kopyasi_kaydet' => false,
];
