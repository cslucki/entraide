<?php

namespace App\Services\Loops;

use App\Models\EmailLog;
use App\Models\Loop;
use App\Models\Organization;
use App\Models\User;
use App\Support\Email\HabillageOrganisation;
use App\Support\Notifications\GabaritEmail;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * TASK-1913 C2 — UN email pour plusieurs demandes d'adhesion acceptees en une
 * fois depuis l'administration (meme personne, meme Organization).
 *
 * Patron `ReviewReceivedMailer` : gabarit GLOBAL FR/EN
 * `loop_join_requests_accepted_grouped`, habillage au nom de l'Organization,
 * `Mail::html()` direct, trace `email_logs`.
 *
 * Envoye QUELLE QUE SOIT la preference email du membre (arbitrage Cyril,
 * 28/11) : il figure donc dans `HabillageOrganisation::NON_DESABONNABLES`.
 * Chaque acceptation garde sa notification dans le Centre ; ni email ni Push
 * par Boucle (`LoopService::acceptJoinRequest(..., avisGroupe: true)`).
 *
 * La liste des Boucles est un TEXTE : `interpolate()` echappe chaque variable.
 */
final class LoopJoinRequestsGroupedMailer
{
    public const SLUG = 'loop_join_requests_accepted_grouped';

    /**
     * @param  Collection<int, Loop>  $boucles
     */
    public function envoyer(User $membre, Organization $organization, Collection $boucles, ?User $decideur = null): bool
    {
        if ($membre->email === null || $boucles->isEmpty()) {
            return false;
        }

        $locale = $membre->preferred_locale ?: ($organization->locale ?: 'fr');
        $langueOrigine = app()->getLocale();
        app()->setLocale($locale);

        try {
            $noms = $boucles->map(fn (Loop $boucle) => (string) $boucle->name)->filter()->values();
            $liste = $noms->count() > 1
                ? $noms->slice(0, -1)->implode(', ').' '.__('admin.join_requests_grouped_and').' '.$noms->last()
                : (string) $noms->first();
            $url = route('organization.loops.index', ['organization' => $organization->slug]);

            $rendu = app(GabaritEmail::class)->rendre(
                slug: self::SLUG,
                organizationId: (string) $organization->id,
                langue: $locale,
                sender: null,
                vars: [
                    'recipient_name' => $membre->publicDisplayName(),
                    'recipient_email' => $membre->email,
                    'sender_name' => $decideur?->fullName ?? '',
                    // TASK-1922 — prénoms (repli : nom tel que saisi) et « Prénom I. ».
                    'recipient_first_name' => $membre->publicFirstName(),
                    'sender_first_name' => $decideur?->publicFirstName() ?? __('profile.deactivated_user'),
                    'sender_short_name' => $decideur?->publicShortName() ?? __('profile.deactivated_user'),
                    'organization_name' => (string) $organization->name,
                    'loop_names' => $liste,
                    'loops_count' => (string) $noms->count(),
                    'loops_url' => $url,
                    'app_name' => (string) config('app.name'),
                ],
                repli: fn () => [
                    'subject' => (string) __('admin.join_requests_grouped_mail_subject', ['count' => $noms->count(), 'organization' => $organization->name]),
                    'html' => '<p>'.e(__('admin.join_requests_grouped_mail_body', ['loops' => $liste, 'organization' => $organization->name])).'</p>'
                        .'<p><a href="'.e($url).'">'.e(__('admin.join_requests_grouped_mail_cta')).'</a></p>',
                ],
            );
        } finally {
            app()->setLocale($langueOrigine);
        }

        $logData = [
            'source' => 'loop-join-requests-grouped',
            'loop_ids' => $boucles->pluck('id')->map(fn ($id) => (string) $id)->all(),
            'template_used' => $rendu['fallback_reason'] === null ? 'system_email_template' : 'lang_fallback',
            'fallback_reason' => $rendu['fallback_reason'],
        ];

        $rendu['body'] = HabillageOrganisation::envelopper($rendu['body'], $organization, self::SLUG, $locale);

        try {
            Mail::html($rendu['body'], function ($message) use ($membre, $rendu) {
                $message->to($membre->email)->subject($rendu['subject']);
            });
        } catch (\Throwable $e) {
            // Les adhesions sont faites : l'echec de l'avis ne les defait pas.
            Log::warning('TASK-1913 email groupe d\'adhesions non envoye', ['user_id' => $membre->id, 'exception' => $e::class]);
            EmailLog::create([
                'user_id' => $membre->id,
                'organization_id' => $organization->id,
                'to_email' => $membre->email,
                'subject' => $rendu['subject'],
                'status' => EmailLog::STATUS_FAILED,
                'error_message' => mb_substr($e->getMessage(), 0, 1000),
                'data' => $logData,
            ]);

            return false;
        }

        EmailLog::create([
            'user_id' => $membre->id,
            'organization_id' => $organization->id,
            'to_email' => $membre->email,
            'subject' => $rendu['subject'],
            'status' => EmailLog::STATUS_SENT,
            'data' => $logData,
        ]);

        return true;
    }
}
