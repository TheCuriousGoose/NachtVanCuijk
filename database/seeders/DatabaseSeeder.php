<?php

namespace Database\Seeders;

use App\Models\Classroom;
use App\Models\CompetitionGame;
use App\Models\Event;
use App\Models\Signup;
use App\Models\Sponsor;
use App\Services\Cache\PublicContentCache;
use App\Services\Content\BlockService;
use App\Services\Events\CurrentEventService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;

/** Creates no panel user on purpose: use `php artisan panel:user <username>`. */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(CurrentEventService $currentEvent, PublicContentCache $content): void
    {
        $event = $currentEvent->active();

        if ($event === null) {
            $event = Event::create([
                'name' => 'Nacht van Cuijk',
                'starts_at' => now()->addMonths(2)->setTime(17, 0),
                'snack_car_price' => 7.50,
            ]);
            $event->activate();
        }

        $classrooms = collect(['A1.01' => 24, 'A1.02' => 24, 'B2.05' => 20, 'Kantine' => 40])
            ->map(fn (int $capacity, string $number) => Classroom::firstOrCreate(['number' => $number], ['capacity' => $capacity]))
            ->values();

        foreach ([
            'AVM' => 'avm.png',
            'Christian Mannessen' => 'christianmannessen.png',
            'TTU' => 'ttu_logo.png',
            'Ubisoft' => 'ubisoft.jpg',
            'Unicenter' => 'unicenter.png',
            'Verwij en ICT' => 'verwijenict.png',
        ] as $name => $logo) {
            Sponsor::firstOrCreate(['name' => $name], ['logo_path' => "images/sponsors/{$logo}"]);
        }

        $games = collect([
            'Counter-Strike' => 'csgo.png',
            'EA FC' => 'eafc.jpg',
            'F1 23' => 'f123.jpg',
            'Valorant' => 'valorant.jpg',
        ])->map(fn (string $image, string $title) => CompetitionGame::firstOrCreate(
            ['title' => $title],
            ['image_path' => "images/CompetitionGames/{$image}"],
        ))->values();

        $event->competitionGames()->syncWithoutDetaching($games->pluck('id'));
        $this->seedPages($event);

        $this->seedPreviousEvent($event, $classrooms, $games);
        // Seeding runs without model events.
        $content->flush();

        if ($event->signups()->exists()) {
            return;
        }

        Signup::factory()
            ->count(12)
            ->for($event)
            ->sequence(fn ($sequence) => ['classroom_id' => $classrooms[$sequence->index % $classrooms->count()]->id])
            ->create()
            ->take(6)
            ->each(fn (Signup $signup, int $index) => $signup->competitionGames()->attach($games[$index % $games->count()]));

        Signup::factory()->count(3)->visitor()->for($event)->create();
    }

    private function seedPages(Event $event): void
    {
        if (! $event->blocks()->exists()) {
            app(BlockService::class)->createDefaults($event);
        }
    }

    /**
     * @param  Collection<int, Classroom>  $classrooms
     * @param  Collection<int, CompetitionGame>  $games
     */
    private function seedPreviousEvent(Event $current, Collection $classrooms, Collection $games): void
    {
        if (Event::query()->whereKeyNot($current->id)->exists()) {
            return;
        }

        $previous = Event::create([
            'name' => 'Nacht van Cuijk',
            'starts_at' => $current->starts_at->copy()->subMonths(6),
            'snack_car_price' => 7.00,
        ]);
        $this->seedPages($previous);

        $offered = $games->take(3);
        $previous->competitionGames()->attach($offered->pluck('id'));

        Signup::factory()
            ->count(6)
            ->for($previous)
            ->sequence(fn ($sequence) => ['classroom_id' => $classrooms[$sequence->index % $classrooms->count()]->id])
            ->create(['is_present' => true])
            ->take(3)
            ->each(fn (Signup $signup, int $index) => $signup->competitionGames()->attach($offered[$index % $offered->count()]));
    }
}
