{{-- TASK-1924 L5 — le texte de la newsletter de l'Organization, dans une
     langue. Le resultat se regarde dans l'apercu de la page Newsletter. --}}
<x-org-admin-layout :title="__('org_email.newsletter_template_title', ['language' => __('org_email.language_'.$locale)])" :organization="$organization">
    <div class="max-w-4xl space-y-5">
        <a href="{{ route('organization.admin.newsletter', ['organization' => $organization->slug]) }}" class="text-sm text-indigo-600 hover:underline dark:text-indigo-400">{{ __('org_email.newsletter_back') }}</a>
        <h1 class="text-2xl font-bold text-gray-900 dark:text-gray-100">{{ __('org_email.newsletter_template_title', ['language' => __('org_email.language_'.$locale)]) }}</h1>

        <form method="POST" action="{{ route('organization.admin.newsletter.template.update', ['organization' => $organization->slug, 'locale' => $locale]) }}"
              class="space-y-4 rounded-xl border border-gray-200 bg-white p-5 dark:border-gray-700 dark:bg-gray-800" data-org-newsletter-template-form>
            @csrf
            @method('PUT')

            <label class="block text-sm">
                <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">{{ __('org_email.newsletter_template_subject') }}</span>
                <input type="text" name="subject" value="{{ old('subject', $modele->subject) }}" maxlength="255" required
                       class="w-full rounded-lg border-gray-300 text-sm dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">
                @error('subject')<span class="mt-1 block text-sm text-red-600">{{ $message }}</span>@enderror
            </label>

            <label class="block text-sm">
                <span class="mb-1 block font-medium text-gray-700 dark:text-gray-200">{{ __('org_email.newsletter_template_content') }}</span>
                <textarea name="content_html" rows="22" required
                          class="w-full rounded-lg border-gray-300 font-mono text-xs dark:border-gray-600 dark:bg-gray-900 dark:text-gray-100">{{ old('content_html', $modele->content_html) }}</textarea>
                <span class="mt-1 block text-xs text-gray-500">{{ __('org_email.newsletter_template_content_help') }}</span>
                @error('content_html')<span class="mt-1 block text-sm text-red-600">{{ $message }}</span>@enderror
            </label>

            <label class="flex items-center gap-2 text-sm text-gray-700 dark:text-gray-200">
                <input type="hidden" name="enabled" value="0">
                <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $modele->enabled)) class="rounded text-indigo-600">
                {{ __('org_email.newsletter_template_enabled') }}
            </label>

            <div class="flex justify-end">
                <button type="submit" class="rounded-lg bg-indigo-600 px-5 py-2 text-sm font-semibold text-white hover:bg-indigo-700">{{ __('org_email.newsletter_template_save') }}</button>
            </div>
        </form>
    </div>
</x-org-admin-layout>
