<?php

namespace Modules\Restaurant\Console\Commands;

use Illuminate\Console\Command;
use Modules\Business\Models\Business;
use Modules\Restaurant\Models\OutsourceBatch;
use Modules\Restaurant\Services\OutsourceStockService;

class ExpireOutsourcedStockCommand extends Command
{
    protected $signature = 'restaurant:expire-outsourced';

    protected $description = 'Move expired outsourced dishes from stock to Wastage';

    public function handle(OutsourceStockService $stock): int
    {
        // Tomorrow, not today: some businesses are ahead of the server's clock
        $ids = OutsourceBatch::where('quantity_remaining', '>', 0)->whereDate('expires_on', '<', now()->addDay()->toDateString())
            ->distinct()->pluck('business_id');

        foreach (Business::whereIn('id', $ids)->get() as $business) {
            rescue(fn () => $stock->expire($business));
        }

        return self::SUCCESS;
    }
}
