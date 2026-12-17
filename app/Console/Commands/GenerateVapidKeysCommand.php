<?php

namespace App\Console\Commands;

use App\Modules\Notifications\Services\WebPushSender;
use Illuminate\Console\Command;

/**
 * Generate a VAPID keypair for Web Push. Keys are printed once for the
 * operator to paste into Admin → Settings → notifications
 * (push_vapid_public_key / push_vapid_private_key, private is stored
 * encrypted) plus a push_vapid_subject like mailto:ops@example.com.
 * Rotating keys invalidates existing browser subscriptions.
 */
class GenerateVapidKeysCommand extends Command
{
    protected $signature = 'push:generate-vapid-keys';

    protected $description = 'Generate a VAPID keypair for Web Push (paste into notification settings)';

    public function handle(): int
    {
        $keys = WebPushSender::generateVapidKeys();
        $this->info('VAPID public key (notifications.push_vapid_public_key):');
        $this->line($keys['public_key']);
        $this->info('VAPID private key (notifications.push_vapid_private_key, encrypted at rest):');
        $this->line($keys['private_key']);
        $this->warn('Also set notifications.push_vapid_subject (e.g. mailto:ops@your-domain) and notifications.push_enabled=true.');

        return self::SUCCESS;
    }
}
