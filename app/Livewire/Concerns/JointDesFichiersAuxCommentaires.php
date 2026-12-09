<?php

namespace App\Livewire\Concerns;

use App\Support\Comments\CommentFiles;
use Illuminate\Database\Eloquent\Model;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * TASK-1942 C5 — joindre des fichiers à un commentaire, COMMUN aux
 * commentaires d'entraide (`EntraideComments`, TASK-1934 C4.d / TASK-1935 P14)
 * et d'article (`BlogComments`). Extrait tel quel d'`EntraideComments`.
 *
 * Le composant déclare ses listes (`$pieces`, `$piecesReponse`…), utilise
 * `WithFileUploads`, et nomme ses listes dans `proprietesDePieces()` : seules
 * celles-là peuvent être visées par `retirerPiece()` depuis la page.
 */
trait JointDesFichiersAuxCommentaires
{
    /** @return list<string> les listes de fichiers que la page peut modifier */
    abstract protected function proprietesDePieces(): array;

    /**
     * TASK-1935 P14 — un fichier refusé (type, poids) n'entre pas dans la
     * liste, et on le NOMME : avec plusieurs fichiers, « un fichier est
     * refusé » ne dit pas lequel. Au-delà du plafond, les premiers sont gardés.
     * Même idiome que `ImagesMultiples` (Messagerie).
     */
    protected function trierLesPieces(string $propriete, int $max = CommentFiles::FICHIERS_MAX): void
    {
        $refuses = [];
        $gardes = [];

        foreach ((array) $this->{$propriete} as $fichier) {
            if (! $fichier instanceof TemporaryUploadedFile) {
                continue;
            }

            if (validator(['piece' => $fichier], ['piece' => CommentFiles::regle()])->fails()) {
                $refuses[] = $fichier->getClientOriginalName();

                continue;
            }

            $gardes[] = $fichier;
        }

        $this->resetErrorBag($propriete);

        if ($refuses !== []) {
            $this->addError($propriete, trans_choice('entraide.commentaires.fichiers_refuses', count($refuses), ['noms' => implode(', ', $refuses)]));
        }

        if (count($gardes) > $max) {
            $gardes = array_slice($gardes, 0, $max);
            $this->addError($propriete, __('entraide.commentaires.fichiers_max', ['max' => CommentFiles::FICHIERS_MAX]));
        }

        $this->{$propriete} = $gardes;
    }

    /** @return array<int, string> la règle d'UN fichier joint */
    protected static function regleDUnePiece(): array
    {
        return CommentFiles::regle();
    }

    /**
     * Revalidation serveur à la publication : la liste a déjà été triée à la
     * sélection, ceci est la garde qui compte.
     *
     * @return array<string, mixed>
     */
    protected function reglesDesPieces(string $propriete): array
    {
        return [
            $propriete => ['array', 'max:'.CommentFiles::FICHIERS_MAX],
            $propriete.'.*' => self::regleDUnePiece(),
        ];
    }

    /**
     * TASK-1934 C4.d — retirer un fichier choisi avant l'envoi. TASK-1935 P14 :
     * visé par le nom de son fichier TEMPORAIRE, pas par son rang — deux clics
     * rapides sur deux « × » retireraient sinon le mauvais (le rang du second
     * a changé entre-temps).
     */
    public function retirerPiece(string $propriete, string $fichierTemporaire): void
    {
        abort_unless(in_array($propriete, $this->proprietesDePieces(), true), 404);

        $this->{$propriete} = array_values(array_filter(
            $this->{$propriete},
            fn ($fichier) => ! $fichier instanceof TemporaryUploadedFile || $fichier->getFilename() !== $fichierTemporaire,
        ));
        $this->resetErrorBag($propriete);
    }

    /**
     * Range les fichiers sous l'Organization DONNÉE (celle de l'objet commenté,
     * jamais le contexte de requête). À appeler dans la transaction du
     * commentaire. `$commentaire->files()` doit exister.
     *
     * @param  array<int, TemporaryUploadedFile>  $fichiers
     */
    protected function rangerLesFichiers(Model $commentaire, string $organizationId, array $fichiers, string $dossier): void
    {
        foreach ($fichiers as $fichier) {
            $commentaire->files()->create([
                'organization_id' => $organizationId,
                'path' => $fichier->store($dossier, 'public'),
                'original_name' => $fichier->getClientOriginalName(),
                'mime_type' => $fichier->getMimeType(),
                'size' => (int) $fichier->getSize(),
            ]);
        }
    }
}
