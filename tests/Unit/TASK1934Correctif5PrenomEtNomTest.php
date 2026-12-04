<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * TASK-1934 correctif 5 (demande Cyril, 04/12) — une personne se nomme avec son
 * prenom ET son nom : `users.name` est le NOM DE FAMILLE (le prenom est dans
 * `first_name`). Les ecrans corriges par l'audit ne doivent pas y revenir ;
 * `publicDisplayName()` (front, gere le compte desactive) ou `fullName`
 * (back-office) les nomment.
 */
class TASK1934Correctif5PrenomEtNomTest extends TestCase
{
    /** Fichier => motifs interdits (le nom de famille seul). */
    private const INTERDITS = [
        'resources/views/dashboard.blade.php' => ['{{ $other->name }}'],
        'resources/views/exchanges/index.blade.php' => ['$exchange->seller->name', '$exchange->buyer->name'],
        'app/Livewire/MessageThread.php' => ["sender?->name ?? 'BouclePro'"],
        'app/Http/Controllers/ServiceController.php' => ["'name' => \$service->user->name"],
        'app/Http/Controllers/DossierMemberController.php' => ['$m->user->name'],
        'app/Http/Controllers/DossierFileShareController.php' => ['$share->user?->name'],
        'app/Http/Controllers/BlogTodoController.php' => ['$thread->user?->name'],
        'app/Http/Controllers/BlogPostLoopController.php' => ['$msg->sender?->name', '$message->sender?->name'],
        'resources/views/livewire/loop-watch-card.blade.php' => ['$veille->author?->name'],
        'resources/views/admin/messages/index.blade.php' => ['transaction->buyer->name', 'transaction->seller->name'],
        'resources/views/admin/messages/edit.blade.php' => ['buyer?->name', 'seller?->name'],
        'resources/views/admin/org/workshops/registrants.blade.php' => ['$row->user?->name'],
        'resources/views/admin/org/workshops/index.blade.php' => ['$row->author?->name'],
        'resources/views/admin/org/loop-create.blade.php' => ['{{ $membre->name }}'],
        'resources/views/admin/users/delete-preview.blade.php' => ['{{ $target->name }}'],
        'resources/views/admin/organizations/edit.blade.php' => ['{{ $a->name }}'],
        'resources/views/admin/organizations/create.blade.php' => ['{{ $a->name }}'],
    ];

    public function test_les_ecrans_corriges_ne_nomment_plus_une_personne_par_son_seul_nom_de_famille(): void
    {
        $racine = dirname(__DIR__, 2);

        foreach (self::INTERDITS as $fichier => $motifs) {
            $source = (string) file_get_contents($racine.'/'.$fichier);
            $this->assertNotSame('', $source, "{$fichier} introuvable.");

            foreach ($motifs as $motif) {
                $this->assertStringNotContainsString($motif, $source, "{$fichier} : « {$motif} » nomme la personne par son seul nom de famille.");
            }
        }
    }

    public function test_la_card_messagerie_du_tableau_de_bord_nomme_prenom_et_nom(): void
    {
        $vue = (string) file_get_contents(dirname(__DIR__, 2).'/resources/views/dashboard.blade.php');

        $this->assertStringContainsString('{{ $other->publicDisplayName() }}', $vue);
    }
}
