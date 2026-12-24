@extends('layouts.app')

@section('title', 'Biometrics, QR Attendance & Shop Geofence')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Biometrics, QR Attendance & Shop Geofence</h1>
        <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0.25rem;">
            Manage staff fingerprints (AFIS), pin shop GPS coordinates for QR clock-in/out, and monitor hours in office.
        </p>
        <div style="display: flex; flex-wrap: wrap; gap: 0.5rem; margin-top: 0.5rem;">
            <span class="badge" style="background: rgba(16, 185, 129, 0.14); color: #10b981; font-size: 0.76rem;">
                Official Office Hours: {{ \App\Models\Attendance::officeHoursLabel() }}
            </span>
            <span class="badge" style="background: rgba(99, 102, 241, 0.14); color: #818cf8; font-size: 0.76rem;">
                Server Time: {{ now()->format('D, d M Y h:i A') }} EAT ({{ config('app.timezone') }})
            </span>
        </div>
    </div>
    <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
        <a href="{{ route('attendance.kiosk') }}" target="_blank" class="btn-primary" style="text-decoration: none; font-size: 0.82rem; font-weight: 700; width: auto; padding: 0.55rem 0.9rem;">
            🔄 Open Rotating Kiosk
        </a>
        <a href="{{ route('attendance.biometrics.export_attendance', $tenantId ? ['tenant_id' => $tenantId] : []) }}" class="btn-secondary" style="text-decoration: none; font-size: 0.82rem; font-weight: 600;">
            Export Attendance CSV
        </a>
        <a href="{{ route('attendance.biometrics.export_attendance_pdf', $tenantId ? ['tenant_id' => $tenantId] : []) }}" class="btn-secondary" style="text-decoration: none; font-size: 0.82rem; font-weight: 700; border-color: rgba(239, 68, 68, 0.35); color: #ef4444;">
            Export Attendance PDF
        </a>
        <a href="{{ route('attendance.biometrics.export_scans', $tenantId ? ['tenant_id' => $tenantId] : []) }}" class="btn-secondary" style="text-decoration: none; font-size: 0.82rem; font-weight: 600;">
            Export QR Scans CSV
        </a>
        @if($isSuperadmin && $tenants->count())
            <form method="GET" action="{{ route('attendance.biometrics.index') }}" style="display: flex; gap: 0.5rem; align-items: center;">
                <select name="tenant_id" class="form-input" onchange="this.form.submit()" style="min-width: 220px;">
                    <option value="">All Businesses (Superadmin View)</option>
                    @foreach($tenants as $t)
                        <option value="{{ $t->id }}" {{ (string) $tenantId === (string) $t->id ? 'selected' : '' }}>{{ $t->name }}</option>
                    @endforeach
                </select>
            </form>
        @endif
    </div>
</div>

{{-- Live USB Fingerprint Scanner Bridge Setup --}}
<div class="glass-panel" style="margin-bottom: 1.5rem;">
    <div class="panel-body" style="display: flex; justify-content: space-between; align-items: flex-end; flex-wrap: wrap; gap: 0.9rem;">
        <div style="flex: 1 1 240px;">
            <label class="form-label" for="fp-bridge-preset" style="font-size: 0.78rem;">USB Scanner Driver / Bridge</label>
            <select class="form-input" id="fp-bridge-preset" style="padding: 0.55rem 0.75rem; font-size: 0.85rem;">
                <option value="digitalpersona" selected>HID DigitalPersona SDK (U.are.U 4500 / 5100 / 5300)</option>
                <option value="zkteco_sdk">ZKTeco USB Scanner (Free LuxeShop Bridge / ZKBioOnline — ZK4500 / ZK9500 / SLK20R)</option>
                <option value="zkteco">ZKTeco Custom Endpoint (http://127.0.0.1:8081/capture or ws://)</option>
                <option value="secugen">SecuGen WebAPI (https://localhost:8443/SGIFPCapture)</option>
                <option value="mantra">Mantra MFS100 / Local Bridge (http://127.0.0.1:11100/capture)</option>
                <option value="custom">Custom Local Scanner Bridge URL</option>
            </select>
        </div>
        <div id="fp-http-url-wrap" style="flex: 1.5 1 250px; display: none;">
            <label class="form-label" for="fp-bridge-url" style="font-size: 0.78rem;">Local Bridge Endpoint URL</label>
            <input class="form-input" type="text" id="fp-bridge-url" value="https://localhost:8443/SGIFPCapture" style="padding: 0.55rem 0.75rem; font-size: 0.85rem;">
        </div>
        <div id="fp-http-method-wrap" style="flex: 0 0 100px; display: none;">
            <label class="form-label" for="fp-bridge-method" style="font-size: 0.78rem;">Method</label>
            <select class="form-input" id="fp-bridge-method" style="padding: 0.55rem 0.75rem; font-size: 0.85rem;">
                <option value="POST">POST</option>
                <option value="GET">GET</option>
            </select>
        </div>
        <div id="fp-dp-hint" style="flex: 1.5 1 260px; font-size: 0.82rem; color: var(--text-muted); padding-bottom: 0.35rem;">
            Uses HID DigitalPersona WebSDK + Lite Client (<a href="https://digitalpersona.hidglobal.com/lite-client/" target="_blank" rel="noopener" style="color: var(--primary); font-weight: 600;">HID Authentication Device Client</a>) on this PC.
        </div>
        <div id="fp-zk-hint" style="flex: 1.5 1 280px; font-size: 0.82rem; color: var(--text-muted); padding-bottom: 0.25rem; display: none;">
            <div>Auto-connects to our free <strong>LuxeShop ZKTeco Bridge</strong> (<code>http://127.0.0.1:8081</code>) or ZKBioOnline. Install ZKTeco's free <code>setup.exe</code> USB driver, then unzip and double-click <code>Install-AutoStart.bat</code> once (runs silently in background on every boot).</div>
            <div style="margin-top: 0.35rem;">
                <a href="{{ asset('downloads/LuxeShop-ZKTeco-Bridge-Windows.zip') }}" download style="color: var(--primary); font-weight: 700; text-decoration: underline;">
                    Download Free Windows ZKTeco Bridge (.zip)
                </a>
            </div>
        </div>
        <div style="display: flex; align-items: center; gap: 0.6rem;">
            <button type="button" id="btn-test-scanner" class="btn-secondary" style="font-size: 0.82rem; font-weight: 600; cursor: pointer;">
                Test Scanner
            </button>
            <span id="fp-bridge-status" style="font-size: 0.8rem; color: var(--text-muted);">Ready</span>
        </div>
    </div>
</div>

<div class="grid-2" style="margin-bottom: 2rem; align-items: start;">
    {{-- 1. Morning Fingerprint Clock-In & Shift Start --}}
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.15rem; font-weight: 700;">Morning Fingerprint Clock-In & Shift Start</h2>
            <p style="color: var(--text-muted); font-size: 0.84rem; margin-top: 0.2rem;">
                Place a finger on the USB scanner to scan live, clock in automatically, and start your shift.
            </p>
        </div>
        <div class="panel-body" style="display: flex; flex-direction: column; gap: 1rem;">
            <form id="fingerprint-clockin-form" style="display: flex; flex-direction: column; gap: 0.9rem;">
                <input type="hidden" id="clockin_image_base64" name="image_base64">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="fp_clockin_branch">Branch (Optional)</label>
                    <select class="form-input" id="fp_clockin_branch" name="branch_id">
                        <option value="">Default Branch</option>
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div style="display: flex; gap: 0.75rem; align-items: center; flex-wrap: wrap;">
                    <button type="button" id="btn-live-clockin" class="btn-primary" style="width: auto; cursor: pointer;">
                        Scan Finger Live &amp; Start Shift
                    </button>
                    <div id="clockin-fp-preview" style="display: none; align-items: center; gap: 0.5rem;">
                        <img id="clockin-fp-preview-img" src="" alt="Live capture" style="width: 40px; height: 40px; object-fit: contain; border-radius: 6px; border: 1px solid var(--card-border); background: #fff; padding: 2px;">
                        <span style="font-size: 0.78rem; color: #10b981; font-weight: 600;">Captured</span>
                    </div>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="fp_clockin_file">Or upload scan image (fallback)</label>
                    <input class="form-input" type="file" id="fp_clockin_file" name="fingerprint_image" accept="image/png,image/bmp,image/jpeg,image/webp">
                </div>
                <button type="submit" class="btn-secondary" id="fp-clockin-btn" style="align-self: flex-start; width: auto; cursor: pointer;">
                    Verify Uploaded Scan &amp; Start Shift
                </button>
            </form>
            <div id="fp-clockin-result" style="display: none; padding: 0.85rem 1rem; border-radius: 10px; font-size: 0.9rem; font-weight: 600;"></div>
        </div>
    </div>

    {{-- 2. Enroll Fingerprint (Superadmin, Admin & Manager) --}}
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.15rem; font-weight: 700;">Enroll Person Fingerprint</h2>
            <p style="color: var(--text-muted); font-size: 0.84rem; margin-top: 0.2rem;">
                Scan live or upload a fingerprint photo. Stored privately on the server for Superadmin inspection and AFIS matching.
            </p>
        </div>
        <form id="fingerprint-enroll-form" action="{{ route('attendance.biometrics.enroll') }}" method="POST" enctype="multipart/form-data" class="panel-body" style="display: flex; flex-direction: column; gap: 0.9rem;">
            @csrf
            <input type="hidden" id="enroll_image_base64" name="image_base64">
            <div class="grid-2">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="person_name">Person Name *</label>
                    <input class="form-input" type="text" id="person_name" name="person_name" required placeholder="e.g. Jane Doe">
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="enroll_user_id">Link Staff Account (Optional)</label>
                    <select class="form-input" id="enroll_user_id" name="user_id">
                        <option value="">-- Not Linked / Name Only --</option>
                        @foreach($staffUsers as $staff)
                            <option value="{{ $staff->id }}">{{ $staff->name }} ({{ strtoupper($staff->role) }})</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="grid-2">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="enroll_branch_id">Branch</label>
                    <select class="form-input" id="enroll_branch_id" name="branch_id">
                        <option value="">All / Default Branch</option>
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="enroll_fp_file">Or upload scan image (fallback)</label>
                    <input class="form-input" type="file" id="enroll_fp_file" name="fingerprint_image" accept="image/png,image/bmp,image/jpeg,image/webp">
                </div>
            </div>
            <div class="form-group" style="margin: 0;">
                <label class="form-label" for="enroll_allow_login">Access Rights</label>
                <select class="form-input" id="enroll_allow_login" name="allow_system_login">
                    <option value="1">System Login + Office Check-In (Cashier / Manager / Admin)</option>
                    <option value="0">Office Check-In Only (No System Login — e.g. Waitress)</option>
                </select>
            </div>
            <div style="display: flex; gap: 0.75rem; align-items: center; flex-wrap: wrap;">
                <button type="button" id="btn-live-enroll" class="btn-secondary" style="width: auto; cursor: pointer; font-weight: 700;">
                    Scan Finger Live
                </button>
                <div id="enroll-fp-preview" style="display: none; align-items: center; gap: 0.5rem;">
                    <img id="enroll-fp-preview-img" src="" alt="Live capture" style="width: 44px; height: 44px; object-fit: contain; border-radius: 6px; border: 1px solid var(--card-border); background: #fff; padding: 2px;">
                    <span style="font-size: 0.78rem; color: #10b981; font-weight: 600;">Live capture ready to save</span>
                </div>
            </div>
            <p id="enroll-fp-error" style="display: none; color: #ef4444; font-size: 0.82rem; font-weight: 600; margin: 0;"></p>
            <button type="submit" class="btn-primary" style="align-self: flex-start; width: auto;">
                Enroll &amp; Save Fingerprint
            </button>
        </form>
    </div>
</div>

{{-- 3. Shop GPS Location Pin (Geofence) & Standard Attendance QR Code --}}
<div class="glass-panel" style="margin-bottom: 2rem;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.2rem; font-weight: 700;">Shop Location Pin (Geofence) &amp; Standard Attendance QR Code</h2>
        <p style="color: var(--text-muted); font-size: 0.85rem; margin-top: 0.25rem;">
            Pin each shop's coordinates. Staff scanning the QR code with the mobile APK can only clock in/out when within the pinned radius; out-of-premise scans record their exact coordinates and are blocked.
        </p>
    </div>
    <div class="panel-body" style="display: flex; flex-direction: column; gap: 1.5rem;">
        @forelse($branches as $branch)
            <div style="border: 1px solid var(--card-border); border-radius: 12px; padding: 1.25rem; display: grid; grid-template-columns: 1.5fr 1fr; gap: 1.5rem; align-items: start;">
                <form action="{{ route('attendance.biometrics.geofence', $branch) }}" method="POST" style="display: flex; flex-direction: column; gap: 0.9rem;">
                    @csrf
                    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
                        <h3 style="font-size: 1.05rem; font-weight: 700;">📍 {{ $branch->name }}</h3>
                        @if($canAdminBiometrics)
                            <button type="button" class="btn-secondary use-gps-btn" data-branch="{{ $branch->id }}" style="font-size: 0.8rem; cursor: pointer;">
                                Use My Current GPS Location
                            </button>
                        @endif
                    </div>

                    <div class="grid-2" style="grid-template-columns: 1fr 1fr 1fr; gap: 0.75rem;">
                        <div class="form-group" style="margin: 0;">
                            <label class="form-label" style="font-size: 0.78rem;">Latitude *</label>
                            <input class="form-input" type="number" step="0.0000001" id="lat-{{ $branch->id }}" name="latitude" required value="{{ $branch->latitude }}" placeholder="e.g. 0.3475964" {{ !$canAdminBiometrics ? 'readonly' : '' }}>
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label class="form-label" style="font-size: 0.78rem;">Longitude *</label>
                            <input class="form-input" type="number" step="0.0000001" id="lng-{{ $branch->id }}" name="longitude" required value="{{ $branch->longitude }}" placeholder="e.g. 32.5825197" {{ !$canAdminBiometrics ? 'readonly' : '' }}>
                        </div>
                        <div class="form-group" style="margin: 0;">
                            <label class="form-label" style="font-size: 0.78rem;">Allowed Radius (m) *</label>
                            <input class="form-input" type="number" min="10" max="5000" name="geofence_radius_meters" required value="{{ $branch->geofence_radius_meters ?? 100 }}" {{ !$canAdminBiometrics ? 'readonly' : '' }}>
                        </div>
                    </div>

                    @if($googleMapsApiKey)
                        <div id="map-{{ $branch->id }}" class="gmap-picker" data-branch="{{ $branch->id }}" data-lat="{{ $branch->latitude ?? 0.3476 }}" data-lng="{{ $branch->longitude ?? 32.5825 }}" style="height: 220px; border-radius: 10px; border: 1px solid var(--card-border);"></div>
                    @elseif($branch->latitude && $branch->longitude)
                        <a href="https://www.google.com/maps?q={{ $branch->latitude }},{{ $branch->longitude }}" target="_blank" rel="noopener" style="font-size: 0.82rem; color: var(--primary); font-weight: 600;">
                            View Pinned Shop Location on Google Maps ↗
                        </a>
                    @endif

                    @if($canAdminBiometrics)
                        <div style="display: flex; gap: 1rem; align-items: center; flex-wrap: wrap;">
                            <button type="submit" class="btn-primary" style="width: auto;">Save Shop Pin</button>
                            <label style="font-size: 0.82rem; color: var(--text-muted); display: inline-flex; align-items: center; gap: 0.35rem; cursor: pointer;">
                                <input type="checkbox" name="regenerate_qr" value="1"> Regenerate QR Token
                            </label>
                        </div>
                    @endif
                </form>

                <div style="display: flex; flex-direction: column; align-items: center; justify-content: center; text-align: center; padding: 1rem; border-radius: 10px; border: 1px dashed var(--card-border); background: rgba(148, 163, 184, 0.05);">
                    <div style="font-weight: 700; font-size: 0.92rem; margin-bottom: 0.6rem;">Standard Store QR Code</div>
                    <div class="branch-qr-box" data-token="{{ $branch->qr_token }}" data-branch-name="{{ $branch->name }}" style="background: #fff; padding: 10px; border-radius: 8px; display: inline-block;"></div>
                    <code style="font-size: 0.72rem; margin-top: 0.6rem; color: var(--text-muted); word-break: break-all;">{{ $branch->qr_token }}</code>
                    <div style="display: flex; gap: 0.5rem; flex-wrap: wrap; justify-content: center; margin-top: 0.65rem;">
                        <button type="button" class="btn-secondary btn-download-branch-qr" data-token="{{ $branch->qr_token }}" data-branch-name="{{ $branch->name }}" style="padding: 0.35rem 0.75rem; font-size: 0.78rem; font-weight: 600; cursor: pointer;">
                            Download QR (PNG)
                        </button>
                        <button type="button" class="btn-secondary btn-print-branch-qr" data-token="{{ $branch->qr_token }}" data-branch-name="{{ $branch->name }}" style="padding: 0.35rem 0.75rem; font-size: 0.78rem; font-weight: 600; cursor: pointer;">
                            Print QR
                        </button>
                    </div>
                    <p style="font-size: 0.75rem; color: var(--text-muted); margin-top: 0.45rem;">
                        Use the LuxeShop Android APK (Server: <code>{{ url('/') }}</code>) to scan this QR code on arrival &amp; departure.
                    </p>
                </div>
            </div>
        @empty
            <p style="color: var(--text-muted);">No active branches found. Create a branch first to pin its GPS location and QR code.</p>
        @endforelse
    </div>
</div>

{{-- 4. Enrolled Fingerprints (Revocable by Superadmin & Admin) --}}
<div class="glass-panel" style="margin-bottom: 2rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.15rem; font-weight: 700;">Enrolled Fingerprints (Superadmin &amp; Admin Control)</h2>
    </div>
    <div class="custom-table-container" style="max-height: 380px; overflow-y: auto; overflow-x: auto;">
        <table class="custom-table">
            <thead style="position: sticky; top: 0; background: var(--card-bg, #0f172a); z-index: 1;">
                <tr>
                    <th>Person Name</th>
                    @if($isSuperadmin)
                        <th>Capture</th>
                    @endif
                    <th>Linked Staff</th>
                    <th>Branch</th>
                    <th>Enrolled By</th>
                    <th>Access Rights</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($templates as $tpl)
                    <tr>
                        <td style="font-weight: 700;">{{ $tpl->person_name }}</td>
                        @if($isSuperadmin)
                            <td>
                                @if($tpl->image_path)
                                    <a href="{{ route('attendance.biometrics.image', $tpl) }}" target="_blank" title="Open saved fingerprint capture">
                                        <img src="{{ route('attendance.biometrics.image', $tpl) }}" alt="Fingerprint" style="width: 38px; height: 38px; object-fit: contain; border-radius: 6px; border: 1px solid var(--card-border); background: #fff; padding: 2px;">
                                    </a>
                                @else
                                    <span style="font-size: 0.75rem; color: var(--text-muted);">Template Only</span>
                                @endif
                            </td>
                        @endif
                        <td>{{ $tpl->user?->name ?? 'Unlinked' }}</td>
                        <td>{{ $tpl->branch?->name ?? 'All Branches' }}</td>
                        <td>{{ $tpl->enrolledBy?->name ?? 'System' }}</td>
                        <td>
                            @if($tpl->allow_system_login)
                                <span class="badge" style="background: rgba(59, 130, 246, 0.15); color: #3b82f6;">LOGIN + CHECK-IN</span>
                            @else
                                <span class="badge" style="background: rgba(245, 158, 11, 0.15); color: #d97706;">CHECK-IN ONLY</span>
                            @endif
                        </td>
                        <td>
                            @if($tpl->is_revoked)
                                <span class="badge" style="background: rgba(239, 68, 68, 0.15); color: #ef4444;">REVOKED</span>
                            @else
                                <span class="badge" style="background: rgba(16, 185, 129, 0.15); color: #10b981;">ACTIVE</span>
                            @endif
                        </td>
                        <td>
                            @if($canAdminBiometrics)
                                <div style="display: flex; gap: 0.4rem; flex-wrap: wrap;">
                                    @if($tpl->user_id)
                                        <form action="{{ route('attendance.biometrics.toggle_login_access', $tpl) }}" method="POST" style="margin: 0;">
                                            @csrf
                                            <button type="submit" class="btn-secondary" style="padding: 0.35rem 0.65rem; font-size: 0.75rem; cursor: pointer;">
                                                {{ $tpl->allow_system_login ? 'Set Check-In Only' : 'Allow System Login' }}
                                            </button>
                                        </form>
                                    @endif
                                    <form action="{{ route('attendance.biometrics.revoke', $tpl) }}" method="POST" style="margin: 0;">
                                        @csrf
                                        <button type="submit" class="btn-secondary" style="padding: 0.35rem 0.75rem; font-size: 0.78rem; cursor: pointer; color: {{ $tpl->is_revoked ? '#10b981' : '#ef4444' }};">
                                            {{ $tpl->is_revoked ? 'Restore Access' : 'Revoke Access' }}
                                        </button>
                                    </form>
                                </div>
                            @else
                                <span style="font-size: 0.78rem; color: var(--text-muted); font-style: italic;">Admin Only</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $isSuperadmin ? 8 : 7 }}" style="text-align: center; color: var(--text-muted); padding: 1.75rem;">No fingerprints enrolled yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 4.5 Public Holidays & Overtime Rules --}}
<div class="glass-panel" style="margin-bottom: 2rem; overflow: hidden; border-top: 3px solid var(--primary);">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
        <div>
            <h2 style="font-size: 1.15rem; font-weight: 700; margin: 0;">Public Holidays &amp; Biometric Overtime Rules</h2>
            <p style="font-size: 0.8rem; color: var(--text-muted); margin-top: 0.2rem;">
                Any staff member who clocks in on a declared public holiday automatically earns multiplied overtime hours in biometric PDF reports and payroll runs.
            </p>
        </div>
    </div>
    <div class="panel-body">
        <form method="POST" action="{{ route('attendance.biometrics.holidays.store') }}" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 0.65rem; align-items: end; margin-bottom: 1rem;">
            @csrf
            @if($tenantId)
                <input type="hidden" name="tenant_id" value="{{ $tenantId }}">
            @endif
            <div>
                <label class="form-label" style="font-size: 0.78rem;">Holiday Name *</label>
                <input type="text" name="name" class="form-input" required placeholder="e.g. Christmas Day">
            </div>
            <div>
                <label class="form-label" style="font-size: 0.78rem;">Date *</label>
                <input type="date" name="holiday_date" class="form-input" required>
            </div>
            <div>
                <label class="form-label" style="font-size: 0.78rem;">Overtime Multiplier *</label>
                <input type="number" step="0.25" min="1" max="5" name="overtime_multiplier" class="form-input" value="2.0" required>
            </div>
            <div>
                <label class="form-label" style="font-size: 0.78rem;">Notes (Optional)</label>
                <input type="text" name="notes" class="form-input" placeholder="e.g. Double pay">
            </div>
            <div>
                <button type="submit" class="btn-primary" style="width: 100%; padding: 0.6rem 0.9rem; font-size: 0.82rem;">+ Declare Holiday</button>
            </div>
        </form>

        <div class="custom-table-container" style="max-height: 220px; overflow-y: auto;">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>Holiday Name</th>
                        <th>Overtime Multiplier</th>
                        <th>Notes</th>
                        <th>Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse(($publicHolidays ?? []) as $holiday)
                        <tr>
                            <td><strong>{{ $holiday->holiday_date?->format('Y-m-d') }}</strong></td>
                            <td>{{ $holiday->name }}</td>
                            <td><span style="font-weight: 700; color: var(--primary);">{{ number_format((float) $holiday->overtime_multiplier, 2) }}x</span></td>
                            <td style="font-size: 0.8rem; color: var(--text-muted);">{{ $holiday->notes ?? '—' }}</td>
                            <td>
                                <form method="POST" action="{{ route('attendance.biometrics.holidays.delete', $holiday) }}" style="margin: 0;">
                                    @csrf
                                    <button type="submit" class="btn-secondary" style="padding: 0.25rem 0.55rem; font-size: 0.75rem; color: #ef4444; border-color: rgba(239, 68, 68, 0.3);">Remove</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align: center; color: var(--text-muted); padding: 1rem;">No public holidays declared yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- 5. Daily Attendance & Hours in Office --}}
<div class="glass-panel" style="margin-bottom: 2rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem;">
        <h2 style="font-size: 1.15rem; font-weight: 700; margin: 0;">Daily Clock-In, Shift Start &amp; Hours in Office</h2>
        <form method="GET" action="{{ route('attendance.biometrics.export_attendance_pdf') }}" style="display: flex; gap: 0.45rem; align-items: center; flex-wrap: wrap;">
            @if($tenantId)
                <input type="hidden" name="tenant_id" value="{{ $tenantId }}">
            @endif
            <select name="user_id" class="form-input" title="Filter by Staff" style="padding: 0.35rem 0.55rem; font-size: 0.78rem; width: auto; min-width: 150px;">
                <option value="">All Staff Members</option>
                @foreach($staffUsers as $staff)
                    <option value="{{ $staff->id }}">{{ $staff->name }}</option>
                @endforeach
            </select>
            <input type="date" name="date_from" class="form-input" title="From Date" style="padding: 0.35rem 0.55rem; font-size: 0.78rem; width: auto;">
            <span style="font-size: 0.75rem; color: var(--text-muted);">to</span>
            <input type="date" name="date_to" class="form-input" title="To Date" style="padding: 0.35rem 0.55rem; font-size: 0.78rem; width: auto;">
            <button type="submit" class="btn-secondary" style="font-size: 0.78rem; font-weight: 700; padding: 0.38rem 0.75rem; cursor: pointer;">
                Download PDF
            </button>
        </form>
    </div>
    <div class="custom-table-container" style="max-height: 380px; overflow-y: auto; overflow-x: auto;">
        <table class="custom-table">
            <thead style="position: sticky; top: 0; background: var(--card-bg, #0f172a); z-index: 1;">
                <tr>
                    <th>Date</th>
                    <th>Person / Staff</th>
                    <th>Premise QR</th>
                    <th>Clock In (Fingerprint)</th>
                    <th>Shift Started</th>
                    <th>Clock Out</th>
                    <th>Hours in Office</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($attendances as $att)
                    <tr>
                        <td>{{ $att->date }}</td>
                        <td style="font-weight: 700;">{{ $att->user?->name ?? $att->fingerprintTemplate?->person_name ?? 'Staff #' . $att->user_id }}</td>
                        <td>
                            @if($att->premise_verified_at)
                                <span style="color: #10b981; font-weight: 600;">{{ $att->premise_verified_at->format('H:i:s') }}</span>
                            @else
                                <span style="color: var(--text-muted);">-</span>
                            @endif
                        </td>
                        <td>
                            {{ $att->check_in ?? '-' }}
                            @if($att->clock_in_method)
                                <span style="font-size: 0.72rem; color: var(--text-muted);">({{ strtoupper($att->clock_in_method) }})</span>
                            @endif
                        </td>
                        <td>{{ $att->shift_started_at ? $att->shift_started_at->format('H:i:s') : '-' }}</td>
                        <td>
                            {{ $att->check_out ?? '-' }}
                            @if($att->clock_out_method === 'auto_close')
                                <span style="font-size: 0.7rem; color: #f59e0b; font-weight: 600;">(AUTO-CLOSED 9:00 PM)</span>
                            @elseif($att->clock_out_method)
                                <span style="font-size: 0.72rem; color: var(--text-muted);">({{ strtoupper($att->clock_out_method) }})</span>
                            @endif
                        </td>
                        <td style="font-weight: 700; color: var(--primary);">
                            {{ $att->hours_worked !== null ? number_format($att->hours_worked, 2) . ' hrs' : '-' }}
                        </td>
                        <td>
                            @if($att->status === 'premise_verified')
                                <span class="badge" style="background: rgba(245, 158, 11, 0.16); color: #f59e0b;">AWAITING FINGERPRINT</span>
                            @else
                                <span class="badge">{{ strtoupper($att->status) }}</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="8" style="text-align: center; color: var(--text-muted); padding: 1.75rem;">No attendance records yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 6. QR Geofence Scan Audit Log --}}
<div class="glass-panel" style="margin-bottom: 3rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.15rem; font-weight: 700;">QR Location &amp; Geofence Scan Audit Log</h2>
        <p style="color: var(--text-muted); font-size: 0.82rem; margin-top: 0.2rem;">
            Logs every QR scan including exact GPS coordinates when a scan occurs outside shop premises.
        </p>
    </div>
    <div class="custom-table-container" style="max-height: 380px; overflow-y: auto; overflow-x: auto;">
        <table class="custom-table">
            <thead style="position: sticky; top: 0; background: var(--card-bg, #0f172a); z-index: 1;">
                <tr>
                    <th>Time</th>
                    <th>Staff</th>
                    <th>Branch</th>
                    <th>Action</th>
                    <th>Distance</th>
                    <th>Scanned Coordinates</th>
                    <th>Notes</th>
                </tr>
            </thead>
            <tbody>
                @forelse($scanLogs as $log)
                    <tr>
                        <td>{{ $log->created_at->format('Y-m-d H:i:s') }}</td>
                        <td>{{ $log->user?->name ?? 'Unknown' }}</td>
                        <td>{{ $log->branch?->name ?? '-' }}</td>
                        <td>
                            @if($log->within_geofence)
                                <span class="badge" style="background: rgba(16, 185, 129, 0.15); color: #10b981;">{{ strtoupper($log->action) }}</span>
                            @else
                                <span class="badge" style="background: rgba(239, 68, 68, 0.15); color: #ef4444;">OUTSIDE PREMISE</span>
                            @endif
                        </td>
                        <td>{{ $log->distance_meters !== null ? $log->distance_meters . ' m' : '-' }}</td>
                        <td>
                            <a href="https://www.google.com/maps?q={{ $log->latitude }},{{ $log->longitude }}" target="_blank" rel="noopener" style="color: var(--primary); font-size: 0.82rem;">
                                {{ $log->latitude }}, {{ $log->longitude }} ↗
                            </a>
                        </td>
                        <td style="font-size: 0.82rem; color: var(--text-muted);">{{ $log->notes }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 1.75rem;">No QR scans logged yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<script src="{{ asset('vendor/digitalpersona/websdk.client.ui.min.js') }}"></script>
<script src="{{ asset('vendor/digitalpersona/fingerprint.sdk.min.js') }}"></script>
<script src="{{ asset('vendor/zkteco/zkteco.sdk.js') }}"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
@if($googleMapsApiKey)
<script src="https://maps.googleapis.com/maps/api/js?key={{ urlencode($googleMapsApiKey) }}"></script>
@endif
<script>
document.addEventListener('DOMContentLoaded', () => {
    // Render branch QR codes
    if (window.QRCode) {
        document.querySelectorAll('.branch-qr-box').forEach((el) => {
            const token = el.dataset.token;
            if (!token) return;
            new QRCode(el, {
                text: JSON.stringify({ type: 'retailstore_attendance', qr_token: token }),
                width: 140,
                height: 140
            });
        });
    }

    const buildBranchQrPosterDataUrl = async (token, branchName) => {
        if (!window.QRCode) {
            throw new Error('QR code generator script did not load.');
        }

        const temp = document.createElement('div');
        temp.style.position = 'fixed';
        temp.style.left = '-9999px';
        temp.style.top = '-9999px';
        document.body.appendChild(temp);

        try {
            new QRCode(temp, {
                text: JSON.stringify({ type: 'retailstore_attendance', qr_token: token }),
                width: 420,
                height: 420,
                correctLevel: window.QRCode.CorrectLevel.H,
            });

            const qrCanvas = temp.querySelector('canvas');
            const qrImg = temp.querySelector('img');

            const poster = document.createElement('canvas');
            poster.width = 600;
            poster.height = 760;
            const ctx = poster.getContext('2d');

            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, poster.width, poster.height);

            ctx.strokeStyle = '#e2e8f0';
            ctx.lineWidth = 4;
            ctx.strokeRect(18, 18, poster.width - 36, poster.height - 36);

            ctx.fillStyle = '#0f172a';
            ctx.textAlign = 'center';
            ctx.font = 'bold 30px sans-serif';
            ctx.fillText(branchName || 'Store Branch', poster.width / 2, 86, 520);

            ctx.fillStyle = '#475569';
            ctx.font = '600 18px sans-serif';
            ctx.fillText('Staff Attendance Sign-In / Sign-Out', poster.width / 2, 122, 520);

            const drawQrAndExport = () => {
                if (qrCanvas) {
                    ctx.drawImage(qrCanvas, 90, 160, 420, 420);
                } else if (qrImg && qrImg.complete) {
                    ctx.drawImage(qrImg, 90, 160, 420, 420);
                }
                ctx.fillStyle = '#0f172a';
                ctx.font = '600 17px sans-serif';
                ctx.fillText('Scan with the LuxeShop Attendance APK', poster.width / 2, 636, 520);

                ctx.fillStyle = '#64748b';
                ctx.font = '15px monospace';
                ctx.fillText(token, poster.width / 2, 672, 520);

                return poster.toDataURL('image/png');
            };

            if (!qrCanvas && qrImg && !qrImg.complete) {
                await new Promise((resolve) => {
                    qrImg.onload = resolve;
                    qrImg.onerror = resolve;
                });
            }

            return drawQrAndExport();
        } finally {
            document.body.removeChild(temp);
        }
    };

    document.querySelectorAll('.btn-download-branch-qr').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const token = btn.dataset.token;
            const branchName = btn.dataset.branchName || 'branch';
            if (!token) return;
            try {
                const dataUrl = await buildBranchQrPosterDataUrl(token, branchName);
                const slug = branchName.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '') || 'branch';
                const link = document.createElement('a');
                link.href = dataUrl;
                link.download = `attendance-qr-${slug}.png`;
                document.body.appendChild(link);
                link.click();
                document.body.removeChild(link);
            } catch (err) {
                alert(err.message || 'Unable to generate QR PNG.');
            }
        });
    });

    document.querySelectorAll('.btn-print-branch-qr').forEach((btn) => {
        btn.addEventListener('click', async () => {
            const token = btn.dataset.token;
            const branchName = btn.dataset.branchName || 'branch';
            if (!token) return;
            try {
                const dataUrl = await buildBranchQrPosterDataUrl(token, branchName);
                const win = window.open('', '_blank', 'width=700,height=860');
                if (!win) {
                    alert('Please allow pop-ups to print the QR code poster.');
                    return;
                }
                const doc = win.document;
                doc.open();
                doc.write('<!DOCTYPE html><html><head><title>Attendance QR Poster</title><style>body{margin:0;display:flex;justify-content:center;align-items:center;min-height:100vh;background:#f8fafc;}img{max-width:560px;width:92%;height:auto;border-radius:12px;box-shadow:0 10px 30px rgba(0,0,0,0.1);}@media print{body{background:#fff;}img{box-shadow:none;width:480px;}}</style></head><body></body></html>');
                doc.close();
                const img = doc.createElement('img');
                img.alt = branchName + ' Attendance QR Code';
                img.onload = () => {
                    win.focus();
                    win.print();
                };
                img.src = dataUrl;
                doc.body.appendChild(img);
            } catch (err) {
                alert(err.message || 'Unable to print QR poster.');
            }
        });
    });

    // Use browser GPS to fill shop pin
    document.querySelectorAll('.use-gps-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            if (!navigator.geolocation) {
                alert('Geolocation is not supported by this browser.');
                return;
            }
            const branchId = btn.dataset.branch;
            navigator.geolocation.getCurrentPosition((pos) => {
                document.getElementById(`lat-${branchId}`).value = pos.coords.latitude.toFixed(7);
                document.getElementById(`lng-${branchId}`).value = pos.coords.longitude.toFixed(7);
            }, (err) => {
                alert('Could not read GPS location: ' + err.message);
            }, { enableHighAccuracy: true });
        });
    });

    // Interactive Google Maps pin picker (when GOOGLE_MAPS_API_KEY is configured)
    if (window.google && window.google.maps) {
        document.querySelectorAll('.gmap-picker').forEach((el) => {
            const branchId = el.dataset.branch;
            const lat = parseFloat(el.dataset.lat);
            const lng = parseFloat(el.dataset.lng);
            const map = new google.maps.Map(el, { center: { lat, lng }, zoom: 16 });
            const marker = new google.maps.Marker({ position: { lat, lng }, map, draggable: true });
            const updateInputs = (pos) => {
                document.getElementById(`lat-${branchId}`).value = pos.lat().toFixed(7);
                document.getElementById(`lng-${branchId}`).value = pos.lng().toFixed(7);
            };
            marker.addListener('dragend', () => updateInputs(marker.getPosition()));
            map.addListener('click', (e) => { marker.setPosition(e.latLng); updateInputs(e.latLng); });
        });
    }

    // Live USB Fingerprint Scanner Bridge (HID DigitalPersona SDK + HTTP bridge presets)
    const BRIDGE_STORAGE_KEY = 'retailstore_fp_bridge';
    const PRESETS = {
        zkteco_sdk: { url: '', method: 'GET' },
        secugen: { url: 'https://localhost:8443/SGIFPCapture', method: 'POST' },
        zkteco: { url: 'http://127.0.0.1:8081/capture', method: 'POST' },
        mantra: { url: 'http://127.0.0.1:11100/capture', method: 'POST' },
    };

    const presetEl = document.getElementById('fp-bridge-preset');
    const urlEl = document.getElementById('fp-bridge-url');
    const methodEl = document.getElementById('fp-bridge-method');
    const urlWrapEl = document.getElementById('fp-http-url-wrap');
    const methodWrapEl = document.getElementById('fp-http-method-wrap');
    const dpHintEl = document.getElementById('fp-dp-hint');
    const zkHintEl = document.getElementById('fp-zk-hint');
    const statusEl = document.getElementById('fp-bridge-status');

    const syncScannerModeUi = () => {
        const mode = presetEl?.value || 'digitalpersona';
        const isDp = mode === 'digitalpersona';
        const isZkSdk = mode === 'zkteco_sdk';

        if (urlWrapEl) urlWrapEl.style.display = isDp ? 'none' : 'block';
        if (methodWrapEl) methodWrapEl.style.display = (isDp || isZkSdk) ? 'none' : 'block';
        if (urlEl) {
            urlEl.disabled = isDp;
            urlEl.placeholder = isZkSdk
                ? 'Auto-detect Free Bridge (8081) / ZKBioOnline (optional)'
                : 'http://127.0.0.1:8081/capture or ws://127.0.0.1:8081';
        }
        if (methodEl) methodEl.disabled = (isDp || isZkSdk);
        if (dpHintEl) dpHintEl.style.display = isDp ? 'block' : 'none';
        if (zkHintEl) zkHintEl.style.display = isZkSdk ? 'block' : 'none';
    };

    const saveBridgeConfig = () => {
        if (!presetEl || !urlEl || !methodEl) return;
        localStorage.setItem(BRIDGE_STORAGE_KEY, JSON.stringify({
            preset: presetEl.value,
            url: urlEl.value.trim(),
            method: methodEl.value,
        }));
    };

    const checkZktecoHeartbeat = async () => {
        if (!statusEl || presetEl?.value !== 'zkteco_sdk' || !window.ZKTecoSDK) return;
        try {
            const info = await window.ZKTecoSDK.detectService(urlEl?.value?.trim() || '');
            if (presetEl?.value !== 'zkteco_sdk') return;
            if (info.ok) {
                statusEl.style.color = '#10b981';
                statusEl.textContent = `Online • ${info.message}`;
            } else {
                statusEl.style.color = '#f59e0b';
                statusEl.textContent = info.message || 'Bridge offline';
            }
        } catch (_ignored) {}
    };

    if (presetEl && urlEl && methodEl) {
        try {
            const saved = JSON.parse(localStorage.getItem(BRIDGE_STORAGE_KEY) || 'null');
            if (saved) {
                if (saved.preset) presetEl.value = saved.preset;
                if (saved.url) urlEl.value = saved.url;
                if (saved.method) methodEl.value = saved.method;
            }
        } catch (ignored) {}
        syncScannerModeUi();
        if (presetEl.value === 'zkteco_sdk') {
            checkZktecoHeartbeat();
        }
        setInterval(() => {
            if (presetEl.value === 'zkteco_sdk' && !document.hidden) {
                checkZktecoHeartbeat();
            }
        }, 20000);

        presetEl.addEventListener('change', () => {
            const p = PRESETS[presetEl.value];
            if (p) {
                urlEl.value = p.url;
                methodEl.value = p.method;
            } else if (presetEl.value === 'custom' && !urlEl.value) {
                urlEl.value = '';
            }
            syncScannerModeUi();
            saveBridgeConfig();
            if (presetEl.value === 'zkteco_sdk') {
                checkZktecoHeartbeat();
            }
        });
        urlEl.addEventListener('change', saveBridgeConfig);
        methodEl.addEventListener('change', saveBridgeConfig);
    }

    const normalizeBase64Url = (str) => {
        if (!str || typeof str !== 'string') return '';
        let b64 = str.replace(/\s+/g, '').replace(/-/g, '+').replace(/_/g, '/');
        const rem = b64.length % 4;
        if (rem > 0) b64 += '='.repeat(4 - rem);
        return b64;
    };

    const extractScannerBase64 = (payload) => {
        if (!payload || typeof payload !== 'object') return null;
        return payload.png_base64
            || payload.bmp_base64
            || payload.jpg_base64
            || payload.BMPBase64
            || payload.ImageBase64
            || payload.image_base64
            || payload.base64
            || payload.image
            || payload.data?.png_base64
            || payload.data?.bmp_base64
            || payload.data?.jpg_base64
            || payload.data?.image_base64
            || payload.data?.BMPBase64
            || payload.data?.ImageBase64
            || null;
    };

    const captureWithDigitalPersona = async () => {
        if (!window.WebSdk || !window.Fingerprint?.WebApi) {
            throw new Error('HID DigitalPersona SDK scripts did not load.');
        }

        const api = new window.Fingerprint.WebApi();
        const devices = await api.enumerateDevices();
        if (!Array.isArray(devices) || devices.length === 0) {
            throw new Error('No DigitalPersona reader detected. Ensure the USB reader is plugged in and HID Authentication Device Client is running.');
        }

        return await new Promise((resolve, reject) => {
            let settled = false;
            const timeoutId = setTimeout(async () => {
                if (settled) return;
                settled = true;
                try { await api.stopAcquisition(); } catch (ignored) {}
                reject(new Error('Fingerprint scan timed out (15s). Place finger firmly on the DigitalPersona sensor and try again.'));
            }, 15000);

            const finish = async (fn, val) => {
                if (settled) return;
                settled = true;
                clearTimeout(timeoutId);
                try { await api.stopAcquisition(); } catch (ignored) {}
                fn(val);
            };

            api.onCommunicationFailed = () => {
                finish(reject, new Error('Cannot reach HID Authentication Device Client (Lite Client) on this PC.'));
            };

            api.onErrorOccurred = (event) => {
                finish(reject, new Error(`DigitalPersona reader error (code ${event?.error ?? 'unknown'}).`));
            };

            api.onSamplesAcquired = (event) => {
                try {
                    const rawSamples = typeof event.samples === 'string' ? JSON.parse(event.samples) : event.samples;
                    const first = Array.isArray(rawSamples) ? rawSamples[0] : rawSamples;
                    const rawData = typeof first === 'string' ? first : (first?.Data || first?.data);
                    if (!rawData) {
                        finish(reject, new Error('DigitalPersona reader returned an empty sample.'));
                        return;
                    }

                    const stdBase64 = typeof window.Fingerprint.b64UrlTo64 === 'function'
                        ? window.Fingerprint.b64UrlTo64(rawData)
                        : normalizeBase64Url(rawData);

                    finish(resolve, {
                        base64: stdBase64,
                        dataUrl: `data:image/png;base64,${stdBase64}`,
                    });
                } catch (err) {
                    finish(reject, new Error('Failed to parse DigitalPersona PNG sample: ' + (err?.message || err)));
                }
            };

            api.startAcquisition(window.Fingerprint.SampleFormat.PngImage, devices[0]).catch((err) => {
                finish(reject, new Error(err?.message || 'Failed to start DigitalPersona capture.'));
            });
        });
    };

    const captureLiveFingerprint = async () => {
        const mode = presetEl?.value || 'digitalpersona';
        if (mode === 'digitalpersona') {
            return await captureWithDigitalPersona();
        }

        const bridgeUrl = urlEl?.value?.trim() || '';
        if (mode === 'zkteco_sdk') {
            if (!window.ZKTecoSDK) {
                throw new Error('ZKTeco WebSDK script did not load.');
            }
            return await window.ZKTecoSDK.captureFingerprint({
                baseUrl: bridgeUrl,
                timeoutMs: 15000,
            });
        }

        if (bridgeUrl && (bridgeUrl.startsWith('ws://') || bridgeUrl.startsWith('wss://'))) {
            if (!window.ZKTecoSDK) {
                throw new Error('ZKTeco WebSocket adapter did not load.');
            }
            return await window.ZKTecoSDK.captureViaWebSocket(bridgeUrl, 15000);
        }

        const bridgeMethod = methodEl?.value || 'POST';
        if (!bridgeUrl) throw new Error('Enter a local USB scanner bridge URL first.');

        const opts = { method: bridgeMethod, headers: { 'Accept': 'application/json' } };
        if (bridgeMethod === 'POST') {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify({ Timeout: 10000, Quality: 50, ImageFormat: 'PNG' });
        }

        const res = await fetch(bridgeUrl, opts);
        if (!res.ok) throw new Error(`Scanner bridge returned HTTP ${res.status}`);

        const json = await res.json();
        const b64 = extractScannerBase64(json);
        if (!b64) throw new Error('Scanner bridge did not return a fingerprint image.');

        const normB64 = window.ZKTecoSDK ? window.ZKTecoSDK.normalizeBase64(b64) : b64;
        const detectedMime = window.ZKTecoSDK
            ? window.ZKTecoSDK.detectMimeFromBase64(normB64, json.BMPBase64 ? 'image/bmp' : 'image/png')
            : (json.BMPBase64 ? 'image/bmp' : 'image/png');
        const dataUrl = b64.startsWith('data:image/') ? b64 : `data:${detectedMime};base64,${normB64}`;

        return { base64: normB64, dataUrl };
    };

    const testScannerBtn = document.getElementById('btn-test-scanner');
    if (testScannerBtn && statusEl) {
        testScannerBtn.addEventListener('click', async () => {
            statusEl.style.color = 'var(--text-muted)';
            statusEl.textContent = 'Checking scanner...';
            try {
                if (presetEl?.value === 'digitalpersona') {
                    if (!window.WebSdk || !window.Fingerprint?.WebApi) {
                        throw new Error('DigitalPersona SDK not loaded.');
                    }
                    const api = new window.Fingerprint.WebApi();
                    const devices = await api.enumerateDevices();
                    if (!Array.isArray(devices) || devices.length === 0) {
                        throw new Error('No DigitalPersona USB reader connected (or HID Lite Client not running).');
                    }
                    statusEl.style.color = '#10b981';
                    statusEl.textContent = `DigitalPersona ready: ${devices.length} reader(s) connected`;
                } else if (presetEl?.value === 'zkteco_sdk') {
                    if (!window.ZKTecoSDK) {
                        throw new Error('ZKTeco WebSDK not loaded.');
                    }
                    const info = await window.ZKTecoSDK.detectService(urlEl?.value?.trim() || '');
                    if (!info.ok) {
                        throw new Error(info.message);
                    }
                    statusEl.style.color = '#10b981';
                    statusEl.textContent = info.message;
                } else {
                    await captureLiveFingerprint();
                    statusEl.style.color = '#10b981';
                    statusEl.textContent = 'Scanner connected & captured!';
                }
            } catch (err) {
                statusEl.style.color = '#ef4444';
                statusEl.textContent = err.message || 'Scanner bridge unreachable (use file upload fallback).';
            }
        });
    }

    // Live capture for Enroll form
    const btnLiveEnroll = document.getElementById('btn-live-enroll');
    const enrollHidden = document.getElementById('enroll_image_base64');
    const enrollFile = document.getElementById('enroll_fp_file');
    const enrollPreview = document.getElementById('enroll-fp-preview');
    const enrollPreviewImg = document.getElementById('enroll-fp-preview-img');
    const enrollError = document.getElementById('enroll-fp-error');
    const enrollForm = document.getElementById('fingerprint-enroll-form');

    if (btnLiveEnroll) {
        btnLiveEnroll.addEventListener('click', async () => {
            enrollError.style.display = 'none';
            btnLiveEnroll.disabled = true;
            btnLiveEnroll.textContent = 'Place finger on scanner...';
            try {
                const { base64, dataUrl } = await captureLiveFingerprint();
                enrollHidden.value = base64;
                enrollFile.value = '';
                enrollPreviewImg.src = dataUrl;
                enrollPreview.style.display = 'inline-flex';
            } catch (err) {
                enrollError.style.display = 'block';
                enrollError.textContent = err.message || 'Live scan failed. Ensure the local scanner bridge is running or upload an image.';
            } finally {
                btnLiveEnroll.disabled = false;
                btnLiveEnroll.textContent = 'Scan Finger Live';
            }
        });
    }

    if (enrollFile) {
        enrollFile.addEventListener('change', () => {
            if (enrollFile.files?.length) {
                enrollHidden.value = '';
                enrollPreview.style.display = 'none';
                enrollError.style.display = 'none';
            }
        });
    }

    if (enrollForm) {
        enrollForm.addEventListener('submit', (e) => {
            if (!enrollHidden.value && (!enrollFile.files || !enrollFile.files.length)) {
                e.preventDefault();
                enrollError.style.display = 'block';
                enrollError.textContent = 'Please click "Scan Finger Live" or choose a fingerprint image file first.';
            }
        });
    }

    // Morning fingerprint clock-in form (live scan + upload fallback)
    const fpForm = document.getElementById('fingerprint-clockin-form');
    const fpResult = document.getElementById('fp-clockin-result');
    const fpBtn = document.getElementById('fp-clockin-btn');
    const btnLiveClockin = document.getElementById('btn-live-clockin');
    const clockinHidden = document.getElementById('clockin_image_base64');
    const clockinFile = document.getElementById('fp_clockin_file');
    const clockinPreview = document.getElementById('clockin-fp-preview');
    const clockinPreviewImg = document.getElementById('clockin-fp-preview-img');

    const submitClockIn = async () => {
        if (!clockinHidden.value && (!clockinFile.files || !clockinFile.files.length)) {
            fpResult.style.display = 'block';
            fpResult.style.background = 'rgba(239, 68, 68, 0.14)';
            fpResult.style.color = '#ef4444';
            fpResult.textContent = 'Please scan a finger live or choose a fingerprint image file first.';
            return;
        }

        fpBtn.disabled = true;
        fpBtn.textContent = 'Verifying...';
        fpResult.style.display = 'none';

        try {
            const fd = new FormData(fpForm);
            const res = await fetch('{{ route("attendance.biometrics.clock_in") }}', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                body: fd
            });
            const data = await res.json();
            fpResult.style.display = 'block';
            if (res.ok) {
                fpResult.style.background = 'rgba(16, 185, 129, 0.14)';
                fpResult.style.color = '#10b981';
                fpResult.textContent = `${data.message} (Match score: ${Number(data.score || 0).toFixed(1)})`;
            } else {
                fpResult.style.background = 'rgba(239, 68, 68, 0.14)';
                fpResult.style.color = '#ef4444';
                fpResult.textContent = data.message || 'Verification failed.';
            }
        } catch (err) {
            fpResult.style.display = 'block';
            fpResult.style.background = 'rgba(239, 68, 68, 0.14)';
            fpResult.style.color = '#ef4444';
            fpResult.textContent = 'Network error verifying fingerprint.';
        } finally {
            fpBtn.disabled = false;
            fpBtn.textContent = 'Verify Uploaded Scan & Start Shift';
        }
    };

    if (btnLiveClockin) {
        btnLiveClockin.addEventListener('click', async () => {
            btnLiveClockin.disabled = true;
            btnLiveClockin.textContent = 'Place finger on scanner...';
            fpResult.style.display = 'none';
            try {
                const { base64, dataUrl } = await captureLiveFingerprint();
                clockinHidden.value = base64;
                clockinFile.value = '';
                clockinPreviewImg.src = dataUrl;
                clockinPreview.style.display = 'inline-flex';
                await submitClockIn();
            } catch (err) {
                fpResult.style.display = 'block';
                fpResult.style.background = 'rgba(239, 68, 68, 0.14)';
                fpResult.style.color = '#ef4444';
                fpResult.textContent = err.message || 'Live scan failed. Ensure the local scanner bridge is running or upload an image.';
            } finally {
                btnLiveClockin.disabled = false;
                btnLiveClockin.textContent = 'Scan Finger Live & Start Shift';
            }
        });
    }

    if (clockinFile) {
        clockinFile.addEventListener('change', () => {
            if (clockinFile.files?.length) {
                clockinHidden.value = '';
                clockinPreview.style.display = 'none';
            }
        });
    }

    if (fpForm) {
        fpForm.addEventListener('submit', async (e) => {
            e.preventDefault();
            await submitClockIn();
        });
    }
});
</script>
@endsection
