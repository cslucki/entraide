<?php

namespace App\Livewire\Concerns;

use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * TASK-1910 C2 — jusqu'a QUATRE images dans un meme message (ChatLoop et
 * Messagerie), facon WhatsApp.
 *
 * `$photos` recoit la selection multiple du selecteur natif (`multiple`).
 * Une nouvelle selection S'AJOUTE a la precedente (Livewire), le
 * total reste borne a 4, `photo` (appareil photo, fichier unique) compris
 * quand c'est une image. Au-dela : refus explicite, les premieres sont
 * gardees. Un seul message est publie : une seule notification.
 *
 * Le composant fournit la regle d'une image (format et poids existants) et
 * dit si son `photo` unique est une image.
 */
trait ImagesMultiples
{
    /** @var array<int, TemporaryUploadedFile> */
    public array $photos = [];

    public static function imagesMax(): int
    {
        return 4;
    }

    /** @return array<int, mixed> regle Laravel d'UNE image */
    abstract protected function regleDImage(): array;

    abstract protected function photoUniqueEstUneImage(): bool;

    public function updatedPhotos(): void
    {
        // Livewire AJOUTE deja une selection multiple a la liste existante
        // (`_finishUpload`, `$append`) : `$photos` est donc la liste complete.
        $fichiers = array_values(array_filter((array) $this->photos, fn ($f) => $f instanceof TemporaryUploadedFile));
        $refusee = false;

        $toutes = array_values(array_filter($fichiers, function ($fichier) use (&$refusee) {
            $ok = validator(['image' => $fichier], ['image' => $this->regleDImage()])->passes();
            $refusee = $refusee || ! $ok;

            return $ok;
        }));

        $place = max(0, self::imagesMax() - ($this->photoUniqueEstUneImage() ? 1 : 0));

        if (count($toutes) > $place) {
            $toutes = array_slice($toutes, 0, $place);
            $this->addError('photos', __('messages.images_max', ['max' => self::imagesMax()]));
        } elseif ($refusee) {
            $this->addError('photos', __('messages.invalid_file'));
        }

        $this->photos = array_values($toutes);
    }

    public function removePhotoAt(int $index): void
    {
        unset($this->photos[$index]);
        $this->photos = array_values($this->photos);
        $this->resetErrorBag('photos');
    }

    /**
     * Les images a publier, dans l'ordre : l'image unique (`photo`) puis la
     * selection, 4 au plus.
     *
     * @return array<int, TemporaryUploadedFile>
     */
    protected function imagesAEnvoyer(?TemporaryUploadedFile $photoUnique): array
    {
        $images = $photoUnique !== null ? [$photoUnique] : [];

        return array_slice(array_merge($images, array_values($this->photos)), 0, self::imagesMax());
    }

    /** Regles de validation a l'envoi (revalidation serveur). */
    protected function reglesDesPhotos(): array
    {
        return [
            'photos' => ['array', 'max:'.self::imagesMax()],
            'photos.*' => $this->regleDImage(),
        ];
    }
}
