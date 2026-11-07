<?php

use App\Domain\Invitations\ActiveInvitationIndex;
use App\Domain\Participants\RegistrationName;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $acceptedInvitations = DB::table('invitations')
            ->whereNotNull('accepted_at')
            ->groupBy('participant_id')
            ->selectRaw('participant_id, min(accepted_at) as registered_at');

        $legacyParticipants = DB::table('participants')
            ->joinSub($acceptedInvitations, 'accepted', 'accepted.participant_id', '=', 'participants.id')
            ->get(['participants.id', 'participants.event_id', 'participants.name', 'accepted.registered_at']);

        $keys = [];
        foreach ($legacyParticipants as $participant) {
            $participant->name_key = RegistrationName::key($participant->name);
            $identity = $participant->event_id.':'.$participant->name_key;
            if (isset($keys[$identity])) {
                throw new RuntimeException('Resolve duplicate names among previously accepted participants before migrating event #'.$participant->event_id.'.');
            }
            $keys[$identity] = true;
        }

        // MySQL commits each ALTER independently: resume a previously interrupted migration.
        if (! Schema::hasColumn('participants', 'registered_at')) {
            Schema::table('participants', fn (Blueprint $table) => $table->timestamp('registered_at')->nullable());
        }
        if (! Schema::hasColumn('participants', 'registration_name_key')) {
            Schema::table('participants', fn (Blueprint $table) => $table->char('registration_name_key', 64)->nullable());
        }
        if (! Schema::hasIndex('participants', 'participants_event_registration_name_unique')) {
            Schema::table('participants', fn (Blueprint $table) => $table->unique(['event_id', 'registration_name_key'], 'participants_event_registration_name_unique'));
        }

        foreach ($legacyParticipants as $participant) {
            $current = DB::table('participants')->where('id', $participant->id)->first();
            if ($current->registered_at === null || $current->registration_name_key === null) {
                DB::table('participants')->where('id', $participant->id)->update([
                    'registered_at' => $current->registered_at ?? $participant->registered_at,
                    'registration_name_key' => $current->registration_name_key ?? $participant->name_key,
                ]);
            }
        }

        if (! Schema::hasIndex('invitations', ['participant_id'])) {
            Schema::table('invitations', fn (Blueprint $table) => $table->index('participant_id'));
        }
        if (DB::getDriverName() === 'mysql') {
            (new ActiveInvitationIndex)->ensure();
        } elseif (! Schema::hasIndex('invitations', 'invitations_participant_unrevoked_unique')) {
            DB::statement('CREATE UNIQUE INDEX invitations_participant_unrevoked_unique ON invitations (participant_id) WHERE revoked_at IS NULL');
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            Schema::table('invitations', function (Blueprint $table): void {
                $table->dropUnique('invitations_participant_unrevoked_unique');
                $table->dropColumn('unrevoked_participant_id');
            });
        } else {
            DB::statement('DROP INDEX invitations_participant_unrevoked_unique');
        }
        if (DB::getDriverName() === 'sqlite' && Schema::hasIndex('invitations', 'invitations_participant_id_index')) {
            Schema::table('invitations', fn (Blueprint $table) => $table->dropIndex(['participant_id']));
        }
        Schema::table('participants', function (Blueprint $table): void {
            $table->dropUnique('participants_event_registration_name_unique');
            $table->dropColumn(['registered_at', 'registration_name_key']);
        });
    }
};
