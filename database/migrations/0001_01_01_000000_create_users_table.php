<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sessions for SESSION_DRIVER=database (CSRF on upload and delete depends on them).
 * The app has no user accounts: `user_id` is the framework's session column and always stays null.
 *
 * The file keeps its original name `create_users_table` on purpose: databases migrated before
 * users were removed have it recorded in `migrations`, so they skip it instead of trying to
 * create `sessions` again. Renaming it breaks `migrate` on every existing database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};
