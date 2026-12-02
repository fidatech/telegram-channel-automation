<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// One canonical record per topic, localized versions, image prompts, revisions and import runs.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('code', 20)->unique()->comment('Canonical id, e.g. DP-000001');
            $table->foreignId('category_id')->constrained()->restrictOnDelete();
            $table->foreignId('subcategory_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('topic', 300)->comment('Internal English topic');
            $table->string('topic_normalized', 300);
            $table->char('topic_hash', 64);
            $table->string('format', 40)->index();
            $table->string('length', 20)->default('short');
            $table->json('tags')->nullable();
            $table->text('editorial_objective')->nullable();
            $table->text('internal_summary')->nullable();
            $table->string('evidence_class', 30)->default('popular_concept');
            $table->json('references')->nullable()->comment('Book titles shown as hashtags');
            $table->boolean('is_fictional')->default(false)->comment('Contains an illustrative/hypothetical scenario');
            $table->json('video')->nullable();
            $table->unsignedTinyInteger('priority')->default(5);
            $table->boolean('evergreen')->default(true);
            $table->string('time_slot', 20)->nullable();
            $table->string('status', 20)->default('generated')->index();
            $table->string('source_batch', 40)->nullable()->index();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamp('last_published_at')->nullable()->index();
            $table->unsignedInteger('publish_count')->default(0);
            $table->timestamps();
            $table->softDeletes();
            $table->unique(['brand_id', 'topic_hash']);
            $table->index(['brand_id', 'category_id', 'status']);
        });

        Schema::create('content_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('language_id')->constrained()->restrictOnDelete();
            $table->string('code', 24)->unique()->comment('Localized id, e.g. DP-000001-PS');
            $table->string('title', 255);
            $table->text('hook')->nullable();
            $table->text('body');
            $table->text('takeaway')->nullable();
            $table->text('call_to_action')->nullable();
            $table->json('hashtags')->nullable();
            $table->string('status', 20)->default('pending_review')->index();
            $table->char('content_hash', 64)->index();
            $table->unsignedSmallInteger('word_count')->default(0);
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
            $table->unique(['content_item_id', 'language_id']);
        });

        Schema::create('image_prompts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('content_item_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('prompt');
            $table->text('negative_prompt')->nullable();
            $table->text('alt_text')->nullable();
            $table->string('visual_style', 80)->nullable();
            $table->string('aspect_ratio', 10)->default('1:1');
            $table->string('resolution', 20)->default('1080x1080');
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });

        Schema::create('content_versions', function (Blueprint $table) {
            $table->id();
            $table->morphs('versionable');
            $table->unsignedInteger('revision');
            $table->json('data');
            $table->string('reason', 120)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('content_imports', function (Blueprint $table) {
            $table->id();
            $table->string('file', 255);
            $table->char('checksum', 64);
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('items_total')->default(0);
            $table->unsignedInteger('items_created')->default(0);
            $table->unsignedInteger('items_updated')->default(0);
            $table->unsignedInteger('items_skipped')->default(0);
            $table->unsignedInteger('items_failed')->default(0);
            $table->json('report')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->unique(['file', 'checksum']);
        });
    }

    public function down(): void
    {
        foreach (['content_imports', 'content_versions', 'image_prompts', 'content_translations', 'content_items'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
