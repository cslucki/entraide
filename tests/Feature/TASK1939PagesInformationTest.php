<?php

namespace Tests\Feature;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * TASK-1939 (demande Cyril, 08/12) — les quatre pages d'information scopees
 * (`/org/{slug}/mentions-legales`, `confidentialite`, `suppression-de-compte`,
 * `securite-enfants`) mettent la page Signalement en avant dans leur « Sommaire ».
 */
class TASK1939PagesInformationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Organization::factory()->create(['slug' => 'ofsh-1939', 'is_active' => true, 'is_public' => true, 'locale' => 'fr']);
        app()->forgetInstance('current_organization');
    }

    /** @return array<string, array{string}> */
    public static function pages(): array
    {
        return [
            'mentions' => ['mentions-legales'],
            'confidentialite' => ['confidentialite'],
            'suppression' => ['suppression-de-compte'],
            'enfants' => ['securite-enfants'],
        ];
    }

    #[DataProvider('pages')]
    public function test_le_sommaire_porte_un_bouton_signalement_scope(string $page): void
    {
        $html = $this->get('/org/ofsh-1939/'.$page)->assertOk()->getContent();

        $this->assertMatchesRegularExpression(
            '#<a href="'.preg_quote(url('/org/ofsh-1939/report'), '#').'"[^>]*data-legal-toc-report>#',
            $html,
        );
    }
}
