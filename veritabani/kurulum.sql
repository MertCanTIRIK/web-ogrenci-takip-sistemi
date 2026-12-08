-- =====================================================================
-- ÖĞRENCİ TAKİP SİSTEMİ - VERİTABANI KURULUM DOSYASI
-- =====================================================================
-- Bu dosya bütün tabloları sıfırdan oluşturur.
-- Çalıştırma: phpMyAdmin > İçe Aktar  veya  komut satırından mysql ile.
--
-- GENEL KURALLAR:
--  * Karakter seti utf8mb4: Türkçe karakterler ve emojiler sorunsuz saklanır.
--  * Sıralama (collation) utf8mb4_turkish_ci: isimler Türkçe alfabeye göre
--    sıralanır (ç, ğ, ı, ö, ş, ü doğru yerde olur).
--  * Motor InnoDB: tablolar arası bağlantıları (FOREIGN KEY) destekler.
--  * "kurum_id" sütunu: her kaydın hangi kuruma ait olduğunu tutar.
--    Kurumların verisi birbirine KARIŞMASIN diye her sorguda kullanılır.
--  * Hiçbir kayıt normalde silinmez; "durum" sütunu 'arsiv' yapılır.
--    Kalıcı silme sadece süper admindedir.
-- =====================================================================

-- Veritabanını oluştur (zaten varsa dokunmaz)
CREATE DATABASE IF NOT EXISTS ogrenci_takip_sistemi_web_veritabani
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_turkish_ci;

-- Bundan sonraki bütün komutlar bu veritabanında çalışır
USE ogrenci_takip_sistemi_web_veritabani;


-- =====================================================================
-- 1) KURUMLAR
-- Her okul / dershane / kurs burada bir satırdır.
-- =====================================================================
CREATE TABLE IF NOT EXISTS kurumlar (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,  -- Kurum numarası (otomatik artar)
    ad                  VARCHAR(150) NOT NULL,                    -- Kurumun adı
    telefon             VARCHAR(20)  NULL,                        -- Kurum telefonu
    eposta              VARCHAR(190) COLLATE utf8mb4_unicode_ci NULL, -- Kurum e-postası
    gunluk_ders_sayisi  TINYINT UNSIGNED NOT NULL DEFAULT 8,      -- Günde kaç ders saati var (yoklama için)
    muhasebe_ayri       TINYINT(1) NOT NULL DEFAULT 0,            -- 1 = muhasebeyi muhasebeci yönetir (yönetici göremez)
    durum              ENUM('aktif','arsiv') NOT NULL DEFAULT 'aktif', -- arsiv = gizlendi
    olusturma           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP     -- Kayıt tarihi
) ENGINE=InnoDB;


-- =====================================================================
-- 2) KULLANICILAR
-- Bütün hesaplar tek tabloda: süper admin, admin, yönetici,
-- öğretmen, veli, öğrenci, muhasebeci. Hangisi olduğunu "rol" sütunu söyler.
-- =====================================================================
CREATE TABLE IF NOT EXISTS kullanicilar (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kurum_id        INT UNSIGNED NULL,      -- Süper admin hiçbir kuruma ait değildir, o yüzden NULL olabilir
    rol             ENUM('super_admin','admin','yonetici','ogretmen','veli','ogrenci','muhasebeci') NOT NULL,

    -- Kişisel bilgiler (davet bağlantısından kişi kendisi doldurur, o yüzden başta boş olabilir)
    ad              VARCHAR(60)  NULL,
    soyad           VARCHAR(60)  NULL,
    dogum_tarihi    DATE         NULL,
    telefon         VARCHAR(20)  NULL,

    -- E-posta küçük harfe çevrilip saklanır. unicode_ci: "I/i" sorununu önler
    eposta          VARCHAR(190) COLLATE utf8mb4_unicode_ci NOT NULL,

    -- TC iki şekilde saklanır:
    --  tc_sifreli : geri çözülebilir şifreli hali (ekranda göstermek için)
    --  tc_hash    : geri çözülemez özet (girişte "TC doğru mu?" kontrolü için)
    tc_sifreli      VARCHAR(255) NULL,
    tc_hash         CHAR(64) CHARACTER SET ascii NULL,

    sifre_hash      VARCHAR(255) NULL,      -- password_hash() ile; şifrenin kendisi ASLA saklanmaz

    -- davet = bağlantı gönderildi, kişi henüz bilgilerini doldurmadı
    -- aktif = kullanılabilir hesap
    -- arsiv = silindi (gizlendi), sadece süper admin görür
    durum           ENUM('davet','aktif','arsiv') NOT NULL DEFAULT 'davet',

    -- Kişiselleştirme: 1..6 arası tema numarası, açık/koyu mod
    tema            TINYINT UNSIGNED NOT NULL DEFAULT 1,     -- 1 = Okyanus mavisi (sistemin ana teması)
    mod_tercihi     ENUM('acik','koyu') NULL,                -- NULL = henüz seçmedi, giriş ekranındakini al

    -- Giriş güvenliği: 5 hatalı denemeden sonra 10 dakika kilit
    hatali_giris    TINYINT UNSIGNED NOT NULL DEFAULT 0,
    kilit_bitis     DATETIME NULL,
    son_giris       DATETIME NULL,

    -- Sözleşme onayı (kim, ne zaman, hangi sürümü, hangi IP'den onayladı)
    sozlesme_onay_tarihi DATETIME NULL,
    sozlesme_surumu      VARCHAR(20) NULL,
    sozlesme_ip          VARCHAR(45) NULL,

    -- Arşive alma bilgisi
    arsiv_tarihi    DATETIME NULL,
    arsivleyen_id   INT UNSIGNED NULL,

    olusturan_id    INT UNSIGNED NULL,      -- Bu hesabı kim oluşturdu
    olusturma       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- OTOMATİK SÜTUNLAR (elle doldurulmaz, MySQL kendisi hesaplar):
    -- Aynı e-posta ile iki AKTİF hesap olamaz. Arşivdeki hesap engel olmaz
    -- (arşivdeyse bu sütun NULL olur, NULL'lar çakışmaz).
    aktif_eposta    VARCHAR(190) COLLATE utf8mb4_unicode_ci
                    AS (IF(durum <> 'arsiv', eposta, NULL)) PERSISTENT,
    -- Aynı kurumda aynı TC ile iki aktif öğrenci olamaz (veli eşleştirmesi bu sayede kesin olur)
    ogrenci_tc_anahtari VARCHAR(80) CHARACTER SET ascii
                    AS (IF(rol = 'ogrenci' AND durum <> 'arsiv', CONCAT(kurum_id, '-', tc_hash), NULL)) PERSISTENT,

    UNIQUE KEY uk_aktif_eposta (aktif_eposta),
    UNIQUE KEY uk_ogrenci_tc (ogrenci_tc_anahtari),
    KEY ix_kurum_rol (kurum_id, rol, durum),             -- "Bu kurumun öğretmenleri" gibi sorgular hızlı olsun

    CONSTRAINT fk_kullanici_kurum FOREIGN KEY (kurum_id) REFERENCES kurumlar(id) ON DELETE CASCADE,
    CONSTRAINT ck_tema CHECK (tema BETWEEN 1 AND 6)
) ENGINE=InnoDB;


-- =====================================================================
-- 3) E-POSTA BAĞLANTILARI
-- E-postaya giden kod ve bağlantılar. Kodun kendisi değil, özeti (hash)
-- saklanır; veritabanı çalınsa bile bağlantılar kullanılamaz.
-- =====================================================================
CREATE TABLE IF NOT EXISTS eposta_baglantilari (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kullanici_id    INT UNSIGNED NOT NULL,
    -- kayit_kodu      : kurum sahibinin kayıtta aldığı 6 haneli kod
    -- hesap_olusturma : admin hesap açınca giden bağlantı (48 saat)
    -- sifre_yenileme  : "şifre bağlantısı gönder" (1 saat, tek kullanımlık)
    tur             ENUM('kayit_kodu','hesap_olusturma','sifre_yenileme') NOT NULL,
    token_hash      CHAR(64) CHARACTER SET ascii NOT NULL,
    son_gecerlilik  DATETIME NOT NULL,          -- Bu tarihten sonra geçersiz
    deneme_sayisi   TINYINT UNSIGNED NOT NULL DEFAULT 0, -- Kod yanlış girilme sayısı (tahmin saldırısına karşı)
    kullanildi      DATETIME NULL,              -- Kullanıldıysa tarihi; doluysa bir daha kullanılamaz
    olusturma       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    KEY ix_token (token_hash),
    CONSTRAINT fk_baglanti_kullanici FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 4) VELİ - ÖĞRENCİ EŞLEŞMESİ
-- Bir velinin birden fazla çocuğu, bir öğrencinin birden fazla velisi olabilir.
-- =====================================================================
CREATE TABLE IF NOT EXISTS veli_ogrenci (
    veli_id     INT UNSIGNED NOT NULL,
    ogrenci_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (veli_id, ogrenci_id),          -- Aynı eşleşme iki kez eklenemez
    CONSTRAINT fk_vo_veli    FOREIGN KEY (veli_id)    REFERENCES kullanicilar(id) ON DELETE CASCADE,
    CONSTRAINT fk_vo_ogrenci FOREIGN KEY (ogrenci_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 4b) BEKLEYEN VELİ EŞLEŞMELERİ
-- Veli hesabını açarken çocuğu henüz kendi hesabını açmamışsa, velinin yazdığı
-- çocuk TC'si (özet) + doğum tarihi burada bekler. Çocuk hesabını açınca aynı
-- TC + doğum tarihiyle otomatik eşleşir ve satır silinir.
-- 7 gün içinde hiç çocuğu eşleşmeyen veli arşive alınır (cekirdek/kurum.php).
-- =====================================================================
CREATE TABLE IF NOT EXISTS bekleyen_eslesmeler (
    id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    veli_id       INT UNSIGNED NOT NULL,
    kurum_id      INT UNSIGNED NOT NULL,
    tc_hash       CHAR(64) NOT NULL,          -- Çocuğun TC özeti (TC'nin kendisi yazılmaz)
    dogum_tarihi  DATE NOT NULL,              -- Çocuğun doğum tarihi
    olusturma     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_veli_cocuk (veli_id, tc_hash),
    KEY ix_eslesme (kurum_id, tc_hash),
    CONSTRAINT fk_be_veli  FOREIGN KEY (veli_id)  REFERENCES kullanicilar(id) ON DELETE CASCADE,
    CONSTRAINT fk_be_kurum FOREIGN KEY (kurum_id) REFERENCES kurumlar(id)     ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 5) DERSLER
-- kurum_id NULL ise sistemin hazır dersidir (süper admin yönetir).
--   Kurum bunu ancak "Dersler" sayfasından listesine seçerse kullanır (kurum_dersleri).
-- kurum_id doluysa o kurumun admininin yazdığı derstir (sadece o kurum görür).
-- =====================================================================
CREATE TABLE IF NOT EXISTS dersler (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kurum_id    INT UNSIGNED NULL,
    ad          VARCHAR(80) NOT NULL,
    tur         ENUM('akademik','mesleki','dini') NOT NULL,
    durum       ENUM('aktif','arsiv') NOT NULL DEFAULT 'aktif',
    KEY ix_kurum (kurum_id),
    CONSTRAINT fk_ders_kurum FOREIGN KEY (kurum_id) REFERENCES kurumlar(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- =====================================================================
-- 5b) KURUMUN SEÇTİĞİ HAZIR DERSLER
-- Hazır listedeki derslerden hangilerini bu kurum kullanıyor?
-- (Yeni kurumun listesi boş başlar; admin "Dersler" sayfasından seçer.)
-- =====================================================================
CREATE TABLE IF NOT EXISTS kurum_dersleri (
    kurum_id    INT UNSIGNED NOT NULL,
    ders_id     INT UNSIGNED NOT NULL,
    PRIMARY KEY (kurum_id, ders_id),
    CONSTRAINT fk_kd_kurum FOREIGN KEY (kurum_id) REFERENCES kurumlar(id) ON DELETE CASCADE,
    CONSTRAINT fk_kd_ders  FOREIGN KEY (ders_id)  REFERENCES dersler(id)  ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 6) ÖĞRETMENİN DERSLERİ
-- Bir öğretmen birden fazla derse girebilir (Edebiyat + Türkçe gibi).
-- =====================================================================
CREATE TABLE IF NOT EXISTS ogretmen_dersleri (
    ogretmen_id INT UNSIGNED NOT NULL,
    ders_id     INT UNSIGNED NOT NULL,
    PRIMARY KEY (ogretmen_id, ders_id),
    CONSTRAINT fk_od_ogretmen FOREIGN KEY (ogretmen_id) REFERENCES kullanicilar(id) ON DELETE CASCADE,
    CONSTRAINT fk_od_ders     FOREIGN KEY (ders_id)     REFERENCES dersler(id)      ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 7) SINIFLAR
-- 9-A, Seviye 1, Eczacılık 1... İsmi admin kendisi verir.
-- =====================================================================
CREATE TABLE IF NOT EXISTS siniflar (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kurum_id    INT UNSIGNED NOT NULL,
    ad          VARCHAR(60) NOT NULL,
    tur         ENUM('akademik','mesleki','dini') NOT NULL,
    durum       ENUM('aktif','arsiv') NOT NULL DEFAULT 'aktif',
    olusturma   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Aynı KURUMDA aynı isimde iki aktif sınıf olamaz.
    -- (A okulundaki 10-A ile B okulundaki 10-A çakışmaz, çünkü kurum_id farklı.)
    aktif_ad    VARCHAR(60) AS (IF(durum = 'aktif', ad, NULL)) PERSISTENT,
    UNIQUE KEY uk_kurum_sinif_adi (kurum_id, aktif_ad),

    CONSTRAINT fk_sinif_kurum FOREIGN KEY (kurum_id) REFERENCES kurumlar(id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 8) DÖNEMLER
-- Bir sınıf "yeni döneme geçir" denince yeni bir dönem açılır.
-- Eski dönemin puan/açıklama/yoklamaları arşivde kalır, veliye kapanır.
-- =====================================================================
CREATE TABLE IF NOT EXISTS donemler (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kurum_id    INT UNSIGNED NOT NULL,
    sinif_id    INT UNSIGNED NOT NULL,
    sinif_adi   VARCHAR(60) NOT NULL,        -- O dönemde sınıfın adı neydi (9-A gibi), raporlar için
    baslangic   DATE NOT NULL,
    bitis       DATE NULL,                   -- NULL = dönem hâlâ devam ediyor
    aktif       TINYINT(1) NOT NULL DEFAULT 1,
    KEY ix_sinif_aktif (sinif_id, aktif),
    CONSTRAINT fk_donem_kurum FOREIGN KEY (kurum_id) REFERENCES kurumlar(id) ON DELETE CASCADE,
    CONSTRAINT fk_donem_sinif FOREIGN KEY (sinif_id) REFERENCES siniflar(id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 9) SINIFIN ÖĞRENCİLERİ
-- Bir öğrenci birden fazla sınıfta olabilir (akademik + dini gibi).
-- =====================================================================
CREATE TABLE IF NOT EXISTS sinif_ogrencileri (
    sinif_id    INT UNSIGNED NOT NULL,
    ogrenci_id  INT UNSIGNED NOT NULL,
    PRIMARY KEY (sinif_id, ogrenci_id),
    KEY ix_ogrenci (ogrenci_id),
    CONSTRAINT fk_so_sinif   FOREIGN KEY (sinif_id)   REFERENCES siniflar(id)     ON DELETE CASCADE,
    CONSTRAINT fk_so_ogrenci FOREIGN KEY (ogrenci_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 10) SINIFIN ÖĞRETMENLERİ
-- Hangi öğretmen hangi sınıfa hangi derse giriyor.
-- =====================================================================
CREATE TABLE IF NOT EXISTS sinif_ogretmenleri (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    sinif_id    INT UNSIGNED NOT NULL,
    ogretmen_id INT UNSIGNED NOT NULL,
    ders_id     INT UNSIGNED NOT NULL,
    UNIQUE KEY uk_sinif_ogretmen_ders (sinif_id, ogretmen_id, ders_id),
    KEY ix_ogretmen (ogretmen_id),
    CONSTRAINT fk_sog_sinif    FOREIGN KEY (sinif_id)    REFERENCES siniflar(id)     ON DELETE CASCADE,
    CONSTRAINT fk_sog_ogretmen FOREIGN KEY (ogretmen_id) REFERENCES kullanicilar(id) ON DELETE CASCADE,
    CONSTRAINT fk_sog_ders     FOREIGN KEY (ders_id)     REFERENCES dersler(id)      ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 11) HAFTALIK DEĞERLENDİRMELER (0-100 puan + açıklama)
-- ogrenci_id doluysa öğrenciye, NULL ise sınıfa yapılmış değerlendirmedir.
-- "hafta" = o haftanın pazartesi tarihi.
-- =====================================================================
CREATE TABLE IF NOT EXISTS degerlendirmeler (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kurum_id    INT UNSIGNED NOT NULL,
    sinif_id    INT UNSIGNED NOT NULL,
    donem_id    INT UNSIGNED NOT NULL,
    ogrenci_id  INT UNSIGNED NULL,
    yazan_id    INT UNSIGNED NULL,          -- Yazan öğretmen/yönetici (hesabı kalıcı silinirse NULL olur, kayıt kalır)
    hafta       DATE NOT NULL,
    puan        TINYINT UNSIGNED NOT NULL,
    aciklama    TEXT NULL,
    olusturma   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    guncelleme  DATETIME NULL ON UPDATE CURRENT_TIMESTAMP,

    -- Aynı kişi, aynı hafta, aynı öğrenciye (ya da sınıfa) bir kez puan verir; tekrar girerse güncellenir
    hedef_anahtari INT UNSIGNED AS (IFNULL(ogrenci_id, 0)) PERSISTENT,
    UNIQUE KEY uk_haftalik (yazan_id, sinif_id, hedef_anahtari, hafta),
    KEY ix_ogrenci_hafta (ogrenci_id, hafta),
    KEY ix_kurum_hafta (kurum_id, hafta),

    CONSTRAINT ck_puan CHECK (puan <= 100),
    CONSTRAINT fk_deg_kurum   FOREIGN KEY (kurum_id)   REFERENCES kurumlar(id)     ON DELETE CASCADE,
    CONSTRAINT fk_deg_sinif   FOREIGN KEY (sinif_id)   REFERENCES siniflar(id)     ON DELETE CASCADE,
    CONSTRAINT fk_deg_donem   FOREIGN KEY (donem_id)   REFERENCES donemler(id)     ON DELETE CASCADE,
    CONSTRAINT fk_deg_ogrenci FOREIGN KEY (ogrenci_id) REFERENCES kullanicilar(id) ON DELETE CASCADE,
    CONSTRAINT fk_deg_yazan   FOREIGN KEY (yazan_id)   REFERENCES kullanicilar(id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- =====================================================================
-- 12) YOKLAMALAR (başlık bilgisi)
-- Bir sınıfın, bir günün, bir ders saatinin yoklaması.
-- =====================================================================
CREATE TABLE IF NOT EXISTS yoklamalar (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kurum_id    INT UNSIGNED NOT NULL,
    sinif_id    INT UNSIGNED NOT NULL,
    donem_id    INT UNSIGNED NOT NULL,
    ders_id     INT UNSIGNED NULL,
    alan_id     INT UNSIGNED NULL,          -- Yoklamayı alan kişi
    tarih       DATE NOT NULL,
    ders_saati  TINYINT UNSIGNED NOT NULL,  -- Kaçıncı ders (1, 2, 3...)
    olusturma   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uk_sinif_tarih_saat (sinif_id, tarih, ders_saati),   -- Aynı ders saatine iki yoklama olmaz
    KEY ix_kurum_tarih (kurum_id, tarih),
    CONSTRAINT fk_yok_kurum FOREIGN KEY (kurum_id) REFERENCES kurumlar(id)     ON DELETE CASCADE,
    CONSTRAINT fk_yok_sinif FOREIGN KEY (sinif_id) REFERENCES siniflar(id)     ON DELETE CASCADE,
    CONSTRAINT fk_yok_donem FOREIGN KEY (donem_id) REFERENCES donemler(id)     ON DELETE CASCADE,
    CONSTRAINT fk_yok_ders  FOREIGN KEY (ders_id)  REFERENCES dersler(id)      ON DELETE SET NULL,
    CONSTRAINT fk_yok_alan  FOREIGN KEY (alan_id)  REFERENCES kullanicilar(id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- =====================================================================
-- 13) YOKLAMA DETAYLARI
-- Her öğrencinin o dersteki durumu.
-- =====================================================================
CREATE TABLE IF NOT EXISTS yoklama_detaylari (
    yoklama_id  INT UNSIGNED NOT NULL,
    ogrenci_id  INT UNSIGNED NOT NULL,
    durum       ENUM('var','yok','gec','izinli') NOT NULL,
    PRIMARY KEY (yoklama_id, ogrenci_id),
    KEY ix_ogrenci (ogrenci_id),
    CONSTRAINT fk_yd_yoklama FOREIGN KEY (yoklama_id) REFERENCES yoklamalar(id)   ON DELETE CASCADE,
    CONSTRAINT fk_yd_ogrenci FOREIGN KEY (ogrenci_id) REFERENCES kullanicilar(id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 14) DUYURULAR
-- sinif_id NULL ise tüm kuruma, doluysa o sınıfa yapılmıştır.
-- hedef: herkes / sadece veliler / sadece öğrenciler.
-- =====================================================================
CREATE TABLE IF NOT EXISTS duyurular (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kurum_id    INT UNSIGNED NOT NULL,
    sinif_id    INT UNSIGNED NULL,
    yazan_id    INT UNSIGNED NULL,
    hedef       ENUM('herkes','veli','ogrenci') NOT NULL DEFAULT 'herkes',
    baslik      VARCHAR(150) NOT NULL,
    metin       TEXT NOT NULL,
    hafta       DATE NOT NULL,              -- Hangi haftanın duyurusu (pazartesi tarihi)
    durum       ENUM('aktif','arsiv') NOT NULL DEFAULT 'aktif',
    olusturma   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_kurum_hafta (kurum_id, hafta),
    CONSTRAINT fk_duy_kurum FOREIGN KEY (kurum_id) REFERENCES kurumlar(id)     ON DELETE CASCADE,
    CONSTRAINT fk_duy_sinif FOREIGN KEY (sinif_id) REFERENCES siniflar(id)     ON DELETE CASCADE,
    CONSTRAINT fk_duy_yazan FOREIGN KEY (yazan_id) REFERENCES kullanicilar(id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- =====================================================================
-- 15) DENEMELER
-- tip: testli (doğru/yanlış/boş/net) veya puanli (0-100).
-- yanlis_goturme: kaç yanlış bir doğruyu götürür (0 = götürmez).
-- =====================================================================
CREATE TABLE IF NOT EXISTS denemeler (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kurum_id        INT UNSIGNED NOT NULL,
    ad              VARCHAR(150) NOT NULL,
    tur             ENUM('akademik','mesleki','dini') NOT NULL,
    tip             ENUM('testli','puanli') NOT NULL DEFAULT 'testli',
    yanlis_goturme  TINYINT UNSIGNED NOT NULL DEFAULT 4,
    tarih           DATE NOT NULL,
    hafta           DATE NOT NULL,
    olusturan_id    INT UNSIGNED NULL,
    durum           ENUM('aktif','arsiv') NOT NULL DEFAULT 'aktif',
    olusturma       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_kurum_hafta (kurum_id, hafta),
    CONSTRAINT fk_den_kurum     FOREIGN KEY (kurum_id)     REFERENCES kurumlar(id)     ON DELETE CASCADE,
    CONSTRAINT fk_den_olusturan FOREIGN KEY (olusturan_id) REFERENCES kullanicilar(id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- =====================================================================
-- 16) DENEMENİN SINIFLARI
-- Deneme hangi sınıflara uygulanıyor (Excel şablonu sınıf sınıf hazırlanır).
-- =====================================================================
CREATE TABLE IF NOT EXISTS deneme_siniflari (
    deneme_id   INT UNSIGNED NOT NULL,
    sinif_id    INT UNSIGNED NOT NULL,
    PRIMARY KEY (deneme_id, sinif_id),
    CONSTRAINT fk_ds_deneme FOREIGN KEY (deneme_id) REFERENCES denemeler(id) ON DELETE CASCADE,
    CONSTRAINT fk_ds_sinif  FOREIGN KEY (sinif_id)  REFERENCES siniflar(id)  ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 17) DENEMENİN DERSLERİ
-- Matematik 40 soru, Türkçe 40 soru gibi.
-- =====================================================================
CREATE TABLE IF NOT EXISTS deneme_dersleri (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    deneme_id   INT UNSIGNED NOT NULL,
    ders_id     INT UNSIGNED NOT NULL,
    soru_sayisi SMALLINT UNSIGNED NULL,     -- Puanlı denemede boş kalır
    UNIQUE KEY uk_deneme_ders (deneme_id, ders_id),
    CONSTRAINT fk_dd_deneme FOREIGN KEY (deneme_id) REFERENCES denemeler(id) ON DELETE CASCADE,
    CONSTRAINT fk_dd_ders   FOREIGN KEY (ders_id)   REFERENCES dersler(id)   ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 18) DENEME SONUÇLARI
-- Her öğrencinin her dersteki sonucu.
-- =====================================================================
CREATE TABLE IF NOT EXISTS deneme_sonuclari (
    id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    deneme_id   INT UNSIGNED NOT NULL,
    sinif_id    INT UNSIGNED NOT NULL,      -- Öğrenci denemeye hangi sınıftan girdi (raporlar için)
    ogrenci_id  INT UNSIGNED NOT NULL,
    ders_id     INT UNSIGNED NOT NULL,
    dogru       SMALLINT UNSIGNED NULL,
    yanlis      SMALLINT UNSIGNED NULL,
    bos         SMALLINT UNSIGNED NULL,
    net         DECIMAL(6,2) NULL,          -- Sistem hesaplar: doğru - (yanlış / götürme)
    puan        DECIMAL(5,2) NULL,          -- Puanlı denemelerde 0-100
    giren_id    INT UNSIGNED NULL,
    olusturma   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_sonuc (deneme_id, ogrenci_id, ders_id),
    KEY ix_ogrenci (ogrenci_id),
    CONSTRAINT fk_dsn_deneme  FOREIGN KEY (deneme_id)  REFERENCES denemeler(id)    ON DELETE CASCADE,
    CONSTRAINT fk_dsn_sinif   FOREIGN KEY (sinif_id)   REFERENCES siniflar(id)     ON DELETE CASCADE,
    CONSTRAINT fk_dsn_ogrenci FOREIGN KEY (ogrenci_id) REFERENCES kullanicilar(id) ON DELETE CASCADE,
    CONSTRAINT fk_dsn_ders    FOREIGN KEY (ders_id)    REFERENCES dersler(id)      ON DELETE CASCADE,
    CONSTRAINT fk_dsn_giren   FOREIGN KEY (giren_id)   REFERENCES kullanicilar(id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- =====================================================================
-- 19) ÜCRET PLANLARI (muhasebe - eğitim yılı)
-- Bir öğrencinin bir eğitim yılına ait ücreti.
-- İptal edilse bile tutar SİLİNMEZ; durum 'iptal' olur, kim/ne zaman yazılır.
-- =====================================================================
CREATE TABLE IF NOT EXISTS ucret_planlari (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kurum_id        INT UNSIGNED NOT NULL,
    ogrenci_id      INT UNSIGNED NOT NULL,
    ad              VARCHAR(50) NOT NULL,           -- "2026-2027" gibi
    baslangic       DATE NOT NULL,
    bitis           DATE NOT NULL,
    yillik_tutar    DECIMAL(12,2) NOT NULL,
    devreden_tutar  DECIMAL(12,2) NOT NULL DEFAULT 0,   -- Önceki yıldan aktarılan borç
    onceki_plan_id  INT UNSIGNED NULL,                  -- Borç hangi plandan devredildi
    durum           ENUM('aktif','kapandi','iptal') NOT NULL DEFAULT 'aktif',
    iptal_tarihi    DATETIME NULL,
    iptal_eden_id   INT UNSIGNED NULL,
    olusturan_id    INT UNSIGNED NULL,
    olusturma       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_ogrenci (ogrenci_id),
    KEY ix_kurum (kurum_id),
    CONSTRAINT fk_up_kurum   FOREIGN KEY (kurum_id)       REFERENCES kurumlar(id)       ON DELETE CASCADE,
    CONSTRAINT fk_up_ogrenci FOREIGN KEY (ogrenci_id)     REFERENCES kullanicilar(id)   ON DELETE CASCADE,
    CONSTRAINT fk_up_onceki  FOREIGN KEY (onceki_plan_id) REFERENCES ucret_planlari(id) ON DELETE SET NULL,
    CONSTRAINT fk_up_iptal   FOREIGN KEY (iptal_eden_id)  REFERENCES kullanicilar(id)   ON DELETE SET NULL,
    CONSTRAINT fk_up_olust   FOREIGN KEY (olusturan_id)   REFERENCES kullanicilar(id)   ON DELETE SET NULL
) ENGINE=InnoDB;


-- =====================================================================
-- 20) TAKSİTLER
-- =====================================================================
CREATE TABLE IF NOT EXISTS taksitler (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    plan_id             INT UNSIGNED NOT NULL,
    sira                TINYINT UNSIGNED NOT NULL,  -- 1. taksit, 2. taksit...
    tutar               DECIMAL(12,2) NOT NULL,
    son_odeme_tarihi    DATE NOT NULL,
    UNIQUE KEY uk_plan_sira (plan_id, sira),
    CONSTRAINT fk_tak_plan FOREIGN KEY (plan_id) REFERENCES ucret_planlari(id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- =====================================================================
-- 21) ÖDEMELER
-- Yapılan her ödeme. Hiçbir zaman silinmez.
-- Yanlış girilen ödemeyi admin "iptal" eder: ödeme herkesten GİZLENİR ve
-- hesaplardan düşer, ama kayıt burada kalır; sadece süper admin görür.
-- =====================================================================
CREATE TABLE IF NOT EXISTS odemeler (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kurum_id        INT UNSIGNED NOT NULL,
    plan_id         INT UNSIGNED NOT NULL,
    tutar           DECIMAL(12,2) NOT NULL,
    odeme_tarihi    DATE NOT NULL,
    yontem          ENUM('nakit','havale','kredi_karti','diger') NOT NULL DEFAULT 'nakit',
    aciklama        VARCHAR(255) NULL,
    durum           ENUM('aktif','iptal') NOT NULL DEFAULT 'aktif',   -- iptal = gizli, hesaplara girmez
    iptal_tarihi    DATETIME NULL,
    iptal_eden_id   INT UNSIGNED NULL,
    giren_id        INT UNSIGNED NULL,
    olusturma       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_plan (plan_id),
    CONSTRAINT ck_odeme_tutar CHECK (tutar > 0),
    CONSTRAINT fk_ode_kurum FOREIGN KEY (kurum_id) REFERENCES kurumlar(id)       ON DELETE CASCADE,
    CONSTRAINT fk_ode_plan  FOREIGN KEY (plan_id)  REFERENCES ucret_planlari(id) ON DELETE CASCADE,
    CONSTRAINT fk_ode_giren FOREIGN KEY (giren_id) REFERENCES kullanicilar(id)   ON DELETE SET NULL,
    CONSTRAINT fk_ode_iptal FOREIGN KEY (iptal_eden_id) REFERENCES kullanicilar(id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- =====================================================================
-- 22) İŞLEM KAYITLARI (güvenlik günlüğü)
-- Önemli işlemler: silme, arşive alma, borç iptali, yönetici atama,
-- süper adminin bir kuruma girmesi... Kim, ne zaman, hangi IP'den.
-- =====================================================================
CREATE TABLE IF NOT EXISTS islem_kayitlari (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    kurum_id        INT UNSIGNED NULL,
    kullanici_id    INT UNSIGNED NULL,
    islem           VARCHAR(50) NOT NULL,       -- "hesap_arsivlendi", "borc_iptal" gibi kısa kod
    detay           TEXT NULL,                  -- Açıklama
    ip              VARCHAR(45) NULL,           -- IPv6 adresleri de sığsın diye 45 karakter
    tarih           DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY ix_kurum_tarih (kurum_id, tarih),
    CONSTRAINT fk_ik_kurum     FOREIGN KEY (kurum_id)     REFERENCES kurumlar(id)     ON DELETE SET NULL,
    CONSTRAINT fk_ik_kullanici FOREIGN KEY (kullanici_id) REFERENCES kullanicilar(id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- =====================================================================
-- HAZIR DERS LİSTESİ (sistem dersleri, kurum_id = NULL)
-- Admin bunlardan kullandıklarını seçer, listede olmayanı kendisi yazar.
-- Süper admin bu listeye ders ekleyip çıkarabilir ("Hazır Dersler" sayfası).
-- =====================================================================
INSERT INTO dersler (kurum_id, ad, tur) VALUES
-- Akademik dersler
(NULL, 'Türkçe', 'akademik'),
(NULL, 'Türk Dili ve Edebiyatı', 'akademik'),
(NULL, 'Matematik', 'akademik'),
(NULL, 'Geometri', 'akademik'),
(NULL, 'Fizik', 'akademik'),
(NULL, 'Kimya', 'akademik'),
(NULL, 'Biyoloji', 'akademik'),
(NULL, 'Fen Bilimleri', 'akademik'),
(NULL, 'Sosyal Bilgiler', 'akademik'),
(NULL, 'Tarih', 'akademik'),
(NULL, 'Coğrafya', 'akademik'),
(NULL, 'Felsefe', 'akademik'),
(NULL, 'Din Kültürü ve Ahlak Bilgisi', 'akademik'),
(NULL, 'İngilizce', 'akademik'),
(NULL, 'Almanca', 'akademik'),
(NULL, 'Beden Eğitimi', 'akademik'),
(NULL, 'Müzik', 'akademik'),
(NULL, 'Görsel Sanatlar', 'akademik'),
-- Mesleki dersler
(NULL, 'Yazılım', 'mesleki'),
(NULL, 'Donanım', 'mesleki'),
(NULL, 'Ağ Sistemleri', 'mesleki'),
(NULL, 'Teknik Çizim', 'mesleki'),
(NULL, 'Elektrik-Elektronik', 'mesleki'),
(NULL, 'Makine', 'mesleki'),
(NULL, 'Muhasebe ve Finansman', 'mesleki'),
(NULL, 'Grafik Tasarım', 'mesleki'),
(NULL, 'Sağlık Hizmetleri', 'mesleki'),
(NULL, 'Çocuk Gelişimi', 'mesleki'),
-- Dini dersler (Kuran kursları için)
(NULL, 'Kuran-ı Kerim', 'dini'),
(NULL, 'Tecvid', 'dini'),
(NULL, 'Hafızlık', 'dini'),
(NULL, 'Siyer', 'dini'),
(NULL, 'Temel Dini Bilgiler', 'dini'),
(NULL, 'Arapça', 'dini');

-- =====================================================================
-- KURULUM BİTTİ
-- Süper admin hesabı bu dosyada OLUŞTURULMAZ. Şifresinin güvenli şekilde
-- hash'lenmesi için 3. aşamada tek seferlik bir PHP betiği ile oluşturulacak.
-- =====================================================================
