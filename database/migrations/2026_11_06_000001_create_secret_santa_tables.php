<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_admin')->default(false);
        });
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            $table->date('exchange_date')->nullable();
            $table->enum('status', ['configuration', 'registration', 'drawing', 'finished'])->default('configuration');
            $table->unsignedBigInteger('lock_version')->default(0);
            $table->timestamp('registration_closed_at')->nullable();
            $table->timestamps();
        });
        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('email')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'email']);
            $table->unique(['event_id', 'id']);
        });
        Schema::create('invitations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->constrained()->cascadeOnDelete();
            $table->string('code_hash', 64)->unique();
            // DATETIME avoids legacy servers auto-updating the first non-null TIMESTAMP.
            $table->dateTime('expires_at');
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
        Schema::create('gift_lists', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamps();
        });
        Schema::create('gift_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('gift_list_id')->constrained()->cascadeOnDelete();
            $table->string('title', 150);
            $table->text('notes')->nullable();
            $table->string('url', 2048)->nullable();
            $table->timestamps();
        });
        if (DB::getDriverName() === 'mysql') {
            Schema::create('assignments', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('event_id')->constrained()->restrictOnDelete();
                $table->unsignedBigInteger('giver_id');
                $table->unsignedBigInteger('receiver_id');
                $table->timestamps();
                $table->unique(['event_id', 'giver_id']);
                $table->unique(['event_id', 'receiver_id']);
                // Default InnoDB NO ACTION is restrictive and permits the CHECK below.
                $table->foreign(['event_id', 'giver_id'])->references(['event_id', 'id'])->on('participants');
                $table->foreign(['event_id', 'receiver_id'])->references(['event_id', 'id'])->on('participants');
            });
            DB::statement('ALTER TABLE assignments ADD CONSTRAINT assignments_no_self CHECK (giver_id <> receiver_id)');

            return;
        }

        // SQLite requires a table declaration for CHECK and composite foreign keys.
        DB::statement('CREATE TABLE assignments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            event_id INTEGER NOT NULL REFERENCES events(id) ON DELETE CASCADE,
            giver_id INTEGER NOT NULL,
            receiver_id INTEGER NOT NULL,
            created_at DATETIME,
            updated_at DATETIME,
            UNIQUE(event_id, giver_id),
            UNIQUE(event_id, receiver_id),
            CHECK(giver_id <> receiver_id),
            FOREIGN KEY(event_id, giver_id) REFERENCES participants(event_id, id) ON DELETE RESTRICT,
            FOREIGN KEY(event_id, receiver_id) REFERENCES participants(event_id, id) ON DELETE RESTRICT
        )');
    }

    public function down(): void
    {
        foreach (['assignments', 'gift_items', 'gift_lists', 'invitations', 'participants', 'events'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('is_admin'));
    }
};
