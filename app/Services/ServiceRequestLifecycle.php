<?php

namespace App\Services;

use App\Models\ServiceRequest;
use App\Models\Transaction;
use App\Support\Entraide\MessageSysteme;
use Illuminate\Support\Facades\DB;

/**
 * TASK-1693 bug W — le cycle de vie d'une demande d'aide, a UN seul endroit.
 *
 * ## Ce que ce service change
 *
 * Une demande quittait l'explorateur des la PREMIERE proposition
 * (`TransactionController:120`, `Api\TransactionController:91` — la regle etait
 * ecrite deux fois). Elle ne pouvait donc recevoir qu'UNE offre, de qui que ce
 * soit, alors que :
 *
 *   - aucune contrainte d'unicite n'existe sur `transactions.request_id` ;
 *   - la garde anti-doublon est conçue PAR PERSONNE (« VOUS avez deja une
 *     transaction en cours pour cette annonce »), ce qui n'a de sens que si
 *     l'on attend plusieurs personnes differentes.
 *
 * Le code avait donc ete pense pour plusieurs propositions, et une seule ligne
 * imposait le contraire. La demande quitte desormais l'explorateur a
 * l'ACCEPTATION : tant que rien n'est accepte, elle reste visible et peut
 * recevoir plusieurs offres.
 *
 * ## Pourquoi un service, et pas deux lignes deplacees
 *
 * Six endroits dans DEUX controleurs manipulaient `service_requests.status` a
 * la main. Le bug S vient de montrer ce que coute cette duplication : la copie
 * de la regle dans l'API avait survecu a la correction de la policy. La regle
 * vit ici, les controleurs l'appellent.
 *
 * TASK-1916 C2 — la regle a de nouveau change : une demande reste ouverte
 * apres une acceptation (plusieurs aidants), voir `markFulfilled()`.
 */
class ServiceRequestLifecycle
{
    /**
     * TASK-1916 C2 — PLUSIEURS aidants pour une meme demande (decision Cyril).
     *
     * ## La regle changee
     *
     * Accepter une proposition ne pourvoit plus la demande : elle ne quitte plus
     * l'explorateur, les autres propositions ne sont plus declinees d'office, et
     * terminer un echange ne la ferme plus. Seul le DEMANDEUR la declare
     * pourvue (« Ma demande est pourvue », `RequestController::destroy()`).
     *
     * Les trois anciens gestes automatiques — `markHandled()` a l'acceptation,
     * `releaseIfNothingHolds()` au refus/annulation, `close()` a la fin — ont
     * donc disparu, avec le statut `in_progress` qu'ils posaient : une demande
     * est ouverte ou pourvue. Chaque echange accepte debite ses points a sa
     * fin, comme avant.
     *
     * Les propositions encore EN ATTENTE au moment ou la demande est pourvue
     * sont declinees, chacune avec un message systeme dans son fil : leur
     * laisser des boutons « Accepter / Decliner » sur une demande close serait
     * le mensonge d'interface corrige par T1693 (bug L). Les echanges deja
     * acceptes, eux, continuent jusqu'a leur confirmation.
     */
    public function markFulfilled(ServiceRequest $demande): void
    {
        DB::transaction(function () use ($demande) {
            ServiceRequest::where('id', $demande->id)->update(['status' => 'closed']);

            $enAttente = Transaction::where('request_id', $demande->id)
                ->where('status', 'pending')
                ->lockForUpdate()
                ->get();

            foreach ($enAttente as $proposition) {
                $proposition->update(['status' => 'refused']);

                // `MessageSysteme` diffuse lui-meme les signaux Reverb (T1845,
                // T1847) apres le commit, une fois par fil.
                MessageSysteme::ecrire($proposition, 'demande_pourvue');
            }
        });

        $demande->status = 'closed';
    }
}
