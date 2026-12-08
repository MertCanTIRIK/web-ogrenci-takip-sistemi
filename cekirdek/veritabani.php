<?php
// =====================================================================
// VERİTABANI BAĞLANTISI
// PDO kullanıyoruz. Bütün sorgular "hazır sorgu" (prepared statement)
// ile çalışır: kullanıcının yazdığı veri SQL komutuna karışamaz,
// böylece SQL Injection saldırısı engellenir.
// =====================================================================

if (!defined('UYGULAMA')) { http_response_code(403); exit; }

/**
 * Veritabanı bağlantısını döndürür.
 * Bağlantı sadece BİR KEZ kurulur, sonraki çağrılarda aynısı kullanılır (hız için).
 */
function db(): PDO
{
    static $baglanti = null;            // static: fonksiyon bitse de değer hatırlanır

    if ($baglanti === null) {
        $a = ayar();                    // Ayarları al
        $dsn = "mysql:host={$a['db_sunucu']};dbname={$a['db_adi']};charset=utf8mb4";

        $baglanti = new PDO($dsn, $a['db_kullanici'], $a['db_sifre'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // Hata olursa sessiz kalma, hata fırlat
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // Sonuçlar ['ad' => 'Ali'] şeklinde gelsin
            PDO::ATTR_EMULATE_PREPARES   => false,                  // Gerçek hazır sorgu kullan (daha güvenli)
        ]);

        // Veritabanının saatini Türkiye saatine ayarla
        $baglanti->exec("SET time_zone = '+03:00'");

        // Katı mod: hostinglerdeki MySQL 8 ile AYNI kurallar. Hatalı sorgu ve geçersiz veri
        // sessizce kabul edilmez; böylece yayında çıkacak hatalar geliştirirken görülür.
        $baglanti->exec("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
    }
    return $baglanti;
}

/**
 * Sorgu çalıştırır. Değerler ? işaretlerinin yerine GÜVENLİ şekilde konur.
 * Örnek: sorgu("SELECT * FROM siniflar WHERE kurum_id = ?", [$kurumId]);
 */
function sorgu(string $sql, array $degerler = []): PDOStatement
{
    $ifade = db()->prepare($sql);
    $ifade->execute($degerler);
    return $ifade;
}

/** Tek bir satır getirir (bulamazsa null). */
function satir(string $sql, array $degerler = []): ?array
{
    $sonuc = sorgu($sql, $degerler)->fetch();
    return $sonuc === false ? null : $sonuc;
}

/** Birden fazla satır getirir (liste). */
function satirlar(string $sql, array $degerler = []): array
{
    return sorgu($sql, $degerler)->fetchAll();
}

/** Tek bir değer getirir. Örnek: kaç öğrenci var? */
function deger(string $sql, array $degerler = [])
{
    return sorgu($sql, $degerler)->fetchColumn();
}

/** Son eklenen kaydın numarasını (id) döndürür. */
function son_id(): int
{
    return (int) db()->lastInsertId();
}
