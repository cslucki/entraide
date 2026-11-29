<?php

namespace App\Services\Dossiers;

use App\Models\DossierFile;
use App\Support\Files\DisqueSousJacent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * TASK-1695 geste C — COMMENT un fichier est servi, une seule fois.
 *
 * ## Pourquoi cette classe existe
 *
 * Le partage de fichier (TASK-1695) a besoin de ses PROPRES routes de lecture :
 * le destinataire ne doit jamais emprunter l'URL du Dossier d'autrui. Mais
 * servir le fichier — disque local ou distant, type affichable, disposition —
 * est exactement le meme geste des deux cotes.
 *
 * Le recopier aurait donne deux regles pour une idee, et c'est la copie qu'on
 * oublie de corriger. Le code est donc EXTRAIT de `DossierFileController`, a
 * l'identique, et les deux controleurs l'appellent.
 *
 * ## Ce que cette classe ne fait PAS
 *
 * Elle n'autorise rien. Elle ne connait ni Dossier, ni partage, ni policy : on
 * ne l'atteint qu'une fois l'acces decide. Melanger transport et autorisation
 * ferait du premier un endroit ou l'on peut se tromper sur le second.
 */
class DossierFileTransport
{
    /** Telechargement : le fichier arrive en piece jointe. */
    public function download(DossierFile $file): RedirectResponse|StreamedResponse
    {
        return $this->servir($file, [
            'Content-Type' => $file->mime_type,
        ]);
    }

    /** Apercu : le fichier s'affiche dans l'onglet quand le navigateur sait. */
    public function preview(DossierFile $file): RedirectResponse|StreamedResponse
    {
        return $this->servir($file, [
            'Content-Type' => $this->typeAffichable($file->mime_type),
            'Content-Disposition' => 'inline; filename="'.$file->original_name.'"',
        ]);
    }

    /**
     * TASK-1704 — le meme transport, pour un fichier qui n'est pas un
     * `DossierFile`.
     *
     * La messagerie accepte desormais des pieces jointes, posees sur un disque
     * prive et servies par une route gardee. Le geste de SERVIR y est
     * identique : meme branchement local / distant, meme duree d'URL signee,
     * meme repli en 404. Le recopier aurait donne deux regles pour une idee —
     * ce que l'extraction de TASK-1695 avait justement supprime.
     *
     * Les methodes `DossierFile` ci-dessus delaissent leur corps au profit de
     * celle-ci : leurs appelants sont donc inchanges par construction, et non
     * par relecture.
     *
     * DETTE NOMMEE : cette classe n'a plus rien de specifique aux Dossiers et
     * devrait vivre sous `App\Services\Files`. La deplacer toucherait les
     * deux controleurs de Dossiers, hors du perimetre du bug corrige ici.
     */
    public function servirDepuis(
        string $disque,
        string $chemin,
        string $nom,
        array $entetes,
        ?\DateTimeInterface $expireAuPlusTard = null,
    ): RedirectResponse|StreamedResponse {
        try {
            if (DisqueSousJacent::estLocal($disque)) {
                return Storage::disk($disque)->download($chemin, $nom, $entetes);
            }

            // TASK-1886 — une URL signee vit 30 minutes. Pour un fichier qui
            // a une ECHEANCE (un vocal ephemere), elle ne doit pas lui
            // survivre : signee a 4 j 23 h 59, elle rouvrirait le vocal une
            // demi-heure apres sa fin promise. Le plancher d'une minute evite
            // une URL deja morte a sa remise (la garde de la route a de toute
            // facon refuse un vocal echu avant d'arriver ici).
            $fin = now()->addMinutes(30);

            if ($expireAuPlusTard !== null && $expireAuPlusTard < $fin) {
                $fin = max(now()->addMinute(), Carbon::instance($expireAuPlusTard));
            }

            return redirect()->away(
                Storage::disk($disque)->temporaryUrl($chemin, $fin),
            );
        } catch (\Exception $e) {
            abort(404);
        }
    }

    /** Telechargement d'un fichier quelconque : il arrive en piece jointe. */
    public function telechargerDepuis(string $disque, string $chemin, string $nom, ?string $mime, ?\DateTimeInterface $expireAuPlusTard = null): RedirectResponse|StreamedResponse
    {
        return $this->servirDepuis($disque, $chemin, $nom, [
            'Content-Type' => $mime ?: 'application/octet-stream',
        ], $expireAuPlusTard);
    }

    /** Apercu d'un fichier quelconque, quand le navigateur sait le rendre. */
    public function apercuDepuis(string $disque, string $chemin, string $nom, ?string $mime, ?\DateTimeInterface $expireAuPlusTard = null): RedirectResponse|StreamedResponse|BinaryFileResponse
    {
        $entetes = [
            'Content-Type' => $this->typeAffichable($mime),
            'Content-Disposition' => 'inline; filename="'.$this->nomPourEntete($nom).'"',
        ];

        /*
         * TASK-1772 — LES REQUETES `Range`, et pourquoi une video les exige.
         *
         * `Storage::download()` rend un flux SANS `Accept-Ranges` : le serveur
         * ne sait repondre qu'en une seule piece, 200. Un navigateur peut
         * encore lire une video ainsi, en la telechargeant d'un bout a
         * l'autre — mais se deplacer dedans devient impossible, et **iOS
         * Safari refuse purement et simplement de la lire** : il demande un
         * 206 avant la premiere image.
         *
         * `response()->file()` rend une `BinaryFileResponse`, qui gere
         * `Range` toute seule. Elle exige un chemin reel — donc le disque
         * LOCAL. Sur un disque distant (S3), `servirDepuis` redirige deja
         * vers une URL temporaire, et c'est S3 qui gere les plages : les deux
         * chemins tiennent la meme promesse par des moyens differents.
         */
        if (DisqueSousJacent::estLocal($disque)) {
            try {
                $absolu = Storage::disk($disque)->path($chemin);

                if (is_file($absolu)) {
                    return response()->file($absolu, $entetes);
                }
            } catch (\Throwable) {
                // On retombe sur le flux : mieux vaut un apercu sans `Range`
                // qu'un 404 sur un fichier qui existe.
            }
        }

        return $this->servirDepuis($disque, $chemin, $nom, $entetes, $expireAuPlusTard);
    }

    /**
     * Un nom de fichier rendu inoffensif dans un en-tete.
     *
     * Un guillemet droit referme `filename="` et laisse injecter une directive
     * derriere ; un retour a la ligne COUPE l'en-tete et permet d'en ajouter un
     * autre. Les deux sont retires. Cote Dossiers, `original_name` est
     * construit par le produit ; cote messagerie, il vient de celui qui depose
     * — c'est la que cette precaution compte.
     */
    private function nomPourEntete(string $nom): string
    {
        return trim(preg_replace('/["\\\\\x00-\x1F\x7F]/u', '', $nom) ?? '');
    }

    private function servir(DossierFile $file, array $entetes): RedirectResponse|StreamedResponse
    {
        return $this->servirDepuis($file->disk, $file->path, $file->original_name, $entetes);
    }

    /**
     * Le type sous lequel un apercu s'affiche REELLEMENT dans un navigateur.
     *
     * Repris mot pour mot de `DossierFileController` (TASK-1659) :
     * `Content-Disposition: inline` demande l'affichage ; encore faut-il que le
     * navigateur sache rendre le type. Aucun n'embarque de moteur pour
     * `text/markdown` : servi tel quel, le fichier se telecharge malgre
     * l'en-tete, et la source d'une reponse IA devient invisible au moment meme
     * ou le membre veut la verifier.
     *
     * Le Markdown est du texte : l'annoncer comme tel le rend lisible dans
     * l'onglet, sans convertir quoi que ce soit. Le type STOCKE n'est pas
     * modifie — c'est une decision de transport, pas de donnee.
     *
     * Ne concerne QUE le disque local : sur un disque distant, la reponse est
     * une redirection vers une URL signee, et la disposition depend alors des
     * metadonnees de l'objet, pas de ce code. La dette etait deja signalee la,
     * elle l'est encore ici — elle n'a pas bouge.
     */
    public function typeAffichable(?string $mimeType): string
    {
        if (in_array($mimeType, ['text/markdown', 'text/x-markdown'], true)) {
            return 'text/plain; charset=UTF-8';
        }

        return $mimeType ?? 'application/octet-stream';
    }
}
