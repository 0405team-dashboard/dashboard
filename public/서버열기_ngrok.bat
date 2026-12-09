@echo off
rem Music dashboard public server with ngrok (fixed address) - keep these windows open
cd /d C:\xampp\htdocs\music-dashboard
start "PHP server - do not close" C:\xampp\php\php.exe -S 127.0.0.1:8080 -t "C:\xampp\htdocs\music-dashboard"
set "NG="
for %%p in (ngrok.exe) do if not "%%~$PATH:p"=="" set "NG=%%~$PATH:p"
if not defined NG if exist "%LOCALAPPDATA%\Microsoft\WinGet\Links\ngrok.exe" set "NG=%LOCALAPPDATA%\Microsoft\WinGet\Links\ngrok.exe"
if not defined NG if exist "C:\ngrok\ngrok.exe" set "NG=C:\ngrok\ngrok.exe"
echo NG=[%NG%] > _backup\ngrok_diag.txt
if not defined NG (echo ngrok not found & pause & exit /b)
if exist _backup\ngrok.log del _backup\ngrok.log
"%NG%" http 8080 --log "C:\xampp\htdocs\music-dashboard\_backup\ngrok.log" --log-format json
pause
