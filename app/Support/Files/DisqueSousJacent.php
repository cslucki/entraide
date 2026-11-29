<?php

namespace App\Support\Files;

/**
 * TASK-1914 — le driver REEL d'un disque, a travers les disques `scoped`.
 *
 * `blog_files` est un `scoped` sur `message_files` : sa configuration dit
 * `driver = scoped`, qui n'est ni local ni distant. Ce qui decide d'un chemin
 * absolu (`path()`, `response()->file()`) ou d'une URL signee (`temporaryUrl()`),
 * c'est le driver du disque PARENT — `local` en developpement, `s3` en PROD,
 * ou Laravel Cloud l'injecte au demarrage. On remonte donc la chaine, comme
 * `FilesystemManager::createScopedDriver()` la remonte pour construire le disque.
 */
final class DisqueSousJacent
{
    /** Garde contre une configuration circulaire (a -> b -> a). */
    private const PROFONDEUR_MAX = 5;

    public static function driver(string $disque): ?string
    {
        $config = config("filesystems.disks.{$disque}");

        for ($i = 0; $i < self::PROFONDEUR_MAX && is_array($config); $i++) {
            if (($config['driver'] ?? null) !== 'scoped') {
                return $config['driver'] ?? null;
            }

            $parent = $config['disk'] ?? null;
            $config = is_string($parent) ? config("filesystems.disks.{$parent}") : $parent;
        }

        return null;
    }

    public static function estLocal(string $disque): bool
    {
        return self::driver($disque) === 'local';
    }
}
