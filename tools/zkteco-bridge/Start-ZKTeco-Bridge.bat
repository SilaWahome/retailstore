@echo off
setlocal
cd /d "%~dp0"

if exist "%WINDIR%\System32\libzkfp.dll" (
    start "" "%~dp0x64\LuxeShopZKTecoBridge.exe"
    goto :done
)

if exist "%WINDIR%\SysWOW64\libzkfp.dll" (
    start "" "%~dp0x86\LuxeShopZKTecoBridge.exe"
    goto :done
)

start "" "%~dp0x64\LuxeShopZKTecoBridge.exe"

:done
echo LuxeShop ZKTeco Bridge started silently in background on http://127.0.0.1:8081.
echo (Tip: Run Install-AutoStart.bat once so it starts automatically every time Windows boots.)
timeout /t 3 >nul
