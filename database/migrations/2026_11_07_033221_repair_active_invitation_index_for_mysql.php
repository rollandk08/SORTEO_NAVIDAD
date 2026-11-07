<?php

use App\Domain\Invitations\ActiveInvitationIndex;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        (new ActiveInvitationIndex)->ensure();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Retain uniqueness; never restore the incompatible STORED definition.
    }
};
