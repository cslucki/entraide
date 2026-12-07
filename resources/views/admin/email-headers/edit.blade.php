<x-admin-layout :title="__('admin.email_headers_edit_title', ['name' => $organization->name])">
    {{-- TASK-1937 etape 2 — le HTML de l'en-tete et son apercu en direct (iframe `sandbox` : aucun
         script). Vide puis « Enregistrer » : l'en-tete est retiree. --}}
    <form method="POST" action="{{ route('admin.email-headers.update', $organization) }}"
          class="grid gap-6 xl:grid-cols-2" x-data="{ html: @js(old('html', $enTete?->html ?? '')) }" data-admin-email-header-form>
        @csrf
        @method('PUT')

        <div class="space-y-3">
            <label for="html" class="block text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('admin.email_headers_html') }}</label>
            <textarea id="html" name="html" rows="18" x-model="html"
                      class="w-full rounded-lg border-gray-300 font-mono text-xs dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">{{ old('html', $enTete?->html) }}</textarea>
            @error('html')
                <p class="text-xs text-red-600">{{ $message }}</p>
            @enderror
            <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('admin.email_headers_html_hint') }}</p>
            <div class="flex items-center justify-between">
                <a href="{{ route('admin.email-headers') }}" class="text-sm text-gray-600 hover:underline dark:text-gray-300">{{ __('admin.back_to_list') }}</a>
                <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-700">{{ __('admin.email_headers_save') }}</button>
            </div>
        </div>

        <div>
            <p class="mb-2 block text-sm font-medium text-gray-700 dark:text-gray-200">{{ __('admin.email_headers_preview') }}</p>
            <div class="rounded-lg p-4" style="background:#f4f8fb">
                <iframe sandbox="" :srcdoc="html" title="{{ __('admin.email_headers_preview') }}" data-admin-email-header-preview
                        class="mx-auto block h-64 w-full rounded-xl border border-gray-200 bg-white" style="max-width:620px"></iframe>
            </div>
        </div>
    </form>
</x-admin-layout>
