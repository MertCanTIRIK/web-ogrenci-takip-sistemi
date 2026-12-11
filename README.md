# Öğrenci Takip Sistemi

[Türkçe](#özellikler) | [English](#english)

![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white)
![MariaDB](https://img.shields.io/badge/MariaDB%20%2F%20MySQL-003545?logo=mariadb&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?logo=javascript&logoColor=black)
![Composer](https://img.shields.io/badge/Composer-885630?logo=composer&logoColor=white)

**Okullar, dershaneler ve kurslar için çok kurumlu (SaaS) öğrenci takip sistemi.**
Haftalık değerlendirme, yoklama, deneme sınavı sonuçları, muhasebe ve raporlar; admin, yönetici, öğretmen, muhasebeci, veli ve öğrenci için ayrı paneller.

![Haftalık değerlendirme](docs/ekran-goruntuleri/04-haftalik-degerlendirme.png)

> **English summary** — A multi-tenant student tracking web application for schools and tutoring centers, built with plain PHP 8 and MariaDB (no framework). Six role-based panels (admin, manager, teacher, accountant, parent, student) plus a platform super-admin. Features weekly evaluations, attendance, mock exam results with Excel import, tuition and installment tracking with PDF reports, announcements and server-side SVG charts. Security-first: strict tenant isolation, CSRF protection, a Content-Security-Policy without inline styles or scripts, encrypted national ID numbers, login lockout, idle-session timeout and archive-instead-of-delete for all records. Fully responsive, with six color themes in light and dark mode. The UI and code comments are in Turkish.

---

## İçindekiler
- [Özellikler](#özellikler)
- [Ekran görüntüleri](#ekran-görüntüleri)
- [Kullanılan teknolojiler](#kullanılan-teknolojiler)
- [Güvenlik](#güvenlik)
- [Veritabanı](#veritabanı)
- [Kurulum](#kurulum)
- [Kendinize uyarlama](#kendinize-uyarlama)
- [Klasör yapısı](#klasör-yapısı)
- [English](#english)

## Özellikler

**Çok kurumlu yapı**
- Her kurum siteden kendisi kayıt olur (e-posta doğrulama kodu ile) ve sadece kendi verisini görür.
- Kurum içinde akademik, mesleki ve dini (Kuran kursu) sınıflar bir arada olabilir.

**6 hesap türü + süper admin**

| Rol | Yapabilecekleri |
|---|---|
| Admin (kurum müdürü) | Her şey: sınıflar, hesaplar, ders seçenekleri, kurum ayarları, dönem geçişi, mezuniyet |
| Yönetici | Admin gibi, ama yönetici atayamaz ve kurum ayarlarına giremez |
| Öğretmen | Girdiği sınıflara değerlendirme ve yoklama |
| Muhasebeci | Sadece muhasebe (kurum isterse muhasebe ayrı panelde yönetilir) |
| Veli | Çocuklarının değerlendirme, yoklama, deneme, borç bilgileri |
| Öğrenci | Kendi yoklama, deneme ve borç bilgileri |
| Süper admin | Bütün kurumlar, arşiv, kalıcı silme, hazır ders listesi |

**Hesap açma**
- Admin sadece TC kimlik no ve e-posta girer; kişiye e-postayla bağlantı gider, bilgilerini ve şifresini kendisi belirler.
- Öğretmen derslerini, admin'in belirlediği ders listesinden seçer.
- Veli, çocuğunun TC'si + doğum tarihiyle kendisi eşleşir. Çocuk henüz hesabını açmadıysa eşleşme 7 gün bekler, açınca otomatik bağlanır.

**Eğitim**
- Haftalık 0-100 değerlendirme ve öğretmen notları (öğrenci ve sınıf bazında)
- Ders bazlı günlük yoklama
- Deneme sınavları: testli (doğru/yanlış/net, "4 yanlış 1 doğruyu götürür") veya puanlı; **Excel şablonu indir → doldur → yükle**
- Duyurular (kurum, sınıf, sadece veliler / sadece öğrenciler)
- Haftalık / aylık / yıllık raporlar, sunucu tarafında çizilen grafikler, **PDF indirme**
- Dönem geçişi (9-A → 10-A) ve sınıf mezuniyeti; eski dönem verileri silinmez

**Muhasebe**
- Yıllık ücret planı, otomatik taksitlendirme, ödeme kaydı ve iptali
- Sınıfa veya seviyeye toplu plan, borç devri, gecikmiş taksit takibi
- Taksit planı ve ödeme raporları PDF olarak

**Arayüz**
- Telefon ve masaüstüne tam uyumlu
- 6 renk teması × açık / koyu mod, her hesabın tercihi kaydedilir
- Tüm temalarda WCAG AA (4.5:1) yazı kontrastı

## Ekran görüntüleri

| | |
|---|---|
| ![Giriş](docs/ekran-goruntuleri/01-giris.png) Giriş ekranı | ![Sınıf](docs/ekran-goruntuleri/03-sinif-detayi.png) Sınıf: öğrenciler ve öğretmenler |
| ![Deneme](docs/ekran-goruntuleri/05-deneme-sonuclari.png) Deneme sonuçları ve Excel yükleme | ![Raporlar](docs/ekran-goruntuleri/06-raporlar.png) Sınıf raporu ve grafik |
| ![Muhasebe](docs/ekran-goruntuleri/07-muhasebe.png) Öğrenci muhasebesi ve taksitler | ![Koyu mod](docs/ekran-goruntuleri/09-koyu-mod.png) Koyu mod |
| ![Ders seçenekleri](docs/ekran-goruntuleri/08-ders-secenekleri.png) Kurumun ders seçenekleri | ![Değerlendirme](docs/ekran-goruntuleri/04-haftalik-degerlendirme.png) Haftalık değerlendirme |

<p>
  <img src="docs/ekran-goruntuleri/10-telefon.png" alt="Telefon görünümü" width="260">
  &nbsp;
  <img src="docs/ekran-goruntuleri/11-telefon-menu.png" alt="Telefonda menü" width="260">
</p>

## Kullanılan teknolojiler

- **PHP 8.2+** (framework kullanılmadan, sade PHP) ve **PDO**
- **MariaDB / MySQL** (InnoDB, yabancı anahtarlar, hesaplanan sütunlar)
- **HTML, CSS, JavaScript** (kütüphanesiz; tek CSS ve tek JS dosyası)
- Composer kütüphaneleri:
  - [PhpSpreadsheet](https://github.com/PHPOffice/PhpSpreadsheet): Excel şablonu ve sonuç okuma
  - [PHPMailer](https://github.com/PHPMailer/PHPMailer): Gmail SMTP ile e-posta
  - [Dompdf](https://github.com/dompdf/dompdf): PDF raporlar
- Grafikler sunucuda SVG olarak üretilir (grafik kütüphanesi yok)

## Güvenlik

Proje baştan güvenlik öncelikli yazıldı ve saldırı testlerinden geçirildi:

- **Kurum ayrımı:** Kurum numarası her zaman oturumdaki kullanıcıdan alınır; adres çubuğundan başka kurumun kaydına erişilemez (kurumlar arası erişim testleri yapıldı).
- **SQL injection:** Bütün sorgular hazır ifadeler (prepared statements) ile.
- **XSS:** Bütün çıktılar kaçışlı; sıkı **Content-Security-Policy** (satır içi stil ve script yok).
- **CSRF:** Her formda ve arka plan isteğinde CSRF anahtarı.
- **Kişisel veri:** TC kimlik numaraları şifreli saklanır; aramalar için ayrı bir özet (hash) kullanılır. Şifreler `password_hash` ile.
- **Giriş:** E-posta + TC + şifre; 5 hatalı denemede 10 dakika kilit.
- **Oturum:** Hareketsizlikte otomatik çıkış, sayfa yenileme ve sekme kapatma kontrolü; şifre değişince diğer cihazlardaki oturumlar kapanır.
- **E-posta bağlantıları:** Tek kullanımlık ve süreli; veritabanında sadece özetleri tutulur.
- **Silme yok, arşiv var:** Silinen her kayıt arşive gider; kalıcı silme sadece süper adminde ve çift onaylı.
- **Sunucu:** Gizli klasörler ve dosya türleri `.htaccess` ile kapalı; geliştirme sunucusu izin listesiyle çalışır (`yonlendirici.php`).
- **KVKK:** Kullanıcı sözleşmesi ve aydınlatma metni; onay sürümü, tarihi ve IP adresi kaydedilir, metin değişince herkesten yeniden onay istenir.

## Veritabanı

**MariaDB / MySQL** kullanılır. Bütün tablolar ve hazır ders listesi `veritabani/kurulum.sql` dosyasıyla kurulur. Her kayıt kurum numarasıyla (`kurum_id`) ayrılır.

| Grup | Tablolar |
|---|---|
| Kurum ve hesaplar | `kurumlar`, `kullanicilar`, `eposta_baglantilari`, `veli_ogrenci`, `bekleyen_eslesmeler` |
| Dersler | `dersler`, `kurum_dersleri`, `ogretmen_dersleri` |
| Sınıflar | `siniflar`, `donemler`, `sinif_ogrencileri`, `sinif_ogretmenleri` |
| Eğitim | `degerlendirmeler`, `yoklamalar`, `yoklama_detaylari`, `duyurular` |
| Denemeler | `denemeler`, `deneme_siniflari`, `deneme_dersleri`, `deneme_sonuclari` |
| Muhasebe | `ucret_planlari`, `taksitler`, `odemeler` |
| Kayıt | `islem_kayitlari` |

## Kurulum

Gerekenler: **PHP 8.2+** (eklentiler: `pdo_mysql`, `mbstring`, `openssl`, `zip`, `gd`), **MariaDB/MySQL**, **Composer**.
Windows'ta en kolayı [XAMPP](https://www.apachefriends.org/).

```bash
# 1) Kütüphaneleri kur
composer install

# 2) Veritabanını kur (veritabanı + tablolar + hazır ders listesi)
mysql -u root < veritabani/kurulum.sql

# 3) Ayar dosyasını oluştur, içini doldur (gizli anahtarlar, veritabanı, Gmail)
cp cekirdek/ayarlar.ornek.php cekirdek/ayarlar.php

# 4) Süper admin hesabını oluştur
php araclar/super_admin_olustur.php

# 5) Çalıştır ve tarayıcıda http://localhost:8000 adresini aç
php -S localhost:8000 yonlendirici.php
```

> Gmail ayarlanmazsa e-postalar gönderilmez, `kayitlar/epostalar.log` dosyasına yazılır.
> Yayında Apache kullanılır; `.htaccess` gizli klasörleri korur. `ayarlar.php` içinde `gelistirme` mutlaka `false` olmalıdır.

## Kendinize uyarlama

- **Ayarlar:** Site adı, adres, veritabanı, gizli anahtarlar, Gmail ve kurum bilgileri `cekirdek/ayarlar.php` dosyasındadır (`ayarlar.ornek.php` dosyasından kopyalanır).
- **Hazır ders listesi:** `veritabani/kurulum.sql` sonundaki ders listesini kendi derslerinizle değiştirin. Kurumlar kendi ders seçeneklerini panelden de düzenleyebilir.
- **Renk temaları ve görünüm:** `varliklar/stil.css` (temalar CSS değişkenleriyle tanımlıdır) ve `varliklar/tema.js`.
- **Giriş güvenliği:** Hatalı giriş sınırı, kilit süresi ve otomatik çıkış süresi `ayarlar.php` içindedir.
- **Sözleşme metinleri:** `sozlesme.php`; metin değişince `ayarlar.php` içindeki `sozlesme_surumu` değerini artırın.

## Klasör yapısı

```
├── index.php, kayit.php, panel.php ...   Giriş, kurum kaydı, ana sayfa, e-posta bağlantı sayfaları
├── sayfalar/      Panel sayfaları (sınıflar, değerlendirme, yoklama, denemeler, muhasebe, raporlar...)
├── cekirdek/      Ortak kod: güvenlik, veritabanı, e-posta, menü, rapor, Excel, ayarlar
├── varliklar/     stil.css, uygulama.js, tema.js
├── veritabani/    kurulum.sql (tablolar ve hazır ders listesi)
├── araclar/       Komut satırı aracı (süper admin oluşturma)
├── kayitlar/      E-posta günlüğü (GitHub'a yüklenmez)
├── docs/          README ekran görüntüleri
└── yonlendirici.php   Geliştirme sunucusu için izin listeli yönlendirici
```

## English

### About
A multi-tenant (SaaS) student tracking web application for schools, tutoring centers and courses. Each institution signs up on its own and only sees its own data. It covers weekly evaluations, attendance, mock exam results, tuition and installments, announcements and reports, with separate panels for admin, manager, teacher, accountant, parent and student, plus a platform super-admin.

### Tech stack
- **PHP 8.2+** (no framework) with **PDO**
- **MariaDB / MySQL** (InnoDB, foreign keys)
- Plain **HTML, CSS and JavaScript** (no frontend libraries)
- Composer packages: **PhpSpreadsheet** (Excel), **PHPMailer** (Gmail SMTP), **Dompdf** (PDF)
- Server-side SVG charts

### Database
All tables and the default course list are created by `veritabani/kurulum.sql`. Every record is scoped by institution (`kurum_id`). Tables cover institutions and accounts, courses, classes and terms, evaluations and attendance, mock exams, tuition plans, installments and payments, and an audit log.

### Getting started
Requirements: PHP 8.2+ (`pdo_mysql`, `mbstring`, `openssl`, `zip`, `gd`), MariaDB/MySQL and Composer. On Windows, XAMPP is the easiest option.

```bash
composer install
mysql -u root < veritabani/kurulum.sql
cp cekirdek/ayarlar.ornek.php cekirdek/ayarlar.php   # fill in keys, database and Gmail
php araclar/super_admin_olustur.php
php -S localhost:8000 yonlendirici.php
```

Without Gmail settings, emails are written to `kayitlar/epostalar.log` instead of being sent. In production use Apache and set `gelistirme` to `false` in `ayarlar.php`.

### Customizing
- All settings (site, database, secret keys, Gmail, institution details) are in `cekirdek/ayarlar.php`.
- Edit the default course list at the end of `veritabani/kurulum.sql`.
- Themes and colors are CSS variables in `varliklar/stil.css`.
- Login limits, lockout and idle timeout are configured in `ayarlar.php`.

### Security highlights
Strict tenant isolation, prepared statements, CSRF tokens, a strict Content-Security-Policy, encrypted national ID numbers, `password_hash` passwords, login lockout, idle-session timeout, single-use email links and archive-instead-of-delete for all records.

The UI and code comments are in Turkish.

## Geliştirici / Developer

**Mert Can Tırık**

## Lisans / License

Tüm hakları saklıdır. Bu depo portföy amacıyla paylaşılmıştır; kod izinsiz kopyalanamaz, kullanılamaz veya satılamaz.

All rights reserved. Shared for portfolio purposes; the code may not be copied, used or sold without permission.
