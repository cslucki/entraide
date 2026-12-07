<x-admin-layout :title="__('admin.email_headers_title')">
    {{-- TASK-1937 etape 2 (demande Cyril, 07/12) — l'en-tete HTML de chaque Organization. La
         newsletter la pose en haut quand l'envoi le demande (case « Inclure l'en-tete »). --}}
    <div class="space-y-4" data-admin-email-headers>
        <p class="text-sm text-gray-600 dark:text-gray-300">{{ __('admin.email_headers_intro') }}</p>

        <div class="overflow-hidden rounded-xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800">
            <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                <thead class="bg-gray-50 text-left text-xs uppercase tracking-wider text-gray-500 dark:bg-gray-900/40 dark:text-gray-400">
                    <tr>
                        <th class="px-4 py-3">{{ __('admin.email_headers_organization') }}</th>
                        <th class="px-4 py-3">{{ __('admin.email_headers_preview') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('admin.email_headers_actions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                    @foreach($organisations as $org)
                        @php $enTete = $enTetes->get($org->id); @endphp
                        <tr data-admin-email-header-row="{{ $org->slug }}">
                            <td class="px-4 py-3 align-top font-medium text-gray-900 dark:text-gray-100">{{ $org->name }}</td>
                            <td class="px-4 py-3">
                                @if($enTete)
                                    <iframe sandbox="" srcdoc="{{ $enTete->html }}" title="{{ $org->name }}"
                                            class="w-full max-w-xl rounded border border-gray-200 bg-white dark:border-gray-600" style="height:175px"></iframe>
                                @else
                                    <span class="text-gray-400">{{ __('admin.email_headers_none') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right align-top">
                                <a href="{{ route('admin.email-headers.edit', $org) }}" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">
                                    {{ $enTete ? __('admin.email_headers_edit') : __('admin.email_headers_create') }}
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-admin-layout>
