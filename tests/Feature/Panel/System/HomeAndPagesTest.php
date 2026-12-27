<?php

namespace Tests\Feature\Panel\System;

use Tests\Feature\Panel\PanelTestCase;

class HomeAndPagesTest extends PanelTestCase
{
    public function test_home_welcomes_the_user_by_username(): void
    {
        $this->actingAs($this->panelUser('justin'))
            ->get(route('panel.home'))
            ->assertOk()
            ->assertSee('Welkom, justin');
    }

    public function test_home_works_without_an_event(): void
    {
        $this->actingAs($this->panelUser())->get(route('panel.home'))->assertOk();
    }

    public function test_old_php_urls_redirect_permanently(): void
    {
        $this->get('/panel/index.php')->assertRedirect(route('panel.home'))->assertStatus(301);
        $this->get('/panel/login.php')->assertRedirect(route('panel.login'))->assertStatus(301);
        $this->get('/panel/signups.php')->assertRedirect(route('panel.signups.index'))->assertStatus(301);
        $this->get('/panel/competition.php')->assertRedirect(route('panel.competitions.index'))->assertStatus(301);
        $this->get('/panel/sponsors.php')->assertRedirect(route('panel.sponsors.index'))->assertStatus(301);
        $this->get('/panel/date.php')->assertRedirect(route('panel.events.index'))->assertStatus(301);
        $this->get('/panel/signups.php?event=2')->assertRedirect(route('panel.signups.index', ['event' => 2]))->assertStatus(301);
        $this->get('/panel/classrooms.php')->assertRedirect(route('panel.classrooms.index'))->assertStatus(301);
        $this->get('/panel/timeline.php')->assertRedirect(route('panel.timeline.index'))->assertStatus(301);
        $this->get('/panel/settings.php')->assertRedirect(route('panel.settings.index'))->assertStatus(301);
    }

    public function test_editions_and_classrooms_have_dutch_urls(): void
    {
        $this->assertSame('/panel/events', parse_url(route('panel.events.index'), PHP_URL_PATH));
        $this->assertSame('/panel/classrooms', parse_url(route('panel.classrooms.index'), PHP_URL_PATH));
    }
}
