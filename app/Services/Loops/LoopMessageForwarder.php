<?php

namespace App\Services\Loops;

use App\Models\Loop;
use App\Models\LoopMessage;
use App\Models\User;
use App\Services\LoopMessageService;
use App\Support\Loops\PostableLoops;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * TASK-1910 C1 — transferer un message de Boucle vers d'autres Boucles,
 * facon WhatsApp.
 *
 * Arbitrages Cyril (28/11/2026) :
 * - la copie montre « Message transfere » SEUL : ni l'auteur d'origine ni la
 *   Boucle source ne sont affiches (gardes en metadonnee, pour la tracabilite) ;
 * - seuls les messages HUMAINS (texte et/ou photo) se transferent ;
 * - un agent IA ne repond pas a un transfert (`AppServiceProvider`) ;
 * - 5 Boucles au plus par transfert.
 *
 * La copie est publiee par `LoopMessageService::sendUserMessage()` avec une
 * liste de mentions VIDE : aucune notification de mention (ni `@tous`), les
 * `@Nom` du texte restent lisibles, sans mise en valeur ni lien de profil.
 * La diffusion temps reel et les non-lus des Boucles cibles restent ceux d'un
 * message ordinaire.
 */
final class LoopMessageForwarder
{
    public const MAX_TARGETS = 5;

    /** Fenetre de l'anti-doublon (double clic, requete rejouee). */
    public const LOCK_SECONDS = 10;

    public function __construct(
        private readonly PostableLoops $postableLoops,
        private readonly LoopMessageService $messages,
    ) {}

    public function isForwardable(LoopMessage $message): bool
    {
        return $message->type === 'user'
            && ! $message->isDeleted()
            && $message->sender_id !== null;
    }

    /**
     * Tout ou rien : chaque Boucle est revalidee AVANT la premiere ecriture,
     * et les copies sont ecrites dans une seule transaction.
     *
     * @param  array<int, mixed>  $targetLoopIds
     * @return Collection<int, LoopMessage> les copies
     *
     * @throws LoopMessageForwardRefused
     */
    public function forward(Loop $source, LoopMessage $message, User $user, array $targetLoopIds): Collection
    {
        if ($message->loop_id !== $source->id
            || $message->organization_id !== $source->organization_id
            || $source->organization_id !== $user->organization_id
            || $user->isDeactivated()
            || ! $this->isForwardable($message)
            || ! $source->members()->where('user_id', $user->id)->where('status', 'active')->exists()) {
            throw new LoopMessageForwardRefused(LoopMessageForwardRefused::NOT_ALLOWED);
        }

        $ids = collect($targetLoopIds)
            ->filter(fn ($id) => is_string($id) && Str::isUuid($id))
            ->unique()
            ->sort()
            ->values();

        if ($ids->count() !== count($targetLoopIds) || $ids->contains($source->id)) {
            throw new LoopMessageForwardRefused(LoopMessageForwardRefused::NOT_ALLOWED);
        }

        if ($ids->isEmpty()) {
            throw new LoopMessageForwardRefused(LoopMessageForwardRefused::NONE_SELECTED);
        }

        if ($ids->count() > self::MAX_TARGETS) {
            throw new LoopMessageForwardRefused(LoopMessageForwardRefused::TOO_MANY);
        }

        $targets = Loop::query()->whereIn('id', $ids)->orderBy('name')->get();

        // Meme refus pour « inexistante », « autre organisation » et « pas le
        // droit » : detailler confirmerait l'existence d'une Boucle.
        if ($targets->count() !== $ids->count()
            || $targets->contains(fn (Loop $loop) => ! $this->postableLoops->allows($user, $loop))) {
            throw new LoopMessageForwardRefused(LoopMessageForwardRefused::NOT_ALLOWED);
        }

        // Pose ATOMIQUE, en dernier avant l'ecriture (precedent : partage PWA).
        $lock = 'loop-forward:'.$user->id.':'.$message->id.':'.sha1($ids->implode(','));

        if (! Cache::add($lock, now()->timestamp, self::LOCK_SECONDS)) {
            throw new LoopMessageForwardRefused(LoopMessageForwardRefused::DUPLICATE);
        }

        $metadata = [
            'forwarded' => [
                'from_message_id' => (string) $message->id,
                'from_loop_id' => (string) $source->id,
                // Un transfert de transfert garde l'auteur d'ORIGINE.
                'original_sender_id' => (string) ($message->metadata['forwarded']['original_sender_id'] ?? $message->sender_id),
            ],
        ];

        if (! empty($message->metadata['url_preview'])) {
            $metadata['url_preview'] = $message->metadata['url_preview'];
        }

        $copies = collect();

        try {
            DB::transaction(function () use ($targets, $user, $message, $metadata, $copies) {
                foreach ($targets as $target) {
                    // TASK-1910 C2 — TOUTES les images, chacune copiee.
                    $images = array_values(array_filter(array_map(
                        fn (string $chemin) => $this->copyImage($chemin, $target),
                        $message->imagePaths(),
                    )));
                    $copyMetadata = count($images) > 1 ? $metadata + ['images' => $images] : $metadata;

                    $copies->push($this->messages->sendUserMessage(
                        $target,
                        $user,
                        (string) $message->body,
                        $copyMetadata,
                        null,
                        $images[0] ?? null,
                        [],
                    ));
                }
            });
        } catch (BroadcastException $e) {
            // TASK-1839 — la diffusion part APRES le commit : les copies sont
            // ecrites. Rejouer le transfert creerait des doublons.
            Log::warning('TASK-1910 transfert : diffusion Reverb en echec, copies deja enregistrees.', [
                'message_id' => (string) $message->id,
                'raison' => $e->getMessage(),
            ]);
        } catch (\Throwable $e) {
            // Rien n'est ecrit (transaction annulee) : l'essai redevient possible.
            Cache::forget($lock);

            throw $e;
        }

        return $copies;
    }

    /**
     * Chaque copie a SON fichier : un message reste independant de l'autre.
     */
    private function copyImage(string $source, Loop $target): ?string
    {
        if ($source === '' || ! Storage::disk('public')->exists($source)) {
            return null;
        }

        $extension = pathinfo($source, PATHINFO_EXTENSION) ?: 'webp';
        $path = 'message-images/'.$target->organization_id.'/loop-messages/'.Str::uuid()->toString().'.'.$extension;

        Storage::disk('public')->copy($source, $path);

        return $path;
    }
}
