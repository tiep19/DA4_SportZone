@echo off
chcp 65001 >nul
REM Cài database SPORTZONE bằng PHP của XAMPP (đổi đường dẫn nếu bạn cài XAMPP ở nơi khác)
set PHP=C:\xampp83\php\php.exe
cd /d "%~dp0"
if not exist .env copy .env.example .env
"%PHP%" tools\check_env.php
echo.
echo Nhấn phím bất kỳ để cài database (dữ liệu cũ nếu có sẽ bị XÓA)...
pause >nul
"%PHP%" database\install.php --fresh
pause
