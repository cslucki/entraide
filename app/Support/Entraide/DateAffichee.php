<?php

namespace App\Support\Entraide;

use Carbon\CarbonInterface;

/**
 * TASK-1935 P8 (demande Cyril, 05/12) — une date d'entraide se lit « 23/11/26 à 16:45 », pas
 * « il y a 2 semaines » : on veut savoir QUAND, sans calculer.
 *
 * ## Le fuseau
 *
 * La base est en UTC ; l'heure est affichee dans le fuseau du produit, `Europe/Paris` — la meme
 * convention que les Evenements (`loop_events.timezone`, defaut Europe/Paris) et les publications
 * du Flux (`my-feed-posts`). Aucun fuseau n'est enregistre par membre : un membre hors de France
 * lit donc l'heure de Paris, comme sur ces ecrans.
 *
 * ## Le format
 *
 * Il vit dans les langues (`entraide.date_courte`) : « d/m/y à H:i » en francais, « m/d/y at
 * g:i A » en anglais.
 */
final class DateAffichee
{
    public const FUSEAU = 'Europe/Paris';

    public static function courte(CarbonInterface $instant): string
    {
        return $instant->copy()->timezone(self::FUSEAU)->format(__('entraide.date_courte'));
    }
}
