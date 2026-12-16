@echo off
cd /d "%~dp0"
if not exist "C:\xampp\xampp-control.exe" (
  echo XAMPP tidak ditemukan di C:\xampp.
  pause
  exit /b 1
)
if not exist "C:\xampp\htdocs\MiawTip\public\index.html" (
  echo Folder proyek belum tersedia di C:\xampp\htdocs\MiawTip.
  echo Salin proyek atau buat junction folder sebelum menjalankan aplikasi.
  pause
  exit /b 1
)
start "" "C:\xampp\xampp-control.exe"
start "" "http://localhost/MiawTip/"
