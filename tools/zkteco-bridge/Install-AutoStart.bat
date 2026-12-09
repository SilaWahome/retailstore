@echo off
setlocal
cd /d "%~dp0"

set "INSTALL_DIR=%LOCALAPPDATA%\LuxeShopZKTecoBridge"
set "REG_KEY=HKCU\Software\Microsoft\Windows\CurrentVersion\Run"

echo Installing LuxeShop ZKTeco Fingerprint Bridge v2.0 (supervisor + battery-safe watchdog)...

taskkill /F /IM LuxeShopZKTecoBridge.exe >nul 2>&1
timeout /t 1 /nobreak >nul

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

powershell -NoProfile -ExecutionPolicy Bypass -Command "$exe = '%TARGET_EXE%'; $act = New-ScheduledTaskAction -Execute $exe -WorkingDirectory (Split-Path $exe); $t1 = New-ScheduledTaskTrigger -AtLogOn; $t2 = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 1); $cfg = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -StartWhenAvailable -ExecutionTimeLimit ([TimeSpan]::Zero) -MultipleInstances IgnoreNew; Register-ScheduledTask -TaskName 'LuxeShopZKTecoBridge' -Action $act -Trigger @($t1, $t2) -Settings $cfg -Force | Out-Null" >nul 2>&1
if errorlevel 1 (
    schtasks /Create /TN "LuxeShopZKTecoBridge" /TR "\"%TARGET_EXE%\"" /SC MINUTE /MO 1 /F >nul 2>&1
)

start "" "%TARGET_EXE%"
timeout /t 2 /nobreak >nul

echo.
powershell -NoProfile -ExecutionPolicy Bypass -Command "try { $r = Invoke-RestMethod -Uri 'http://127.0.0.1:8081/health' -TimeoutSec 3; Write-Host '[SUCCESS]' $r.message '(v' $r.version ')' } catch { Write-Host '[WARN] Bridge started; check log if /health did not answer yet.' }"
echo Installed at: %TARGET_EXE%
echo Built-in Supervisor + battery-safe 1-minute Task Scheduler watchdog active.
echo Log file: %INSTALL_DIR%\bridge.log
echo.
pause
