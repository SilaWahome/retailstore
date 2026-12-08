/**
 * ZKTeco Fingerprint Browser WebSDK Adapter (ZKBioOnline / ISSOnline / WebSocket / HTTP Bridges)
 * Supports USB readers including ZK4500, ZK7500, ZK8500, ZK9500, SLK20R, Live20R.
 */
(function (global) {
    'use strict';

    var ZKTecoSDK = {};

    var DEFAULT_HTTPS_CANDIDATES = [
        { mode: 'zkbioonline', baseUrl: 'https://127.0.0.1:2443/zkbioonline' },
        { mode: 'issonline', baseUrl: 'https://127.0.0.1:24308/ISSOnline' },
    ];

    var DEFAULT_HTTP_CANDIDATES = [
        { mode: 'zkbioonline', baseUrl: 'http://127.0.0.1:22001/zkbioonline' },
        { mode: 'issonline', baseUrl: 'http://127.0.0.1:24008/ISSOnline' },
    ];

    function stripTrailingSlash(url) {
        return String(url || '').trim().replace(/\/+$/, '');
    }

    ZKTecoSDK.normalizeBase64 = function (raw) {
        if (!raw || typeof raw !== 'string') return '';
        var clean = raw.indexOf(',') !== -1 ? raw.split(',')[1] : raw;
        clean = clean.replace(/\s+/g, '').replace(/-/g, '+').replace(/_/g, '/');
        var rem = clean.length % 4;
        if (rem > 0) {
            clean += new Array(5 - rem).join('=');
        }
        return clean;
    };

    ZKTecoSDK.detectMimeFromBase64 = function (b64, fallbackMime) {
        if (!b64) return fallbackMime || 'image/png';
        if (b64.indexOf('iVBOR') === 0) return 'image/png';
        if (b64.indexOf('Qk') === 0) return 'image/bmp';
        if (b64.indexOf('/9j/') === 0) return 'image/jpeg';
        if (b64.indexOf('UklGR') === 0) return 'image/webp';
        return fallbackMime || 'image/png';
    };

    ZKTecoSDK.extractImage = function (payload) {
        if (!payload) return null;

        if (typeof payload === 'string') {
            var trimmed = payload.trim();
            if (!trimmed) return null;
            if (trimmed.charAt(0) === '{') {
                try {
                    return ZKTecoSDK.extractImage(JSON.parse(trimmed));
                } catch (_ignored) {
                    return null;
                }
            }
            var plainB64 = ZKTecoSDK.normalizeBase64(trimmed);
            if (!plainB64) return null;
            var plainMime = ZKTecoSDK.detectMimeFromBase64(plainB64, 'image/png');
            return {
                base64: plainB64,
                mime: plainMime,
                dataUrl: 'data:' + plainMime + ';base64,' + plainB64,
            };
        }

        if (typeof payload !== 'object') return null;

        var dataNode = payload.data && typeof payload.data === 'object' ? payload.data : null;
        var candidates = [
            { val: dataNode && dataNode.png_base64, mime: 'image/png' },
            { val: dataNode && dataNode.bmp_base64, mime: 'image/bmp' },
            { val: dataNode && dataNode.jpg_base64, mime: 'image/jpeg' },
            { val: dataNode && dataNode.BMPBase64, mime: 'image/bmp' },
            { val: dataNode && dataNode.ImageBase64, mime: 'image/png' },
            { val: dataNode && dataNode.image_base64, mime: 'image/png' },
            { val: dataNode && dataNode.image, mime: 'image/png' },
            { val: dataNode && dataNode.fpImage, mime: 'image/bmp' },
            { val: payload.png_base64, mime: 'image/png' },
            { val: payload.bmp_base64, mime: 'image/bmp' },
            { val: payload.jpg_base64, mime: 'image/jpeg' },
            { val: payload.BMPBase64, mime: 'image/bmp' },
            { val: payload.ImageBase64, mime: 'image/png' },
            { val: payload.image_base64, mime: 'image/png' },
            { val: payload.base64, mime: 'image/png' },
            { val: payload.image, mime: 'image/png' },
        ];

        for (var i = 0; i < candidates.length; i++) {
            var c = candidates[i];
            if (typeof c.val === 'string' && c.val.trim().length > 24) {
                var b64 = ZKTecoSDK.normalizeBase64(c.val);
                var mime = ZKTecoSDK.detectMimeFromBase64(b64, c.mime);
                return {
                    base64: b64,
                    mime: mime,
                    dataUrl: 'data:' + mime + ';base64,' + b64,
                };
            }
        }

        return null;
    };

    function getCandidateList(customBaseUrl) {
        var custom = stripTrailingSlash(customBaseUrl);
        if (custom) {
            var isIss = /issonline/i.test(custom);
            return [{
                mode: isIss ? 'issonline' : 'zkbioonline',
                baseUrl: custom,
            }];
        }

        if (global.location && global.location.protocol === 'https:') {
            return DEFAULT_HTTPS_CANDIDATES.concat(DEFAULT_HTTP_CANDIDATES);
        }
        return DEFAULT_HTTP_CANDIDATES.concat(DEFAULT_HTTPS_CANDIDATES);
    }

    function getEndpointsForCandidate(candidate) {
        if (candidate.mode === 'issonline') {
            return {
                info: candidate.baseUrl + '/info',
                begin: candidate.baseUrl + '/beginCapture',
                image: candidate.baseUrl + '/getImage',
                cancel: candidate.baseUrl + '/cancelCapture',
            };
        }
        return {
            info: candidate.baseUrl + '/info',
            begin: candidate.baseUrl + '/fingerprint/beginCapture',
            image: candidate.baseUrl + '/fingerprint/getImage',
            cancel: candidate.baseUrl + '/fingerprint/cancelCapture',
        };
    }

    function fetchJsonWithTimeout(url, timeoutMs) {
        var controller = typeof AbortController === 'function' ? new AbortController() : null;
        var timer = controller ? setTimeout(function () { controller.abort(); }, timeoutMs || 2500) : null;

        return fetch(url, {
            method: 'GET',
            headers: { Accept: 'application/json' },
            signal: controller ? controller.signal : undefined,
        }).then(function (res) {
            if (timer) clearTimeout(timer);
            if (!res.ok) {
                throw new Error('HTTP ' + res.status);
            }
            return res.json();
        }, function (err) {
            if (timer) clearTimeout(timer);
            throw err;
        });
    }

    ZKTecoSDK.detectService = async function (customBaseUrl) {
        var custom = stripTrailingSlash(customBaseUrl);
        if (custom && (custom.indexOf('ws://') === 0 || custom.indexOf('wss://') === 0)) {
            return {
                ok: true,
                mode: 'websocket',
                baseUrl: custom,
                version: null,
                message: 'Configured WebSocket ZKTeco bridge: ' + custom,
            };
        }

        var candidates = getCandidateList(custom);
        for (var i = 0; i < candidates.length; i++) {
            var candidate = candidates[i];
            var ep = getEndpointsForCandidate(candidate);
            try {
                var info = await fetchJsonWithTimeout(ep.info + '?random=' + Date.now(), 2500);
                var ret = typeof info.ret !== 'undefined' ? Number(info.ret) : 0;
                if (ret === 0 || info.data || info.version) {
                    var version = (info.data && info.data.version) || info.version || candidate.mode.toUpperCase();
                    return {
                        ok: true,
                        mode: candidate.mode,
                        baseUrl: candidate.baseUrl,
                        version: version,
                        message: 'ZKTeco service ready (' + candidate.baseUrl + ')',
                    };
                }
            } catch (_ignored) {
                // Try next local ZKBioOnline / ISSOnline endpoint
            }
        }

        return {
            ok: false,
            mode: null,
            baseUrl: null,
            version: null,
            message: 'ZKTeco ZKBioOnline / ISSOnline service not detected on this PC. Start ZKBioOnline (port 22001/2443) or ISSOnline (port 24008/24308), or use the file upload fallback.',
        };
    };

    ZKTecoSDK.captureViaWebSocket = function (wsUrl, timeoutMs) {
        var url = stripTrailingSlash(wsUrl);
        if (!url) {
            return Promise.reject(new Error('Enter a ZKTeco WebSocket bridge URL (ws://127.0.0.1:8081/fingerprint).'));
        }

        return new Promise(function (resolve, reject) {
            var settled = false;
            var socket;
            var timer = setTimeout(function () {
                if (settled) return;
                settled = true;
                try { if (socket) socket.close(); } catch (_ignored) {}
                reject(new Error('ZKTeco WebSocket scan timed out (' + Math.round((timeoutMs || 15000) / 1000) + 's). Place finger firmly on the scanner.'));
            }, timeoutMs || 15000);

            function finish(fn, value) {
                if (settled) return;
                settled = true;
                clearTimeout(timer);
                try { if (socket) socket.close(); } catch (_ignored) {}
                fn(value);
            }

            try {
                socket = new WebSocket(url);
            } catch (e) {
                finish(reject, new Error('Failed to open WebSocket bridge: ' + (e && e.message ? e.message : e)));
                return;
            }

            socket.onopen = function () {
                try {
                    socket.send(JSON.stringify({ action: 'capture', type: 1 }));
                } catch (_ignored) {}
            };

            socket.onerror = function () {
                finish(reject, new Error('Cannot connect to ZKTeco WebSocket bridge at ' + url + '.'));
            };

            socket.onmessage = function (event) {
                var img = ZKTecoSDK.extractImage(event.data);
                if (img) {
                    finish(resolve, {
                        base64: img.base64,
                        mime: img.mime,
                        dataUrl: img.dataUrl,
                        source: 'zkteco_ws',
                    });
                }
            };

            socket.onclose = function () {
                if (!settled) {
                    finish(reject, new Error('ZKTeco WebSocket closed before a fingerprint sample was captured.'));
                }
            };
        });
    };

    function sleep(ms) {
        return new Promise(function (resolve) { setTimeout(resolve, ms); });
    }

    ZKTecoSDK.captureFingerprint = async function (options) {
        var opts = options || {};
        var timeoutMs = Number(opts.timeoutMs || 15000);
        var customBaseUrl = stripTrailingSlash(opts.baseUrl || '');

        if (customBaseUrl && (customBaseUrl.indexOf('ws://') === 0 || customBaseUrl.indexOf('wss://') === 0)) {
            return await ZKTecoSDK.captureViaWebSocket(customBaseUrl, timeoutMs);
        }

        if (customBaseUrl && /\/capture$/i.test(customBaseUrl)) {
            var directRes = await fetch(customBaseUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json' },
                body: JSON.stringify({ Timeout: timeoutMs, Quality: 50, ImageFormat: 'PNG' }),
            });
            if (!directRes.ok) {
                throw new Error('ZKTeco local bridge returned HTTP ' + directRes.status);
            }
            var directJson = await directRes.json();
            var directImg = ZKTecoSDK.extractImage(directJson);
            if (!directImg) {
                throw new Error('ZKTeco local bridge did not return a fingerprint image.');
            }
            return {
                base64: directImg.base64,
                mime: directImg.mime,
                dataUrl: directImg.dataUrl,
                source: 'zkteco',
            };
        }

        var detected = await ZKTecoSDK.detectService(customBaseUrl);
        if (!detected.ok || !detected.baseUrl) {
            throw new Error(detected.message);
        }

        var ep = getEndpointsForCandidate({ mode: detected.mode, baseUrl: detected.baseUrl });
        var beginJson = await fetchJsonWithTimeout(
            ep.begin + '?type=1&FakeFunOn=0&random=' + Date.now(),
            4000
        );
        var beginRet = typeof beginJson.ret !== 'undefined' ? Number(beginJson.ret) : 0;
        if (beginRet !== 0 && beginRet !== -2001) {
            throw new Error(beginJson.msg || 'ZKTeco sensor failed to start capture (code ' + beginRet + ').');
        }

        var deadline = Date.now() + timeoutMs;
        try {
            while (Date.now() < deadline) {
                await sleep(350);
                var imgJson;
                try {
                    imgJson = await fetchJsonWithTimeout(ep.image + '?random=' + Date.now(), 2500);
                } catch (_pollErr) {
                    continue;
                }

                var extracted = ZKTecoSDK.extractImage(imgJson);
                if (extracted) {
                    return {
                        base64: extracted.base64,
                        mime: extracted.mime,
                        dataUrl: extracted.dataUrl,
                        source: 'zkteco',
                    };
                }
            }
        } finally {
            try {
                await fetchJsonWithTimeout(ep.cancel + '?random=' + Date.now(), 1500);
            } catch (_ignored) {}
        }

        throw new Error('ZKTeco scan timed out (' + Math.round(timeoutMs / 1000) + 's). Place your finger firmly on the ZKTeco sensor and try again.');
    };

    global.ZKTecoSDK = ZKTecoSDK;
})(typeof window !== 'undefined' ? window : globalThis);
