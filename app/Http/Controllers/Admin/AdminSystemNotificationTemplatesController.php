<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\SystemNotificationTemplate;
use App\Support\Notifications\NotificationPushTemplates;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * TASK-1921 — « Template notification système » : les textes des
 * notifications Push (PWA et appli Android), comme « Template email système »
 * pour les emails.
 *
 * Meme squelette que {@see AdminSystemEmailTemplatesController} : compteurs,
 * filtres Organisation et Locale (FR par defaut), une page « Tout voir ».
 * Le Contexte et les variables permises ne sont pas stockes : ils se deduisent
 * du catalogue ({@see NotificationPushTemplates}), et ne peuvent donc pas
 * diverger de ce que l'envoi sait faire.
 */
class AdminSystemNotificationTemplatesController extends Controller
{
    public const FILTRE_GLOBAL = 'global';

    public const LOCALE_PAR_DEFAUT = 'fr';

    private const LONGUEUR_TITRE = 120;

    private const LONGUEUR_CORPS = 200;

    public function index(Request $request): View
    {
        $query = SystemNotificationTemplate::with('organization');

        // « Global » est une VALEUR du filtre, pas son absence (TASK-1694 bug O).
        if ($request->input('organization_id') === self::FILTRE_GLOBAL) {
            $query->whereNull('organization_id');
        } elseif ($request->filled('organization_id')) {
            $query->where('organization_id', (string) $request->input('organization_id'));
        }

        // FR par defaut ; `has()` garde « Toutes les langues » atteignable
        // (TASK-1795 correctif 10).
        $localeSelectionnee = $request->has('locale')
            ? (string) $request->input('locale')
            : self::LOCALE_PAR_DEFAUT;

        if ($localeSelectionnee !== '') {
            $query->where('locale', $localeSelectionnee);
        }

        $templates = $this->dansLOrdreDuCatalogue($query->get());

        // Deux nombres, pas un (TASK-1694 bug AD) : le total porte sur la
        // table entiere, jamais sur le filtre courant.
        $compteurs = [
            'affiches' => $templates->count(),
            'total' => SystemNotificationTemplate::query()->count(),
            'globaux' => SystemNotificationTemplate::query()->whereNull('organization_id')->count(),
            'tenants' => SystemNotificationTemplate::query()->whereNotNull('organization_id')->count(),
        ];

        $organizations = Organization::orderBy('name')->get(['id', 'name']);

        return view('admin.system-notification-templates.index', compact('templates', 'organizations', 'compteurs', 'localeSelectionnee'));
    }

    public function edit(SystemNotificationTemplate $systemNotificationTemplate): View
    {
        $slug = $systemNotificationTemplate->slug;
        $locale = (string) $systemNotificationTemplate->locale;
        $connu = NotificationPushTemplates::has($slug);
        $exemples = NotificationPushTemplates::exemples($locale);
        $variablesPermises = NotificationPushTemplates::variablesPermises($slug);

        return view('admin.system-notification-templates.edit', [
            'template' => $systemNotificationTemplate,
            'variablesPermises' => $variablesPermises,
            'texteParDefaut' => $connu ? NotificationPushTemplates::texteParDefaut($slug, $locale) : null,
            'repli' => $connu
                ? NotificationPushTemplates::texteDeRepli(
                    NotificationPushTemplates::cleDuCatalogue($slug),
                    $locale,
                    in_array('boucle', $variablesPermises, true) ? $exemples['boucle'] : null,
                )
                : null,
            'exemples' => $exemples,
            'pushOuvert' => $connu && NotificationPushTemplates::pushOuvert($slug),
            'organizations' => $systemNotificationTemplate->organization_id === null
                ? Organization::orderBy('name')->get(['id', 'name'])
                : collect(),
        ]);
    }

    public function update(Request $request, SystemNotificationTemplate $systemNotificationTemplate): RedirectResponse
    {
        $permises = NotificationPushTemplates::variablesPermises($systemNotificationTemplate->slug);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:'.self::LONGUEUR_TITRE, $this->seulementLesVariables($permises)],
            'body' => ['required', 'string', 'max:'.self::LONGUEUR_CORPS, $this->seulementLesVariables($permises)],
            'enabled' => ['boolean'],
        ]);

        $systemNotificationTemplate->update([
            'title' => trim($validated['title']),
            'body' => trim($validated['body']),
            'enabled' => $request->boolean('enabled'),
        ]);

        return redirect()
            ->route('admin.system-notification-templates.edit', $systemNotificationTemplate)
            ->with('success', __('admin.system_notification_updated'));
    }

    /**
     * Creer la personnalisation d'UNE Organization, pre-remplie du modele
     * Global et creee DESACTIVEE : on relit, on modifie, puis on active —
     * comme les emails (TASK-1681). Jamais de doublon.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'slug' => ['required', 'string', Rule::in(NotificationPushTemplates::slugs())],
            'organization_id' => ['required', 'uuid', Rule::exists('organizations', 'id')],
            'locale' => ['required', Rule::in(NotificationPushTemplates::LOCALES)],
        ]);

        $global = SystemNotificationTemplate::query()
            ->whereNull('organization_id')
            ->where('slug', $validated['slug'])
            ->where('locale', $validated['locale'])
            ->first(['title', 'body']);

        $texte = $global !== null
            ? ['title' => $global->title, 'body' => $global->body]
            : NotificationPushTemplates::texteParDefaut($validated['slug'], $validated['locale']);

        $template = SystemNotificationTemplate::firstOrCreate(
            [
                'organization_id' => $validated['organization_id'],
                'locale' => $validated['locale'],
                'slug' => $validated['slug'],
            ],
            $texte + ['enabled' => false],
        );

        return redirect()
            ->route('admin.system-notification-templates.edit', $template)
            ->with(
                $template->wasRecentlyCreated ? 'success' : 'info',
                $template->wasRecentlyCreated
                    ? __('admin.system_notification_customization_created')
                    : __('admin.system_notification_customization_exists'),
            );
    }

    /**
     * Tous les modeles Global d'une langue, rendus comme sur un telephone avec
     * des valeurs d'exemple, pour les relire d'un coup d'oeil. Lecture seule.
     */
    public function viewAll(Request $request): View
    {
        $locale = in_array($request->query('locale'), NotificationPushTemplates::LOCALES, true)
            ? (string) $request->query('locale')
            : self::LOCALE_PAR_DEFAUT;

        $exemples = NotificationPushTemplates::exemples($locale);

        $modeles = $this->dansLOrdreDuCatalogue(
            SystemNotificationTemplate::query()->whereNull('organization_id')->where('locale', $locale)->get()
        )->map(function (SystemNotificationTemplate $modele) use ($exemples, $locale): array {
            $cle = NotificationPushTemplates::has($modele->slug)
                ? NotificationPushTemplates::cleDuCatalogue($modele->slug)
                : $modele->slug;

            $boucle = in_array('boucle', NotificationPushTemplates::variablesPermises($modele->slug), true)
                ? $exemples['boucle']
                : null;

            return [
                'modele' => $modele,
                'title' => NotificationPushTemplates::remplir((string) $modele->title, $exemples) ?? $modele->title,
                'body' => NotificationPushTemplates::remplir((string) $modele->body, $exemples) ?? $modele->body,
                'repli' => NotificationPushTemplates::texteDeRepli($cle, $locale, $boucle),
                'pushOuvert' => NotificationPushTemplates::has($modele->slug) && NotificationPushTemplates::pushOuvert($modele->slug),
            ];
        });

        return view('admin.system-notification-templates.view-all', compact('modeles', 'locale'));
    }

    /**
     * L'ordre du catalogue (messagerie privee, Boucle, Entraide, Articles,
     * Flux), le Global avant les Organizations.
     *
     * @param  Collection<int, SystemNotificationTemplate>  $templates
     * @return Collection<int, SystemNotificationTemplate>
     */
    private function dansLOrdreDuCatalogue(Collection $templates): Collection
    {
        $ordre = array_flip(NotificationPushTemplates::slugs());

        return $templates
            ->sortBy(fn (SystemNotificationTemplate $t): string => sprintf(
                '%03d-%d-%s-%s',
                $ordre[$t->slug] ?? 999,
                $t->organization_id === null ? 0 : 1,
                (string) $t->organization?->name,
                (string) $t->locale,
            ))
            ->values();
    }

    /**
     * Refuse une variable que l'envoi ne sait pas remplir pour ce modele.
     *
     * @param  list<string>  $permises
     */
    private function seulementLesVariables(array $permises): Closure
    {
        return function (string $attribut, mixed $valeur, Closure $echec) use ($permises): void {
            $refusees = array_diff(NotificationPushTemplates::variablesDuTexte((string) $valeur), $permises);

            if ($refusees !== []) {
                $echec(__('admin.system_notification_variable_refused', [
                    'variables' => implode(', ', array_map(fn (string $v): string => '{{ '.$v.' }}', $refusees)),
                    'permises' => implode(', ', array_map(fn (string $v): string => '{{ '.$v.' }}', $permises)),
                ]));
            }
        };
    }
}
