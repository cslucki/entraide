{{-- TASK-1929 correctif 1 — « IA par Organization », sans slug : le choix de
     l'Organization (decision Q1). --}}
<x-admin-layout :title="__('admin.ai_org_config.title')">
    <p class="mb-6 max-w-2xl text-sm text-gray-500 dark:text-gray-400">{{ __('admin.ai_org_config.index_lead') }}</p>

    <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3" data-ai-org-config-index>
        @foreach($organizations as $_org)
            <li>
                <a href="{{ route('admin.ai-config-organisation', $_org) }}"
                   class="block rounded-xl border border-gray-200 bg-white px-4 py-3 hover:border-indigo-400 dark:border-gray-700 dark:bg-gray-800"
                   data-ai-org-config-choice="{{ $_org->slug }}">
                    <span class="block font-medium text-gray-900 dark:text-gray-100">{{ $_org->name }}</span>
                    <span class="block font-mono text-xs text-gray-500 dark:text-gray-400">{{ $_org->slug }}</span>
                </a>
            </li>
        @endforeach
    </ul>
</x-admin-layout>
