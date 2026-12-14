<?php

namespace App\Modules\Stories\Console;

use App\Modules\Stories\Services\StoryService;
use Illuminate\Console\Command;

/**
 * Deletes expired stories + their media. Register/schedule from
 * routes/console.php (snippet in docs/phase6-integration-stories.md):
 *   Schedule::command(PruneExpiredStoriesCommand::class)->hourly();
 * or schedule the service call directly. Expired stories are hidden by
 * the public scope regardless; this only reclaims storage.
 */
class PruneExpiredStoriesCommand extends Command
{
    protected $signature = 'stories:prune-expired';

    protected $description = 'Delete expired astrologer stories and their media files';

    public function handle(StoryService $stories): int
    {
        $count = $stories->pruneExpired();
        $this->info("Pruned {$count} expired stor".($count === 1 ? 'y' : 'ies').'.');

        return self::SUCCESS;
    }
}
