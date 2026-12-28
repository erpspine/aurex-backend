<?php

namespace App\Console\Commands;

use App\Models\Member;
use Illuminate\Console\Command;

class ExpireMemberships extends Command
{
    protected $signature = 'memberships:expire {--dry-run : List members that would be expired without updating them}';

    protected $description = 'Mark Active memberships whose expiry date has passed as Expired';

    public function handle(): int
    {
        // A paid renewal sets the status back to Active (PaymentController).
        $query = Member::query()
            ->where('membership_status', 'Active')
            ->whereNotNull('expiry_date')
            ->whereDate('expiry_date', '<', now()->toDateString());

        if ($this->option('dry-run')) {
            foreach ($query->orderBy('expiry_date')->get(['full_name', 'expiry_date']) as $member) {
                $this->line("DRY RUN: {$member->full_name} (expired {$member->expiry_date->toDateString()})");
            }

            return self::SUCCESS;
        }

        $count = $query->update([
            'membership_status' => 'Expired',
            'updated_at' => now(),
        ]);

        $this->info("Marked {$count} membership(s) as Expired.");

        return self::SUCCESS;
    }
}
