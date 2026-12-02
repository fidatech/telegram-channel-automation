<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Image providers and the media library. Image generation campaigns/tasks arrive with Phase 4.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_providers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('driver', 40)->comment('openai, gemini, fal, replicate, together, cloudflare, huggingface, comfyui, manual');
            $table->string('endpoint', 255)->nullable();
            $table->text('api_key')->nullable()->comment('Encrypted');
            $table->string('account_label', 120)->nullable();
            $table->string('model', 160)->nullable();
            $table->json('settings')->nullable();
            $table->boolean('is_free')->default(false);
            $table->boolean('enabled')->default(false);
            $table->unsignedSmallInteger('priority')->default(10);
            $table->unsignedSmallInteger('max_concurrency')->default(2);
            $table->unsignedInteger('daily_quota')->nullable();
            $table->unsignedInteger('monthly_quota')->nullable();
            $table->decimal('cost_per_image', 10, 4)->nullable()->comment('null = unknown');
            $table->decimal('daily_budget', 10, 2)->nullable();
            $table->decimal('monthly_budget', 10, 2)->nullable();
            $table->unsignedSmallInteger('timeout_seconds')->default(120);
            $table->timestamps();
        });

        Schema::create('media_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('content_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('media_assets')->nullOnDelete()->comment('Base image this variant was made from');
            $table->string('variant', 20)->default('BASE')->comment('BASE, PS, DA, …');
            $table->string('disk', 30)->default('public');
            $table->string('path', 255);
            $table->string('mime', 60);
            $table->unsignedSmallInteger('width')->nullable();
            $table->unsignedSmallInteger('height')->nullable();
            $table->unsignedInteger('size')->default(0);
            $table->char('sha256', 64)->index();
            $table->string('phash', 32)->nullable()->index();
            $table->string('source', 20)->default('upload')->comment('upload, import, provider, template');
            $table->foreignId('image_provider_id')->nullable()->constrained()->nullOnDelete();
            $table->string('model', 160)->nullable();
            $table->string('provider_request_id', 160)->nullable();
            $table->text('prompt_snapshot')->nullable();
            $table->unsignedInteger('prompt_revision')->nullable();
            $table->decimal('cost', 10, 4)->nullable();
            $table->string('status', 20)->default('pending_approval')->index();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['content_item_id', 'variant', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('media_assets');
        Schema::dropIfExists('image_providers');
    }
};
