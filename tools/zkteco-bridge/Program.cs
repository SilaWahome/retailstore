using System;
using System.Diagnostics;
using System.Drawing;
using System.Drawing.Imaging;
using System.IO;
using System.Net;
using System.Reflection;
using System.Runtime.InteropServices;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;
using libzkfpcsharp;

namespace LuxeShopZKTecoBridge
{
    internal static class Program
    {
        private const string BridgeVersion = "2.0.0";
        private static readonly object SdkLock = new object();
        private static readonly object LogLock = new object();
        private static string LogFilePath;
        private static bool SdkInitialized;
        private static DateTime LastReinitUtc = DateTime.MinValue;

        [StructLayout(LayoutKind.Sequential, Pack = 1)]
        private struct BitmapFileHeader
        {
            public ushort bfType;
            public int bfSize;
            public ushort bfReserved1;
            public ushort bfReserved2;
            public int bfOffBits;
        }

        [StructLayout(LayoutKind.Sequential, Pack = 1)]
        private struct BitmapInfoHeader
        {
            public int biSize;
            public int biWidth;
            public int biHeight;
            public ushort biPlanes;
            public ushort biBitCount;
            public int biCompression;
            public int biSizeImage;
            public int biXPelsPerMeter;
            public int biYPelsPerMeter;
            public int biClrUsed;
            public int biClrImportant;
        }

        public static int Main(string[] args)
        {
            InitLogging();
            AppDomain.CurrentDomain.UnhandledException += delegate(object sender, UnhandledExceptionEventArgs e)
            {
                Log("Unhandled exception: " + e.ExceptionObject);
            };

            int port = ResolvePort(args);
            bool isWorker = HasFlag(args, "--worker");

            if (isWorker)
            {
                return RunWorker(port);
            }

            return RunSupervisor(port);
        }

        private static int RunSupervisor(int port)
        {
            bool createdNew;
            Mutex supervisorMutex = new Mutex(true, string.Format("Local\\LuxeShopZKTecoBridge_Supervisor_{0}", port), out createdNew);
            if (!createdNew)
            {
                Log(string.Format("Supervisor already running on port {0}; exiting duplicate instance.", port));
                supervisorMutex.Close();
                return 0;
            }

            Log(string.Format("Bridge supervisor v{0} started on port {1}.", BridgeVersion, port));
            int consecutiveFastExits = 0;

            try
            {
                string exePath = Assembly.GetExecutingAssembly().Location;

                while (true)
                {
                    DateTime startedUtc = DateTime.UtcNow;
                    Process worker = null;

                    try
                    {
                        ProcessStartInfo psi = new ProcessStartInfo();
                        psi.FileName = exePath;
                        psi.Arguments = string.Format("--worker --port {0}", port);
                        psi.WorkingDirectory = Path.GetDirectoryName(exePath) ?? Environment.CurrentDirectory;
                        psi.UseShellExecute = false;
                        psi.CreateNoWindow = true;
                        psi.WindowStyle = ProcessWindowStyle.Hidden;

                        worker = Process.Start(psi);
                        if (worker == null)
                        {
                            Log("Supervisor failed to spawn worker process.");
                            consecutiveFastExits++;
                        }
                        else
                        {
                            Log(string.Format("Supervisor started worker PID {0} on port {1}.", worker.Id, port));
                            worker.WaitForExit();
                            int exitCode = worker.ExitCode;
                            double uptimeSec = (DateTime.UtcNow - startedUtc).TotalSeconds;
                            Log(string.Format("Worker PID {0} exited with code {1} after {2:F1}s.", worker.Id, exitCode, uptimeSec));

                            if (uptimeSec < 10.0)
                            {
                                consecutiveFastExits++;
                            }
                            else
                            {
                                consecutiveFastExits = 0;
                            }
                        }
                    }
                    catch (Exception ex)
                    {
                        Log("Supervisor error: " + ex.Message);
                        consecutiveFastExits++;
                    }
                    finally
                    {
                        if (worker != null)
                        {
                            try { worker.Dispose(); } catch { }
                        }
                    }

                    int delayMs = consecutiveFastExits >= 3 ? 5000 : 1500;
                    Thread.Sleep(delayMs);
                }
            }
            finally
            {
                try { supervisorMutex.ReleaseMutex(); } catch { }
                supervisorMutex.Close();
            }
        }

        private static int RunWorker(int port)
        {
            Mutex workerMutex = null;
            bool createdNew = false;

            for (int attempt = 0; attempt < 5; attempt++)
            {
                workerMutex = new Mutex(true, string.Format("Local\\LuxeShopZKTecoBridge_Worker_{0}", port), out createdNew);
                if (createdNew)
                {
                    break;
                }
                workerMutex.Close();
                workerMutex = null;
                Thread.Sleep(400);
            }

            if (!createdNew)
            {
                Log(string.Format("Worker already running on port {0}; exiting duplicate worker.", port));
                return 0;
            }

            try
            {
                string prefix = string.Format("http://127.0.0.1:{0}/", port);

                while (true)
                {
                    HttpListener listener = new HttpListener();
                    listener.Prefixes.Add(prefix);

                    try
                    {
                        listener.Start();
                        Log("LuxeShop ZKTeco Worker v" + BridgeVersion + " listening on " + prefix);

                        while (listener.IsListening)
                        {
                            HttpListenerContext ctx;
                            try
                            {
                                ctx = listener.GetContext();
                            }
                            catch (HttpListenerException ex)
                            {
                                Log("HttpListener accept interrupted: " + ex.Message);
                                break;
                            }
                            catch (ObjectDisposedException)
                            {
                                break;
                            }

                            ThreadPool.QueueUserWorkItem(delegate(object state)
                            {
                                try
                                {
                                    HandleRequest((HttpListenerContext)state);
                                }
                                catch (Exception ex)
                                {
                                    Log("Worker thread guard: " + ex);
                                }
                            }, ctx);
                        }
                    }
                    catch (Exception ex)
                    {
                        Log("Listener error on " + prefix + ": " + ex.Message);
                    }
                    finally
                    {
                        try { listener.Close(); } catch { }
                    }

                    Thread.Sleep(2000);
                }
            }
            finally
            {
                ResetSdk();
                if (workerMutex != null)
                {
                    try { workerMutex.ReleaseMutex(); } catch { }
                    workerMutex.Close();
                }
            }
        }

        private static void InitLogging()
        {
            try
            {
                string dir = Path.Combine(
                    Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData),
                    "LuxeShopZKTecoBridge"
                );
                Directory.CreateDirectory(dir);
                string path = Path.Combine(dir, "bridge.log");
                FileInfo fi = new FileInfo(path);
                if (fi.Exists && fi.Length > 1048576L)
                {
                    string oldPath = Path.Combine(dir, "bridge.log.old");
                    try
                    {
                        if (File.Exists(oldPath)) File.Delete(oldPath);
                        File.Move(path, oldPath);
                    }
                    catch
                    {
                    }
                }
                LogFilePath = path;
            }
            catch
            {
                LogFilePath = null;
            }
        }

        private static void Log(string message)
        {
            if (string.IsNullOrEmpty(LogFilePath)) return;
            try
            {
                lock (LogLock)
                {
                    File.AppendAllText(
                        LogFilePath,
                        string.Format("[{0:yyyy-MM-dd HH:mm:ss}] {1}{2}", DateTime.Now, message, Environment.NewLine)
                    );
                }
            }
            catch
            {
            }
        }

        private static bool HasFlag(string[] args, string flag)
        {
            for (int i = 0; i < args.Length; i++)
            {
                if (string.Equals(args[i], flag, StringComparison.OrdinalIgnoreCase))
                {
                    return true;
                }
            }
            return false;
        }

        private static int ResolvePort(string[] args)
        {
            int port = 8081;
            string envPort = Environment.GetEnvironmentVariable("ZK_BRIDGE_PORT");
            int parsed;
            if (!string.IsNullOrEmpty(envPort) && int.TryParse(envPort, out parsed) && parsed >= 1024 && parsed <= 65535)
            {
                port = parsed;
            }

            for (int i = 0; i < args.Length; i++)
            {
                if (args[i] == "--port" && i + 1 < args.Length && int.TryParse(args[i + 1], out parsed) && parsed >= 1024 && parsed <= 65535)
                {
                    port = parsed;
                }
                else if (args[i].StartsWith("--port=") && int.TryParse(args[i].Substring(7), out parsed) && parsed >= 1024 && parsed <= 65535)
                {
                    port = parsed;
                }
            }

            return port;
        }

        private static void HandleRequest(HttpListenerContext ctx)
        {
            HttpListenerRequest req = ctx.Request;
            HttpListenerResponse res = ctx.Response;

            try
            {
                ApplyCorsHeaders(res);

                if (string.Equals(req.HttpMethod, "OPTIONS", StringComparison.OrdinalIgnoreCase))
                {
                    res.StatusCode = 204;
                    try { res.Close(); } catch { }
                    return;
                }

                string path = (req.Url != null ? req.Url.AbsolutePath : "/").TrimEnd('/').ToLowerInvariant();
                if (path == "/health" || path == "/ping")
                {
                    string healthJson = string.Format(
                        "{{\"ret\":0,\"status\":\"ready\",\"bridge\":\"LuxeShopZKTecoBridge\",\"version\":\"{0}\",\"message\":\"LuxeShop ZKTeco Bridge is online.\"}}",
                        BridgeVersion
                    );
                    WriteJson(res, 200, healthJson);
                    return;
                }

                if (path == "" || path == "/info")
                {
                    HandleInfo(res);
                    return;
                }

                if (path == "/capture")
                {
                    HandleCapture(req, res);
                    return;
                }

                WriteJson(res, 404, "{\"ret\":-1,\"message\":\"Endpoint not found. Use /health, /info or /capture.\"}");
            }
            catch (Exception ex)
            {
                Log("Unhandled request error: " + ex.Message);
                WriteJson(res, 500, BuildErrorJson(-1, "Bridge error: " + ex.Message));
            }
        }

        private static void ApplyCorsHeaders(HttpListenerResponse res)
        {
            res.Headers["Access-Control-Allow-Origin"] = "*";
            res.Headers["Access-Control-Allow-Methods"] = "GET, POST, OPTIONS";
            res.Headers["Access-Control-Allow-Headers"] = "Content-Type, Accept";
            res.Headers["Access-Control-Allow-Private-Network"] = "true";
            res.Headers["Cache-Control"] = "no-store";
        }

        private static int EnsureSdkInitialized()
        {
            if (SdkInitialized)
            {
                return zkfperrdef.ZKFP_ERR_OK;
            }

            int initRet = zkfp2.Init();
            if (initRet == zkfperrdef.ZKFP_ERR_OK)
            {
                SdkInitialized = true;
                LastReinitUtc = DateTime.UtcNow;
            }
            return initRet;
        }

        private static void ResetSdk()
        {
            lock (SdkLock)
            {
                if (SdkInitialized)
                {
                    try { zkfp2.Terminate(); } catch { }
                    SdkInitialized = false;
                }
            }
        }

        private static void HandleInfo(HttpListenerResponse res)
        {
            lock (SdkLock)
            {
                try
                {
                    int initRet = EnsureSdkInitialized();
                    if (initRet != zkfperrdef.ZKFP_ERR_OK)
                    {
                        ResetSdk();
                        WriteJson(
                            res,
                            503,
                            BuildErrorJson(
                                initRet,
                                string.Format("ZKTeco SDK Init failed (code {0}). Check USB connection and ZKFinger drivers.", initRet)
                            )
                        );
                        return;
                    }

                    int count = zkfp2.GetDeviceCount();
                    if (count <= 0 && (DateTime.UtcNow - LastReinitUtc).TotalSeconds >= 10.0)
                    {
                        ResetSdk();
                        initRet = EnsureSdkInitialized();
                        if (initRet == zkfperrdef.ZKFP_ERR_OK)
                        {
                            count = zkfp2.GetDeviceCount();
                        }
                    }

                    string json = string.Format(
                        "{{\"ret\":0,\"status\":\"ready\",\"device_count\":{0},\"bridge\":\"LuxeShopZKTecoBridge\",\"version\":\"{1}\",\"message\":\"{2}\"}}",
                        count,
                        BridgeVersion,
                        EscapeJson(count > 0
                            ? string.Format("ZKTeco Free Bridge ready ({0} reader(s) connected)", count)
                            : "LuxeShop ZKTeco Bridge is running, but no ZKTeco USB scanner is plugged in.")
                    );
                    WriteJson(res, 200, json);
                }
                catch (DllNotFoundException)
                {
                    ResetSdk();
                    WriteJson(
                        res,
                        503,
                        BuildErrorJson(
                            -100,
                            "Native ZKTeco driver (libzkfp.dll) is missing on this PC. Run setup.exe from ZKFinger Standard SDK 5.3.0.33 first."
                        )
                    );
                }
                catch (BadImageFormatException)
                {
                    ResetSdk();
                    WriteJson(
                        res,
                        503,
                        BuildErrorJson(
                            -101,
                            "32-bit/64-bit ZKTeco driver mismatch. Launch via Install-AutoStart.bat or Start-ZKTeco-Bridge.bat to match your installed libzkfp.dll."
                        )
                    );
                }
                catch (Exception ex)
                {
                    Log("HandleInfo error: " + ex.Message);
                    ResetSdk();
                    WriteJson(res, 503, BuildErrorJson(-102, "ZKTeco scanner check error: " + ex.Message));
                }
            }
        }

        private static void HandleCapture(HttpListenerRequest req, HttpListenerResponse res)
        {
            int timeoutMs = ParseTimeoutMs(req);

            lock (SdkLock)
            {
                IntPtr devHandle = IntPtr.Zero;

                try
                {
                    int initRet = EnsureSdkInitialized();
                    if (initRet != zkfperrdef.ZKFP_ERR_OK)
                    {
                        ResetSdk();
                        WriteJson(res, 503, BuildErrorJson(initRet, "ZKTeco SDK Init failed (code " + initRet + ")."));
                        return;
                    }

                    int deviceCount = zkfp2.GetDeviceCount();
                    if (deviceCount <= 0)
                    {
                        ResetSdk();
                        initRet = EnsureSdkInitialized();
                        if (initRet == zkfperrdef.ZKFP_ERR_OK)
                        {
                            deviceCount = zkfp2.GetDeviceCount();
                        }
                    }

                    if (deviceCount <= 0)
                    {
                        WriteJson(res, 404, BuildErrorJson(-2, "No ZKTeco USB fingerprint scanner detected. Plug in the reader and try again."));
                        return;
                    }

                    devHandle = zkfp2.OpenDevice(0);
                    if (devHandle == IntPtr.Zero)
                    {
                        ResetSdk();
                        initRet = EnsureSdkInitialized();
                        if (initRet == zkfperrdef.ZKFP_ERR_OK)
                        {
                            devHandle = zkfp2.OpenDevice(0);
                        }
                    }

                    if (devHandle == IntPtr.Zero)
                    {
                        WriteJson(res, 503, BuildErrorJson(-3, "Failed to open ZKTeco USB scanner (close any other fingerprint demo app using it)."));
                        return;
                    }

                    int width = 0;
                    int height = 0;
                    byte[] paramBuf = new byte[4];
                    int paramLen = 4;

                    zkfp2.GetParameters(devHandle, 1, paramBuf, ref paramLen);
                    zkfp2.ByteArray2Int(paramBuf, ref width);

                    paramLen = 4;
                    zkfp2.GetParameters(devHandle, 2, paramBuf, ref paramLen);
                    zkfp2.ByteArray2Int(paramBuf, ref height);

                    if (width <= 0 || height <= 0)
                    {
                        WriteJson(res, 500, BuildErrorJson(-4, "Scanner returned invalid sensor dimensions."));
                        return;
                    }

                    byte[] fpBuffer = new byte[width * height];
                    byte[] capTmp = new byte[2048];
                    int cbCapTmp = 2048;

                    DateTime deadline = DateTime.UtcNow.AddMilliseconds(timeoutMs);
                    bool captured = false;

                    while (DateTime.UtcNow < deadline)
                    {
                        cbCapTmp = 2048;
                        int capRet = zkfp2.AcquireFingerprint(devHandle, fpBuffer, capTmp, ref cbCapTmp);
                        if (capRet == zkfperrdef.ZKFP_ERR_OK)
                        {
                            captured = true;
                            break;
                        }
                        Thread.Sleep(150);
                    }

                    if (!captured)
                    {
                        WriteJson(res, 408, BuildErrorJson(-5, "ZKTeco scan timed out. Place your finger firmly on the sensor and try again."));
                        return;
                    }

                    string pngBase64 = EncodeGrayscaleToPngBase64(fpBuffer, width, height);
                    string json = string.Format(
                        "{{\"ret\":0,\"image_base64\":\"{0}\",\"format\":\"PNG\",\"width\":{1},\"height\":{2},\"bridge\":\"LuxeShopZKTecoBridge\",\"version\":\"{3}\"}}",
                        pngBase64,
                        width,
                        height,
                        BridgeVersion
                    );
                    WriteJson(res, 200, json);
                }
                catch (DllNotFoundException)
                {
                    ResetSdk();
                    WriteJson(
                        res,
                        503,
                        BuildErrorJson(
                            -100,
                            "Native ZKTeco driver (libzkfp.dll) is missing on this PC. Run setup.exe from ZKFinger Standard SDK 5.3.0.33 first."
                        )
                    );
                }
                catch (BadImageFormatException)
                {
                    ResetSdk();
                    WriteJson(
                        res,
                        503,
                        BuildErrorJson(
                            -101,
                            "32-bit/64-bit ZKTeco driver mismatch. Launch via Install-AutoStart.bat or Start-ZKTeco-Bridge.bat to match your installed libzkfp.dll."
                        )
                    );
                }
                catch (Exception ex)
                {
                    Log("HandleCapture error: " + ex.Message);
                    ResetSdk();
                    WriteJson(res, 500, BuildErrorJson(-103, "Fingerprint capture error: " + ex.Message));
                }
                finally
                {
                    if (devHandle != IntPtr.Zero)
                    {
                        try { zkfp2.CloseDevice(devHandle); } catch { }
                    }
                }
            }
        }

        private static int ParseTimeoutMs(HttpListenerRequest req)
        {
            int timeoutMs = 15000;
            int parsed;

            string queryTimeout = req.QueryString["timeout"];
            if (!string.IsNullOrEmpty(queryTimeout) && int.TryParse(queryTimeout, out parsed))
            {
                timeoutMs = parsed;
            }
            else if (req.HasEntityBody)
            {
                using (StreamReader reader = new StreamReader(req.InputStream, req.ContentEncoding ?? Encoding.UTF8))
                {
                    string body = reader.ReadToEnd();
                    Match m = Regex.Match(body, "\"Timeout\"\\s*:\\s*(\\d+)", RegexOptions.IgnoreCase);
                    if (m.Success && int.TryParse(m.Groups[1].Value, out parsed))
                    {
                        timeoutMs = parsed;
                    }
                }
            }

            if (timeoutMs < 3000) timeoutMs = 3000;
            if (timeoutMs > 30000) timeoutMs = 30000;
            return timeoutMs;
        }

        private static string EncodeGrayscaleToPngBase64(byte[] buffer, int width, int height)
        {
            using (MemoryStream bmpStream = new MemoryStream())
            {
                WriteGrayscaleBmpToStream(buffer, width, height, bmpStream);
                bmpStream.Position = 0;

                using (Bitmap bmp = new Bitmap(bmpStream))
                using (MemoryStream pngStream = new MemoryStream())
                {
                    bmp.Save(pngStream, ImageFormat.Png);
                    return Convert.ToBase64String(pngStream.ToArray());
                }
            }
        }

        private static void WriteGrayscaleBmpToStream(byte[] buffer, int width, int height, Stream output)
        {
            const ushort bitCount = 8;
            const int colorEntries = 256;
            int paddedWidth = ((width + 3) / 4) * 4;

            BitmapInfoHeader info = new BitmapInfoHeader();
            info.biSize = Marshal.SizeOf(typeof(BitmapInfoHeader));
            info.biWidth = width;
            info.biHeight = height;
            info.biPlanes = 1;
            info.biBitCount = bitCount;
            info.biCompression = 0;
            info.biSizeImage = 0;
            info.biXPelsPerMeter = 0;
            info.biYPelsPerMeter = 0;
            info.biClrUsed = colorEntries;
            info.biClrImportant = colorEntries;

            BitmapFileHeader header = new BitmapFileHeader();
            header.bfType = 0x4D42;
            header.bfOffBits = 14 + info.biSize + (colorEntries * 4);
            header.bfSize = header.bfOffBits + (paddedWidth * height);
            header.bfReserved1 = 0;
            header.bfReserved2 = 0;

            byte[] headerBytes = StructToBytes(header);
            byte[] infoBytes = StructToBytes(info);
            output.Write(headerBytes, 0, headerBytes.Length);
            output.Write(infoBytes, 0, infoBytes.Length);

            for (int c = 0; c < colorEntries; c++)
            {
                output.WriteByte((byte)c);
                output.WriteByte((byte)c);
                output.WriteByte((byte)c);
                output.WriteByte(0);
            }

            // Flip bottom-to-top to match standard upright fingerprint orientation
            byte[] pad = new byte[Math.Max(0, paddedWidth - width)];
            for (int row = height - 1; row >= 0; row--)
            {
                output.Write(buffer, row * width, width);
                if (pad.Length > 0)
                {
                    output.Write(pad, 0, pad.Length);
                }
            }
        }

        private static byte[] StructToBytes(object obj)
        {
            int size = Marshal.SizeOf(obj);
            byte[] bytes = new byte[size];
            IntPtr ptr = Marshal.AllocHGlobal(size);
            try
            {
                Marshal.StructureToPtr(obj, ptr, false);
                Marshal.Copy(ptr, bytes, 0, size);
                return bytes;
            }
            finally
            {
                Marshal.FreeHGlobal(ptr);
            }
        }

        private static string BuildErrorJson(int code, string message)
        {
            return string.Format("{{\"ret\":{0},\"message\":\"{1}\"}}", code, EscapeJson(message));
        }

        private static string EscapeJson(string text)
        {
            if (text == null) return "";
            return text
                .Replace("\\", "\\\\")
                .Replace("\"", "\\\"")
                .Replace("\r", "\\r")
                .Replace("\n", "\\n");
        }

        private static void WriteJson(HttpListenerResponse res, int statusCode, string json)
        {
            try
            {
                byte[] bytes = Encoding.UTF8.GetBytes(json);
                res.StatusCode = statusCode;
                res.ContentType = "application/json; charset=utf-8";
                res.ContentLength64 = bytes.Length;
                res.OutputStream.Write(bytes, 0, bytes.Length);
            }
            catch (Exception ex)
            {
                Log("Response write skipped: " + ex.Message);
            }
            finally
            {
                try { res.Close(); } catch { }
            }
        }
    }
}
