/**
 * TASK-1943 — envoyer les fichiers d'un selecteur MULTIPLE un par un.
 *
 * En PROD, Livewire depose les envois temporaires sur S3, et refuse alors tout
 * champ `wire:model` qui porte `multiple` (« S3 temporary file upload driver
 * only supports single file uploads ») : une erreur 500 des le premier fichier,
 * qu'on en choisisse un ou quatre. En local le disque est local, l'erreur ne se
 * voit jamais.
 *
 * Le selecteur garde donc `multiple` (on choisit toujours jusqu'a 4 images),
 * mais SANS `wire:model` : chaque fichier part seul, par `$wire.upload`. Vers
 * une propriete liste, un envoi unique S'AJOUTE a la liste (`_finishUpload`) et
 * declenche les memes verifications (`updatedPhotos`, `updatedPieces`…).
 *
 * Les evenements `livewire-upload-*` sont emis comme le ferait `wire:model` :
 * sur le champ (les gardes Alpine « envoi » des commentaires les ecoutent) et
 * avec `{ id, property }` (ce que suit `wire:loading wire:target`).
 *
 * Usage : `x-on:change="bpEnvoyerUnParUn($event, $wire, 'photos')"`.
 */
export async function envoyerUnParUn(evenement, $wire, propriete) {
    const champ = evenement.target;
    const fichiers = Array.from(champ.files || []);

    if (fichiers.length === 0) {
        return;
    }

    const detail = { id: $wire.$id, property: propriete };
    const signaler = (nom, extra = {}) => champ.dispatchEvent(
        new CustomEvent(nom, { bubbles: true, detail: { ...detail, ...extra } }),
    );

    signaler('livewire-upload-start');
    let resultat = 'livewire-upload-finish';

    for (const [rang, fichier] of fichiers.entries()) {
        try {
            await new Promise((reussi, echoue) => {
                $wire.upload(
                    propriete,
                    fichier,
                    reussi,
                    echoue,
                    (e) => signaler('livewire-upload-progress', {
                        progress: Math.round(((rang + (e?.detail?.progress ?? 0) / 100) / fichiers.length) * 100),
                    }),
                    () => echoue(new Error('annule')),
                );
            });
        } catch (erreur) {
            resultat = 'livewire-upload-error';
            break;
        }
    }

    // Choisir de nouveau le meme fichier doit redeclencher `change`.
    champ.value = '';
    signaler(resultat);
}
