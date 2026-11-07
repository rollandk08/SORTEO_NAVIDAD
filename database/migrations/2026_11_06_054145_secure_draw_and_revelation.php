<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('events', 'drawn_at')) {
            Schema::table('events', fn (Blueprint $table) => $table->timestamp('drawn_at')->nullable());
        }
        if (! Schema::hasColumn('events', 'previous_round_id')) {
            Schema::table('events', fn (Blueprint $table) => $table->unsignedBigInteger('previous_round_id')->nullable());
        }
        if (! collect(Schema::getForeignKeys('events'))->contains('name', 'events_previous_round_id_foreign')) {
            Schema::table('events', fn (Blueprint $table) => $table->foreign('previous_round_id')->references('id')->on('events')->restrictOnDelete());
        }
        if (! Schema::hasColumn('assignments', 'revealed_at')) {
            Schema::table('assignments', fn (Blueprint $table) => $table->timestamp('revealed_at')->nullable());
        }

        $existing = DB::table('events')->whereNull('drawn_at')->whereExists(function ($query): void {
            $query->selectRaw('1')->from('assignments')->whereColumn('assignments.event_id', 'events.id');
        })->get();
        foreach ($existing as $event) {
            $participants = DB::table('participants')->where('event_id', $event->id);
            if ($event->registration_closed_at === null
                || ! in_array($event->status, ['drawing', 'finished'], true)
                || (clone $participants)->whereNull('registered_at')->exists()
                || $participants->count() < 2
                || $participants->count() !== DB::table('assignments')->where('event_id', $event->id)->count()) {
                throw new RuntimeException('Existing assignments require an integrity review before migration.');
            }
            DB::table('events')->where('id', $event->id)->update(['drawn_at' => now(), 'status' => 'finished']);
        }

        if (DB::getDriverName() === 'mysql') {
            $this->installMysqlGuards();

            return;
        }

        DB::unprepared("
            CREATE TRIGGER assignment_insert_guard BEFORE INSERT ON assignments
            WHEN NOT EXISTS (
                SELECT 1 FROM events e
                JOIN participants g ON g.id = NEW.giver_id AND g.event_id = e.id
                JOIN participants r ON r.id = NEW.receiver_id AND r.event_id = e.id
                WHERE e.id = NEW.event_id AND e.drawn_at IS NULL
                  AND e.status = 'drawing' AND e.registration_closed_at IS NOT NULL
                  AND g.registered_at IS NOT NULL AND r.registered_at IS NOT NULL
            ) OR NEW.revealed_at IS NOT NULL
            BEGIN SELECT RAISE(ABORT, 'Assignment insertion forbidden'); END;

            CREATE TRIGGER assignment_update_guard BEFORE UPDATE ON assignments
            WHEN NEW.id IS NOT OLD.id OR NEW.event_id IS NOT OLD.event_id
              OR NEW.giver_id IS NOT OLD.giver_id OR NEW.receiver_id IS NOT OLD.receiver_id
              OR NEW.created_at IS NOT OLD.created_at
              OR OLD.revealed_at IS NOT NULL OR NEW.revealed_at IS NULL
              OR NOT EXISTS (SELECT 1 FROM events WHERE id = OLD.event_id AND drawn_at IS NOT NULL)
            BEGIN SELECT RAISE(ABORT, 'Assignment is immutable'); END;

            CREATE TRIGGER assignment_delete_guard BEFORE DELETE ON assignments
            BEGIN SELECT RAISE(ABORT, 'Assignment deletion forbidden'); END;

            CREATE TRIGGER drawn_event_update_guard BEFORE UPDATE ON events
            WHEN OLD.drawn_at IS NOT NULL AND (
                NEW.id IS NOT OLD.id OR NEW.drawn_at IS NOT OLD.drawn_at
                OR NEW.status IS NOT OLD.status
                OR NEW.registration_closed_at IS NOT OLD.registration_closed_at
                OR NEW.previous_round_id IS NOT OLD.previous_round_id
            )
            BEGIN SELECT RAISE(ABORT, 'Draw state is immutable'); END;

            CREATE TRIGGER draw_completion_guard BEFORE UPDATE OF drawn_at ON events
            WHEN OLD.drawn_at IS NULL AND NEW.drawn_at IS NOT NULL AND (
                OLD.status != 'drawing' OR NEW.status != 'finished'
                OR NEW.registration_closed_at IS NULL
                OR (SELECT COUNT(*) FROM participants WHERE event_id = NEW.id) < 2
                OR EXISTS (SELECT 1 FROM participants WHERE event_id = NEW.id AND registered_at IS NULL)
                OR (SELECT COUNT(*) FROM assignments WHERE event_id = NEW.id)
                   != (SELECT COUNT(*) FROM participants WHERE event_id = NEW.id)
            )
            BEGIN SELECT RAISE(ABORT, 'Incomplete draw'); END;

            CREATE TRIGGER drawn_event_delete_guard BEFORE DELETE ON events
            WHEN OLD.drawn_at IS NOT NULL
            BEGIN SELECT RAISE(ABORT, 'Drawn event deletion forbidden'); END;

            CREATE TRIGGER drawn_participant_insert_guard BEFORE INSERT ON participants
            WHEN EXISTS (SELECT 1 FROM events WHERE id = NEW.event_id AND drawn_at IS NOT NULL)
            BEGIN SELECT RAISE(ABORT, 'Drawn roster is immutable'); END;

            CREATE TRIGGER drawn_participant_delete_guard BEFORE DELETE ON participants
            WHEN EXISTS (SELECT 1 FROM events WHERE id = OLD.event_id AND drawn_at IS NOT NULL)
            BEGIN SELECT RAISE(ABORT, 'Drawn roster is immutable'); END;

            CREATE TRIGGER drawn_participant_update_guard BEFORE UPDATE ON participants
            WHEN EXISTS (SELECT 1 FROM events WHERE id IN (OLD.event_id, NEW.event_id) AND drawn_at IS NOT NULL)
            BEGIN SELECT RAISE(ABORT, 'Drawn roster is immutable'); END;
        ");
    }

    private function installMysqlGuards(): void
    {
        $drawn = 'EXISTS (SELECT 1 FROM events WHERE id = OLD.event_id AND drawn_at IS NOT NULL)';
        $guards = [
            ['assignment_insert_guard', 'INSERT', 'assignments', "
                NEW.revealed_at IS NOT NULL OR NOT EXISTS (
                    SELECT 1 FROM events e
                    JOIN participants g ON g.id = NEW.giver_id AND g.event_id = e.id
                    JOIN participants r ON r.id = NEW.receiver_id AND r.event_id = e.id
                    WHERE e.id = NEW.event_id AND e.drawn_at IS NULL AND e.status = 'drawing'
                      AND e.registration_closed_at IS NOT NULL
                      AND g.registered_at IS NOT NULL AND r.registered_at IS NOT NULL
                )"],
            ['assignment_update_guard', 'UPDATE', 'assignments', "
                NEW.id <> OLD.id OR NEW.event_id <> OLD.event_id OR NEW.giver_id <> OLD.giver_id
                OR NEW.receiver_id <> OLD.receiver_id OR NOT (NEW.created_at <=> OLD.created_at)
                OR OLD.revealed_at IS NOT NULL OR NEW.revealed_at IS NULL OR NOT ($drawn)"],
            ['assignment_delete_guard', 'DELETE', 'assignments', 'TRUE'],
            ['drawn_event_update_guard', 'UPDATE', 'events', '
                OLD.drawn_at IS NOT NULL AND (
                    NEW.id <> OLD.id OR NOT (NEW.drawn_at <=> OLD.drawn_at) OR NEW.status <> OLD.status
                    OR NOT (NEW.registration_closed_at <=> OLD.registration_closed_at)
                    OR NOT (NEW.previous_round_id <=> OLD.previous_round_id)
                )'],
            ['draw_completion_guard', 'UPDATE', 'events', "
                OLD.drawn_at IS NULL AND NEW.drawn_at IS NOT NULL AND (
                    OLD.status <> 'drawing' OR NEW.status <> 'finished'
                    OR NEW.registration_closed_at IS NULL
                    OR (SELECT COUNT(*) FROM participants WHERE event_id = NEW.id) < 2
                    OR EXISTS (SELECT 1 FROM participants WHERE event_id = NEW.id AND registered_at IS NULL)
                    OR (SELECT COUNT(*) FROM assignments WHERE event_id = NEW.id)
                        <> (SELECT COUNT(*) FROM participants WHERE event_id = NEW.id)
                )"],
            ['drawn_event_delete_guard', 'DELETE', 'events', 'OLD.drawn_at IS NOT NULL'],
            ['drawn_participant_insert_guard', 'INSERT', 'participants',
                'EXISTS (SELECT 1 FROM events WHERE id = NEW.event_id AND drawn_at IS NOT NULL)'],
            ['drawn_participant_delete_guard', 'DELETE', 'participants', $drawn],
            ['drawn_participant_update_guard', 'UPDATE', 'participants',
                'EXISTS (SELECT 1 FROM events WHERE id IN (OLD.event_id, NEW.event_id) AND drawn_at IS NOT NULL)'],
        ];

        foreach ($guards as [$name, $action, $table, $condition]) {
            if (DB::table('information_schema.TRIGGERS')->whereRaw('TRIGGER_SCHEMA = DATABASE()')->where('TRIGGER_NAME', $name)->exists()) {
                continue;
            }
            DB::unprepared("CREATE TRIGGER $name BEFORE $action ON $table FOR EACH ROW
                BEGIN
                    IF $condition THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Secret Santa integrity guard';
                    END IF;
                END");
        }
    }

    public function down(): void
    {
        if (DB::table('assignments')->exists()) {
            throw new RuntimeException('Cannot remove draw protections while assignments exist.');
        }
        foreach ([
            'assignment_insert_guard', 'assignment_update_guard', 'assignment_delete_guard',
            'drawn_event_update_guard', 'draw_completion_guard', 'drawn_event_delete_guard',
            'drawn_participant_insert_guard', 'drawn_participant_delete_guard', 'drawn_participant_update_guard',
        ] as $trigger) {
            DB::statement('DROP TRIGGER IF EXISTS '.$trigger);
        }
        Schema::table('assignments', fn (Blueprint $table) => $table->dropColumn('revealed_at'));
        Schema::table('events', function (Blueprint $table): void {
            $table->dropForeign(['previous_round_id']);
            $table->dropColumn(['drawn_at', 'previous_round_id']);
        });
    }
};
