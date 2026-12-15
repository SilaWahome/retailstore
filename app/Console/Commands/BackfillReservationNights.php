<?php

namespace App\Console\Commands;

use App\Services\HotelInventoryService;
use Illuminate\Console\Command;

class BackfillReservationNights extends Command
{
    protected $signature = 'hotel:backfill-nights {--tenant= : Optional tenant ID to backfill}';
    protected $description = 'Phase 3: Idempotently expand active hotel bookings into reservation_nights with night-count and negative-availability guards';

    public function handle(HotelInventoryService $service): int
    {
        $tenantId = $this->option('tenant') !== null ? (int) $this->option('tenant') : null;
        $result = $service->backfillReservationNights($tenantId);

        $this->info("Bookings processed: {$result['bookings_processed']}");
        $this->info("Nights inserted: {$result['nights_inserted']}");

        if (!empty($result['night_count_mismatches'])) {
            $this->error('Night-count mismatches detected:');
            $this->line(json_encode($result['night_count_mismatches'], JSON_PRETTY_PRINT));
            return self::FAILURE;
        }

        if (!empty($result['negative_availability_dates'])) {
            $this->error('Negative availability detected (overlapping bookings):');
            $this->line(json_encode($result['negative_availability_dates'], JSON_PRETTY_PRINT));
            return self::FAILURE;
        }

        $this->info('All backfill guards passed.');
        return self::SUCCESS;
    }
}
