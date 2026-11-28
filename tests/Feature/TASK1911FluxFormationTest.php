<?php

namespace Tests\Feature;

use App\Livewire\LoopAssignmentsCard;
use App\Livewire\LoopCourseMaterialCard;
use App\Livewire\LoopQuizCard;
use App\Models\CourseAssignment;
use App\Models\CourseModule;
use App\Models\CourseQuiz;
use App\Models\FeedPost;
use App\Models\Loop;
use App\Models\LoopCard;
use App\Models\Organization;
use App\Models\User;
use App\Services\LoopService;
use App\Support\Feed\FeedEventCatalogue;
use App\Support\Feed\FeedEventRenderer;
use App\Support\Loops\LoopTypeRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * TASK-1911 C3 — la Formation dans le Flux, pour la Boucle : un travail a
 * rendre publie, un QCM publie a sa PREMIERE question (arbitrage Cyril,
 * 28/11), un module ajoute. Corrections, questions suivantes, ouverture du
 * detail des reponses : rien.
 */
class TASK1911FluxFormationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $formateur;

    private User $stagiaire;

    private User $exterieur;

    private Loop $boucle;

    protected function setUp(): void
    {
        parent::setUp();

        $this->org = Organization::factory()->create(['slug' => 'org-1911-c3', 'is_active' => true, 'locale' => 'fr']);
        app()->instance('current_organization', $this->org);

        $this->formateur = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->stagiaire = User::factory()->complete()->create(['organization_id' => $this->org->id]);
        $this->exterieur = User::factory()->complete()->create(['organization_id' => $this->org->id]);

        $loops = new LoopService;
        $boucle = $loops->createLoop($this->formateur, 'Formation C3', type: 'training');
        LoopCard::where('loop_id', $boucle->id)->delete();
        app(LoopTypeRegistry::class)->applyPreset($boucle->fresh());
        foreach (['training.quiz', 'training.assignments', 'training.course_material'] as $carte) {
            LoopCard::firstOrCreate(
                ['loop_id' => $boucle->id, 'card_key' => $carte],
                ['organization_id' => $this->org->id, 'enabled' => true],
            );
        }
        $boucle->update(['visibility' => 'private']);
        $loops->addMember($boucle, $this->stagiaire, 'member');
        $this->boucle = $boucle->fresh();
    }

    private function carte(string $classe)
    {
        return Livewire::actingAs($this->formateur)->test($classe, ['loop' => $this->boucle]);
    }

    private function ligne(string $type): FeedPost
    {
        $ligne = FeedPost::query()->where('type', $type)->sole();
        $this->assertSame(FeedEventCatalogue::VISIBILITE_BOUCLE, $ligne->visibility);
        $this->assertSame($this->boucle->id, $ligne->loop_id);
        $this->assertSame(1, FeedPost::query()->visibleTo($this->stagiaire)->where('type', $type)->count());
        $this->assertSame(0, FeedPost::query()->visibleTo($this->exterieur)->where('type', $type)->count());
        $this->assertStringContainsString('Formation C3', (string) FeedEventRenderer::ligneHtml($ligne, $this->org->slug));
        $this->assertStringEndsWith('/loops/'.$this->boucle->slug, (string) FeedEventRenderer::lien($ligne, $this->org->slug));

        return $ligne;
    }

    public function test_un_travail_a_rendre_publie_a_sa_ligne_pas_sa_correction(): void
    {
        $this->carte(LoopAssignmentsCard::class)->set('title', 'Plan d action')->set('brief', 'A rendre vendredi.')->call('saveAssignment');
        $travail = CourseAssignment::sole();
        $this->carte(LoopAssignmentsCard::class)->call('startEditing', $travail->id)->set('title', 'Plan d action corrige')->call('saveAssignment');

        $ligne = $this->ligne(FeedEventCatalogue::DEVOIR_PUBLIE);
        $this->assertSame((string) $travail->id, (string) $ligne->object_id);
        $this->assertSame('A rendre vendredi.', FeedEventRenderer::apercu($ligne, $this->org->slug)['texte']);
    }

    public function test_un_qcm_n_a_sa_ligne_qu_a_sa_premiere_question(): void
    {
        $this->carte(LoopQuizCard::class)->set('title', 'QCM du module 1')->call('saveQuiz');
        $qcm = CourseQuiz::sole();
        $this->assertSame(0, FeedPost::query()->where('type', FeedEventCatalogue::QCM_PUBLIE)->count(), 'Un QCM vide n est pas publie.');

        foreach (['Deux et deux ?', 'Trois et trois ?'] as $question) {
            $this->carte(LoopQuizCard::class)
                ->call('openQuestionForm', $qcm->id)
                ->set('questionText', $question)
                ->set('optionRows', [['text' => 'Oui', 'correct' => true], ['text' => 'Non', 'correct' => false]])
                ->call('saveQuestion', $qcm->id);
        }
        $this->carte(LoopQuizCard::class)->call('release', $qcm->id);

        $this->assertSame(2, $qcm->fresh()->questions()->count());
        $ligne = $this->ligne(FeedEventCatalogue::QCM_PUBLIE);
        $this->assertSame((string) $qcm->id, (string) $ligne->object_id);
        $this->assertSame('QCM du module 1', FeedEventRenderer::apercu($ligne, $this->org->slug)['titre']);
    }

    public function test_un_module_ajoute_a_sa_ligne(): void
    {
        $this->carte(LoopCourseMaterialCard::class)->set('moduleTitle', 'Module 1')->set('moduleSummary', 'Les bases.')->call('createModule');

        $ligne = $this->ligne(FeedEventCatalogue::MODULE_AJOUTE);
        $this->assertSame((string) CourseModule::sole()->id, (string) $ligne->object_id);
        $this->assertSame('Module 1', FeedEventRenderer::apercu($ligne, $this->org->slug)['titre']);
    }
}
