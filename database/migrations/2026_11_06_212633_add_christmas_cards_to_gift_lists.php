<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('gift_lists', 'tree_seen_at')) {
            Schema::table('gift_lists', fn (Blueprint $table) => $table->timestamp('tree_seen_at')->nullable());
        }
        if (! Schema::hasColumn('gift_lists', 'ornament_hook')) {
            Schema::table('gift_lists', fn (Blueprint $table) => $table->unsignedInteger('ornament_hook')->nullable());
        }
        if (! Schema::hasColumn('gift_items', 'position')) {
            Schema::table('gift_items', fn (Blueprint $table) => $table->unsignedTinyInteger('position')->nullable());
        }
        if (! Schema::hasIndex('gift_items', 'gift_items_gift_list_id_position_unique')) {
            Schema::table('gift_items', fn (Blueprint $table) => $table->unique(['gift_list_id', 'position']));
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('
                UPDATE gift_items
                JOIN (
                    SELECT id, ROW_NUMBER() OVER (PARTITION BY gift_list_id ORDER BY id) AS slot
                    FROM gift_items
                ) AS ranked ON ranked.id = gift_items.id
                SET gift_items.position = ranked.slot
                WHERE ranked.slot <= 5 AND gift_items.position IS NULL
            ');

            return;
        }

        DB::statement('
            WITH ranked AS (
                SELECT id, ROW_NUMBER() OVER (PARTITION BY gift_list_id ORDER BY id) AS slot
                FROM gift_items
            )
            UPDATE gift_items
            SET position = ranked.slot
            FROM ranked
            WHERE gift_items.id = ranked.id AND ranked.slot <= 5 AND gift_items.position IS NULL
        ');
    }

    public function down(): void
    {
        Schema::table('gift_items', function (Blueprint $table): void {
            $table->dropUnique(['gift_list_id', 'position']);
            $table->dropColumn('position');
        });

        Schema::table('gift_lists', function (Blueprint $table): void {
            $table->dropColumn(['tree_seen_at', 'ornament_hook']);
        });
    }
};
