<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 — Vedic astrology engine: birth profiles, saved report
 * snapshots (reproducibility), calculation/API usage + failure logs and
 * editorial horoscope content.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('birth_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('gender', 16)->nullable();
            $table->date('birth_date');
            $table->time('birth_time')->nullable();
            $table->boolean('time_unknown')->default(false);
            $table->string('time_accuracy', 16)->default('exact');
            $table->string('birth_place');
            $table->foreignId('country_id')->nullable()->constrained()->nullOnDelete();
            $table->string('country_code', 2)->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->string('timezone', 64)->default('Asia/Kathmandu');
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
            $table->index(['user_id', 'is_primary']);
        });

        Schema::create('astrology_reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('birth_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('second_birth_profile_id')->nullable()->constrained('birth_profiles')->nullOnDelete();
            $table->string('type', 24); // kundli | matchmaking
            $table->string('provider', 32);
            $table->string('ayanamsa', 32)->default('lahiri');
            $table->string('chart_style', 16)->default('north');
            $table->string('input_hash', 64)->index();
            $table->json('input');
            $table->json('result');
            $table->unsignedBigInteger('price_paisa')->default(0);
            $table->string('currency', 3)->default('NPR');
            $table->timestamps();
            $table->index(['user_id', 'type']);
        });

        Schema::create('astrology_calculation_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider', 32);
            $table->string('operation', 48);
            $table->string('status', 16); // success | failure | cache_hit | fallback
            $table->string('input_hash', 64)->nullable()->index();
            $table->text('error')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamps();
            $table->index(['provider', 'status']);
        });

        Schema::create('horoscope_contents', function (Blueprint $table) {
            $table->id();
            $table->string('period', 16); // daily | weekly | monthly | yearly
            $table->string('sign', 16);   // aries … pisces
            $table->string('locale', 5);  // en | ne | hi
            $table->string('title');
            $table->text('body');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->boolean('is_published')->default(false);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['period', 'sign', 'locale', 'is_published']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('horoscope_contents');
        Schema::dropIfExists('astrology_calculation_logs');
        Schema::dropIfExists('astrology_reports');
        Schema::dropIfExists('birth_profiles');
    }
};
