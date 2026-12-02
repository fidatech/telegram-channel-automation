<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Brands, languages, categories, tags, settings and the audit log.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brands', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->string('niche', 60)->default('psychology');
            $table->string('code_prefix', 6)->unique()->comment('Canonical id prefix, e.g. DP → DP-000001');
            $table->text('description')->nullable();
            $table->string('logo_path')->nullable();
            $table->json('colors')->nullable();
            $table->json('settings')->nullable()->comment('Editorial rules, image instructions, signatures');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('languages', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique()->comment('BCP-47: ps, fa-AF, en');
            $table->string('suffix', 4)->unique()->comment('Used in localized ids: PS, DA, EN');
            $table->string('name', 60);
            $table->string('native_name', 60);
            $table->enum('direction', ['rtl', 'ltr'])->default('rtl');
            $table->text('writing_instructions')->nullable()->comment('Tone, vocabulary and style rules for writers and AI');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('brand_language', function (Blueprint $table) {
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('language_id')->constrained()->cascadeOnDelete();
            $table->string('display_name', 120)->nullable()->comment('Brand name in this language, e.g. د ذهن رازونه');
            $table->string('signature', 160)->nullable();
            $table->json('default_hashtags')->nullable();
            $table->primary(['brand_id', 'language_id']);
        });

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('categories')->nullOnDelete();
            $table->string('slug', 120);
            $table->string('name', 120);
            $table->string('name_ps', 160)->nullable();
            $table->string('name_fa', 160)->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('target_count')->default(0)->comment('Planned number of canonical topics');
            $table->unsignedSmallInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['brand_id', 'slug']);
            $table->index(['brand_id', 'parent_id']);
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('brand_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 120);
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['brand_id', 'slug']);
        });

        Schema::create('system_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key', 120)->unique();
            $table->json('value')->nullable();
            $table->string('group', 60)->default('general')->index();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 80)->index();
            $table->nullableMorphs('subject');
            $table->json('data')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'system_settings', 'tags', 'categories', 'brand_language', 'languages', 'brands'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
