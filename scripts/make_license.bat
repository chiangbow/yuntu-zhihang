@echo off
setlocal enableextensions

rem ============================================================
rem  License token generator (open-source tool, run on the SIGNER side)
rem  Requires PHP in PATH, or pin PHP below to your php.exe path.
rem
rem  Usage:
rem    make_license.bat 2028-06-30 [site_code]
rem    make_license.bat            (interactive date; site defaults to www.example.com)
rem
rem  Private key is read from .\license_private.pem (current dir)
rem  or the scripts\ folder. Generate it first with license_genkey.php.
rem ============================================================

rem ---- Optionally pin PHP, e.g. set "PHP=C:\php\php.exe" ----
if not defined PHP set "PHP=php"

set "SCRIPT=%~dp0license_sign.php"

if "%~1"=="" (
  set /p "EXPIRE=Enter expire date (YYYY-MM-DD), blank to cancel: "
) else (
  set "EXPIRE=%~1"
)
if "%EXPIRE%"=="" (
  echo No date entered. Cancelled.
  pause
  exit /b 1
)

set "SITE=%~2"
if "%SITE%"=="" set "SITE=www.example.com"

set "OUTFILE=%~dp0license_%SITE%_%EXPIRE%.json"

echo Signing license for site=%SITE% expire=%EXPIRE% ...
"%PHP%" "%SCRIPT%" "%EXPIRE%" "%SITE%" --out="%OUTFILE%"
if errorlevel 1 (
  echo.
  echo Signing failed. Check the error above.
  pause
  exit /b 1
)

echo.
echo === Token saved to: %OUTFILE% ===
type "%OUTFILE%"
echo.
echo JSON copied to clipboard. Paste it into admin "License" page.
type "%OUTFILE%" | clip
pause
endlocal
