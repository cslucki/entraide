<?php

namespace App\Models;

use App\Support\Email\RelancesCiblees;
use Database\Factories\BulkEmailSendFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * TASK-1803 — un envoi d'email en masse depuis le superadmin.
 *
 * `organization_id` NULL = « toutes les Organizations », une valeur a part
 * entiere. C'est pour cela que ce modele n'utilise PAS `HasOrganizationId` :
 * son hook de creation remplacerait ce NULL par l'Organization courante de
 * l'admin qui cree l'envoi, ce qui romprait silencieusement la cible
 * « toutes les Organizations ».
 */
class BulkEmailSend extends Model
{
    /** @use HasFactory<BulkEmailSendFactory> */
    use HasFactory, HasUuids;

    public const MEMBER_FILTER_ALL = 'all';

    public const MEMBER_FILTER_NO_PRESENTATION = 'no_presentation';

    /** @var list<string> */
    public const MEMBER_FILTERS = [self::MEMBER_FILTER_ALL, self::MEMBER_FILTER_NO_PRESENTATION];

    /**
     * TASK-1939 point 3 — newsletter `google_play_info` : seulement les membres qui
     * se connectent depuis un smartphone Android (cle `phone_android` de
     * `DeviceKind::statKey()`, celle des compteurs de l'historique des connexions).
     * Propre a la newsletter : « Envoi emails » ne la propose pas.
     */
    public const MEMBER_FILTER_ANDROID = 'phone_android';

    /**
     * TASK-1939 (demande Cyril, 08/12) — les appareils que la newsletter
     * `google_play_info` peut cocher, dans l'ordre de l'ecran. Le filtre est la
     * liste des cles cochees, separees par des virgules (`phone_android,desktop`) :
     * les membres connectes au moins une fois depuis l'UN de ces appareils.
     *
     * @var list<string>
     */
    public const APPAREILS = ['phone_android', 'phone_ios', 'desktop', 'tablet'];

    /** @return list<string> les appareils d'un filtre de membres (vide : pas un filtre d'appareils) */
    public static function appareilsDuFiltre(?string $filtre): array
    {
        $cles = array_values(array_filter(explode(',', (string) $filtre)));

        return $cles !== [] && array_diff($cles, self::APPAREILS) === [] ? $cles : [];
    }

    /** Le filtre d'une selection d'appareils, dans l'ordre de `APPAREILS` ; aucun : tous les membres. */
    public static function filtreDesAppareils(array $appareils): string
    {
        $cles = array_values(array_intersect(self::APPAREILS, $appareils));

        return $cles === [] ? self::MEMBER_FILTER_ALL : implode(',', $cles);
    }

    public const CONTENT_SOURCE_CUSTOM = 'custom';

    public const CONTENT_SOURCE_TEMPLATE = 'template';

    /** @var list<string> */
    /** TASK-1883 — newsletter : gabarit systeme rendu par destinataire, jamais via le formulaire generique. */
    public const CONTENT_SOURCE_NEWSLETTER = 'newsletter';

    /**
     * TASK-1925 R2 — relance ciblee (page « Relances ») : `member_filter` porte
     * son public (`RelancesCiblees::MODELES`), `reminder_options` ses options.
     */
    public const CONTENT_SOURCE_RELANCE = 'reminder';

    public const CONTENT_SOURCES = [self::CONTENT_SOURCE_CUSTOM, self::CONTENT_SOURCE_TEMPLATE, self::CONTENT_SOURCE_NEWSLETTER, self::CONTENT_SOURCE_RELANCE];

    public const CONTENT_FORMAT_PLAIN = 'plain';

    public const CONTENT_FORMAT_HTML = 'html';

    /** @var list<string> */
    public const CONTENT_FORMATS = [self::CONTENT_FORMAT_PLAIN, self::CONTENT_FORMAT_HTML];

    public const STATUS_DRAFT = 'draft';

    public const STATUS_SENDING = 'sending';

    public const STATUS_COMPLETED = 'completed';

    /** @var list<string> */
    public const STATUSES = [self::STATUS_DRAFT, self::STATUS_SENDING, self::STATUS_COMPLETED];

    /**
     * TASK-1923 — depuis quand une newsletter compte les nouveaux arrivants :
     * la derniere newsletter partie vers l'organisation (7 jours s'il n'y en
     * a pas eu), ou un nombre de jours fixe (arbitrage Cyril, 01/12).
     */
    public const NEWCOMER_SINCE_LAST_NEWSLETTER = 'last_newsletter';

    /** @var list<string> */
    public const NEWCOMER_SINCES = [self::NEWCOMER_SINCE_LAST_NEWSLETTER, '7', '14', '30'];

    /**
     * Meme idiome que `EmailLog::booted()` — verifie ICI pour se comporter
     * identiquement sur SQLite et PostgreSQL (une colonne `string`, pas un
     * `enum`, n'est contrainte nativement que sur l'un des deux moteurs).
     */
    protected static function booted(): void
    {
        $verifier = function (self $envoi): void {
            // TASK-1925 R2 — une relance a SON public, jamais « tous » ; un envoi
            // ordinaire garde les siens (`MEMBER_FILTERS`, ce que valide « Envoi
            // emails ») : un public de relance n'y passe pas.
            $publics = match ($envoi->content_source) {
                self::CONTENT_SOURCE_RELANCE => array_keys(RelancesCiblees::MODELES),
                self::CONTENT_SOURCE_NEWSLETTER => [...self::MEMBER_FILTERS, self::MEMBER_FILTER_ANDROID],
                default => self::MEMBER_FILTERS,
            };
            $filtreAppareils = $envoi->content_source === self::CONTENT_SOURCE_NEWSLETTER && self::appareilsDuFiltre($envoi->member_filter) !== [];
            if (! $filtreAppareils && ! in_array($envoi->member_filter, $publics, true)) {
                throw new InvalidArgumentException("Unknown member_filter [{$envoi->member_filter}]. Allowed: ".implode(', ', $publics).'.');
            }
            if (! in_array($envoi->content_source, self::CONTENT_SOURCES, true)) {
                throw new InvalidArgumentException("Unknown content_source [{$envoi->content_source}]. Allowed: ".implode(', ', self::CONTENT_SOURCES).'.');
            }
            if ($envoi->content_format !== null && ! in_array($envoi->content_format, self::CONTENT_FORMATS, true)) {
                throw new InvalidArgumentException("Unknown content_format [{$envoi->content_format}]. Allowed: ".implode(', ', self::CONTENT_FORMATS).'.');
            }
            if (! in_array($envoi->status, self::STATUSES, true)) {
                throw new InvalidArgumentException("Unknown status [{$envoi->status}]. Allowed: ".implode(', ', self::STATUSES).'.');
            }
            if ($envoi->newcomer_since !== null && ! in_array((string) $envoi->newcomer_since, self::NEWCOMER_SINCES, true)) {
                throw new InvalidArgumentException("Unknown newcomer_since [{$envoi->newcomer_since}]. Allowed: ".implode(', ', self::NEWCOMER_SINCES).'.');
            }
        };

        static::creating($verifier);
        static::updating($verifier);
    }

    protected $fillable = [
        'organization_id',
        'member_filter',
        // TASK-1939 — lien du bouton de google_play_info (nul : le lien par defaut).
        'app_download_url',
        'content_source',
        'email_template_id',
        'subject',
        'content_format',
        'content_raw',
        'status',
        'total_recipients',
        'sent_count',
        'failed_count',
        'created_by',
        'system_template_slug',
        'demand_count',
        'offer_count',
        'blog_count',
        'event_count',
        'newcomer_count',
        'newcomer_since',
        // TASK-1934 C1 — nommer les arrivants par leur nom complet.
        'newcomer_full_names',
        // TASK-1937 — signature propre a l'envoi (nulle = signature automatique).
        'signature',
        'signature_tagline',
        // TASK-1937 — en-tete de l'organisation en haut de la newsletter.
        'include_header',
        // TASK-1924 L5 — newsletter d'une organisation, avec SON modele.
        'organization_template',
        // TASK-1925 R2 — options d'une relance ciblee.
        'reminder_options',
    ];

    // TASK-1803 — sans ce cast, le pilote de base de donnees peut rendre ces
    // colonnes en CHAINES ("0" plutot que 0), et `$send->total_recipients
    // === 0` (comparaison stricte, cote controleur) ne vaut jamais vrai.
    protected $casts = [
        'total_recipients' => 'integer',
        'sent_count' => 'integer',
        'failed_count' => 'integer',
        'demand_count' => 'integer',
        'offer_count' => 'integer',
        'blog_count' => 'integer',
        'event_count' => 'integer',
        'newcomer_count' => 'integer',
        'newcomer_full_names' => 'boolean',
        'include_header' => 'boolean',
        'organization_template' => 'boolean',
        'reminder_options' => 'array',
    ];

    public function recipients(): HasMany
    {
        return $this->hasMany(BulkEmailSendRecipient::class);
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    /** TASK-1883 — organisations ciblees ; vide = toutes. */
    public function organizations(): BelongsToMany
    {
        return $this->belongsToMany(Organization::class, 'bulk_email_send_organizations');
    }

    /** TASK-1939 — « tous les membres » ou « connectés via Smartphone Android, Ordinateur ». */
    public function publicLisible(): string
    {
        $appareils = self::appareilsDuFiltre($this->member_filter);

        return $appareils === []
            ? 'tous les membres'
            : 'connectés via '.implode(', ', array_map(fn (string $cle) => __('admin.device_stat_'.$cle), $appareils));
    }

    public function estNewsletter(): bool
    {
        return $this->content_source === self::CONTENT_SOURCE_NEWSLETTER;
    }

    /** TASK-1925 R2 — relance ciblee. */
    public function estRelance(): bool
    {
        return $this->content_source === self::CONTENT_SOURCE_RELANCE;
    }

    /**
     * TASK-1925 R2 — une option de la relance (`show_requests`, `show_offers`,
     * `excluded_loop_ids`), avec sa valeur par defaut.
     */
    public function optionRelance(string $cle, mixed $defaut = null): mixed
    {
        return ($this->reminder_options ?? [])[$cle] ?? $defaut;
    }

    /**
     * TASK-1891 (Cyril, 23/11) — l'objet tel que l'administrateur le relit :
     * `{{ organization_name }}` remplace par le VRAI nom (« sinon on ne
     * comprend rien »). Plusieurs organisations : leurs noms, separes par
     * « / » ; toutes : une mention explicite. Charger `organizations` avant.
     */
    public function objetLisible(): ?string
    {
        if (blank($this->subject)) {
            return null;
        }

        $noms = $this->organizations->pluck('name')->filter()->values();
        $nom = $noms->isEmpty() ? 'nom de chaque organisation' : $noms->join(' / ');

        return (string) preg_replace('/\{\{\s*organization_name\s*\}\}/', $nom, (string) $this->subject);
    }

    /**
     * TASK-1923 — les nouveaux arrivants de l'envoi, pour l'historique et le
     * suivi : « 6 nouveaux arrivants, depuis la dernière newsletter ».
     */
    public function arrivantsLisibles(): string
    {
        $n = (int) $this->newcomer_count;
        if ($n === 0) {
            return 'aucun nouvel arrivant';
        }

        $periode = (string) ($this->newcomer_since ?: self::NEWCOMER_SINCE_LAST_NEWSLETTER);

        return $n.' '.($n > 1 ? 'nouveaux arrivants' : 'nouvel arrivant').', '
            .($periode === self::NEWCOMER_SINCE_LAST_NEWSLETTER ? 'depuis la dernière newsletter' : 'sur '.$periode.' jours');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(EmailTemplate::class, 'email_template_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
