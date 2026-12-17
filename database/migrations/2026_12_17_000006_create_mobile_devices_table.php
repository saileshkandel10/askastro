<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Phase 12: native mobile device registrations (FCM/APNs push tokens).
 *  Separate from web-push subscriptions and from login device tracking. */
return new class extends Migration {
    public function up(): void {
        if (Schema::hasTable('mobile_devices')) return;
        Schema::create('mobile_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('device_id', 128); // client-generated install UUID
            $t->string('platform', 16); // android|ios
            $t->string('push_token', 512)->nullable();
            $t->string('push_provider', 16)->nullable(); // fcm|apns
            $t->string('app_version', 32)->nullable();
            $t->string('build_number', 32)->nullable();
            $t->string('os_version', 64)->nullable();
            $t->string('device_model', 128)->nullable();
            $t->string('locale', 8)->default('en');
            $t->string('timezone', 64)->nullable();
            $t->boolean('notifications_enabled')->default(true);
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'device_id']);
            $t->index(['platform', 'notifications_enabled']);
            $t->index('push_token');
        });
    }
    public function down(): void { Schema::dropIfExists('mobile_devices'); }
};
