@echo off
setlocal
cd /d "%~dp0"

set "INSTALL_DIR=%LOCALAPPDATA%\LuxeShopZKTecoBridge"
set "REG_KEY=HKCU\Software\Microsoft\Windows\CurrentVersion\Run"

echo Installing LuxeShop ZKTeco Fingerprint Bridge (silent background auto-start)...

taskkill /F /IM LuxeShopZKTecoBridge.exe >nul 2>&1

if not exist "%INSTALL_DIR%\x64" mkdir "%INSTALL_DIR%\x64"
if not exist "%INSTALL_DIR%\x86" mkdir "%INSTALL_DIR%\x86"

xcopy /Y /Q "%~dp0x64\*" "%INSTALL_DIR%\x64\" >nul
xcopy /Y /Q "%~dp0x86\*" "%INSTALL_DIR%\x86\" >nul
copy /Y "%~dp0Uninstall-AutoStart.bat" "%INSTALL_DIR%\" >nul 2>&1

set "TARGET_EXE=%INSTALL_DIR%\x64\LuxeShopZKTecoBridge.exe"
if exist "%WINDIR%\System32\libzkfp.dll" (
    set "TARGET_EXE=%INSTALL_DIR%\x64\LuxeShopZKTecoBridge.exe"
) else if exist "%WINDIR%\SysWOW64\libzkfp.dll" (
    set "TARGET_EXE=%INSTALL_DIR%\x86\LuxeShopZKTecoBridge.exe"
) else (
    echo.
    echo [NOTE] Native ZKTeco driver ^(libzkfp.dll^) was not detected yet.
    echo Make sure you also run ZKTeco's free setup.exe USB driver installer on this PC.
    echo.
)

reg add "%REG_KEY%" /v "LuxeShopZKTecoBridge" /t REG_SZ /d "\"%TARGET_EXE%\"" /f >nul
schtasks /Create /TN "LuxeShopZKTecoBridge" /TR "\"%TARGET_EXE%\"" /SC MINUTE /MO 1 /F >nul 2>&1

start "" "%TARGET_EXE%"

echo.
echo [SUCCESS] LuxeShop ZKTeco Bridge is installed with 1-minute watchdog auto-recovery on http://127.0.0.1:8081!
echo It runs silently in the background on every boot and restarts automatically if ever stopped.
echo Log file: %INSTALL_DIR%\bridge.log
echo.
pause
