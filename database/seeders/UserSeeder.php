<?php

namespace Database\Seeders;

use App\Models\Organization;
use App\Models\PointLedger;
use App\Models\User;
use App\Services\UserSlugService;
use App\Support\Tenancy\DefaultOrganizationResolver;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $mainOrg = Organization::where('slug', 'main')->first()
            ?? DefaultOrganizationResolver::resolve();
        $launchpalsOrg = Organization::where('slug', 'launchpals')->first();

        if (! $mainOrg) {
            throw new RuntimeException('UserSeeder requires "main" organization.');
        }

        // TASK-1935 — identités et profils fictifs des cinq comptes QA (demande Cyril,
        // 05/12) : prénom, nom, slogan, présentation, site, LinkedIn, téléphone, ville,
        // pays, langue, URL de profil (slug) et avatar. Main : France / français ;
        // LaunchPals : États-Unis / anglais. `users.name` est le NOM DE FAMILLE.
        // Les avatars sont les GIF `database/seeders/avatars/<initiales>.gif`, copiés sur le disque
        // `public` à l'exécution (le chemin d'un avatar est relatif à ce disque).
        $accounts = [
            [
                'email' => 'admin@bouclepro.test',
                'first_name' => 'Demo1', 'name' => 'Admin',
                'is_admin' => true,
                'org' => $mainOrg,
                'slug' => 'demo1-admin', 'avatar' => 'AD',
                'slogan' => 'Je veille au bon fonctionnement de la plateforme.',
                'bio' => 'Compte de démonstration du super administrateur : il sert à tester les écrans d’administration de BouclePro.',
                'website' => 'https://demo.bouclepro.test/admin',
                'linkedin_url' => 'https://www.linkedin.com/in/demo1-admin',
                'phone' => '+33600000001',
                'city' => 'Paris', 'location' => 'Paris', 'country_code' => 'FR', 'preferred_locale' => 'fr',
            ],
            [
                'email' => 'main.member1@bouclepro.test',
                'first_name' => 'Demo Main', 'name' => 'Member 1',
                'is_admin' => false,
                'org' => $mainOrg,
                'slug' => 'demo-main-member-1', 'avatar' => 'D1',
                'slogan' => 'Je partage mes savoir-faire en gestion de projet.',
                'bio' => 'Membre de démonstration de l’organisation principale : formateur indépendant, il propose de l’accompagnement et cherche des coups de main sur le numérique.',
                'website' => 'https://demo.bouclepro.test/main-member-1',
                'linkedin_url' => 'https://www.linkedin.com/in/demo-main-member-1',
                'phone' => '+33600000002',
                'city' => 'Lyon', 'location' => 'Lyon', 'country_code' => 'FR', 'preferred_locale' => 'fr',
            ],
            [
                'email' => 'main.member2@bouclepro.test',
                'first_name' => 'Demo Main', 'name' => 'Member 2',
                'is_admin' => false,
                'org' => $mainOrg,
                'slug' => 'demo-main-member-2', 'avatar' => 'D2',
                'slogan' => 'Je mets en relation les personnes et les idées.',
                'bio' => 'Membre de démonstration de l’organisation principale : consultante en communication, elle aime relire, orienter et faire se rencontrer les membres.',
                'website' => 'https://demo.bouclepro.test/main-member-2',
                'linkedin_url' => 'https://www.linkedin.com/in/demo-main-member-2',
                'phone' => '+33600000003',
                'city' => 'Marseille', 'location' => 'Marseille', 'country_code' => 'FR', 'preferred_locale' => 'fr',
            ],
            [
                'email' => 'launchpals.member1@bouclepro.test',
                'first_name' => 'Demo LaunchPals', 'name' => 'Member 1',
                'is_admin' => true,
                'org' => $launchpalsOrg,
                'slug' => 'demo-launchpals-member-1', 'avatar' => 'L1',
                'slogan' => 'I help early-stage founders find their first customers.',
                'bio' => 'Demo lead of the LaunchPals community: startup mentor, organiser of weekly peer sessions and administrator of the organization.',
                'website' => 'https://demo.bouclepro.test/launchpals-member-1',
                'linkedin_url' => 'https://www.linkedin.com/in/demo-launchpals-member-1',
                'phone' => '+12025550104',
                'city' => 'Austin', 'location' => 'Austin, TX', 'country_code' => 'US', 'preferred_locale' => 'en',
            ],
            [
                'email' => 'launchpals.member2@bouclepro.test',
                'first_name' => 'Demo LaunchPals', 'name' => 'Member 2',
                'is_admin' => false,
                'org' => $launchpalsOrg,
                'slug' => 'demo-launchpals-member-2', 'avatar' => 'L2',
                'slogan' => 'I turn rough ideas into small working prototypes.',
                'bio' => 'Demo member of LaunchPals: product designer, happy to review landing pages and trade feedback on early prototypes.',
                'website' => 'https://demo.bouclepro.test/launchpals-member-2',
                'linkedin_url' => 'https://www.linkedin.com/in/demo-launchpals-member-2',
                'phone' => '+12025550105',
                'city' => 'Seattle', 'location' => 'Seattle, WA', 'country_code' => 'US', 'preferred_locale' => 'en',
            ],
        ];

        foreach ($accounts as $data) {
            $org = $data['org'];
            if (! $org) {
                continue;
            }

            $user = User::firstOrCreate(
                ['email' => $data['email']],
                [
                    'name' => $data['name'],
                    'password' => Hash::make('password'),
                    'points_balance' => 100,
                    'is_available' => true,
                    'is_admin' => $data['is_admin'],
                    'email_verified_at' => now(),
                    // TASK-1723 — un compte QA est APPROUVE d'office : les Organizations
                    // exigent l'approbation (`RequireApprovedAccount`), et un compte de
                    // demonstration n'a personne pour l'approuver. Sans cela, un compte
                    // seede s'authentifie mais toute page protegee le renvoie sur
                    // `/approbation-en-attente`.
                    'approved_at' => now(),
                    'organization_id' => $org->id,
                ]
            );

            // TASK-1935 — l'identite et le profil fictifs sont (re)poses A CHAQUE
            // execution, y compris sur un compte QA deja present (le jumeau de la
            // PROD en porte deja cinq) : `firstOrCreate` seul ne les aurait jamais
            // mis a jour. Ne concerne que ces cinq adresses `@bouclepro.test`.
            $user->forceFill([
                'first_name' => $data['first_name'],
                'name' => $data['name'],
                'slogan' => $data['slogan'],
                'bio' => $data['bio'],
                'website' => $data['website'],
                'linkedin_url' => $data['linkedin_url'],
                'phone' => $data['phone'],
                'city' => $data['city'],
                'location' => $data['location'],
                'country_code' => $data['country_code'],
                'preferred_locale' => $data['preferred_locale'],
                'avatar' => $this->poserAvatar($data['avatar']),
                'password' => Hash::make('password'),
                'organization_id' => $org->id,
                'is_admin' => $data['is_admin'],
            ])->save();

            // L'URL de profil passe par le registre des adresses publiques
            // (`user_slugs`) : un `users.slug` pose a la main, sans ligne dans le
            // registre, rend 404 sur `/org/<slug>/profile/<slug>`.
            $slugs = app(UserSlugService::class);
            if ($slugs->disponiblePour($user, $data['slug'])) {
                $slugs->attribuer($user, $data['slug']);
            }

            if ($user->wasRecentlyCreated) {
                PointLedger::create([
                    'user_id' => $user->id,
                    'transaction_id' => null,
                    'delta' => 100,
                    'organization_id' => $user->organization_id,
                    'reason' => 'welcome_bonus',
                ]);
            }
        }
    }

    /**
     * TASK-1935 — l'avatar d'un compte QA : le GIF versionne dans `database/seeders/avatars/`
     * est copie sur le disque `public` (`demo/<initiales>.gif`), qui est le
     * disque des avatars. Sans le fichier source, le compte garde l'avatar
     * dessine par defaut (`null`).
     */
    private function poserAvatar(string $initiales): ?string
    {
        $source = database_path('seeders/avatars/'.$initiales.'.gif');

        if (! is_file($source)) {
            return null;
        }

        $chemin = 'demo/'.$initiales.'.gif';
        Storage::disk('public')->put($chemin, (string) file_get_contents($source));

        return $chemin;
    }
}
