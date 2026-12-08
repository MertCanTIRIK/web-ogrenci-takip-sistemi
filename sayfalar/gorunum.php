<?php

require __DIR__ . '/../cekirdek/baslat.php';

giris_gerekli();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
csrf_dogrula();

if (post('islem') === 'a') {
    if (!gorunum_ayarla((int) post('id'))) { http_response_code(403); exit('İşlem yapılamadı.'); }
    yonlendir('panel.php');
}

if (post('islem') === 'b' && gorunum_aktif()) {
    gorunum_sifirla();
    yonlendir('sayfalar/kurumlar.php');
}

yonlendir('panel.php');
