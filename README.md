# Öğrenci Takip Web

[Türkçe](#türkçe) | [English](#english)

![PHP](https://img.shields.io/badge/PHP-8.2+-777BB4?logo=php&logoColor=white)
![MariaDB](https://img.shields.io/badge/MariaDB%20%2F%20MySQL-003545?logo=mariadb&logoColor=white)
![JavaScript](https://img.shields.io/badge/JavaScript-F7DF1E?logo=javascript&logoColor=black)
![Composer](https://img.shields.io/badge/Composer-885630?logo=composer&logoColor=white)

![Kısa tanıtım videosu / Short demo](docs/ekran-goruntuleri/tanitim.gif)

| | |
|---|---|
| ![Giriş](docs/ekran-goruntuleri/01-giris.png) Giriş ekranı / Login | ![Sınıf](docs/ekran-goruntuleri/03-sinif-detayi.png) Sınıf detayı / Class details |
| ![Değerlendirme](docs/ekran-goruntuleri/04-haftalik-degerlendirme.png) Haftalık değerlendirme / Weekly evaluation | ![Yoklama](docs/ekran-goruntuleri/12-yoklama.png) Yoklama / Attendance |
| ![Deneme](docs/ekran-goruntuleri/05-deneme-sonuclari.png) Deneme sonuçları / Mock exam results | ![Raporlar](docs/ekran-goruntuleri/06-raporlar.png) Raporlar / Reports |
| ![Muhasebe](docs/ekran-goruntuleri/07-muhasebe.png) Muhasebe ve taksitler / Tuition and installments | ![Koyu mod](docs/ekran-goruntuleri/09-koyu-mod.png) Koyu mod / Dark mode |
| ![Ders seçenekleri](docs/ekran-goruntuleri/08-ders-secenekleri.png) Ders seçenekleri / Course options | <img src="docs/ekran-goruntuleri/10-telefon.png" alt="Telefon görünümü / Phone view" width="190"> <img src="docs/ekran-goruntuleri/11-telefon-menu.png" alt="Telefonda menü / Phone menu" width="190"> |

<sub>Görüntülerdeki kişiler ve kurumlar uydurmadır. / The people and institutions in the images are fictional.</sub>

---

## Türkçe

**İçindekiler:** [Ne işe yarar?](#bu-proje-ne-işe-yarar) · [Roller](#kim-ne-yapar) · [Özellikler](#özellikler) · [Veritabanı](#veritabanı) · [Kurulum](#kurulum) · [Sorunlar](#sık-karşılaşılan-sorunlar) · [Güvenlik](#güvenlik)

### Bu proje ne işe yarar?
Okul, dershane ve kursların öğrenci takibini internet sitesi üzerinden yapmasını sağlar. Yoklama, haftalık değerlendirme, deneme sınavları, ücret ve taksitler, duyurular ve raporlar tek yerdedir. Öğretmen bilgiyi girer, veli evinden takip eder, yönetici her şeyi görür.

Aynı siteyi birden fazla kurum kullanabilir. Her kurum kendi hesabını açar ve **sadece kendi verisini** görür.

### Kim ne yapar?
| Rol | Yapabildikleri |
|---|---|
| **Admin** (kurum müdürü) | Her şey: sınıflar, hesaplar, dersler, kurum ayarları, dönem geçişi, mezuniyet |
| **Yönetici** | Admin gibi, ama yönetici atayamaz ve kurum ayarlarına giremez |
| **Öğretmen** | Girdiği sınıflara değerlendirme ve yoklama |
| **Muhasebeci** | Sadece muhasebe |
| **Veli** | Çocuklarının değerlendirme, yoklama, deneme ve borç bilgileri |
| **Öğrenci** | Kendi yoklama, deneme ve borç bilgileri |
| **Süper admin** | Sitenin sahibi: bütün kurumlar, arşiv ve kalıcı silme |

### Nasıl kullanılır?
1. Kurum müdürü sitedeki **Kurum kaydı oluştur** bağlantısıyla kurumunu kaydeder.
2. Kurumda okutulan dersleri seçer ve sınıfları açar.
3. Öğretmen, öğrenci ve veli için hesap oluşturur. TC ve e-posta yeterlidir; kişi e-postasına gelen bağlantıdan bilgilerini ve şifresini kendisi girer.
4. Öğretmenler her hafta değerlendirme yazar ve ders ders yoklama alır.
5. Veli kendi hesabını açarken çocuğunun TC'si ve doğum tarihiyle eşleşir, sonra bütün bilgileri takip eder.

### Özellikler
**Eğitim**
- 0-100 arası haftalık değerlendirme ve öğretmen notları
- Ders bazlı günlük yoklama
- Deneme sınavları: doğru, yanlış ve net hesabı, sınıf ortalaması ve sıralama
- Sonuçları tek tek yazmadan **Excel ile toplu yükleme** (şablonu indir, doldur, yükle)
- Kuruma, sınıfa, sadece velilere veya sadece öğrencilere duyuru
- Haftalık, aylık, yıllık raporlar, grafikler ve **PDF indirme**
- Yeni döneme geçiş (9-A → 10-A) ve mezuniyet. Eski bilgiler silinmez.

**Muhasebe**
- Yıllık ücreti taksitlere bölme, ödeme girme ve iptal etme
- Bir sınıfa toplu ücret planı, borç devri, geciken taksitlerin takibi
- Taksit planı ve ödeme raporlarını PDF olarak alma

**Görünüm**
- Telefon ve bilgisayara uyumlu, 6 renk teması, açık ve koyu mod
- Bütün temalarda rahat okunan yazı kontrastı (WCAG AA)

### Kullanılan teknolojiler
| Teknoloji | Ne için kullanıldı? |
|---|---|
| **PHP 8.2+** (hazır altyapı kullanılmadan) ve **PDO** | Sitenin kendisi ve veritabanı bağlantısı |
| **MariaDB / MySQL** | Veritabanı |
| **HTML, CSS, JavaScript** (kütüphanesiz) | Ekranlar. Tek CSS dosyası, küçük JS dosyaları. |
| **PhpSpreadsheet** | Excel şablonu oluşturma ve okuma |
| **PHPMailer** | Gmail üzerinden e-posta gönderme |
| **Dompdf** | PDF raporlar |

Grafikler sunucuda SVG olarak çizilir, ayrı bir grafik kütüphanesi yoktur.

### Veritabanı
**MariaDB / MySQL** kullanılır. `veritabani/kurulum.sql` dosyası veritabanını, 24 tabloyu ve hazır ders listesini tek seferde kurar. Kayıtlar `kurum_id` (kurum numarası) ile ayrıldığı için kurumların bilgisi birbirine karışmaz.

| Grup | Tablolar | Ne tutar? |
|---|---|---|
| Kurum ve hesaplar | `kurumlar`, `kullanicilar`, `eposta_baglantilari`, `veli_ogrenci`, `bekleyen_eslesmeler` | Kurumlar, bütün hesaplar, veli-çocuk bağlantısı |
| Dersler | `dersler`, `kurum_dersleri`, `ogretmen_dersleri` | Dersler ve kimin hangi dersi verdiği |
| Sınıflar | `siniflar`, `donemler`, `sinif_ogrencileri`, `sinif_ogretmenleri` | Sınıflar, dönemler, sınıftaki kişiler |
| Eğitim | `degerlendirmeler`, `yoklamalar`, `yoklama_detaylari`, `duyurular` | Haftalık puanlar, yoklama, duyurular |
| Denemeler | `denemeler`, `deneme_siniflari`, `deneme_dersleri`, `deneme_sonuclari` | Deneme sınavları ve sonuçları |
| Muhasebe | `ucret_planlari`, `taksitler`, `odemeler` | Ücret, taksit ve ödemeler |
| Günlük | `islem_kayitlari` | Kim, ne zaman, ne yaptı |

### Kurulum
Windows'ta en kolay yol, PHP ve MariaDB'yi birlikte kuran [XAMPP](https://www.apachefriends.org/) programıdır. Ayrıca [Composer](https://getcomposer.org/) (PHP kütüphane yükleyicisi) gerekir.

**1. Projeyi indirin.** İki yoldan biri yeterlidir:

- **Kolay yol:** Bu sayfanın üstündeki yeşil **Code** düğmesine basın, **Download ZIP** seçin ve inen dosyayı klasöre çıkarın.
- **Git ile:**
  ```bash
  git clone https://github.com/MertCanTIRIK/web-ogrenci-takip-sistemi.git
  cd web-ogrenci-takip-sistemi
  ```

**2. Kütüphaneleri kurun.** Proje klasöründe komut penceresi açıp yazın:
```bash
composer install
```

**3. Veritabanını kurun.** XAMPP'ta **MySQL**'i başlatın. Sonra iki yoldan birini seçin:
- **Kolay yol:** http://localhost/phpmyadmin adresini açın, **İçe Aktar** bölümünden `veritabani/kurulum.sql` dosyasını yükleyin. (Bunun için Apache de açık olmalıdır.)
- **Komutla:**
  ```bash
  mysql -u root --default-character-set=utf8mb4 < veritabani/kurulum.sql
  ```

**4. Ayar dosyasını oluşturun.** `cekirdek/ayarlar.ornek.php` dosyasını aynı klasöre `ayarlar.php` adıyla kopyalayın. Sonra `BURAYA_...` yazan iki gizli anahtarı doldurun. Rastgele anahtar üretmek için bu komutu iki kez çalıştırın:
```bash
php -r "echo bin2hex(random_bytes(32));"
```
> Bu anahtarları kaybetmeyin ve sonradan değiştirmeyin. Değişirse kayıtlı TC numaraları okunamaz.

**5. Süper admin hesabını açın:**
```bash
php araclar/super_admin_olustur.php
```

**6. Siteyi başlatın:**
```bash
php -S localhost:8000 yonlendirici.php
```
Windows'ta XAMPP `C:\xampp` klasöründeyse `baslat.bat` dosyasına çift tıklamanız da yeterlidir.

**7. Kontrol edin.** Tarayıcıda http://localhost:8000 adresini açıp giriş yapın.

> Gmail bilgisi yazmazsanız e-postalar gönderilmez, `kayitlar/epostalar.log` dosyasına yazılır. Deneme yaparken kayıt kodunu ve bağlantıları oradan alabilirsiniz.

### Sık karşılaşılan sorunlar
| Sorun | Çözüm |
|---|---|
| Kurulumda `ERROR 1901 ... ogrenci_tc_anahtari` | MariaDB 10.5 ve üstünde görülür. `kurulum.sql` içindeki `CONCAT(kurum_id, '-', tc_hash)` yazısını `CONCAT(kurum_id, '-', RTRIM(tc_hash))` yapıp dosyayı yeniden çalıştırın. |
| `composer install` "ext-gd" veya "ext-zip" istiyor | `php.ini` dosyasında `;extension=gd` ve `;extension=zip` satırlarının başındaki `;` işaretini silin. |
| `php` komutu bulunamadı | `C:\xampp\php` klasörünü PATH'e ekleyin veya komutlarda `C:\xampp\php\php.exe` yazın. |
| Sürekli çıkış yapıyor | Güvenlik için 2 dakika hareketsizlikte oturum kapanır. Süre `ayarlar.php` içindeki `oturum_suresi_dk` değeridir. |

### İnternette yayınlama
Apache kullanılan bir sunucuya yükleyin; gizli klasörleri `.htaccess` korur. `ayarlar.php` içinde `gelistirme` mutlaka `false` olmalı, `site_adresi` ve veritabanı şifresi doldurulmalıdır. Sözleşme ve KVKK metinleri örnektir, yayından önce bir avukata gösterin.

### Güvenlik
- **Kurum ayrımı:** Kurum numarası adres çubuğundan değil, giriş yapan kullanıcıdan alınır.
- **SQL injection:** Bütün sorgular hazır ifadelerle (prepared statements) çalışır.
- **XSS ve CSRF:** Çıktılar temizlenir, sıkı bir Content-Security-Policy ve her formda güvenlik anahtarı vardır.
- **Kişisel veri:** TC numaraları şifreli saklanır, şifreler `password_hash` ile özetlenir.
- **Giriş:** 5 hatalı denemede 10 dakika kilitlenir. Şifre değişince diğer cihazlardaki oturumlar kapanır.
- **E-posta bağlantıları:** Tek kullanımlık ve sürelidir.
- **Silme yerine arşiv:** Kayıtlar arşive gider, kalıcı silmeyi sadece süper admin yapabilir.

### Kendinize uyarlama
- **Site adı, Gmail, güvenlik süreleri:** `cekirdek/ayarlar.php`
- **Hazır ders listesi:** `veritabani/kurulum.sql` dosyasının sonu
- **Renkler:** `varliklar/stil.css` ve `varliklar/tema.js`
- **Sözleşme metinleri:** `sozlesme.php`. Metin değişince `ayarlar.php` içindeki `sozlesme_surumu` değerini artırın.

### Klasör yapısı
```
├── index.php, kayit.php, panel.php ...   Giriş, kurum kaydı, ana sayfa
├── sayfalar/          Panel sayfaları (sınıflar, yoklama, denemeler, muhasebe...)
├── cekirdek/          Ortak kod: güvenlik, veritabanı, e-posta, rapor, ayarlar
├── varliklar/         stil.css, uygulama.js, tema.js
├── veritabani/        kurulum.sql
├── araclar/           Süper admin oluşturma aracı
├── kayitlar/          E-posta günlüğü (GitHub'a yüklenmez)
├── docs/              README görüntüleri
└── yonlendirici.php   Kendi bilgisayarınızda çalıştırmak için yönlendirici
```

---

## English

### What does this project do?
It lets schools, tutoring centers and courses follow their students through a website. Attendance, weekly evaluations, mock exams, tuition and installments, announcements and reports are all in one place. Teachers enter the information, parents follow it from home and managers see everything.

Several institutions can use the same site. Each one signs up on its own and sees **only its own data**.

### Who does what?
| Role | What they can do |
|---|---|
| **Admin** (head of the institution) | Everything: classes, accounts, courses, settings, term changes, graduation |
| **Manager** | Like admin, but cannot appoint managers or open institution settings |
| **Teacher** | Evaluations and attendance for their own classes |
| **Accountant** | Accounting only |
| **Parent** | Their children's evaluations, attendance, mock exams and debts |
| **Student** | Their own attendance, mock exams and debts |
| **Super admin** | Owner of the site: all institutions, archive and permanent deletion |

### How do you use it?
1. The head of the institution registers it on the site.
2. They choose the courses taught there and create the classes.
3. They create accounts for teachers, students and parents. A national ID and an email address are enough; each person fills in their own details and password from the link they receive.
4. Teachers write evaluations every week and take attendance lesson by lesson.
5. A parent is matched with their child by national ID and date of birth, and can then follow everything.

### Features
**Education**
- Weekly evaluations from 0 to 100 with teacher notes
- Daily attendance per lesson
- Mock exams with correct, wrong and net scores, class average and ranking
- **Bulk upload with Excel** (download the template, fill it in, upload it)
- Announcements for everyone, a class, only parents or only students
- Weekly, monthly and yearly reports with charts and **PDF download**
- Moving to a new term (9-A → 10-A) and graduation, without deleting old data

**Accounting**
- Splitting the yearly fee into installments, recording and cancelling payments
- Fee plans for a whole class, debt transfer, overdue installments
- Installment plans and payment reports as PDF

**Interface**
- Works on phones and computers, six color themes, light and dark mode
- Readable text contrast in every theme (WCAG AA)

The interface and code comments are in Turkish.

### Tech stack
| Technology | Used for |
|---|---|
| **PHP 8.2+** (no framework) and **PDO** | The site itself and the database connection |
| **MariaDB / MySQL** | Database |
| **HTML, CSS, JavaScript** (no libraries) | Screens |
| **PhpSpreadsheet** | Creating and reading Excel files |
| **PHPMailer** | Sending email through Gmail |
| **Dompdf** | PDF reports |

Charts are drawn as SVG on the server, without a chart library.

### Database
The project uses **MariaDB / MySQL**. `veritabani/kurulum.sql` creates the database, 24 tables and a default course list in one go. Records are separated by `kurum_id` (institution number), so institutions never see each other's data.

| Group | Tables | What it holds |
|---|---|---|
| Institutions and accounts | `kurumlar`, `kullanicilar`, `eposta_baglantilari`, `veli_ogrenci`, `bekleyen_eslesmeler` | Institutions, all accounts, parent-child links |
| Courses | `dersler`, `kurum_dersleri`, `ogretmen_dersleri` | Courses and who teaches them |
| Classes | `siniflar`, `donemler`, `sinif_ogrencileri`, `sinif_ogretmenleri` | Classes, terms and their members |
| Education | `degerlendirmeler`, `yoklamalar`, `yoklama_detaylari`, `duyurular` | Weekly scores, attendance, announcements |
| Mock exams | `denemeler`, `deneme_siniflari`, `deneme_dersleri`, `deneme_sonuclari` | Mock exams and results |
| Accounting | `ucret_planlari`, `taksitler`, `odemeler` | Fees, installments and payments |
| Log | `islem_kayitlari` | Who did what and when |

### Installation
On Windows the easiest way is [XAMPP](https://www.apachefriends.org/), which installs PHP and MariaDB together. You also need [Composer](https://getcomposer.org/), the PHP package installer.

**1. Download the project.** Either way works:

- **Easy way:** press the green **Code** button at the top of this page, choose **Download ZIP** and extract the file.
- **With Git:**
  ```bash
  git clone https://github.com/MertCanTIRIK/web-ogrenci-takip-sistemi.git
  cd web-ogrenci-takip-sistemi
  ```

**2. Install the libraries.** Open a command window in the project folder:
```bash
composer install
```

**3. Create the database.** Start **MySQL** in XAMPP, then choose one:
- **Easy way:** open http://localhost/phpmyadmin (Apache must be running too) and upload `veritabani/kurulum.sql` in the **Import** tab.
- **Command line:**
  ```bash
  mysql -u root --default-character-set=utf8mb4 < veritabani/kurulum.sql
  ```

**4. Create the settings file.** Copy `cekirdek/ayarlar.ornek.php` to `ayarlar.php` in the same folder and fill in the two secret keys marked `BURAYA_...`. Run this twice to generate random keys:
```bash
php -r "echo bin2hex(random_bytes(32));"
```
> Keep these keys safe and do not change them later, otherwise stored national ID numbers cannot be read.

**5. Create the super admin account:**
```bash
php araclar/super_admin_olustur.php
```

**6. Start the site:**
```bash
php -S localhost:8000 yonlendirici.php
```
On Windows, if XAMPP is in `C:\xampp`, you can simply double-click `baslat.bat`.

**7. Check it.** Open http://localhost:8000 and log in.

> Without Gmail settings, emails are not sent but written to `kayitlar/epostalar.log`. You can copy sign-up codes and links from there while testing.

### Common problems
| Problem | Solution |
|---|---|
| `ERROR 1901 ... ogrenci_tc_anahtari` during setup | Happens on MariaDB 10.5 and newer. In `kurulum.sql`, change `CONCAT(kurum_id, '-', tc_hash)` to `CONCAT(kurum_id, '-', RTRIM(tc_hash))` and run the file again. |
| `composer install` asks for "ext-gd" or "ext-zip" | Remove the `;` at the start of `;extension=gd` and `;extension=zip` in `php.ini`. |
| `php` command not found | Add `C:\xampp\php` to PATH or type `C:\xampp\php\php.exe`. |
| It keeps logging me out | For security, the session closes after 2 minutes without activity. Change `oturum_suresi_dk` in `ayarlar.php`. |

### Publishing
Upload it to a server running Apache; `.htaccess` protects the private folders. In `ayarlar.php`, `gelistirme` must be `false`, and `site_adresi` and the database password must be filled in. The agreement and privacy texts are samples; have them reviewed by a lawyer before publishing.

### Security
- **Tenant isolation:** the institution number comes from the logged-in user, never from the address bar.
- **SQL injection:** every query uses prepared statements.
- **XSS and CSRF:** escaped output, a strict Content-Security-Policy and a security token in every form.
- **Personal data:** national ID numbers are encrypted and passwords are hashed with `password_hash`.
- **Login:** locked for 10 minutes after 5 failed attempts. Changing the password closes sessions on other devices.
- **Email links:** single-use and time-limited.
- **Archive instead of delete:** records go to the archive; only the super admin can delete permanently.

### Customizing
- **Site name, Gmail, security timings:** `cekirdek/ayarlar.php`
- **Default course list:** the end of `veritabani/kurulum.sql`
- **Colors:** `varliklar/stil.css` and `varliklar/tema.js`
- **Agreement texts:** `sozlesme.php`. After changing them, increase `sozlesme_surumu` in `ayarlar.php`.

---

**Geliştirici / Developer:** Mert Can Tırık

Tüm hakları saklıdır. Bu depo portföy amacıyla paylaşılmıştır; kod izinsiz kopyalanamaz, kullanılamaz veya satılamaz.

All rights reserved. Shared for portfolio purposes; the code may not be copied, used or sold without permission.
