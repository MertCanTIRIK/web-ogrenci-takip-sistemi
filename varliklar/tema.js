/* =====================================================================
   TEMA ÖN YÜKLEYİCİ
   Bu dosya <head> içinde, sayfa ÇİZİLMEDEN ÖNCE çalışır.
   Sunucu açık/koyu modu biliyorsa zaten <html data-mod="..."> yazmıştır.
   Bilmiyorsa (kişi hiç seçim yapmadıysa) burada cihazın ayarına bakılır.
   Böylece sayfa açılırken bir anlığına beyaz görünme (parlama) olmaz.
   ===================================================================== */
(function () {
    var kok = document.documentElement;                 // <html> etiketi
    if (!kok.getAttribute('data-mod')) {
        // Cihaz (telefon/bilgisayar) gece modundaysa koyu, değilse açık
        var koyuMu = window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches;
        kok.setAttribute('data-mod', koyuMu ? 'koyu' : 'acik');
    }
})();
