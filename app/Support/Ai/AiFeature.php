<?php

namespace App\Support\Ai;

/**
 * TASK-1929 correctif 4 (decision Q4) — les fonctions IA qu'une Organization
 * peut couper une a une sur la page « IA par Organization ».
 *
 * Les cles sont celles de `OrganizationAiFeatureMap` (memes libelles,
 * `admin.ai_org_config.features.<cle>`). Elles sont STOCKEES dans
 * `organization_ai_settings.disabled_ai_features` : ne jamais en renommer une.
 */
final class AiFeature
{
    /** Aide a la redaction d'une demande. */
    public const REQUEST_FORMULATE = 'request_formulate';

    /** Aide a la redaction d'une proposition (cle de la plateforme). */
    public const OFFER_FORMULATE = 'offer_formulate';

    /** Clarification de la demande d'aide (sous l'interrupteur global). */
    public const CLARIFY = 'clarify';

    /** Explorateur du Blog, avec le choix de methode (cle de la plateforme). */
    public const BLOG_EXPLORER = 'blog_explorer';

    /** IA dans les Boucles : Demander a l'IA, resume, suggestion de decision. */
    public const LOOP_AI = 'loop_ai';

    /** Memoire de Boucle. */
    public const LOOP_MEMORY = 'loop_memory';

    /** Interrogation des Dossiers. */
    public const DOSSIER_ASK = 'dossier_ask';

    public const ALL = [
        self::REQUEST_FORMULATE,
        self::OFFER_FORMULATE,
        self::CLARIFY,
        self::BLOG_EXPLORER,
        self::LOOP_AI,
        self::LOOP_MEMORY,
        self::DOSSIER_ASK,
    ];
}
