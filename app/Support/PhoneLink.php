<?php

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

/**
 * TASK-1950 correctif 2 — l'adresse `tel:` d'un numéro saisi par un membre.
 *
 * Le numéro s'affiche tel que le membre l'a écrit (« 06 12 34 56 78 ») ; seul
 * le lien est réécrit au format international E.164 (`tel:+33612345678`), pour
 * qu'un smartphone compose le bon numéro où qu'il se trouve.
 *
 * Un numéro écrit sans indicatif se lit dans le premier pays reconnu parmi
 * ceux qu'on donne, dans l'ordre (le pays du membre, puis le pays par défaut
 * de son Organization), et à défaut en France. Un numéro qui commence par
 * « + » ou « 00 » garde son propre indicatif. La bibliothèque libphonenumber
 * connaît les règles de chaque pays : le 0 retiré en France mais gardé en
 * Italie, le « 33… » écrit sans le « + ».
 *
 * Un texte qui ne se lit pas comme un numéro (une adresse e-mail, un numéro
 * trop court ou suivi d'un commentaire) ne reçoit pas de lien : `null`.
 */
final class PhoneLink
{
    public const PAYS_PAR_DEFAUT = 'FR';

    public static function href(?string $numero, ?string ...$pays): ?string
    {
        if ($numero === null || trim($numero) === '') {
            return null;
        }

        $util = PhoneNumberUtil::getInstance();
        $paysConnus = $util->getSupportedRegions();
        $region = self::PAYS_PAR_DEFAUT;

        foreach ($pays as $code) {
            $code = strtoupper(trim((string) $code));

            if (in_array($code, $paysConnus, true)) {
                $region = $code;
                break;
            }
        }

        try {
            $lu = $util->parse($numero, $region);
        } catch (NumberParseException) {
            return null;
        }

        return $util->isPossibleNumber($lu)
            ? 'tel:'.$util->format($lu, PhoneNumberFormat::E164)
            : null;
    }
}
