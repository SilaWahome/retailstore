LuxeShop Free ZKTeco Fingerprint Bridge v2.0 (Always-Online Supervisor + Watchdog)
====================================================================================

Supported Readers:
- ZKTeco ZK4500, ZK7500, ZK8500, ZK9500, SLK20R, Live20R USB readers

One-Time Setup on Each Windows POS PC:
1. Run ZKTeco's free setup.exe USB driver installer (from ZKFinger Standard SDK 5.3.0.33).
2. Plug in your ZKTeco USB fingerprint scanner.
3. Unzip this folder and double-click Install-AutoStart.bat ONCE.
   -> Installs into %LOCALAPPDATA%\LuxeShopZKTecoBridge, starts a resilient Supervisor
      + Worker pair silently in the background, auto-starts on login, and configures
      a battery-safe, unlimited-runtime 1-minute Task Scheduler watchdog.

Troubleshooting / Logs:
- Bridge log (auto-rotates at 1 MB): %LOCALAPPDATA%\LuxeShopZKTecoBridge\bridge.log
- Fast health endpoint: http://127.0.0.1:8081/health
- Scanner status URL:   http://127.0.0.1:8081/info
- To remove later: double-click Uninstall-AutoStart.bat.

Inside LuxeShop Web App:
- On Biometrics & QR Attendance: choose "ZKTeco USB Scanner (Free LuxeShop Bridge / ZKBioOnline)"
  and check the live Online indicator (or click "Test Scanner").
- On the Login screen: choose "Scanner: ZKTeco USB (ZK4500 / ZK9500 / SLK20R)" above the
  fingerprint buttons to Sign In or Check In/Out.
