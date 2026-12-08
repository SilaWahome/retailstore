@echo off
setlocal
cd /d "%~dp0"

echo Starting LuxeShop Free ZKTeco Fingerprint Bridge on http://127.0.0.1:8081 ...

if exist "%WINDIR%\System32\libzkfp.dll" (
    "%~dp0x64\LuxeShopZKTecoBridge.exe"
    goto :end
)

if exist "%WINDIR%\SysWOW64\libzkfp.dll" (
    "%~dp0x86\LuxeShopZKTecoBridge.exe"
    goto :end
)

echo.
echo [WARNING] Native ZKTeco driver (libzkfp.dll) was not found in System32 or SysWOW64.
echo Please install the free ZKTeco driver installer (setup.exe from ZKFinger Standard SDK) first.
echo Starting bridge anyway so you can verify /info status...
echo.
"%~dp0x64\LuxeShopZKTecoBridge.exe"

:end
pause
