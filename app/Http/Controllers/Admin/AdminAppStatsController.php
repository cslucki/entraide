<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AppDevice;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * TASK-1950 correctif 11 (demande Cyril, 11/12) — qui utilise BouclePro en
 * appli : une ligne par appareil (appli Google Play ou site installé), avec
 * première et dernière utilisation, modèle, Push actif ou non. Au-delà de
 * 30 jours sans usage, l'appli est « probablement désinstallée » : le site
 * n'est jamais prévenu d'une désinstallation.
 *
 * Superadmin seul (groupe `admin`).
 */
class AdminAppStatsController extends Controller
{
    public function index(Request $request): View
    {
        $organisationId = $request->string('organization_id')->toString();
        $source = in_array($request->input('source'), AppDevice::SOURCES, true) ? $request->input('source') : null;
        $limite = now()->subDays(AppDevice::JOURS_D_INACTIVITE);

        $requete = AppDevice::query()
            ->join('users', 'users.id', '=', 'app_devices.user_id')
            ->leftJoin('organizations', 'organizations.id', '=', 'users.organization_id')
            ->select('app_devices.*', 'users.first_name', 'users.name as user_name', 'users.organization_id', 'organizations.name as organization_name')
            ->when($organisationId !== '', fn ($q) => $q->where('users.organization_id', $organisationId))
            ->when($source !== null, fn ($q) => $q->where('app_devices.source', $source));

        $compteurs = [
            'appareils' => (clone $requete)->count(),
            'membres' => (clone $requete)->distinct()->count('app_devices.user_id'),
            'actifs' => (clone $requete)->where('app_devices.last_seen_at', '>=', $limite)->count(),
            'push' => (clone $requete)->whereNotNull('app_devices.push_subscription_id')->count(),
        ];

        $appareils = $requete->orderByDesc('app_devices.last_seen_at')->orderBy('app_devices.id')->paginate(50)->withQueryString();

        $organisations = Organization::query()->orderBy('name')->get(['id', 'name']);

        return view('admin.stats.app', [
            'appareils' => $appareils,
            'organisations' => $organisations,
            'compteurs' => $compteurs,
            'organisationId' => $organisationId,
            'source' => $source,
            'jours' => AppDevice::JOURS_D_INACTIVITE,
        ]);
    }
}
