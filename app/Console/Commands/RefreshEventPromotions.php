<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Events\RefreshPromotionPages;
use Illuminate\Console\Command;

final class RefreshEventPromotions extends Command
{
    protected $signature = 'events:refresh-promotions';

    protected $description = 'Refresh the public pages when an event promotion has started or ended';

    public function handle(RefreshPromotionPages $refresh): int
    {
        $this->info($refresh->handle() ? 'A promotion started or ended: pages refreshed.' : 'Nothing to do.');

        return self::SUCCESS;
    }
}
