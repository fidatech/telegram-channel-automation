<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Image generation: a campaign (1–100 topics, or the daily run) → one task per topic → attempts per provider call.
return new class extends Migration
{
    public function up(): void
    {
        // A first MySQL deploy failed half-way through this migration (index name too long); start clean.
        Schema::dropIfExists('image_generation_attempts');
        Schema::dropIfExists('image_generation_tasks');
        Schema::dropIfExists('image_generation_campaigns');

        Schema::create('image_generation_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('name', 160);
            $table->string('trigger', 20)->default('manual')->comment('manual, single, daily');
            $table->foreignId('image_provider_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model', 160)->nullable();
            $table->string('size', 20)->default('1080x1080');
            $table->unsignedTinyInteger('variations')->default(1);
            $table->text('prompt_suffix')->nullable()->comment('Custom modification added to every prompt');
            $table->boolean('replace_existing')->default(false);
            $table->boolean('auto_approve')->default(false);
            $table->boolean('allow_fallback')->default(true);
            $table->boolean('allow_unknown_cost')->default(false);
            $table->decimal('budget', 10, 4)->nullable();
            $table->decimal('estimated_cost', 10, 4)->nullable();
            $table->decimal('actual_cost', 10, 4)->default(0);
            $table->string('status', 20)->default('running')->index()->comment('running, paused, completed, cancelled');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('image_generation_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('image_generation_campaign_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('image_provider_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 24)->default('pending')->index()
                ->comment('pending, processing, generated, failed, skipped, waiting_quota, paused, cancelled');
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->unsignedInteger('prompt_revision')->nullable();
            $table->char('request_hash', 64)->nullable()->index()->comment('provider+model+prompt revision+size: prevents duplicate paid requests');
            $table->foreignId('media_asset_id')->nullable()->constrained()->nullOnDelete();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->unique(['image_generation_campaign_id', 'content_item_id'], 'img_tasks_campaign_item_unique');
        });

        Schema::create('image_generation_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('image_generation_task_id')->constrained()->cascadeOnDelete();
            $table->foreignId('image_provider_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model', 160)->nullable();
            $table->string('outcome', 20)->comment('success, failed, quota, budget');
            $table->string('provider_request_id', 160)->nullable();
            $table->decimal('cost', 10, 4)->nullable()->comment('estimated; null = unknown');
            $table->unsignedInteger('duration_ms')->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_generation_attempts');
        Schema::dropIfExists('image_generation_tasks');
        Schema::dropIfExists('image_generation_campaigns');
    }
};
