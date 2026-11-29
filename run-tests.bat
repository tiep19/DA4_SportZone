@echo off
chcp 65001 >nul
set PHP=C:\xampp83\php\php.exe
cd /d "%~dp0"
"%PHP%" tests\e2e.php http://localhost/sportzone
pause
