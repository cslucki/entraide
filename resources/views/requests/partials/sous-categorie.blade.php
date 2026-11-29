{{-- TASK-1910 C6 — la SOUS-CATEGORIE d'une demande d'aide : une seule.

     Un bloc par categorie, montre quand elle est choisie. Les boutons radio
     des blocs caches sont DESACTIVES : un navigateur n'envoie pas un champ
     desactive, et seul le choix de la categorie courante part au serveur.
     Changer de categorie vide le choix (`selectedSkill = ''` sur le select).
     Attend `selectedCategory` et `selectedSkill` dans le x-data du formulaire. --}}
@foreach($categories as $cat)
    @continue($cat->skills->isEmpty())
    <fieldset data-request-subcategory="{{ $cat->id }}" x-show="selectedCategory === '{{ $cat->id }}'" x-cloak class="mb-5">
        <legend class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
            {{ __('marketplace.subcategory') }} {{ __('marketplace.required') }}
        </legend>
        <p class="mb-2 text-xs text-gray-500 dark:text-gray-400">{{ __('marketplace.subcategory_help') }}</p>
        <div class="flex flex-wrap gap-2">
            @foreach($cat->skills as $skill)
            <label class="inline-flex cursor-pointer items-center rounded-full border border-gray-200 px-3 py-1.5 text-sm text-gray-700 transition hover:border-indigo-400 has-[:checked]:border-indigo-600 has-[:checked]:bg-indigo-600 has-[:checked]:text-white has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-indigo-500 dark:border-gray-600 dark:text-gray-300">
                <input type="radio" name="skill_id" value="{{ $skill->id }}" class="sr-only"
                       x-model="selectedSkill"
                       :disabled="selectedCategory !== '{{ $cat->id }}'"
                       :required="selectedCategory === '{{ $cat->id }}'">
                {{ $skill->name }}
            </label>
            @endforeach
        </div>
        @error('skill_id')
            <p class="mt-1 text-sm text-red-600 dark:text-red-400">{{ $message }}</p>
        @enderror
    </fieldset>
@endforeach
