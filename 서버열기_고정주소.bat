@echo off
rem ==========================================================
rem  Music dashboard - FIXED public address (Tailscale Funnel)
rem  1) Start MySQL in the XAMPP control panel.
rem  2) Double-click this file.
rem  3) The fixed address https://....ts.net is shown below (it never changes).
rem  The PHP server window must stay open. Funnel keeps running in the background
rem  (even after reboot) until you run: tailscale funnel --https=443 off
rem  For the ngrok version use the other file (ngrok).
rem ==========================================================
cd /d C:\xampp\htdocs\music-dashboard
netstat -ano | findstr /R /C:"127.0.0.1:8080 .*LISTENING" >nul
if errorlevel 1 (
  start "PHP server - do not close" C:\xampp\php\php.exe -S 127.0.0.1:8080 -t "C:\xampp\htdocs\music-dashboard"
) else (
  echo PHP server is already running on 127.0.0.1:8080
)
set TS=tailscale
if exist "C:\Program Files\Tailscale\tailscale.exe" set TS="C:\Program Files\Tailscale\tailscale.exe"
set LOG=C:\xampp\htdocs\music-dashboard\_backup\funnel_log.txt
echo ==== %date% %time% ==== > "%LOG%"
%TS% funnel --bg 8080 >> "%LOG%" 2>&1
echo EXIT %errorlevel% >> "%LOG%"
%TS% funnel status >> "%LOG%" 2>&1
echo.
type "%LOG%"
echo.
echo  Fixed public address = the https://....ts.net line above
echo.
pause
