@props(['messageId'])
{{-- TASK-1953 (demande Cyril, 27/12) — modifier un message envoyé avec la même mise
     en forme qu'à l'écriture. COMMUN aux Boucles et à la messagerie : les deux écrans
     portent `editingBody`, `saveEdit()` et `cancelEdit()`.

     Le `<textarea>` reste la source lue par Livewire. Entrée va à la ligne, comme
     avant ; Ctrl+Entrée enregistre. --}}
<form wire:submit="saveEdit" wire:key="edition-{{ $messageId }}" data-edition-message
      x-data="{
          ...(window.bpMiseEnFormeDuChat?.() ?? { riche: false, aa: false, adresse: null }),
          modification: true,
          uploading: false,
          enterEnvoie: false,
          mentionCible: @js('edition-'.$messageId),
          formulaire: null,
          init() {
              this.formulaire = this.$el;
              this.$nextTick(() => this.ouvrirPourModifier?.());
          },
          champ() { return this.formulaire?.querySelector('textarea') ?? null; },
          tenterEnvoi() { $wire.saveEdit(); },
      }"
      class="w-full max-w-[90%] sm:max-w-md md:max-w-lg rounded-2xl rounded-br-sm bg-indigo-600 p-3 text-white shadow-sm">
    <div class="rounded-xl bg-white p-1 dark:bg-gray-900">
        <div data-tiptap-container data-tiptap-differe data-variante="chat"
             @include('components.conversation.partials.libelles-editeur')>
            <div wire:ignore data-editeur-zone x-show="riche" x-cloak class="bp-chat-zone"></div>
            <textarea
                x-show="! riche" data-tiptap-target wire:ignore.self
                wire:model="editingBody"
                rows="3"
                class="w-full rounded-lg border-0 bg-transparent text-sm text-gray-900 focus:ring-0 dark:text-gray-100"
            ></textarea>
        </div>
        <div x-show="aa" x-cloak class="bp-chat-barre border-t border-gray-200 pt-1 dark:border-gray-700">
            <div wire:ignore data-editeur-barre></div>
        </div>
    </div>
    @error('editingBody')
        <p class="mt-1 text-xs text-indigo-100">{{ $message }}</p>
    @enderror
    <div class="mt-2 flex justify-end gap-2">
        <button type="button" wire:click="cancelEdit" class="text-xs font-medium text-indigo-100 hover:text-white">
            {{ __('messages.cancel_edit') }}
        </button>
        <button type="submit" class="rounded-lg bg-white px-3 py-1 text-xs font-semibold text-indigo-700 hover:bg-indigo-50">
            {{ __('messages.save') }}
        </button>
    </div>
    <x-conversation.fenetre-adresse :cible="'edition-'.$messageId" />
</form>
