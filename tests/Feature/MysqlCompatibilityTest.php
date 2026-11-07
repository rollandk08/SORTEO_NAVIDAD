<?php

namespace Tests\Feature;

use App\Domain\Draw\Contracts\DrawService;
use App\Domain\Draw\RevealService;
use App\Domain\Events\EventService;
use App\Domain\Gifts\ChristmasCards;
use App\Domain\Invitations\InvitationService;
use App\Domain\Participants\RegistrationName;
use App\Models\Event;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MysqlCompatibilityTest extends TestCase
{
    private const IDENTITY = 'database/migrations/2026_11_06_053030_add_participant_registration_identity.php';

    protected function setUp(): void
    {
        parent::setUp();
        if (config('database.default') !== 'mysql') {
            $this->markTestSkipped('Requires the isolated MySQL 8.4 test server.');
        }
        // This explicitly provisioned schema is reserved for DDL recovery tests only.
        config(['database.connections.mysql.database' => config('database.connections.mysql.database').'_migration']);
        DB::purge('mysql');
        Schema::dropAllTables();
        $paths = array_slice(glob(database_path('migrations/*.php')), 0, 4);
        $this->artisan('migrate', ['--path' => $paths, '--realpath' => true])->assertSuccessful();
    }

    private function legacyParticipant(): int
    {
        $eventId = DB::table('events')->insertGetId(['slug' => 'migration-test', 'name' => 'Migration', 'status' => 'registration']);
        $participantId = DB::table('participants')->insertGetId(['event_id' => $eventId, 'name' => 'María 🎄']);
        DB::table('invitations')->insert([
            'participant_id' => $participantId, 'code_hash' => hash('sha256', '12345678'),
            'expires_at' => '2030-12-01 00:00:00', 'accepted_at' => '2026-11-01 12:00:00',
        ]);

        return $participantId;
    }

    public function test_resumes_after_the_original_stored_column_failure_without_losing_registration(): void
    {
        $id = $this->legacyParticipant();
        Schema::table('participants', function (Blueprint $table): void {
            $table->timestamp('registered_at')->nullable();
            $table->char('registration_name_key', 64)->nullable();
            $table->unique(['event_id', 'registration_name_key'], 'participants_event_registration_name_unique');
        });
        DB::table('participants')->where('id', $id)->update([
            'registered_at' => '2026-11-01 12:00:00', 'registration_name_key' => RegistrationName::key('María 🎄'),
        ]);
        $before = DB::table('participants')->first();
        try {
            DB::statement('ALTER TABLE invitations ADD unrevoked_participant_id BIGINT UNSIGNED
                GENERATED ALWAYS AS (CASE WHEN revoked_at IS NULL THEN participant_id ELSE NULL END) STORED');
            $this->fail('The historical STORED/cascade combination must fail on MySQL 8.4.');
        } catch (QueryException $failure) {
            $this->assertContains((int) $failure->errorInfo[1], [1215, 1901, 3104]);
        }

        $this->artisan('migrate')->assertSuccessful();
        (require base_path(self::IDENTITY))->up();

        $this->assertEquals($before, DB::table('participants')->first());
        $this->assertDatabaseCount('invitations', 1);
        $this->assertDatabaseCount('assignments', 0);
        $this->assertSame('VIRTUAL GENERATED', DB::selectOne("SELECT EXTRA AS extra FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invitations' AND COLUMN_NAME = 'unrevoked_participant_id'")->extra);
    }

    public function test_resumes_when_only_registered_at_was_committed(): void
    {
        $id = $this->legacyParticipant();
        Schema::table('participants', fn (Blueprint $table) => $table->timestamp('registered_at')->nullable());

        $this->artisan('migrate')->assertSuccessful();

        $this->assertDatabaseHas('participants', [
            'id' => $id, 'name' => 'María 🎄', 'registered_at' => '2026-11-01 12:00:00',
            'registration_name_key' => RegistrationName::key('María 🎄'),
        ]);
    }

    public function test_virtual_uniqueness_allows_revoked_history_and_preserves_cascade(): void
    {
        $id = $this->legacyParticipant();
        $this->artisan('migrate')->assertSuccessful();
        $row = ['participant_id' => $id, 'code_hash' => hash('sha256', '87654321'), 'expires_at' => '2030-12-01 00:00:00'];
        try {
            DB::table('invitations')->insert($row);
            $this->fail('A second active invitation must be rejected.');
        } catch (QueryException $failure) {
            $this->assertSame(1062, (int) $failure->errorInfo[1]);
        }
        DB::table('invitations')->update(['revoked_at' => '2026-11-02 00:00:00']);
        DB::table('invitations')->insert($row);
        $this->assertDatabaseCount('invitations', 2);
        try {
            DB::table('invitations')->where('code_hash', hash('sha256', '12345678'))->update(['revoked_at' => null]);
            $this->fail('Reactivation must not bypass active invitation uniqueness.');
        } catch (QueryException $failure) {
            $this->assertSame(1062, (int) $failure->errorInfo[1]);
        }

        DB::table('participants')->where('id', $id)->delete();

        $this->assertDatabaseCount('invitations', 0);
    }

    public function test_forward_migration_upgrades_an_already_applied_stored_index(): void
    {
        $id = $this->legacyParticipant();
        $this->artisan('migrate', ['--path' => self::IDENTITY])->assertSuccessful();
        DB::statement('ALTER TABLE invitations DROP FOREIGN KEY invitations_participant_id_foreign,
            ADD CONSTRAINT invitations_participant_restrict_foreign FOREIGN KEY (participant_id) REFERENCES participants(id) ON DELETE RESTRICT');
        DB::statement('ALTER TABLE invitations DROP INDEX invitations_participant_unrevoked_unique,
            DROP COLUMN unrevoked_participant_id,
            ADD COLUMN unrevoked_participant_id BIGINT UNSIGNED GENERATED ALWAYS AS
                (CASE WHEN revoked_at IS NULL THEN participant_id ELSE NULL END) STORED,
            ADD UNIQUE INDEX invitations_participant_unrevoked_unique (unrevoked_participant_id)');
        $before = DB::table('invitations')->first();

        $this->artisan('migrate')->assertSuccessful();
        $this->artisan('migrate')->assertSuccessful();

        $this->assertEquals($before, DB::table('invitations')->first());
        $this->assertDatabaseHas('participants', ['id' => $id, 'registered_at' => '2026-11-01 12:00:00']);
        $this->expectException(QueryException::class);
        DB::table('invitations')->insert(['participant_id' => $id, 'code_hash' => hash('sha256', 'other'), 'expires_at' => '2030-01-01']);
    }

    public function test_duplicate_legacy_invitations_block_migration_without_silent_deletion(): void
    {
        $id = $this->legacyParticipant();
        DB::table('invitations')->insert(['participant_id' => $id, 'code_hash' => hash('sha256', 'other'), 'expires_at' => '2030-01-01']);
        try {
            (require base_path(self::IDENTITY))->up();
            $this->fail('Legacy duplicates require an explicit operator decision.');
        } catch (QueryException $failure) {
            $this->assertSame(1062, (int) $failure->errorInfo[1]);
        }
        $this->assertDatabaseCount('invitations', 2);
        DB::table('invitations')->where('code_hash', hash('sha256', 'other'))->update(['revoked_at' => '2026-11-02']);

        $this->artisan('migrate')->assertSuccessful();

        $this->assertDatabaseCount('invitations', 2);
        $this->assertSame(1, DB::table('invitations')->whereNull('revoked_at')->count());
    }

    private function registeredEvent(int $count): Event
    {
        $events = app(EventService::class);
        $invitations = app(InvitationService::class);
        $event = $events->create(['name' => 'Concurrent draw']);
        $events->openRegistration($event);
        for ($index = 1; $index <= $count; $index++) {
            $entry = $invitations->addParticipant($event);
            $invitations->registerName($invitations->findForCode($entry['code']), 'Student '.$index);
        }
        $events->closeRegistration($event);

        return $event->fresh();
    }

    /** @return list<string> */
    private function competingRequests(string $action, int $eventId, int $invitationId = 0): array
    {
        $settings = config('database.connections.mysql');
        $environment = [
            'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'),
            'DB_CONNECTION' => 'mysql', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => (string) $settings['port'],
            'DB_NAME' => $settings['database'], 'DB_USERNAME' => $settings['username'], 'DB_PASSWORD' => $settings['password'],
            'DB_URL' => '', 'MYSQL_REQUIRE_TLS' => 'true',
            'MYSQL_ATTR_SSL_CA' => $settings['options'][\PDO::MYSQL_ATTR_SSL_CA],
            'SANTA_INVITATION_PEPPER' => (string) config('santa.invitation_pepper'),
        ];
        $workers = [];
        DB::beginTransaction();
        DB::table('events')->where('id', $eventId)->lockForUpdate()->first();
        try {
            foreach ([1, 2] as $index) {
                $input = new InputStream;
                $worker = new Process([
                    PHP_BINARY, base_path('tests/draw-worker.php'), $action, (string) $eventId, (string) $invitationId,
                ], base_path(), $environment, $input, 20);
                $worker->start();
                $workers[] = [$worker, $input];
            }
            foreach ($workers as [$worker, $input]) {
                $this->assertTrue($worker->waitUntil(fn ($type, $output) => str_contains($output, 'ready')));
                $input->write("go\n");
                $input->close();
            }
        } finally {
            DB::commit();
        }
        $results = [];
        foreach ($workers as [$worker]) {
            $worker->wait();
            $this->assertTrue($worker->isSuccessful(), $worker->getErrorOutput());
            $results[] = trim(str_replace('ready', '', $worker->getOutput()));
        }
        sort($results);

        return $results;
    }

    public function test_concurrent_draws_and_reveals_commit_only_once_for_more_than_eight_people(): void
    {
        $this->artisan('migrate')->assertSuccessful();
        $event = $this->registeredEvent(13);

        $this->assertSame(['committed', 'rejected'], $this->competingRequests('draw', $event->id));

        $pairs = DB::table('assignments')->orderBy('id')->get(['id', 'giver_id', 'receiver_id']);
        $this->assertCount(13, $pairs);
        $this->assertCount(13, $pairs->pluck('receiver_id')->unique());
        foreach ($pairs as $pair) {
            $this->assertNotSame($pair->giver_id, $pair->receiver_id);
        }
        $invitation = DB::table('invitations')->where('participant_id', $pairs->first()->giver_id)->first();
        $this->assertSame(['committed', 'rejected'], $this->competingRequests('reveal', $event->id, $invitation->id));
        $this->assertSame(1, DB::table('assignments')->whereNotNull('revealed_at')->count());
        $this->assertEquals($pairs, DB::table('assignments')->orderBy('id')->get(['id', 'giver_id', 'receiver_id']));
    }

    public function test_failed_draw_rolls_back_all_assignments_and_can_be_retried(): void
    {
        $this->artisan('migrate')->assertSuccessful();
        $event = $this->registeredEvent(8);
        DB::unprepared("CREATE TRIGGER test_reject_second_assignment BEFORE INSERT ON assignments FOR EACH ROW
            BEGIN IF EXISTS (SELECT 1 FROM assignments WHERE event_id = NEW.event_id) THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Injected write failure'; END IF; END");
        try {
            app(DrawService::class)->draw($event);
            $this->fail('An injected insertion failure must abort the draw.');
        } catch (\RuntimeException $failure) {
            $this->assertStringContainsString('revertida', $failure->getMessage());
        } finally {
            DB::unprepared('DROP TRIGGER test_reject_second_assignment');
        }
        $this->assertDatabaseCount('assignments', 0);
        $this->assertNull($event->fresh()->drawn_at);

        app(DrawService::class)->draw($event);

        $this->assertDatabaseCount('assignments', 8);
        $this->assertNotNull($event->fresh()->drawn_at);
    }

    public function test_resuming_later_migrations_preserves_completed_draw_and_card_positions(): void
    {
        $this->artisan('migrate')->assertSuccessful();
        $event = $this->registeredEvent(2);
        app(DrawService::class)->draw($event);
        $participant = $event->participants()->first();
        $list = $participant->giftList;
        DB::table('gift_items')->insert(['gift_list_id' => $list->id, 'title' => 'A book 🎁', 'position' => 4]);
        $before = DB::table('assignments')->orderBy('id')->get();
        $drawnAt = $event->fresh()->drawn_at;
        DB::unprepared('DROP TRIGGER drawn_participant_insert_guard');

        (require database_path('migrations/2026_11_06_054145_secure_draw_and_revelation.php'))->up();
        (require database_path('migrations/2026_11_06_212633_add_christmas_cards_to_gift_lists.php'))->up();

        $this->assertEquals($before, DB::table('assignments')->orderBy('id')->get());
        $this->assertTrue($drawnAt->equalTo($event->fresh()->drawn_at));
        $this->assertDatabaseHas('gift_items', ['gift_list_id' => $list->id, 'position' => 4, 'title' => 'A book 🎁']);
        $this->expectException(QueryException::class);
        DB::table('participants')->insert(['event_id' => $event->id, 'name' => 'Forbidden addition']);
    }

    #[TestWith(['sha256'])]
    #[TestWith(['hmac-with-same-pepper'])]
    public function test_snapshot_import_preserves_reveals_and_wishes_and_rejects_a_second_import(string $format): void
    {
        $this->artisan('migrate')->assertSuccessful();
        $snapshot = tempnam(sys_get_temp_dir(), 'santa-snapshot-');
        $pepper = str_repeat('a', 64);
        try {
            config(['database.connections.sqlite.database' => $snapshot, 'santa.invitation_pepper' => $format === 'sha256' ? null : $pepper]);
            DB::purge('sqlite');
            DB::setDefaultConnection('sqlite');
            $this->artisan('migrate')->assertSuccessful();
            $event = $this->registeredEvent(8);
            app(DrawService::class)->draw($event);
            $participant = $event->participants()->first();
            $code = app(InvitationService::class)->issue($participant);
            $invitation = $participant->invitations()->whereNull('revoked_at')->first();
            app(RevealService::class)->reveal($participant, $invitation->id);
            app(ChristmasCards::class)->save($participant, ['A book 🎁', null, 'Chocolate', null, null]);
            app(ChristmasCards::class)->move($participant, 9);
            app(ChristmasCards::class)->markSeen($participant->giftList);
            $pairs = DB::table('assignments')->orderBy('id')->get();
            $wishes = DB::table('gift_items')->orderBy('id')->get();
            DB::disconnect('sqlite');
            DB::setDefaultConnection('mysql');
            config(['santa.invitation_pepper' => $pepper]);

            $this->artisan('santa:import-sqlite', ['snapshot' => $snapshot])->assertSuccessful();
            $this->assertDatabaseCount('events', 0);
            $this->artisan('santa:import-sqlite', ['snapshot' => $snapshot, '--commit' => true])->assertFailed();
            $this->assertDatabaseCount('events', 0);
            $this->artisan('santa:import-sqlite', ['snapshot' => $snapshot, '--commit' => true, '--source-hashes' => $format])->assertSuccessful();

            $this->assertEquals($pairs, DB::table('assignments')->orderBy('id')->get());
            $this->assertEquals($wishes, DB::table('gift_items')->orderBy('id')->get());
            $this->assertSame($participant->id, app(InvitationService::class)->findForCode($code)->participant_id);
            $this->assertDatabaseHas('gift_lists', ['participant_id' => $participant->id, 'ornament_hook' => 9]);
            $this->assertDatabaseCount('participants', 8);
            $this->assertDatabaseCount('users', 0);
            $this->artisan('santa:import-sqlite', ['snapshot' => $snapshot, '--commit' => true, '--source-hashes' => $format])->assertFailed();
            $this->assertEquals($pairs, DB::table('assignments')->orderBy('id')->get());
            $this->assertDatabaseCount('participants', 8);
        } finally {
            DB::purge('sqlite');
            DB::setDefaultConnection('mysql');
            foreach ([$snapshot, $snapshot.'-wal', $snapshot.'-shm'] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
        }
    }

    public function test_a_misnamed_nonunique_index_blocks_migration_instead_of_weakening_uniqueness(): void
    {
        $id = $this->legacyParticipant();
        DB::statement('ALTER TABLE invitations ADD INDEX invitations_participant_unrevoked_unique (participant_id)');

        try {
            (require base_path(self::IDENTITY))->up();
            $this->fail('An unexpected index must not be treated as a uniqueness constraint.');
        } catch (\RuntimeException $failure) {
            $this->assertStringContainsString('Unexpected active invitation index', $failure->getMessage());
        }

        $this->assertDatabaseHas('participants', ['id' => $id, 'name' => 'María 🎄']);
        $this->assertDatabaseCount('invitations', 1);
    }
}
