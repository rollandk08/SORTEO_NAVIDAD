<?php

namespace App\Console\Commands;

use App\Domain\Invitations\InvitationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use SQLite3;
use Throwable;

final class ImportSqliteSnapshot extends Command
{
    protected $signature = 'santa:import-sqlite {snapshot : Offline SQLite backup} {--commit : Write into an empty migrated MySQL schema}';

    protected $description = 'Copy a legacy unpeppered snapshot to MySQL while preserving draw and reveal state';

    public function handle(InvitationService $invitations): int
    {
        $path = realpath((string) $this->argument('snapshot'));
        $connection = DB::connection();
        if (! $path || ! is_file($path) || ! class_exists(SQLite3::class) || $connection->getDriverName() !== 'mysql'
            || ! preg_match('/\A[a-f0-9]{64}\z/i', (string) config('santa.invitation_pepper'))) {
            $this->error('Use native PHP with SQLite3, a valid snapshot, a MySQL destination and a 64-character hexadecimal invitation pepper.');

            return self::FAILURE;
        }

        try {
            $source = new SQLite3($path, SQLITE3_OPEN_READONLY);
            $source->enableExceptions(true);
            $source->exec('BEGIN');
            if ($source->querySingle('PRAGMA integrity_check') !== 'ok'
                || $source->query('PRAGMA foreign_key_check')->fetchArray(SQLITE3_ASSOC)) {
                throw new RuntimeException('Invalid source database.');
            }

            $tables = ['events', 'participants', 'invitations', 'gift_lists', 'gift_items', 'assignments'];
            foreach ($tables as $table) {
                $this->line($table.': '.$source->querySingle("SELECT COUNT(*) FROM $table"));
            }
            if (! $this->option('commit')) {
                $this->info('Preview only. Use --commit with the destination offline after reviewing the counts.');

                return self::SUCCESS;
            }

            $lock = 'santa-release:'.substr(hash('sha256', $connection->getDatabaseName()), 0, 40);
            if ((int) $connection->selectOne('SELECT GET_LOCK(?, 30) AS acquired', [$lock])->acquired !== 1) {
                throw new RuntimeException('Destination lock unavailable.');
            }
            try {
                $connection->transaction(function () use ($connection, $source, $tables, $invitations): void {
                    $events = [];
                    $revelations = [];
                    foreach ($tables as $table) {
                        if ($connection->table($table)->exists()) {
                            throw new RuntimeException('Destination is not empty.');
                        }
                        $rows = $source->query("SELECT * FROM $table ORDER BY id");
                        while ($row = $rows->fetchArray(SQLITE3_ASSOC)) {
                            if ($table === 'events') {
                                $events[$row['id']] = [$row['status'], $row['drawn_at'], $row['previous_round_id']];
                                $row['status'] = $row['drawn_at'] === null ? $row['status'] : 'drawing';
                                $row['drawn_at'] = $row['previous_round_id'] = null;
                            } elseif ($table === 'assignments') {
                                if (empty($events[$row['event_id']][1])) {
                                    throw new RuntimeException('Assignments without a completed draw.');
                                }
                                if ($row['revealed_at'] !== null) {
                                    $revelations[$row['id']] = $row['revealed_at'];
                                }
                                $row['revealed_at'] = null;
                            } elseif ($table === 'invitations') {
                                $row['code_hash'] = $invitations->protectDigest($row['code_hash']);
                            }
                            $connection->table($table)->insert($row);
                        }
                    }
                    foreach ($events as $id => [$status, $drawnAt, $previousRound]) {
                        $connection->table('events')->where('id', $id)->update([
                            'status' => $status, 'drawn_at' => $drawnAt, 'previous_round_id' => $previousRound,
                        ]);
                    }
                    foreach ($revelations as $id => $revealedAt) {
                        $connection->table('assignments')->where('id', $id)->update(['revealed_at' => $revealedAt]);
                    }
                });
            } finally {
                $connection->selectOne('SELECT RELEASE_LOCK(?)', [$lock]);
            }
        } catch (Throwable $failure) {
            $this->error('Import blocked. Review snapshot integrity, destination emptiness and schema ('.$failure::class.').');

            return self::FAILURE;
        }

        $this->info('Import committed. Create a new production administrator separately.');

        return self::SUCCESS;
    }
}
