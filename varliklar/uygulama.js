/* =====================================================================
   UYGULAMA JAVASCRIPT
   Sitenin bütün JavaScript'i bu dosyadadır. Bilerek az ve sade tutuldu.
   Sayfa yüklendikten sonra çalışır (defer).
   ===================================================================== */
(function () {
    var kok = document.documentElement;   // <html> etiketi

    /** Tarayıcıya 1 yıl geçerli çerez yazar (menü daraltma, giriş ekranı modu için) */
    function cerezYaz(ad, deger) {
        document.cookie = ad + '=' + deger + '; path=/; max-age=31536000; SameSite=Lax';
    }

    // -----------------------------------------------------------------
    // 1) TELEFONDA MENÜ AÇ / KAPAT
    // -----------------------------------------------------------------
    document.querySelectorAll('[data-menu-ac]').forEach(function (d) {
        d.addEventListener('click', function () { kok.classList.add('menu-acik'); });
    });
    document.querySelectorAll('[data-menu-kapat]').forEach(function (d) {
        d.addEventListener('click', function () { kok.classList.remove('menu-acik'); });
    });
    // ESC tuşuna basılınca menü kapansın
    document.addEventListener('keydown', function (o) {
        if (o.key === 'Escape') kok.classList.remove('menu-acik');
    });

    // -----------------------------------------------------------------
    // 2) MASAÜSTÜNDE MENÜYÜ DARALT / GENİŞLET (çerezde hatırlanır)
    // -----------------------------------------------------------------
    document.querySelectorAll('[data-menu-daralt]').forEach(function (d) {
        d.addEventListener('click', function () {
            var darMi = kok.classList.toggle('menu-dar');
            cerezYaz('ots_menu', darMi ? 'dar' : 'genis');
        });
    });

    // -----------------------------------------------------------------
    // 3) ONAY SORUSU
    // <form data-onay="Bu sınıfı gerçekten silmek istiyor musunuz?"> şeklindeki
    // formlar gönderilmeden önce soru sorulur. "İptal" denirse gönderilmez.
    // -----------------------------------------------------------------
    document.querySelectorAll('form[data-onay]').forEach(function (f) {
        f.addEventListener('submit', function (o) {
            if (!window.confirm(f.getAttribute('data-onay'))) o.preventDefault();
        });
    });

    // -----------------------------------------------------------------
    // 3b) ŞİFREYİ GÖSTER / GİZLE
    // Sitedeki her şifre alanının sonuna göz düğmesi eklenir. Basınca şifre
    // açık yazıyla görünür, tekrar basınca gizlenir. (Görünüm: stil.css .sifre-kutu)
    // -----------------------------------------------------------------
    var gozAcik = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        + '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
    var gozKapali = '<svg class="ikon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
        + '<path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/><path d="M3 3l18 18"/></svg>';
    document.querySelectorAll('input[type="password"]').forEach(function (alan) {
        // Alanı bir kutunun içine al, düğmeyi kutunun sağ ucuna koy
        var kutu = document.createElement('span');
        kutu.className = 'sifre-kutu';
        alan.parentNode.insertBefore(kutu, alan);
        kutu.appendChild(alan);

        var dugme = document.createElement('button');
        dugme.type = 'button';                  // Formu göndermesin
        dugme.className = 'sifre-goster';
        dugme.innerHTML = gozAcik;
        dugme.setAttribute('aria-label', 'Şifreyi göster');
        dugme.addEventListener('click', function () {
            var gizli = alan.type === 'password';
            alan.type = gizli ? 'text' : 'password';
            dugme.innerHTML = gizli ? gozKapali : gozAcik;
            dugme.setAttribute('aria-label', gizli ? 'Şifreyi gizle' : 'Şifreyi göster');
            alan.focus();
        });
        kutu.appendChild(dugme);
    });

    // -----------------------------------------------------------------
    // 4) HESAP TÜRÜNE GÖRE ALAN GÖSTER / GİZLE (hesap oluşturma formu)
    // data-rol-alan="veli" -> sadece "Veli" seçiliyken görünür
    // -----------------------------------------------------------------
    var rolSecici = document.querySelector('[data-rol-secici]');
    if (rolSecici) {
        var alanlariGuncelle = function () {
            document.querySelectorAll('[data-rol-alan]').forEach(function (alan) {
                var roller = alan.getAttribute('data-rol-alan').split(' ');
                alan.hidden = roller.indexOf(rolSecici.value) === -1;
            });
        };
        rolSecici.addEventListener('change', alanlariGuncelle);
        alanlariGuncelle();
    }

    // -----------------------------------------------------------------
    // 4b) DENEME TİPİNE GÖRE ALAN GÖSTER / GİZLE (deneme formu)
    // data-tip-alan="testli" -> sadece "Testli" seçiliyken görünür
    // -----------------------------------------------------------------
    var tipSecici = document.querySelector('[data-tip-secici]');
    if (tipSecici) {
        var tipAlanlariniGuncelle = function () {
            document.querySelectorAll('[data-tip-alan]').forEach(function (alan) {
                alan.hidden = alan.getAttribute('data-tip-alan') !== tipSecici.value;
            });
        };
        tipSecici.addEventListener('change', tipAlanlariniGuncelle);
        tipAlanlariniGuncelle();
    }

    // -----------------------------------------------------------------
    // 5) SEÇİM DEĞİŞİNCE FORMU OTOMATİK GÖNDER (sınıf seçimi gibi)
    // <select data-otomatik-gonder> veya <input type="date" data-otomatik-gonder>
    // -> seçim değişince form gönderilir (JavaScript kapalıysa yanındaki buton ile)
    // -----------------------------------------------------------------
    document.querySelectorAll('[data-otomatik-gonder]').forEach(function (s) {
        s.addEventListener('change', function () { s.form.submit(); });
    });

    // -----------------------------------------------------------------
    // 6) AÇIK / KOYU MOD
    // - Her zaman çereze yazılır (giriş ekranı da hatırlasın diye)
    // - Giriş yapılmışsa ayrıca HESABA kaydedilir (başka cihazdan girince de gelsin)
    // -----------------------------------------------------------------
    document.querySelectorAll('[data-mod-degistir]').forEach(function (d) {
        d.addEventListener('click', function () {
            var yeniMod = kok.getAttribute('data-mod') === 'koyu' ? 'acik' : 'koyu';
            kok.setAttribute('data-mod', yeniMod);     // Anında uygula
            cerezYaz('ots_mod', yeniMod);

            // Panel sayfasındaysak (sol menü varsa) hesaba da kaydet
            if (document.getElementById('yanMenu')) {
                var csrf = document.querySelector('meta[name="csrf"]');
                var veri = new FormData();
                veri.append('mod', yeniMod);
                veri.append('csrf', csrf ? csrf.content : '');
                fetch(kok.dataset.kok + 'sayfalar/tema_kaydet.php', { method: 'POST', body: veri, credentials: 'same-origin' });
            }
        });
    });

    // -----------------------------------------------------------------
    // 7) OTURUM GÜVENLİĞİ (sadece giriş yapılmış sayfalarda: <html data-sayfa="...">)
    // - 5 dk boyunca fare / klavye / dokunma / kaydırma yoksa oturum kapanır;
    //   kapanmadan 1 dk önce ekranda uyarı çıkar.
    // - 30 sn'de bir sunucuya "nabız" gider; kullanıcı bu arada bir şey yaptıysa süre yenilenir.
    //   Birden fazla sekme açıksa süre ORTAKTIR (biri kullanılıyorsa diğeri kapanmaz).
    // - Sayfa kapanırken sunucuya "ayrıldı" bildirilir: sekme veya tarayıcı kapatılıp
    //   tekrar açılırsa (hemen veya geçmişten) tekrar giriş istenir.
    // Sunucu tarafı: sayfalar/nabiz.php ve cekirdek/guvenlik.php -> oturum_zaman_asimi()
    // -----------------------------------------------------------------
    var sayfaNo = kok.dataset.sayfa;
    if (sayfaNo) {
        var nabizAdresi = kok.dataset.kok + 'sayfalar/nabiz.php';
        var csrfMeta = document.querySelector('meta[name="csrf"]');
        var csrfAnahtari = csrfMeta ? csrfMeta.content : '';
        var sure = (parseInt(kok.dataset.oturumSn, 10) || 300) * 1000;   // Milisaniye
        var bitis = Date.now() + sure;          // Bu ana kadar işlem olmazsa oturum kapanır
        var etkin = false;                      // Son nabızdan beri kullanıcı bir şey yaptı mı?
        var uyari = document.getElementById('oturumUyari');
        var istekte = false;                    // Aynı anda tek istek (iki istek çakışırsa çıkış mesajı kayboluyordu)
        var kapandi = false;                    // Oturum kapandıktan sonra bir daha istek gönderme

        // Sunucuya istek gönderir; cevaptaki kalan süreyle sayacı eşitler
        // (başka sekmede yapılan işlemler de sunucuda sayıldığı için)
        var nabizGonder = function (islem) {
            if (istekte || kapandi) return;
            istekte = true;
            var veri = new FormData();
            veri.append('csrf', csrfAnahtari);
            veri.append('islem', islem);
            veri.append('sayfa', sayfaNo);
            veri.append('etkin', etkin ? '1' : '0');
            etkin = false;
            fetch(nabizAdresi, { method: 'POST', body: veri, credentials: 'same-origin' })
                .then(function (c) {
                    if (c.status === 401) {     // Oturum kapandı: giriş ekranına (sebep mesajı orada görünür)
                        kapandi = true;
                        window.location.href = kok.dataset.kok + 'index.php';
                        return;
                    }
                    return c.json().then(function (j) { bitis = Date.now() + j.kalan * 1000; });
                })
                .catch(function () {})          // İnternet geçici olarak koptuysa sessizce geç
                .then(function () { istekte = false; });
        };

        // Sayfa YENİLENEREK (F5) açıldıysa oturumu kapat. Sunucu bunu çoğu tarayıcıda zaten
        // yakalar (cekirdek/guvenlik.php kural 4); bu, yakalayamadığı tarayıcılar için yedektir.
        var gezinme = window.performance && performance.getEntriesByType ? performance.getEntriesByType('navigation')[0] : null;
        if (gezinme && gezinme.type === 'reload') { nabizGonder('yenilendi'); return; }

        // Kullanıcı bir şey yaptı: süre baştan başlar (sunucuya bir sonraki nabızda bildirilir)
        var etkinlik = function () {
            etkin = true;
            bitis = Date.now() + sure;
            if (uyari) uyari.hidden = true;
        };
        ['mousedown', 'mousemove', 'keydown', 'scroll', 'wheel', 'touchstart'].forEach(function (olay) {
            window.addEventListener(olay, etkinlik, { passive: true });
        });

        // 5 sn'de bir: süre doldu mu? (son kararı sunucu verir, başka sekme kullanılıyor olabilir)
        setInterval(function () {
            var kalan = bitis - Date.now();
            if (kalan <= 0) { nabizGonder('kontrol'); return; }
            if (uyari) uyari.hidden = kalan > 60000;
        }, 5000);
        setInterval(function () { nabizGonder('nabiz'); }, 30000);

        // Sekmeye geri dönülünce hemen haber ver (başka sekme kapatıldıysa bu sekme devam etsin)
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible') nabizGonder('gorunur');
        });
        // Sayfa geri/ileri tuşuyla tarayıcının önbelleğinden açıldıysa sunucuya sor
        window.addEventListener('pageshow', function (o) { if (o.persisted) nabizGonder('geri'); });

        // Sekmeler arası haberleşme (aynı tarayıcıdaki açık sekmeler birbirini duyar).
        // Bir sekme kapanınca diğer açık sekmeler hemen "ben hâlâ açığım" der; böylece
        // yan yana iki pencereden biri kapatılınca diğeri çıkış yapmaz.
        var kanal = window.BroadcastChannel ? new BroadcastChannel('oturum') : null;
        if (kanal) {
            kanal.onmessage = function () {
                // 1 sn bekle: kapanan sekmenin "ayrıldı" bildirimi önce sunucuya ulaşsın
                var dene = function (kez) {
                    if (istekte && kez < 6) { setTimeout(function () { dene(kez + 1); }, 500); return; }
                    nabizGonder('gorunur');
                };
                setTimeout(function () { dene(0); }, 1000);
            };
        }

        // Sayfa kapanıyor veya başka adrese geçiliyor: sunucuya bildir
        // (sendBeacon: sayfa kapanırken bile isteğin gitmesini garanti eder)
        window.addEventListener('pagehide', function () {
            if (kapandi) return;                // Oturum zaten kapandı
            var veri = new FormData();
            veri.append('csrf', csrfAnahtari);
            veri.append('islem', 'ayrildi');
            veri.append('sayfa', sayfaNo);
            navigator.sendBeacon(nabizAdresi, veri);
            if (kanal) kanal.postMessage('ayrildi');   // Diğer açık sekmelere haber ver
        });
    }
})();
