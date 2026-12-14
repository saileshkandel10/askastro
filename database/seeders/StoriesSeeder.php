<?php

namespace Database\Seeders;

use App\Modules\Identity\Models\Permission;
use App\Modules\Identity\Models\Role;
use App\Modules\Settings\Models\Setting;
use App\Modules\Settings\Models\SettingGroup;
use App\Modules\Settings\Services\SettingsService;
use Illuminate\Database\Seeder;

/**
 * Phase 6 Module D — Stories settings + permissions. Idempotent and
 * value-preserving. No stories are seeded (no fake content).
 *
 * NOTE for the coordinator: RolePermissionSeeder syncs each system
 * role's permissions from config('askastro.permissions') + its MATRIX,
 * so the three slugs below must ALSO be added there (exact snippets in
 * docs/phase6-integration-stories.md) or a re-seed will detach them.
 * This seeder attaches them directly so the module works standalone.
 */
class StoriesSeeder extends Seeder
{
    /** slug => [group, name] */
    public const PERMISSIONS = [
        'stories.create' => ['stories', 'Create astrologer stories'],
        'stories.moderate' => ['stories', 'Moderate astrologer stories'],
        'stories.admin.view' => ['stories', 'View stories admin and Phase 6 reports'],
    ];

    /** role slug => permission slugs */
    public const ROLE_GRANTS = [
        'astrologer' => ['stories.create'],
        'content_manager' => ['stories.moderate', 'stories.admin.view'],
        'admin' => ['stories.create', 'stories.moderate', 'stories.admin.view'],
        'super_admin' => ['stories.create', 'stories.moderate', 'stories.admin.view'],
    ];

    /** key => [value, type, label, description] */
    public const SETTINGS = [
        'stories.expiry_hours' => [24, 'integer', 'Story expiry (hours)', 'Lifetime of an approved story, counted from approval.'],
        'stories.auto_approve' => [false, 'boolean', 'Auto-approve stories', 'Off = stories wait in the moderation queue. On = approved immediately.'],
        'stories.max_photo_mb' => [5, 'integer', 'Max story photo size (MB)', 'jpg/png/webp.'],
        'stories.max_video_mb' => [25, 'integer', 'Max story video size (MB)', 'mp4/webm.'],
        'stories.caption_max_length' => [280, 'integer', 'Story caption max length', 'Characters.'],
        'stories.disk' => ['public', 'string', 'Story media disk', 'Filesystem disk for story media: public (local) or s3. Stored per story.'],
    ];

    public function run(): void
    {
        $permissions = [];
        foreach (self::PERMISSIONS as $slug => [$group, $name]) {
            $permissions[$slug] = Permission::query()->updateOrCreate(
                ['slug' => $slug],
                ['name' => $name, 'group' => $group],
            );
        }

        foreach (self::ROLE_GRANTS as $roleSlug => $slugs) {
            $role = Role::query()->where('slug', $roleSlug)->first();
            if ($role) {
                $role->permissions()->syncWithoutDetaching(
                    collect($slugs)->map(fn (string $slug) => $permissions[$slug]->id)->all()
                );
            }
        }

        $group = SettingGroup::query()->updateOrCreate(
            ['key' => 'stories'],
            ['name' => 'Stories', 'description' => 'Astrologer stories: expiry, moderation, upload limits, media disk.', 'sort_order' => 120],
        );

        $sort = 0;
        foreach (self::SETTINGS as $key => [$value, $type, $label, $description]) {
            $sort += 10;
            $setting = Setting::query()->firstOrCreate(
                ['key' => $key],
                [
                    'value' => Setting::encodeValue($value),
                    'type' => $type,
                    'group' => 'stories',
                    'setting_group_id' => $group->id,
                    'is_public' => false,
                    'is_encrypted' => false,
                    'label' => $label,
                    'description' => $description,
                    'sort_order' => $sort,
                ],
            );
            // Refresh metadata only; preserve admin-edited values.
            $setting->fill([
                'type' => $type,
                'group' => 'stories',
                'setting_group_id' => $group->id,
                'label' => $label,
                'description' => $description,
                'sort_order' => $sort,
            ])->save();
        }

        app(SettingsService::class)->forgetCache();
    }
}
