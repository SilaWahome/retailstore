@echo off
setlocal

echo Removing LuxeShop ZKTeco Fingerprint Bridge auto-start...

taskkill /F /IM LuxeShopZKTecoBridge.exe >nul 2>&1
reg delete "HKCU\Software\Microsoft\Windows\CurrentVersion\Run" /v "LuxeShopZKTecoBridge" /f >nul 2>&1
powershell -NoProfile -ExecutionPolicy Bypass -Command "Unregister-ScheduledTask -TaskName 'LuxeShopZKTecoBridge' -Confirm:$false -ErrorAction SilentlyContinue" >nul 2>&1
schtasks /Delete /TN "LuxeShopZKTecoBridge" /F >nul 2>&1

if exist "%LOCALAPPDATA%\LuxeShopZKTecoBridge" (
    rmdir /S /Q "%LOCALAPPDATA%\LuxeShopZKTecoBridge" >nul 2>&1
)

echo.
echo [DONE] LuxeShop ZKTeco Bridge has been stopped and removed from Windows startup.
echo.
pause
