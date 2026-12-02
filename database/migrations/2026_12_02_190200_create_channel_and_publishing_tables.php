<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Bots, channels (any platform), time slots, publications and their attempts (outbox).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_bots', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('username', 64)->nullable();
            $table->text('token')->comment('Encrypted');
            $table->boolean('is_active')->default(true);
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
        });

        Schema::create('channels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('language_id')->constrained()->restrictOnDelete();
            $table->string('platform', 20)->default('telegram')->index();
            $table->string('name', 160);
            $table->string('handle', 120)->nullable()->comment('@username or page handle');
            $table->string('external_id', 64)->nullable()->comment('Telegram chat id, Facebook page id…');
            $table->foreignId('telegram_bot_id')->nullable()->constrained()->nullOnDelete();
            $table->string('timezone', 40)->default('Asia/Kabul');
            $table->string('signature', 160)->nullable();
            $table->string('missing_image_policy', 30)->default('notify_and_hold');
            $table->boolean('is_active')->default(false);
            $table->boolean('is_paused')->default(false);
            $table->json('settings')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('publishing_slots', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->time('local_time');
            $table->string('label', 80)->nullable();
            $table->json('formats')->nullable()->comment('Preferred content formats for this slot');
            $table->json('weekdays')->nullable()->comment('null = every day; 0=Sun … 6=Sat');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('publications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_translation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('publishing_slot_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('scheduled_at')->index()->comment('UTC');
            $table->string('status', 20)->default('scheduled')->index();
            $table->uuid('idempotency_key')->unique();
            $table->string('external_id', 64)->nullable();
            $table->longText('rendered_text')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['channel_id', 'content_item_id']);
            $table->index(['channel_id', 'status', 'scheduled_at']);
        });

        Schema::create('publication_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('publication_id')->constrained()->cascadeOnDelete();
            $table->string('outcome', 20)->comment('success, failed, uncertain');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('error')->nullable();
            $table->json('response')->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['publication_attempts', 'publications', 'publishing_slots', 'channels', 'telegram_bots'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
