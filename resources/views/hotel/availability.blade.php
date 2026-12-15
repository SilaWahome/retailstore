@extends('layouts.app')

@section('title', 'Hotel Availability & Rate Calendar')

@section('content')
<div class="page-header" style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 1rem;">
    <div>
        <h1 class="page-title">Dated Room Availability &amp; Rate Fences</h1>
        <p style="color: var(--text-muted); font-size: 0.9rem;">Allotment (excluding OOO rooms), sold nights, remaining inventory, rate calendar fences, and RevPAR snapshots.</p>
    </div>
</div>

@if(!empty($divergences))
<div class="glass-panel panel-body" style="margin-bottom: 1.25rem; border-left: 4px solid var(--accent-amber);">
    <strong>Availability Diff Notice:</strong> {{ count($divergences) }} date(s) differ between legacy bookings and <code>reservation_nights</code>. Run <code>php artisan hotel:backfill-nights</code> to reconcile.
</div>
@endif

@foreach($matrix as $rt)
<div class="glass-panel" style="margin-bottom: 1.5rem; overflow: hidden;">
    <div class="panel-body" style="border-bottom: 1px solid var(--card-border); display: flex; justify-content: space-between; align-items: center;">
        <div>
            <h2 style="font-size: 1.1rem; font-weight: 700;">{{ $rt['room_type_name'] }}</h2>
            <span style="font-size: 0.82rem; color: var(--text-muted);">Sellable Allotment: {{ $rt['allotment'] }} | Out-of-Order: {{ $rt['ooo_count'] }}</span>
        </div>
    </div>
    <div class="custom-table-container" style="overflow-x: auto;">
        <table class="custom-table">
            <thead>
                <tr>
                    <th>Stay Date</th>
                    <th>Allotment</th>
                    <th>Sold</th>
                    <th>Remaining</th>
                    <th>Occupancy</th>
                    <th>Rate</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($rt['days'] as $day)
                    <tr>
                        <td style="font-weight: 600;">{{ $day['stay_date'] }}</td>
                        <td>{{ $day['allotment'] }}</td>
                        <td>{{ $day['sold'] }}</td>
                        <td style="font-weight: 700; color: {{ $day['remaining'] <= 0 ? '#fca5a5' : 'var(--accent-emerald)' }};">{{ $day['remaining'] }}</td>
                        <td>{{ number_format($day['occupancy_pct'], 1) }}%</td>
                        <td>{{ number_format($day['price'], 2) }}</td>
                        <td>
                            @if($day['closed'])
                                <span class="badge badge-cancelled">CLOSED</span>
                            @else
                                <span class="badge badge-received">OPEN</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endforeach
@endsection
