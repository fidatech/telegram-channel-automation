<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * slot_key ("<slot id>@<local date>") marks which daily slot a publication occupies, so the scheduler never fills a
 * slot twice — even after the post was moved to another time. Duplicate posts per channel are prevented in the
 * scheduler instead of by a unique index, so a cancelled post can be scheduled again later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->string('slot_key', 40)->nullable()->after('publishing_slot_id');
            $table->unique(['channel_id', 'slot_key']);
            $table->index(['channel_id', 'content_item_id']);
        });
        Schema::table('publications', function (Blueprint $table) {
            $table->dropUnique(['channel_id', 'content_item_id']);
        });
    }

    public function down(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->dropUnique(['channel_id', 'slot_key']);
            $table->dropColumn('slot_key');
        });
    }
};
