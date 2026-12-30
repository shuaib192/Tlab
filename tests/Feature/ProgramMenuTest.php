<?php

namespace Tests\Feature;

use App\Models\Program;
use Database\Seeders\SteamProgramSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_menu_only_links_to_programmes_that_are_switched_on(): void
    {
        $this->seed(SteamProgramSeeder::class);
        Program::where('slug', '!=', 'science')->update(['is_active' => false]);

        $this->get('/about')
            ->assertOk()
            ->assertSee(route('programs.show', 'science'))
            ->assertDontSee(route('programs.show', 'arts'));
        $this->get(route('programs.show', 'science'))->assertOk();
    }

    public function test_menu_hides_the_section_when_every_programme_is_off(): void
    {
        $this->seed(SteamProgramSeeder::class);
        Program::query()->update(['is_active' => false]);

        $this->get('/about')->assertOk()->assertDontSee('STEAM Growth Lines');
    }
}
