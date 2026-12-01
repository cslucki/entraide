<?php

namespace App\Support\Ai;

use App\Models\Organization;
use RuntimeException;

/**
 * Refus d'un appel IA AVANT tout appel provider (TASK-1229), avec un CODE
 * STABLE par etat — jamais un « IA indisponible » generique :
 *
 *   CODE_USER_CREDIT_EXHAUSTED        -> le credit IA du mois de l'utilisateur
 *   CODE_ORGANIZATION_BUDGET_REACHED  -> le budget IA de l'Organization
 *   CODE_NOT_CONFIGURED               -> aucun credential pour l'Organization, ou
 *                                        (TASK-1929) son socle IA est coupe : meme
 *                                        code, texte propre (`socleOff()`)
 *   CODE_UNAVAILABLE                  -> autre indisponibilite (quota d'inconnus…)
 *   CODE_AUTHENTICATION_REQUIRED      -> TASK-1252 : aucune identite pour porter le
 *                                        credit (visiteur anonyme du chat de profil) —
 *                                        la plateforme ne paie pas un appel anonyme
 *                                        en silence ; refus V1 assume, AVANT tout appel
 *   CODE_FEATURE_DISABLED             -> TASK-1929 : la fonction est coupee pour cette
 *                                        Organization par son propre reglage (ex.
 *                                        agent du profil), relu au moment de l'appel
 *
 * Herite de RuntimeException : les appelants historiques qui attrapent
 * RuntimeException continuent de fonctionner ; ceux qui veulent le code
 * l'attrapent en premier.
 */
class AiRefusedException extends RuntimeException
{
    public const CODE_USER_CREDIT_EXHAUSTED = 'user_credit_exhausted';

    public const CODE_ORGANIZATION_BUDGET_REACHED = 'organization_budget_reached';

    public const CODE_NOT_CONFIGURED = 'ai_not_configured';

    public const CODE_UNAVAILABLE = 'ai_unavailable';

    public const CODE_AUTHENTICATION_REQUIRED = 'authentication_required';

    /**
     * TASK-1929 correctif 3 — la fonction est coupee ICI par son reglage
     * d'Organization. Distinct de `CODE_NOT_CONFIGURED` (le socle) : le
     * SuperAdmin ne le corrige pas au meme endroit.
     */
    public const CODE_FEATURE_DISABLED = 'ai_feature_disabled';

    /**
     * TASK-1819 — trop d'appels cette minute. Seul refus TEMPORAIRE du lot :
     * porte un delai de reessai. Chaine DELIBEREMENT differente de
     * `AiEconomicGuard::REASON_RATE_LIMITED` ('rate_limited') : meme doctrine
     * que `budget_reached`/`credit_exhausted` deja dans ce fichier — le GARDE
     * nomme ce qu'il a mesure, l'EXCEPTION ce qu'elle remonte a l'appelant.
     * Collision exacte evitee plutot que documentee : rien n'imposait ici de
     * reprendre un vocabulaire herite.
     */
    public const CODE_RATE_LIMITED = 'ai_rate_limited';

    public function __construct(
        public readonly string $refusalCode,
        string $message,
        ?\Throwable $previous = null,
        /**
         * TASK-1229 : sur un refus « credit epuise », proposer ou non les
         * offres — le reglage plateforme « a quota atteint : proposer un
         * abonnement », lu sur la politique du verdict, jamais suppose.
         */
        public readonly bool $offerSubscription = false,
        /**
         * TASK-1819 : secondes avant la prochaine tentative. NULL pour tout
         * refus autre que `CODE_RATE_LIMITED` — un budget epuise ou un credit
         * a bout n'ont pas de delai court a proposer, ils se renouvellent au
         * mois prochain.
         */
        public readonly ?int $retryAfterSeconds = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    /**
     * Le message produit d'un verdict economique refuse, et son code — UNE
     * seule table de correspondance pour tous les chemins de generation.
     *
     * @param  string  $unavailableKey  cle i18n de l'indisponibilite generique
     *                                  (quota d'inconnus…), neutre par defaut ;
     *                                  le resume ChatLoop garde la sienne.
     */
    public static function fromVerdict(AiEconomicVerdict $verdict, string $unavailableKey = 'ai.refusal_temporarily_unavailable'): self
    {
        return match ($verdict->reason) {
            AiEconomicGuard::REASON_USER_CREDIT_EXHAUSTED => new self(
                self::CODE_USER_CREDIT_EXHAUSTED,
                $verdict->userCredit !== null
                    ? trans_choice('ai.credit_refusal_user_exhausted', (int) $verdict->userCredit->quota(), [
                        'used' => $verdict->userCredit->used,
                        'quota' => (int) $verdict->userCredit->quota(),
                        'date' => $verdict->userCredit->renewsAt->format('d/m/Y'),
                    ])
                    : __('ai.credit_refusal_user_exhausted_short'),
                null,
                $verdict->userCredit?->policy->offerSubscription ?? false,
            ),
            AiEconomicGuard::REASON_ORGANIZATION_BUDGET_REACHED,
            AiEconomicGuard::REASON_MONTHLY_BUDGET_REACHED => new self(
                self::CODE_ORGANIZATION_BUDGET_REACHED,
                __('loops.ai_summary_monthly_budget_reached'),
            ),
            // TASK-1819 : seul refus TEMPORAIRE du lot — le seul a porter un
            // delai de reessai (forme deja employee par GuestShellGate).
            AiEconomicGuard::REASON_RATE_LIMITED => new self(
                self::CODE_RATE_LIMITED,
                trans_choice('ai.refusal_rate_limited', max(0, $verdict->retryAfterSeconds ?? 0), [
                    'seconds' => $verdict->retryAfterSeconds ?? 0,
                ]),
                null,
                false,
                $verdict->retryAfterSeconds,
            ),
            default => new self(self::CODE_UNAVAILABLE, __($unavailableKey)),
        };
    }

    /**
     * Le bouton « Voir les offres » n'a de sens que pour le credit epuise ET
     * si la plateforme le propose.
     */
    public function offersUrl(?Organization $organization = null): ?string
    {
        return $this->refusalCode === self::CODE_USER_CREDIT_EXHAUSTED && $this->offerSubscription
            ? aiOffersUrl($organization)
            : null;
    }

    public static function notConfigured(?\Throwable $previous = null): self
    {
        return new self(self::CODE_NOT_CONFIGURED, __('loops.ai_not_configured_for_organization'), $previous);
    }

    /**
     * TASK-1929 correctif 3 bis — socle coupe. Le code reste
     * `CODE_NOT_CONFIGURED` (les appelants le connaissent) ; le texte ne
     * renvoie pas vers la cle, faux pour une Organization geree par la
     * plateforme.
     */
    public static function socleOff(?\Throwable $previous = null): self
    {
        return new self(self::CODE_NOT_CONFIGURED, __('ai.refusal_socle_off'), $previous);
    }

    public static function featureDisabled(?\Throwable $previous = null): self
    {
        return new self(self::CODE_FEATURE_DISABLED, __('ai.refusal_feature_disabled'), $previous);
    }
}
