@echo off
rem ============================================================
rem  TavernAI - Windows one-click launcher
rem  Finds php, starts the PHP built-in server, opens install.php
rem  Usage: just double-click, or run  start.bat  from a terminal.
rem ============================================================
setlocal EnableExtensions

cd /d "%~dp0"

rem ---------- 1) locate php ----------
set "PHP="
where php >nul 2>nul && set "PHP=php"
if not defined PHP (
  for %%P in (
    "C:\xampp\php\php.exe"
    "C:\php\php.exe"
    "C:\Program Files\PHP\php.exe"
    "D:\php\php.exe"
    "D:\tools\php\php.exe"
    "%LocalAppData%\Programs\php\php.exe"
  ) do if not defined PHP if exist "%%~P" set "PHP=%%~P"
)
if not defined PHP (
  echo [TavernAI] ERROR: PHP not found in PATH or common locations.
  echo            Install PHP ^>= 8.0 (with pdo_mysql / curl / mbstring / openssl),
  echo            then make sure "php" is on your PATH, and run this again.
  pause
  exit /b 1
)

rem ---------- 2) ensure .env exists (copy from example if missing) ----------
if not exist ".env" (
  copy /Y ".env.example" ".env" >nul
  echo [TavernAI] Created .env from .env.example.
  echo            Default: 127.0.0.1:3306 / root / empty password.
  echo            If your MySQL differs, edit .env before continuing.
)

rem ---------- 3) read DB host/port for the browser hint ----------
set "PORT=8989"
set "DBPORT=3306"
for /f "usebackq tokens=1,2 delims==" %%a in (".env") do (
  if "%%a"=="DB_PORT" set "DBPORT=%%b"
)

echo.
echo [TavernAI] Using PHP   : %PHP%
echo [TavernAI] DB (from .env) : 127.0.0.1:%DBPORT%
echo [TavernAI] Starting built-in server on http://127.0.0.1:%PORT%
echo.
echo [TavernAI] Opening installer in your browser...
echo [TavernAI] (Press Ctrl+C in this window to stop the server.)
echo.

rem ---------- 4) launch browser + server ----------
start "" "http://127.0.0.1:%PORT%/install.php"
"%PHP%" -S 0.0.0.0:%PORT% -t .

endlocal
