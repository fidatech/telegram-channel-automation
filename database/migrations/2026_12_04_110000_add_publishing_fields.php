<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('publications', function (Blueprint $table) {
            $table->string('hold_reason', 255)->nullable()->after('status');
            $table->string('send_mode', 12)->nullable()->after('external_id')->comment('photo, preview, text');
            $table->timestamp('publishing_started_at')->nullable()->after('published_at');
            $table->timestamp('edited_at')->nullable()->after('publishing_started_at');
        });
        Schema::table('media_assets', function (Blueprint $table) {
            $table->json('telegram_file_ids')->nullable()->comment('bot id => file_id, to reuse an uploaded photo');
        });
        Schema::table('publication_attempts', function (Blueprint $table) {
            $table->string('action', 12)->default('send')->after('publication_id')->comment('send, edit, delete');
        });
    }

    public function down(): void
    {
        Schema::table('publications', fn (Blueprint $t) => $t->dropColumn(['hold_reason', 'send_mode', 'publishing_started_at', 'edited_at']));
        Schema::table('media_assets', fn (Blueprint $t) => $t->dropColumn('telegram_file_ids'));
        Schema::table('publication_attempts', fn (Blueprint $t) => $t->dropColumn('action'));
    }
};
