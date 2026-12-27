<?php

namespace Database\Factories;

use App\Enums\BlockType;
use App\Enums\StandardPage;
use App\Models\Event;
use App\Models\EventBlock;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<EventBlock> */
class EventBlockFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'event_id' => Event::factory(),
            'page' => StandardPage::Home,
            'type' => BlockType::TextImage,
            'position' => 1,
            'title' => fake()->sentence(3),
            'body' => fake()->paragraph(),
        ];
    }

    public function of(BlockType $type): static
    {
        return $this->state(['type' => $type]);
    }

    public function onPage(StandardPage $page): static
    {
        return $this->state(['page' => $page]);
    }

    public function hero(): static
    {
        return $this->of(BlockType::Hero);
    }

    public function facts(): static
    {
        return $this->of(BlockType::Facts);
    }

    public function textImage(): static
    {
        return $this->of(BlockType::TextImage);
    }

    public function steps(): static
    {
        return $this->of(BlockType::Steps);
    }

    public function competitions(): static
    {
        return $this->of(BlockType::Competitions);
    }

    public function photos(): static
    {
        return $this->of(BlockType::Photos);
    }

    public function places(): static
    {
        return $this->of(BlockType::Places);
    }

    public function callToAction(): static
    {
        return $this->of(BlockType::CallToAction);
    }

    public function columns(): static
    {
        return $this->of(BlockType::Columns);
    }

    public function sponsors(): static
    {
        return $this->of(BlockType::Sponsors);
    }

    public function timeline(): static
    {
        return $this->of(BlockType::Timeline);
    }

    public function hidden(): static
    {
        return $this->state(['is_visible' => false]);
    }
}
