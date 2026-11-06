<?php

namespace App\Domain\Draw;

use App\Domain\Draw\Contracts\DrawService;
use App\Domain\Events\EventLock;
use App\Enums\EventStatus;
use App\Models\Event;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class AtomicDrawService implements DrawService
{
    public function __construct(private EventLock $lock) {}

    public function draw(Event $event): DrawResult
    {
        try {
            return $this->lock->run($event, function (Event $current): DrawResult {
                if ($current->drawn_at !== null || $current->assignments()->exists()) {
                    throw ValidationException::withMessages(['event' => 'Este evento ya tiene asignaciones. Crea una nueva ronda para realizar otro sorteo.']);
                }
                if ($current->status !== EventStatus::Drawing || $current->registration_closed_at === null) {
                    throw ValidationException::withMessages(['event' => 'Cierra el registro antes de realizar el sorteo.']);
                }
                if ($current->participants()->whereNull('registered_at')->exists()) {
                    throw ValidationException::withMessages(['event' => 'Todos los participantes admitidos deben completar su registro.']);
                }

                $givers = $current->participants()->orderBy('id')->pluck('id')->all();
                if (count($givers) < 2) {
                    throw ValidationException::withMessages(['event' => 'Se requieren al menos dos participantes registrados.']);
                }

                $receivers = $this->derangement($givers);
                $timestamp = now();
                foreach ($givers as $index => $giverId) {
                    DB::table('assignments')->insert([
                        'event_id' => $current->id,
                        'giver_id' => $giverId,
                        'receiver_id' => $receivers[$index],
                        'created_at' => $timestamp,
                        'updated_at' => $timestamp,
                    ]);
                }

                $current->drawn_at = $timestamp;
                $current->status = EventStatus::Finished;
                $current->save();

                return new DrawResult($current->id, count($givers));
            });
        } catch (QueryException) {
            // Discard SQL bindings and the original exception to keep pairings out of logs.
            throw new RuntimeException('No se pudo guardar el sorteo de forma íntegra. La operación fue revertida.');
        }
    }

    /** @param list<int> $ids
     * @return list<int>
     */
    private function derangement(array $ids): array
    {
        $size = count($ids);
        do {
            $candidate = $ids;
            for ($index = $size - 1; $index > 0; $index--) {
                $other = random_int(0, $index);
                [$candidate[$index], $candidate[$other]] = [$candidate[$other], $candidate[$index]];
            }

            $hasFixedPoint = false;
            foreach ($ids as $index => $id) {
                if ($candidate[$index] === $id) {
                    $hasFixedPoint = true;
                    break;
                }
            }
        } while ($hasFixedPoint);

        return $candidate;
    }
}
