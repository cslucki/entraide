<?php

namespace App\Livewire\Concerns;

/**
 * TASK-1953 (demande Cyril, 27/12) — modifier un message DANS le composer,
 * comme WhatsApp, au lieu d'un formulaire ouvert dans la bulle.
 *
 * Le texte du message prend la place du brouillon, mis de cote et rendu a la
 * fin (enregistrement comme annulation). Le composer n'a rien a savoir de
 * l'autorite : il envoie comme d'habitude, `sendMessage()` reconnait la
 * modification et passe par `saveEdit()`, qui re-controle le droit.
 *
 * Le composant porte `editingMessageId`, `editingBody` et nomme son champ par
 * `champDuComposer()`.
 */
trait ModifieDansLeComposer
{
    public string $brouillonAvantEdition = '';

    abstract protected function champDuComposer(): string;

    /** A appeler AVANT de poser `editingMessageId`. */
    private function prendreLeComposer(string $corps): void
    {
        // Passer d'une modification a une autre ne remplace pas le brouillon.
        if ($this->editingMessageId === null) {
            $this->brouillonAvantEdition = (string) $this->{$this->champDuComposer()};
        }

        $this->{$this->champDuComposer()} = $corps;
        $this->dispatch('composer-filled');
        $this->dispatch('composer-edition', ouverte: true);
    }

    /** A appeler AVANT de vider `editingMessageId`. */
    private function rendreLeComposer(): void
    {
        if ($this->editingMessageId === null) {
            return;
        }

        $this->{$this->champDuComposer()} = $this->brouillonAvantEdition;
        $this->brouillonAvantEdition = '';
        $this->dispatch('composer-filled');
        $this->dispatch('composer-edition', ouverte: false);
    }

    /** Vrai si l'envoi etait une modification : il n'y a alors rien d'autre a envoyer. */
    private function enregistrerLaModification(): bool
    {
        if ($this->editingMessageId === null) {
            return false;
        }

        $this->editingBody = (string) $this->{$this->champDuComposer()};
        $this->saveEdit();

        return true;
    }
}
