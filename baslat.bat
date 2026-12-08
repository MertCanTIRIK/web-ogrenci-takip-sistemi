@echo off
rem =====================================================================
rem  OGRENCI TAKIP SISTEMI - BASLAT (sadece kendi bilgisayarimizda)
rem  Cift tiklayin: MySQL acik mi kontrol eder, sunucuyu baslatir,
rem  tarayicida http://localhost:8000 adresini acar.
rem  Kapatmak icin bu siyah pencereyi kapatin (veya Ctrl+C).
rem  Yayindaki hostingde bu dosya KULLANILMAZ (oraya yuklemeyin).
rem =====================================================================
chcp 65001 >nul
title Ogrenci Takip Sistemi
cd /d "%~dp0"

rem PHP var mi?
if not exist "C:\xampp\php\php.exe" (
    echo [HATA] C:\xampp\php\php.exe bulunamadi. XAMPP kurulu mu?
    pause
    exit /b
)

rem MySQL acik mi? (3306 portu dinleniyor mu)
netstat -an | find ":3306" | find "LISTENING" >nul
if errorlevel 1 (
    echo [UYARI] MySQL kapali!
    echo XAMPP Control Panel'i acip MySQL satirindaki Start'a basin,
    echo sonra bu dosyayi tekrar calistirin.
    pause
    exit /b
)

rem 8000 portu baska bir sunucu tarafindan kullaniliyor mu?
netstat -an | find "127.0.0.1:8000" | find "LISTENING" >nul
if not errorlevel 1 goto zaten_acik
netstat -an | find "0.0.0.0:8000" | find "LISTENING" >nul
if not errorlevel 1 goto zaten_acik

echo Sunucu baslatiliyor... Tarayici birazdan acilacak.
echo Kapatmak icin bu pencereyi kapatin.
echo.
rem Sunucu hazir olsun diye 2 saniye sonra tarayiciyi ac
start "" /b cmd /c "timeout /t 2 /nobreak >nul & start "" http://localhost:8000"
"C:\xampp\php\php.exe" -S 127.0.0.1:8000 yonlendirici.php
exit /b

:zaten_acik
echo Sunucu zaten calisiyor, tarayici aciliyor.
start "" http://localhost:8000
timeout /t 3 >nul
