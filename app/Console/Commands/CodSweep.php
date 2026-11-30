<?php

namespace App\Console\Commands;

use App\Modules\PartnerCouriers\CodService;
use Illuminate\Console\Command;

/** Cash on delivery: mark cash jobs, record cash collected at drop-off, settle from courier wallets, handle overdue. */
class CodSweep extends Command
{
    protected $signature = 'cod:sweep';

    protected $description = 'Cash on delivery: record collections, settle from courier wallets, block overdue companies from cash jobs';

    public function handle(CodService $cod): int
    {
        $r = $cod->sweep();
        $this->info(collect($r)->map(fn ($v, $k) => "{$k}: {$v}")->implode(', '));

        return self::SUCCESS;
    }
}
