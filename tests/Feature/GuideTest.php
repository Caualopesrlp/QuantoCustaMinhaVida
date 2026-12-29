<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_guide_requires_authentication(): void
    {
        $this->get(route('guide.index'))->assertRedirect(route('login'));
    }

    public function test_authenticated_user_can_read_the_quick_guide(): void
    {
        $response = $this->actingAs(User::factory()->create())
            ->get(route('guide.index'));

        $response->assertOk()
            ->assertSee('Como começar')
            ->assertSee('Configure o Molde Mensal')
            ->assertSee('Entenda os investimentos')
            ->assertSee('Revise cada sugestão e confirme');
    }
}
