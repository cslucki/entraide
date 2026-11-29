<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        'public' => [
            'driver' => env('STORAGE_PUBLIC_DRIVER', env('AWS_ACCESS_KEY_ID') ? 's3' : 'local'),
            'root' => storage_path('app/public'),
            'url' => env('FILESYSTEM_PUBLIC_URL', env('AWS_PUBLIC_URL', rtrim(env('APP_URL', 'http://localhost'), '/').'/storage')),
            'visibility' => 'public',
            // TASK-1873 — pilote LOCAL seulement (ignore par S3, donc par la
            // PROD) : deux processus ecrivent ici, Apache (`www-data`) et le
            // worker d'images (CLI). Repertoires setgid `www-data` + ecriture
            // de groupe : l'un peut ecrire dans ce que l'autre a cree.
            'permissions' => [
                'file' => ['public' => 0664, 'private' => 0600],
                'dir' => ['public' => 0775, 'private' => 0700],
            ],
            'throw' => false,
            'report' => false,
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_PUBLIC_BUCKET', env('AWS_BUCKET')),
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

        'public_s3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_PUBLIC_BUCKET', env('AWS_BUCKET')),
            'url' => env('AWS_PUBLIC_URL'),
            'path' => env('AWS_PUBLIC_PATH'),
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        'dossier_files' => [
            'driver' => env('DOSSIER_FILES_DRIVER', 'local'),
            'root' => storage_path('app/private/dossier-files'),
            'serve' => true,
            'url' => '/dossier-files',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,

            /*
             * Un repertoire prive de Flysystem vaut 0700 par defaut. Le
             * processus qui SERT les fichiers n'est pas celui qui les ECRIT :
             * une piece deposee en console, ou rejouee par un ScenarioPack,
             * atterrit alors dans une arborescence qu'Apache ne peut pas
             * traverser. Les fichiers eux-memes sont lisibles (0644) : c'est
             * le chemin qui bloque.
             *
             * Et le symptome ment. `DossierFileController::preview()` rattrape
             * l'exception de lecture en `abort(404)` : une source citee par
             * l'IA se presente comme ABSENTE alors qu'elle est seulement
             * inaccessible. La promesse « une source citee s'ouvre » se casse
             * sans qu'aucune trace ne dise pourquoi.
             *
             * 0770 rend le chemin franchissable par le groupe proprietaire —
             * celui du serveur web — sans jamais l'ouvrir au reste du monde.
             * C'est le mode que portent deja les repertoires sains du banc.
             * Cle ignoree par le driver s3.
             */
            'permissions' => [
                'dir' => [
                    'public' => 0755,
                    'private' => 0770,
                ],
            ],
        ],

        /*
         * TASK-1704 — les pieces jointes de la MESSAGERIE.
         *
         * Cyril : « il faudrait que le bouton qui permet d'envoyer des photos
         * permette d'envoyer des photos ET DES FICHIERS depuis un smartphone. »
         *
         * ## Pourquoi un disque prive, et pas celui des images de messages
         *
         * Les images de messages partent aujourd'hui sur le disque `public` :
         * elles sont lisibles par quiconque connait l'URL, sans aucune garde
         * — ni de tenant, ni de participation a la conversation. C'est un
         * defaut preexistant, signale a Cyril ; il n'est pas corrige ici, mais
         * il n'est pas ETENDU non plus. Une piece jointe de conversation privee
         * est, par nature, plus sensible qu'une photo : un devis, un contrat,
         * un bilan. Elle part donc d'emblee dans le prive, et Cyril a tranche
         * en ce sens — « disque prive + route gardee ».
         *
         * ## Ce que ce disque n'a PAS, deliberement
         *
         * Ni `serve`, ni `url`. `dossier_files` les porte, ce qui enregistre
         * une route de service automatique sous `/dossier-files`. Ici, la
         * SEULE porte est la route gardee, qui verifie le tenant puis la
         * participation a la conversation. Ajouter `serve` ouvrirait une
         * seconde entree que personne n'aurait decidee — exactement le defaut
         * que TASK-1692 a passe une campagne entiere a refermer ailleurs.
         *
         * Les permissions de repertoire reprennent celles de `dossier_files`,
         * pour la raison qui y est documentee en detail : le processus qui SERT
         * n'est pas celui qui ECRIT, et 0700 rend le chemin infranchissable
         * pour le serveur web.
         */
        'message_files' => [
            'driver' => env('MESSAGE_FILES_DRIVER', 'local'),
            'root' => storage_path('app/private/message-files'),
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
            'permissions' => [
                'dir' => [
                    'public' => 0755,
                    'private' => 0770,
                ],
            ],
        ],

        /*
         * TASK-1907 — fichiers PRIVES des articles de blog (PDF, audio).
         *
         * Meme doctrine que `message_files` : ni `serve` ni `url`, la SEULE
         * porte est la route gardee `blog.files.show`, qui applique les droits
         * de l'article.
         *
         * TASK-1914 — un disque `scoped` sur `message_files`, prefixe
         * `blog-files/`. Laravel Cloud configure ses disques PAR NOM au
         * demarrage (`LARAVEL_CLOUD_DISK_CONFIG`, `CloudBootstrapper`) : en
         * PROD, seuls `public`, `dossier_files` et `message_files` sont
         * attaches, et `MESSAGE_FILES_DRIVER` n'existe pas. L'ancien
         * `env('BLOG_FILES_DRIVER', env('MESSAGE_FILES_DRIVER', 'local'))`
         * valait donc `local` = le disque EPHEMERE de l'instance, vide a chaque
         * deploiement (preflight 1.913, 29/11/2026). Un `scoped` lit la
         * configuration de son parent au moment ou il est construit : il herite
         * du bucket injecte par Cloud en PROD, et de la racine locale
         * `storage/app/private/message-files` ailleurs. Aucune variable a poser.
         *
         * Les chemins stockes en base restent relatifs (`{organisation}/{uuid}.ext`) :
         * le prefixe ne s'ajoute qu'a l'acces. Il separe les articles des pieces
         * de messagerie (`{organisation}/{transaction}/...`, `message-voice/...`)
         * et les tient hors de la regle d'expiration des vocaux.
         *
         * Le driver lu dans la configuration vaut `scoped` : pour savoir si le
         * stockage est local, passer par `App\Support\Files\DisqueSousJacent`.
         * Exige `league/flysystem-path-prefixing`.
         */
        'blog_files' => [
            'driver' => 'scoped',
            'disk' => 'message_files',
            'prefix' => 'blog-files',
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];
