LuxeShop Free ZKTeco Fingerprint Bridge (100% Free — Silent Background Auto-Start)
====================================================================================

Supported Readers:
- ZKTeco ZK4500, ZK7500, ZK8500, ZK9500, SLK20R, Live20R USB readers

One-Time Setup on Each Windows POS PC:
1. Run ZKTeco's free setup.exe USB driver installer (from ZKFinger Standard SDK 5.3.0.33).
2. Plug in your ZKTeco USB fingerprint scanner.
3. Unzip this folder and double-click Install-AutoStart.bat ONCE.
   -> It installs into %LOCALAPPDATA%\LuxeShopZKTecoBridge, starts silently in the
      background (no black console window), and auto-starts on every Windows boot!

Troubleshooting / Logs:
- Bridge log: %LOCALAPPDATA%\LuxeShopZKTecoBridge\bridge.log
- Health check URL: http://127.0.0.1:8081/info
- To remove later: double-click Uninstall-AutoStart.bat.

Inside LuxeShop Web App:
- On Biometrics & QR Attendance: choose "ZKTeco USB Scanner (Free LuxeShop Bridge / ZKBioOnline)"
  and click "Test Scanner".
- On the Login screen: choose "Scanner: ZKTeco USB (ZK4500 / ZK9500 / SLK20R)" above the
  fingerprint buttons to Sign In or Check In/Out.
