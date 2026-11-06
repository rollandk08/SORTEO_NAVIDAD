<?php

namespace Database\Seeders;

use App\Domain\Participants\ParticipantService;
use App\Models\Event;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        DB::transaction(function () {
            if (Event::where('slug', 'christmas-english-class')->exists()) {
                return;
            }
            $event = Event::create([
                'slug' => 'christmas-english-class',
                'name' => 'Christmas Secret Santa – English Class',
                'description' => 'A little mystery. A thoughtful gift. A Christmas to share with our English class.',
            ]);
            for ($number = 1; $number <= 8; $number++) {
                app(ParticipantService::class)->add($event, ['name' => sprintf('Student %02d', $number)]);
            }
        });
    }
}
