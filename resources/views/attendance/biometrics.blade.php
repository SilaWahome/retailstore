@extends('layouts.app')

@section('title', 'Biometrics, QR Attendance & Shop Geofence')

@section('content')
<div class="page-header">
    <div>
        <h1 class="page-title">Biometrics, QR Attendance & Shop Geofence</h1>
        <p style="color: var(--text-muted); font-size: 0.9rem; margin-top: 0.25rem;">
            Manage staff fingerprints (AFIS), pin shop GPS coordinates for QR clock-in/out, and monitor hours in office.
        </p>
    </div>
    <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
        <a href="{{ route('attendance.biometrics.export_attendance', $tenantId ? ['tenant_id' => $tenantId] : []) }}" class="btn-secondary" style="text-decoration: none; font-size: 0.82rem; font-weight: 600;">
            Export Attendance CSV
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

<div class="grid-2" style="margin-bottom: 2rem; align-items: start;">
    {{-- 1. Morning Fingerprint Clock-In & Shift Start --}}
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.15rem; font-weight: 700;">Morning Fingerprint Clock-In & Shift Start</h2>
            <p style="color: var(--text-muted); font-size: 0.84rem; margin-top: 0.2rem;">
                Press/upload a fingerprint scan to clock in automatically, start your shift, and unlock system access.
            </p>
        </div>
        <div class="panel-body" style="display: flex; flex-direction: column; gap: 1rem;">
            <form id="fingerprint-clockin-form" style="display: flex; flex-direction: column; gap: 0.9rem;">
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="fp_clockin_branch">Branch (Optional)</label>
                    <select class="form-input" id="fp_clockin_branch" name="branch_id">
                        <option value="">Default Branch</option>
                        @foreach($branches as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" style="margin: 0;">
                    <label class="form-label" for="fp_clockin_file">Fingerprint Scan (PNG/BMP/JPG or Scanner Agent)</label>
                    <input class="form-input" type="file" id="fp_clockin_file" name="fingerprint_image" accept="image/png,image/bmp,image/jpeg,image/webp" required>
                </div>
                <button type="submit" class="btn-primary" id="fp-clockin-btn" style="align-self: flex-start; width: auto;">
                    Verify Fingerprint & Start Shift
                </button>
            </form>
            <div id="fp-clockin-result" style="display: none; padding: 0.85rem 1rem; border-radius: 10px; font-size: 0.9rem; font-weight: 600;"></div>
        </div>
    </div>

    {{-- 2. Enroll Fingerprint (Superadmin & Admin) --}}
    <div class="glass-panel">
        <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
            <h2 style="font-size: 1.15rem; font-weight: 700;">Enroll Person Fingerprint</h2>
            <p style="color: var(--text-muted); font-size: 0.84rem; margin-top: 0.2rem;">
                Superadmin &amp; Admins store person names and AFIS templates so access can be granted or revoked anytime.
            </p>
        </div>
        <form action="{{ route('attendance.biometrics.enroll') }}" method="POST" enctype="multipart/form-data" class="panel-body" style="display: flex; flex-direction: column; gap: 0.9rem;">
            @csrf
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
                    <label class="form-label" for="enroll_fp_file">Fingerprint Scan Image *</label>
                    <input class="form-input" type="file" id="enroll_fp_file" name="fingerprint_image" accept="image/png,image/bmp,image/jpeg,image/webp" required>
                </div>
            </div>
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
                    <div class="branch-qr-box" data-token="{{ $branch->qr_token }}" style="background: #fff; padding: 10px; border-radius: 8px; display: inline-block;"></div>
                    <code style="font-size: 0.72rem; margin-top: 0.6rem; color: var(--text-muted); word-break: break-all;">{{ $branch->qr_token }}</code>
                    <p style="font-size: 0.75rem; color: var(--text-muted); margin-top: 0.4rem;">
                        Staff scan this QR via the mobile APK on arrival &amp; departure.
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
    <div class="custom-table-container" style="overflow-x: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Person Name</th>
                    <th>Linked Staff</th>
                    <th>Branch</th>
                    <th>Enrolled By</th>
                    <th>Status</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($templates as $tpl)
                    <tr>
                        <td style="font-weight: 700;">{{ $tpl->person_name }}</td>
                        <td>{{ $tpl->user?->name ?? 'Unlinked' }}</td>
                        <td>{{ $tpl->branch?->name ?? 'All Branches' }}</td>
                        <td>{{ $tpl->enrolledBy?->name ?? 'System' }}</td>
                        <td>
                            @if($tpl->is_revoked)
                                <span class="badge" style="background: rgba(239, 68, 68, 0.15); color: #ef4444;">REVOKED</span>
                            @else
                                <span class="badge" style="background: rgba(16, 185, 129, 0.15); color: #10b981;">ACTIVE</span>
                            @endif
                        </td>
                        <td>
                            @if($canAdminBiometrics)
                                <form action="{{ route('attendance.biometrics.revoke', $tpl) }}" method="POST" style="margin: 0;">
                                    @csrf
                                    <button type="submit" class="btn-secondary" style="padding: 0.35rem 0.75rem; font-size: 0.78rem; cursor: pointer; color: {{ $tpl->is_revoked ? '#10b981' : '#ef4444' }};">
                                        {{ $tpl->is_revoked ? 'Restore Access' : 'Revoke Access' }}
                                    </button>
                                </form>
                            @else
                                <span style="font-size: 0.78rem; color: var(--text-muted); font-style: italic;">Admin Only</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align: center; color: var(--text-muted); padding: 1.75rem;">No fingerprints enrolled yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

{{-- 5. Daily Attendance & Hours in Office --}}
<div class="glass-panel" style="margin-bottom: 2rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border);">
        <h2 style="font-size: 1.15rem; font-weight: 700;">Daily Clock-In, Shift Start &amp; Hours in Office</h2>
    </div>
    <div class="custom-table-container" style="overflow-x: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Date</th>
                    <th>Person / Staff</th>
                    <th>Clock In</th>
                    <th>Shift Started (Fingerprint)</th>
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
                            {{ $att->check_in ?? '-' }}
                            @if($att->clock_in_method)
                                <span style="font-size: 0.72rem; color: var(--text-muted);">({{ strtoupper($att->clock_in_method) }})</span>
                            @endif
                        </td>
                        <td>{{ $att->shift_started_at ? $att->shift_started_at->format('H:i:s') : '-' }}</td>
                        <td>{{ $att->check_out ?? '-' }}</td>
                        <td style="font-weight: 700; color: var(--primary);">
                            {{ $att->hours_worked !== null ? number_format($att->hours_worked, 2) . ' hrs' : '-' }}
                        </td>
                        <td><span class="badge">{{ strtoupper($att->status) }}</span></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" style="text-align: center; color: var(--text-muted); padding: 1.75rem;">No attendance records yet.</td>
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
    <div class="custom-table-container" style="overflow-x: auto;">
        <table class="custom-table">
            <thead>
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

    // Morning fingerprint clock-in form
    const fpForm = document.getElementById('fingerprint-clockin-form');
    const fpResult = document.getElementById('fp-clockin-result');
    const fpBtn = document.getElementById('fp-clockin-btn');
    if (fpForm) {
        fpForm.addEventListener('submit', async (e) => {
            e.preventDefault();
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
                fpBtn.textContent = 'Verify Fingerprint & Start Shift';
            }
        });
    }
});
</script>
@endsection
