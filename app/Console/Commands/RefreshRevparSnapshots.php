<?php

namespace App\Console\Commands;

use App\Services\HotelInventoryService;
use Illuminate\Console\Command;

class RefreshRevparSnapshots extends Command
{
    protected $signature = 'hotel:refresh-revpar {--tenant= : Optional tenant ID} {--days=30 : Forward days to snapshot}';
    protected $description = 'Phase 4: Nightly refresh of RevPAR & occupancy snapshots (outside booking path)';

    public function handle(HotelInventoryService $service): int
    {
        $tenantId = $this->option('tenant') !== null ? (int) $this->option('tenant') : null;
        $days = max(1, (int) $this->option('days'));
        $count = $service->refreshRevparSnapshots($tenantId, $days);

        $this->info("Refreshed {$count} RevPAR daily snapshot row(s).");
        return self::SUCCESS;
    }
}
