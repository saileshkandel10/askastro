<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setting_groups', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('settings', function (Blueprint $table) {
            $table->foreignId('setting_group_id')->nullable()->after('group')
                ->constrained()->nullOnDelete();
            // type: string|text|boolean|integer|decimal|json|image|file
            // (legacy 'float'/'array' rows are normalised by the seeder)
            $table->boolean('is_encrypted')->default(false)->after('is_public');
            $table->unsignedInteger('sort_order')->default(0)->after('is_encrypted');
            $table->string('label')->nullable()->after('sort_order');
            $table->index(['setting_group_id', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::table('settings', function (Blueprint $table) {
            $table->dropForeign(['setting_group_id']);
            $table->dropIndex(['setting_group_id', 'sort_order']);
            $table->dropColumn(['setting_group_id', 'is_encrypted', 'sort_order', 'label']);
        });

        Schema::dropIfExists('setting_groups');
    }
};
