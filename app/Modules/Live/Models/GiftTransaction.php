<?php

namespace App\Modules\Live\Models;

use App\Models\User;
use App\Modules\Astrologers\Models\AstrologerProfile;
use App\Modules\Finance\Models\AstrologerEarning;
use App\Modules\Finance\Models\JournalEntry;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GiftTransaction extends Model
{
    protected $fillable = [
        'uuid', 'gift_id', 'sender_id', 'astrologer_profile_id',
        'live_session_id', 'price_snapshot_paisa', 'commission_paisa',
        'astrologer_amount_paisa', 'commission_percent_bps',
        'idempotency_key', 'status', 'journal_entry_id',
        'astrologer_earning_id',
    ];

    protected function casts(): array
    {
        return [
            'price_snapshot_paisa' => 'integer', 'commission_paisa' => 'integer',
            'astrologer_amount_paisa' => 'integer',
            'commission_percent_bps' => 'integer',
        ];
    }

    public function gift(): BelongsTo
    {
        return $this->belongsTo(Gift::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function astrologerProfile(): BelongsTo
    {
        return $this->belongsTo(AstrologerProfile::class);
    }

    public function liveSession(): BelongsTo
    {
        return $this->belongsTo(LiveSession::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function earning(): BelongsTo
    {
        return $this->belongsTo(AstrologerEarning::class, 'astrologer_earning_id');
    }
}
