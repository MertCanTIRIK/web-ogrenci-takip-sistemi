# Öğrenci Takip Sistemi — Proje Dokümanı

**Geliştirici:** Mert Can Tırık
**Sürüm:** 1.0 · Ekim 2026

> Bu belgenin İngilizcesi, Türkçe bölümün ardından gelir. *(English version follows the Turkish section.)*

---

## 1. Proje hakkında

**Öğrenci Takip Sistemi**, okulların, dershanelerin, kursların ve Kuran kurslarının öğrencilerini tek bir web uygulamasından takip etmesini sağlayan, **çok kurumlu (SaaS)** bir sistemdir. Tek bir kurulum üzerinde birden fazla kurum çalışır; her kurum sadece kendi verisini görür.

Bir kurum siteden kendisi kayıt olur, e-postasına gelen kodla hesabını doğrular ve kendi sınıflarını, öğretmenlerini, öğrencilerini ve velilerini sisteme ekler. Hesap açılan her kişiye e-postayla bir bağlantı gider; kişi kendi bilgilerini ve şifresini bu bağlantıdan kendisi belirler. Böylece kurum, kimsenin şifresini bilmek zorunda kalmaz.

### Kimler ne yapar?

| Rol | Görevi |
|---|---|
| **Süper admin** | Projenin sahibi. Bütün kurumları görür, arşivi yönetir, kalıcı silme yapar, bütün kurumların seçtiği hazır ders listesini düzenler. |
| **Admin** | Kurumun müdürü. Sınıflar, hesaplar, ders seçenekleri, kurum ayarları, dönem geçişi ve mezuniyet dahil kurumda her şeyi yönetir. |
| **Yönetici** | Müdür yardımcısı. Admin gibi çalışır, ancak yönetici atayamaz ve kurum ayarlarına giremez. |
| **Öğretmen** | Girdiği sınıflara haftalık değerlendirme yazar ve yoklama alır. |
| **Muhasebeci** | Kurum isterse muhasebe ayrı bir panelde yönetilir; muhasebeci sadece muhasebeyi görür. |
| **Veli** | Çocuklarının değerlendirmelerini, yoklamalarını, deneme sonuçlarını ve borç durumunu görür. |
| **Öğrenci** | Kendi yoklama, deneme ve borç bilgilerini görür. |

### Özellikler

**Eğitim takibi**
- **Haftalık değerlendirme:** Öğretmen her hafta öğrenciye ve sınıfa 0-100 arası puan ve açıklama yazar. Öğretmen sadece kendi yazdıklarını görür; veli kendi çocuğununkileri görür.
- **Yoklama:** Kurumun günlük ders sayısına göre, ders ders yoklama alınır.
- **Deneme sınavları:** Testli (doğru / yanlış / boş / net; "4 yanlış 1 doğruyu götürür" gibi kurallar) veya puanlı denemeler. Sonuçlar elle ya da **Excel şablonu indir → doldur → yükle** yöntemiyle toplu girilir. Sınıf sıralaması otomatik hesaplanır.
- **Duyurular:** Bütün kuruma veya bir sınıfa; herkese, sadece velilere veya sadece öğrencilere.
- **Raporlar:** Öğrenci ve sınıf için haftalık, aylık ve eğitim yılı raporları; sunucuda çizilen grafikler ve **PDF indirme**.
- **Dönem işlemleri:** "Yeni döneme geçir" (9-A → 10-A) ve "sınıfı mezun et". Eski dönem verileri silinmez, arşivde kalır.

**Ders yönetimi**
- Bir kurumda akademik, mesleki ve dini sınıflar bir arada bulunabilir.
- Admin, kurumunda okutulan dersleri **Ders Seçenekleri** sayfasından seçer: hazır listeden işaretler veya listede olmayanı kendisi yazar.
- Öğretmen, hesabını açarken derslerini bu listeden seçer; admin sonradan değiştirebilir.
- Bir öğretmen birden fazla derse ve sınıfa, bir öğrenci birden fazla sınıfa atanabilir.

**Veli eşleştirme**
- Admin veli hesabını açarken sadece velinin TC'sini ve e-postasını yazar.
- Veli, e-postadaki bağlantıda **çocuğunun TC kimlik numarasını ve doğum tarihini** yazar; ikisi de tutarsa sistem otomatik olarak eşleştirir.
- Çocuk henüz kendi hesabını açmadıysa eşleşme **7 gün** bekler. Çocuk bu sürede hesabını açınca otomatik bağlanır; açmazsa veli hesabı arşive alınır.
- Başkasının çocuğunu tahminle eklemeyi önlemek için 5 hatalı denemede bağlantı kapanır.

**Muhasebe**
- Eğitim yılı bazında ücret planı ve otomatik taksitlendirme.
- Ödeme kaydı ve iptali (iptal edilen ödeme silinmez, gizlenir).
- Sınıfa veya seviyeye ("bütün 9. sınıflar") toplu ücret planı, borç devri, gecikmiş taksit takibi.
- Taksit planı ve ödeme raporları PDF olarak.

**Arayüz**
- Telefon, tablet ve bilgisayara tam uyumlu.
- 6 renk teması × açık / koyu mod; her hesabın tercihi kaydedilir.
- Bütün temalarda WCAG AA standardında (4.5:1) yazı kontrastı.
- Şifre alanlarında "şifreyi göster" düğmesi.

**Güvenlik**
- **Kurum ayrımı:** Kurum numarası her zaman oturumdaki kullanıcıdan alınır; adres çubuğu değiştirilerek başka kurumun kaydı açılamaz.
- **SQL enjeksiyonuna karşı** bütün sorgular hazır ifadelerle (prepared statements) yazıldı.
- **XSS'e karşı** bütün çıktılar kaçışlı; sıkı bir **Content-Security-Policy** (satır içi stil ve script yok).
- **CSRF koruması:** Her formda ve arka plan isteğinde güvenlik anahtarı.
- **Kişisel veri:** TC kimlik numaraları şifreli saklanır, aramalar için ayrı bir özet (hash) kullanılır. Şifreler geri çözülemez şekilde saklanır.
- **Giriş:** E-posta + TC + şifre; 5 hatalı denemede 10 dakika kilit.
- **Oturum:** Hareketsizlikte otomatik çıkış; sayfa yenilenince veya sekme / tarayıcı kapatılınca yeniden giriş istenir; şifre değişince diğer cihazlardaki oturumlar kapanır.
- **Silme yerine arşiv:** Silinen her kayıt arşive gider; kalıcı silme sadece süper adminde ve çift onaylıdır. Önemli işlemler işlem kaydına yazılır.
- **KVKK:** Kullanıcı sözleşmesi ve aydınlatma metni; onayın sürümü, tarihi ve IP adresi kaydedilir. Metin güncellenince herkesten yeniden onay istenir.

---

## 2. Kullanılan teknolojiler

| Katman | Teknoloji | Açıklama |
|---|---|---|
| Sunucu | **PHP 8.2+** | Framework kullanılmadan, sade PHP ile yazıldı |
| Veritabanı | **MariaDB / MySQL** | InnoDB, yabancı anahtarlar, hesaplanan sütunlar; erişim PDO ile |
| Arayüz | **HTML, CSS, JavaScript** | Kütüphanesiz; tek CSS ve tek JavaScript dosyası |
| Excel | **PhpSpreadsheet** | Deneme şablonu oluşturma, .xlsx / .xls / .ods / .csv okuma |
| E-posta | **PHPMailer** | Gmail SMTP ile davet, doğrulama ve şifre yenileme e-postaları |
| PDF | **Dompdf** | Rapor, taksit planı ve muhasebe PDF'leri |
| Grafikler | **SVG** | Sunucuda üretilir, grafik kütüphanesi yok |
| Paket yöneticisi | **Composer** | Kütüphanelerin kurulumu |
| Sunucu ayarı | **Apache .htaccess** | Gizli klasörlerin ve dosya türlerinin korunması |

Projede yaklaşık **57 dosya ve 10.000 satır** kod bulunur (kütüphaneler hariç). Kod açıklamaları Türkçedir.

---

## 3. Ekran görüntüleri

**Giriş ekranı**
![Giriş ekranı](ekran-goruntuleri/01-giris.png)

**Sınıf detayı: öğrenciler ve öğretmenler**
![Sınıf detayı](ekran-goruntuleri/03-sinif-detayi.png)

**Haftalık değerlendirme**
![Haftalık değerlendirme](ekran-goruntuleri/04-haftalik-degerlendirme.png)

**Deneme sonuçları ve Excel ile toplu yükleme**
![Deneme sonuçları](ekran-goruntuleri/05-deneme-sonuclari.png)

**Sınıf raporu ve grafik**
![Raporlar](ekran-goruntuleri/06-raporlar.png)

**Öğrenci muhasebesi: ücret planı, taksitler, ödemeler**
![Muhasebe](ekran-goruntuleri/07-muhasebe.png)

**Ders seçenekleri**
![Ders seçenekleri](ekran-goruntuleri/08-ders-secenekleri.png)

**Koyu mod**
![Koyu mod](ekran-goruntuleri/09-koyu-mod.png)

**Telefon görünümü**
![Telefon](ekran-goruntuleri/10-telefon.png) ![Telefonda menü](ekran-goruntuleri/11-telefon-menu.png)

---

## 4. Kurulum (projeyi alan kişinin yapması gerekenler)

**Gerekenler:** PHP 8.2 veya üstü (eklentiler: `pdo_mysql`, `mbstring`, `openssl`, `zip`, `gd`), MariaDB veya MySQL, Composer. Windows'ta en kolay yol [XAMPP](https://www.apachefriends.org/) kurmaktır.

**Adım 1 — Kütüphaneleri kurun.** Proje klasöründe:
```
composer install
```

**Adım 2 — Veritabanını kurun.** Bu dosya veritabanını, bütün tabloları ve hazır ders listesini oluşturur:
```
mysql -u root < veritabani/kurulum.sql
```

**Adım 3 — Ayar dosyasını oluşturun.** `cekirdek/ayarlar.ornek.php` dosyasını aynı klasöre `ayarlar.php` adıyla kopyalayın ve içini doldurun:
- Veritabanı kullanıcı adı ve şifresi
- **İki gizli TC anahtarı:** Her biri için ayrı rastgele bir değer üretin ve bu değerleri bir daha değiştirmeyin; değişirse kayıtlı TC numaraları okunamaz.
  ```
  php -r "echo bin2hex(random_bytes(32));"
  ```
- Site adresi (yayında `https://alanadiniz.com`)
- **Gmail (isteğe bağlı):** Gmail adresi ve Google hesabından alınan 16 haneli "Uygulama Şifresi". Boş bırakılırsa e-postalar gönderilmez, `kayitlar/epostalar.log` dosyasına yazılır.
- Sözleşmede görünecek proje sahibi adı, adresi ve iletişim e-postası

**Adım 4 — Süper admin hesabını oluşturun:**
```
php araclar/super_admin_olustur.php
```

**Adım 5 — Çalıştırın ve tarayıcıda http://localhost:8000 adresini açın:**
```
php -S localhost:8000 yonlendirici.php
```

**Adım 6 — İlk kurumu oluşturun.** Giriş ekranındaki "Kurum kaydı oluştur" bağlantısıyla bir kurum açın. Admin olarak:
1. Ders Seçenekleri'nden derslerinizi seçin.
2. Sınıflarınızı oluşturun.
3. Öğretmen, öğrenci ve veli hesaplarını açın.

**Yayına alırken:**
- `ayarlar.php` içinde `gelistirme` değerini `false` yapın.
- Güçlü bir veritabanı şifresi kullanın.
- HTTPS (SSL) açın.
- Sunucuda Apache kullanın; `.htaccess` gizli klasörleri korur.
- Mümkünse `cekirdek`, `veritabani`, `vendor`, `kayitlar` ve `araclar` klasörlerini web kök klasörünün dışına koyun.
- `ayarlar.php` dosyasını **asla** herkese açık bir yere (GitHub vb.) yüklemeyin.

---

## 5. Veritabanı

Veritabanı **24 tablodan** oluşur. Bütün tablolar InnoDB'dir ve birbirine yabancı anahtarlarla bağlıdır. Karakter seti `utf8mb4`, sıralama Türkçedir (`utf8mb4_turkish_ci`).

### Tasarım ilkeleri
- **Tek kullanıcı tablosu:** Süper admin, admin, yönetici, öğretmen, veli, öğrenci ve muhasebeci aynı tabloda tutulur; hangisi olduğunu `rol` sütunu belirler.
- **Kurum ayrımı:** Kuruma ait her kayıt doğrudan veya bağlı olduğu kayıt üzerinden bir kuruma aittir.
- **Silme yerine arşiv:** Kayıtların çoğunda `durum` sütunu vardır (`aktif` / `arsiv`). Ödemeler ve ücret planları hiçbir zaman silinmez, `iptal` olarak işaretlenir.
- **Gizli bilgiler özet olarak:** TC numarası şifreli ve ayrıca özet (hash) olarak tutulur; e-posta bağlantılarının sadece özeti saklanır; şifreler geri çözülemez.
- **Tekrar kontrolü veritabanında:** Aynı kurumda aynı adlı iki aktif sınıf veya aynı TC'li iki aktif öğrenci olamaz (hesaplanan sütun + benzersiz indeks).

### Tablolar

**Kurum ve hesaplar**

| Tablo | Ne tutar |
|---|---|
| `kurumlar` | Her okul / dershane / kurs bir satırdır: adı, iletişim bilgisi, günlük ders sayısı, muhasebenin ayrı panelde olup olmadığı. |
| `kullanicilar` | Bütün hesaplar. Rol, kişisel bilgiler, şifreli TC, şifre özeti, giriş kilidi, tema tercihi, sözleşme onayı (sürüm, tarih, IP), arşiv bilgisi. |
| `eposta_baglantilari` | Davet, doğrulama kodu ve şifre yenileme bağlantıları. Sadece özet tutulur; süreli ve tek kullanımlıktır, hatalı deneme sayılır. |
| `veli_ogrenci` | Veli ↔ öğrenci eşleşmesi. Bir velinin birden fazla çocuğu, bir öğrencinin birden fazla velisi olabilir. |
| `bekleyen_eslesmeler` | Çocuğu henüz hesabını açmamış velinin yazdığı çocuk TC'si (özet) ve doğum tarihi. Çocuk hesabını açınca eşleşir; 7 gün dolarsa veli arşive alınır. |
| `islem_kayitlari` | Güvenlik günlüğü: silme, arşive alma, borç iptali, yönetici atama gibi önemli işlemler; kim, ne zaman, hangi IP'den. |

**Dersler ve sınıflar**

| Tablo | Ne tutar |
|---|---|
| `dersler` | Hazır ders listesi (kurumu boş, süper admin yönetir) ve kurumların kendi yazdığı dersler. Tür: akademik, mesleki, dini. |
| `kurum_dersleri` | Kurumun hazır listeden seçtiği dersler. |
| `ogretmen_dersleri` | Öğretmenin verdiği dersler (birden fazla olabilir). |
| `siniflar` | Sınıflar (9-A, Seviye 1...). Kurum içinde aynı adlı iki aktif sınıf olamaz. |
| `donemler` | Sınıfın dönemleri. "Yeni döneme geçir" denince eski dönem kapanır, verileri arşivde kalır. |
| `sinif_ogrencileri` | Sınıf ↔ öğrenci. Bir öğrenci birden fazla sınıfta olabilir. |
| `sinif_ogretmenleri` | Hangi öğretmen hangi sınıfa hangi dersle giriyor. |

**Değerlendirme, yoklama, duyuru**

| Tablo | Ne tutar |
|---|---|
| `degerlendirmeler` | Haftalık 0-100 puan ve açıklama. Öğrenci alanı boşsa sınıfa yapılmış değerlendirmedir. |
| `yoklamalar` | Bir sınıfın, bir günün, bir ders saatinin yoklaması (ders, alan öğretmen). |
| `yoklama_detaylari` | O yoklamada her öğrencinin durumu. |
| `duyurular` | Kuruma veya sınıfa duyurular; hedef kitle: herkes, sadece veliler veya sadece öğrenciler. |

**Denemeler**

| Tablo | Ne tutar |
|---|---|
| `denemeler` | Deneme bilgisi: tip (testli / puanlı), tarih, kaç yanlışın bir doğruyu götürdüğü. |
| `deneme_siniflari` | Denemenin uygulandığı sınıflar. |
| `deneme_dersleri` | Denemedeki dersler ve soru sayıları (Matematik 40 soru gibi). |
| `deneme_sonuclari` | Her öğrencinin her dersteki doğru / yanlış / boş / net veya puanı. |

**Muhasebe**

| Tablo | Ne tutar |
|---|---|
| `ucret_planlari` | Öğrencinin bir eğitim yılına ait ücreti. İptal edilse bile silinmez; kim, ne zaman iptal etti yazılır. |
| `taksitler` | Ücret planının taksitleri (vade tarihi, tutar). |
| `odemeler` | Yapılan her ödeme. Hiç silinmez; yanlış ödeme "iptal" edilir, hesaplardan düşer ve sadece süper admin görür. |

### Tablolar arası ana ilişkiler
```
kurumlar ─┬─< kullanicilar ─┬─< veli_ogrenci >── kullanicilar (öğrenci)
          │                 ├─< ogretmen_dersleri >── dersler
          │                 └─< eposta_baglantilari
          ├─< siniflar ─┬─< sinif_ogrencileri >── kullanicilar
          │             ├─< sinif_ogretmenleri >── kullanicilar, dersler
          │             ├─< donemler
          │             ├─< degerlendirmeler, yoklamalar ─< yoklama_detaylari
          │             └─< duyurular
          ├─< denemeler ─┬─< deneme_siniflari, deneme_dersleri
          │              └─< deneme_sonuclari
          ├─< kurum_dersleri >── dersler
          └─< ucret_planlari ─┬─< taksitler
                              └─< odemeler
```

---
---

# Student Tracking System — Project Document

**Developer:** Mert Can Tırık
**Version:** 1.0 · October 2026

---

## 1. About the project

**Öğrenci Takip Sistemi** (Student Tracking System) is a **multi-tenant (SaaS)** web application that lets schools, tutoring centers, courses and Quran schools track their students from a single place. Many institutions run on one installation, and each institution sees only its own data.

An institution signs up on the website, verifies its account with a code sent by e-mail, and then adds its own classes, teachers, students and parents. Every new account receives an e-mail link; the person fills in their own details and chooses their own password through that link, so the institution never needs to know anyone's password.

### Who does what?

| Role | Responsibilities |
|---|---|
| **Super admin** | Owner of the platform. Sees every institution, manages the archive, performs permanent deletions, and edits the shared list of ready-made courses. |
| **Admin** | Principal of an institution. Manages everything inside it: classes, accounts, course options, settings, term transitions and graduation. |
| **Manager** | Vice principal. Works like the admin but cannot appoint managers or change institution settings. |
| **Teacher** | Writes weekly evaluations and takes attendance for their own classes. |
| **Accountant** | If the institution chooses, accounting is managed in a separate panel; the accountant sees only accounting. |
| **Parent** | Sees their children's evaluations, attendance, mock exam results and balance. |
| **Student** | Sees their own attendance, mock exam results and balance. |

### Features

**Education tracking**
- **Weekly evaluation:** Every week, teachers give each student and each class a score from 0 to 100 with a comment. Teachers see only what they wrote; parents see their own child's evaluations.
- **Attendance:** Taken lesson by lesson, based on the institution's number of daily lessons.
- **Mock exams:** Multiple-choice exams (correct / wrong / blank / net score, with rules such as "4 wrong answers cancel 1 correct answer") or score-based exams. Results are entered manually or in bulk: **download the Excel template → fill it in → upload it**. Class rankings are calculated automatically.
- **Announcements:** To the whole institution or to a single class; for everyone, parents only, or students only.
- **Reports:** Weekly, monthly and school-year reports for students and classes, with server-rendered charts and **PDF download**.
- **Term operations:** "Move to the next term" (9-A → 10-A) and "graduate the class". Previous terms are never deleted; they stay in the archive.

**Course management**
- Academic, vocational and religious classes can coexist within one institution.
- The admin chooses the courses taught at the institution on the **Course Options** page, either by ticking them in the ready-made list or by typing a new one.
- Teachers choose their courses from this list when they activate their account; the admin can change them later.
- A teacher can teach several courses and classes; a student can belong to several classes.

**Parent matching**
- When creating a parent account, the admin enters only the parent's national ID number and e-mail.
- Through the e-mail link, the parent enters **their child's national ID number and date of birth**. If both match, the system links them automatically.
- If the child has not activated their own account yet, the match waits for **7 days**. When the child activates their account within that time, the link is made automatically; otherwise the parent account is archived.
- To prevent someone from linking to another person's child by guessing, the link is disabled after 5 wrong attempts.

**Accounting**
- Tuition plans per school year with automatic installments.
- Recording and cancelling payments (cancelled payments are hidden, never deleted).
- Bulk tuition plans for a class or a whole grade ("all 9th grades"), carrying debt over to the next year, and tracking overdue installments.
- Installment plans and payment reports as PDF.

**Interface**
- Fully responsive on phones, tablets and computers.
- 6 color themes × light / dark mode; each account's choice is saved.
- WCAG AA (4.5:1) text contrast in every theme.
- A "show password" button on password fields.

**Security**
- **Tenant isolation:** The institution ID always comes from the logged-in user; another institution's record cannot be opened by changing the URL.
- **SQL injection protection:** Every query uses prepared statements.
- **XSS protection:** All output is escaped, with a strict **Content-Security-Policy** (no inline styles or scripts).
- **CSRF protection:** A security token in every form and background request.
- **Personal data:** National ID numbers are stored encrypted, with a separate hash used for lookups. Passwords are stored with one-way hashing.
- **Login:** E-mail + national ID + password; a 10-minute lockout after 5 failed attempts.
- **Sessions:** Automatic logout on inactivity; re-login is required after a page refresh or closing the tab or browser; changing a password logs out all other devices.
- **Archive instead of delete:** Every deleted record goes to the archive. Only the super admin can delete permanently, with double confirmation. Important actions are written to an audit log.
- **KVKK (Turkish data protection law):** Terms of use and a privacy notice. The version, date and IP address of each acceptance are recorded, and everyone must accept again when the text changes.

---

## 2. Technologies

| Layer | Technology | Notes |
|---|---|---|
| Server | **PHP 8.2+** | Plain PHP, no framework |
| Database | **MariaDB / MySQL** | InnoDB, foreign keys, generated columns; accessed through PDO |
| Front end | **HTML, CSS, JavaScript** | No libraries; a single CSS file and a single JavaScript file |
| Excel | **PhpSpreadsheet** | Generating exam templates, reading .xlsx / .xls / .ods / .csv |
| E-mail | **PHPMailer** | Invitation, verification and password-reset e-mails via Gmail SMTP |
| PDF | **Dompdf** | Report, installment-plan and accounting PDFs |
| Charts | **SVG** | Rendered on the server, no charting library |
| Package manager | **Composer** | Installing the libraries |
| Web server | **Apache .htaccess** | Protecting private folders and file types |

The project contains about **57 files and 10,000 lines** of code, excluding libraries. Code comments are in Turkish.

---

## 3. Screenshots

**Login screen**
![Login screen](ekran-goruntuleri/01-giris.png)

**Class details: students and teachers**
![Class details](ekran-goruntuleri/03-sinif-detayi.png)

**Weekly evaluation**
![Weekly evaluation](ekran-goruntuleri/04-haftalik-degerlendirme.png)

**Mock exam results and bulk Excel upload**
![Mock exam results](ekran-goruntuleri/05-deneme-sonuclari.png)

**Class report and chart**
![Reports](ekran-goruntuleri/06-raporlar.png)

**Student accounting: tuition plan, installments, payments**
![Accounting](ekran-goruntuleri/07-muhasebe.png)

**Course options**
![Course options](ekran-goruntuleri/08-ders-secenekleri.png)

**Dark mode**
![Dark mode](ekran-goruntuleri/09-koyu-mod.png)

**Phone view**
![Phone](ekran-goruntuleri/10-telefon.png) ![Menu on phone](ekran-goruntuleri/11-telefon-menu.png)

---

## 4. Installation (what you need to do)

**Requirements:** PHP 8.2 or later (extensions: `pdo_mysql`, `mbstring`, `openssl`, `zip`, `gd`), MariaDB or MySQL, and Composer. On Windows, the easiest option is to install [XAMPP](https://www.apachefriends.org/).

**Step 1 — Install the libraries.** In the project folder:
```
composer install
```

**Step 2 — Set up the database.** This file creates the database, all tables and the ready-made course list:
```
mysql -u root < veritabani/kurulum.sql
```

**Step 3 — Create the settings file.** Copy `cekirdek/ayarlar.ornek.php` to `ayarlar.php` in the same folder and fill it in:
- Database username and password
- **Two secret national-ID keys:** Generate a separate random value for each, and never change them afterwards; if they change, stored ID numbers can no longer be read.
  ```
  php -r "echo bin2hex(random_bytes(32));"
  ```
- Site address (in production: `https://yourdomain.com`)
- **Gmail (optional):** A Gmail address and the 16-character "App Password" from the Google account. If left empty, e-mails are not sent; they are written to `kayitlar/epostalar.log` instead.
- Owner name, address and contact e-mail shown in the terms of use

**Step 4 — Create the super admin account:**
```
php araclar/super_admin_olustur.php
```

**Step 5 — Start the app and open http://localhost:8000 in your browser:**
```
php -S localhost:8000 yonlendirici.php
```

**Step 6 — Create the first institution.** Use the "Kurum kaydı oluştur" (register an institution) link on the login screen. Then, as the admin:
1. Choose your courses on the Course Options page.
2. Create your classes.
3. Create teacher, student and parent accounts.

**Going live:**
- Set `gelistirme` (development mode) to `false` in `ayarlar.php`.
- Use a strong database password.
- Enable HTTPS (SSL).
- Use Apache on the server; `.htaccess` protects the private folders.
- If possible, place the `cekirdek`, `veritabani`, `vendor`, `kayitlar` and `araclar` folders outside the web root.
- **Never** upload `ayarlar.php` to a public place such as GitHub.

---

## 5. Database

The database consists of **24 tables**. All tables use InnoDB and are connected with foreign keys. The character set is `utf8mb4` with Turkish collation (`utf8mb4_turkish_ci`).

### Design principles
- **A single users table:** Super admins, admins, managers, teachers, parents, students and accountants are stored in one table; the `rol` (role) column tells them apart.
- **Tenant isolation:** Every institution record belongs to an institution, either directly or through the record it is linked to.
- **Archive instead of delete:** Most records have a `durum` (status) column (`aktif` active / `arsiv` archived). Payments and tuition plans are never deleted; they are marked as `iptal` (cancelled).
- **Secrets stored as hashes:** National ID numbers are stored encrypted and also as a hash; only the hash of e-mail links is stored; passwords cannot be reversed.
- **Duplicate checks in the database:** An institution cannot have two active classes with the same name or two active students with the same ID number (generated column + unique index).

### Tables

**Institutions and accounts**

| Table | Contents |
|---|---|
| `kurumlar` (institutions) | One row per school / center / course: name, contact details, number of daily lessons, and whether accounting uses a separate panel. |
| `kullanicilar` (users) | All accounts: role, personal details, encrypted ID number, password hash, login lockout, theme preference, terms acceptance (version, date, IP), archive information. |
| `eposta_baglantilari` (e-mail links) | Invitation, verification-code and password-reset links. Only hashes are stored; links expire, can be used once, and count failed attempts. |
| `veli_ogrenci` (parent–student) | Parent ↔ student links. A parent can have several children, and a student can have several parents. |
| `bekleyen_eslesmeler` (pending matches) | The child ID number (hashed) and date of birth entered by a parent whose child has not activated their account yet. The link is made when the child activates their account; after 7 days the parent is archived. |
| `islem_kayitlari` (audit log) | Important actions such as deletions, archiving, debt cancellation and manager appointments: who, when and from which IP. |

**Courses and classes**

| Table | Contents |
|---|---|
| `dersler` (courses) | The ready-made course list (no institution, managed by the super admin) and courses typed in by institutions. Type: academic, vocational or religious. |
| `kurum_dersleri` (institution courses) | Courses an institution has selected from the ready-made list. |
| `ogretmen_dersleri` (teacher courses) | Courses a teacher teaches (can be several). |
| `siniflar` (classes) | Classes (9-A, Level 1…). An institution cannot have two active classes with the same name. |
| `donemler` (terms) | A class's terms. "Move to the next term" closes the old term; its data stays in the archive. |
| `sinif_ogrencileri` (class students) | Class ↔ student. A student can be in several classes. |
| `sinif_ogretmenleri` (class teachers) | Which teacher teaches which course in which class. |

**Evaluation, attendance, announcements**

| Table | Contents |
|---|---|
| `degerlendirmeler` (evaluations) | Weekly 0–100 scores and comments. If the student field is empty, the evaluation is for the whole class. |
| `yoklamalar` (attendance) | Attendance for one class, one day and one lesson period (course, teacher who took it). |
| `yoklama_detaylari` (attendance details) | Each student's status in that attendance record. |
| `duyurular` (announcements) | Announcements to the institution or a class, for everyone, parents only or students only. |

**Mock exams**

| Table | Contents |
|---|---|
| `denemeler` (exams) | Exam details: type (multiple-choice / score-based), date, how many wrong answers cancel one correct answer. |
| `deneme_siniflari` (exam classes) | Classes taking the exam. |
| `deneme_dersleri` (exam courses) | Courses in the exam and their number of questions (for example, Mathematics, 40 questions). |
| `deneme_sonuclari` (exam results) | Each student's correct / wrong / blank / net results or score for each course. |

**Accounting**

| Table | Contents |
|---|---|
| `ucret_planlari` (tuition plans) | A student's tuition for one school year. Never deleted, even when cancelled; who cancelled it and when is recorded. |
| `taksitler` (installments) | Installments of a tuition plan (due date, amount). |
| `odemeler` (payments) | Every payment made. Never deleted; a wrong payment is "cancelled", removed from the totals and visible only to the super admin. |

### Main relationships between tables
```
kurumlar ─┬─< kullanicilar ─┬─< veli_ogrenci >── kullanicilar (student)
          │                 ├─< ogretmen_dersleri >── dersler
          │                 └─< eposta_baglantilari
          ├─< siniflar ─┬─< sinif_ogrencileri >── kullanicilar
          │             ├─< sinif_ogretmenleri >── kullanicilar, dersler
          │             ├─< donemler
          │             ├─< degerlendirmeler, yoklamalar ─< yoklama_detaylari
          │             └─< duyurular
          ├─< denemeler ─┬─< deneme_siniflari, deneme_dersleri
          │              └─< deneme_sonuclari
          ├─< kurum_dersleri >── dersler
          └─< ucret_planlari ─┬─< taksitler
                              └─< odemeler
```
