<?php

namespace App\Modules\Notifications\Models;

use Database\Factories\NotificationTemplateFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class NotificationTemplate extends Model
{
    /** @use HasFactory<NotificationTemplateFactory> */
    use HasFactory;

    public const CHANNELS = ['mail', 'database', 'sms', 'push'];

    protected $fillable = ['key', 'locale', 'channel', 'subject', 'body', 'placeholders'];

    protected function casts(): array
    {
        return ['placeholders' => 'array'];
    }

    protected static function newFactory(): NotificationTemplateFactory
    {
        return NotificationTemplateFactory::new();
    }

    /**
     * Render {{placeholder}} tokens. Unknown tokens are left untouched so a
     * missing value is visible rather than silently blank.
     *
     * @param  array<string, scalar|null>  $values
     */
    public function render(array $values): array
    {
        $replace = function (?string $text) use ($values): ?string {
            if ($text === null) {
                return null;
            }

            return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_.-]+)\s*\}\}/', function (array $m) use ($values) {
                return array_key_exists($m[1], $values) ? (string) $values[$m[1]] : $m[0];
            }, $text);
        };

        return ['subject' => $replace($this->subject), 'body' => $replace($this->body)];
    }
}
