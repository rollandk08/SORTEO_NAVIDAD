<?php

namespace App\Domain\Invitations;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

final class ActiveInvitationIndex
{
    public function ensure(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        $column = DB::selectOne("SELECT EXTRA AS extra, GENERATION_EXPRESSION AS expression
            FROM information_schema.COLUMNS
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invitations'
                AND COLUMN_NAME = 'unrevoked_participant_id'");
        $index = collect(Schema::getIndexes('invitations'))->firstWhere('name', 'invitations_participant_unrevoked_unique');
        $hasIndex = $index !== null;
        if ($hasIndex && (! $index['unique'] || $index['columns'] !== ['unrevoked_participant_id'])) {
            throw new RuntimeException('Unexpected active invitation index. Review the schema before migrating.');
        }
        if ($column !== null) {
            $expression = preg_replace('/[\s`()]+/', '', strtolower($column->expression));
            if ($expression !== 'casewhenrevoked_atisnullthenparticipant_idelsenullend'
                || ! str_contains($column->extra, 'GENERATED')) {
                throw new RuntimeException('Unexpected invitation index definition. Review the schema before migrating.');
            }
        }

        if ($column !== null && str_contains($column->extra, 'STORED')) {
            // One atomic ALTER retains uniqueness throughout conversion of older installations.
            $dropIndex = $hasIndex ? 'DROP INDEX invitations_participant_unrevoked_unique, ' : '';
            DB::statement('ALTER TABLE invitations '.$dropIndex.'DROP COLUMN unrevoked_participant_id,
                ADD COLUMN unrevoked_participant_id BIGINT UNSIGNED
                    GENERATED ALWAYS AS (CASE WHEN revoked_at IS NULL THEN participant_id ELSE NULL END) VIRTUAL,
                ADD UNIQUE INDEX invitations_participant_unrevoked_unique (unrevoked_participant_id)');

            return;
        }

        if ($column === null) {
            Schema::table('invitations', function (Blueprint $table): void {
                // VIRTUAL preserves the original FK cascade; STORED forbids it on its base column.
                $table->unsignedBigInteger('unrevoked_participant_id')
                    ->virtualAs('CASE WHEN revoked_at IS NULL THEN participant_id ELSE NULL END');
            });
        }
        if (! $hasIndex) {
            Schema::table('invitations', fn (Blueprint $table) => $table->unique('unrevoked_participant_id', 'invitations_participant_unrevoked_unique'));
        }
    }
}
