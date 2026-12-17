<?php
namespace App\Modules\Mobile\Models;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
class MobileDevice extends Model {
    protected $fillable = ['user_id','device_id','platform','push_token','push_provider',
        'app_version','build_number','os_version','device_model','locale','timezone',
        'notifications_enabled','last_seen_at'];
    protected $hidden = ['push_token']; // never serialized back to clients
    protected function casts(): array {
        return ['notifications_enabled' => 'boolean', 'last_seen_at' => 'datetime'];
    }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function toApiArray(): array {
        return [
            'device_id' => $this->device_id, 'platform' => $this->platform,
            'has_push_token' => $this->push_token !== null && $this->push_token !== '',
            'push_provider' => $this->push_provider,
            'app_version' => $this->app_version, 'build_number' => $this->build_number,
            'os_version' => $this->os_version, 'device_model' => $this->device_model,
            'locale' => $this->locale, 'timezone' => $this->timezone,
            'notifications_enabled' => (bool) $this->notifications_enabled,
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
