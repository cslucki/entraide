<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/**
 * TASK-1935 correctif 3 (demande Cyril, 05/12) — un tri qui ignore les accents et la casse.
 *
 * Avant : « Aïché » se rangeait APRES « Axel », parce que l'ordre natif de PostgreSQL (collation
 * `C` ou octets UTF-8) place `ï` (octets C3 AF) apres tout caractere ASCII. Ce qu'on veut lire
 * est l'ordre du dictionnaire : « Aïché » entre « Aaron » et « Axel ».
 *
 * L'expression plie la colonne en minuscules sans accent. Elle est donnee EN SQL, pour que le tri
 * se fasse dans la base (la liste est paginee) et soit le meme sur les deux moteurs du depot :
 * - PostgreSQL : `translate()` (un caractere pour un caractere) ;
 * - SQLite (dev et tests) : une fonction PHP enregistree sur la connexion (SQLite n'a pas `translate()`,
 *   son `lower()` ne connait que l'ASCII, et une chaine de `replace()` depasse la pile de son parseur).
 * Les ligatures `œ`/`æ` (un caractere pour DEUX) passent par `replace()` en PostgreSQL.
 * Aucune extension (`unaccent`) ni migration : rien a installer sur Laravel Cloud.
 *
 * ⚠️ L'expression est du SQL : elle ne prend JAMAIS de valeur venue de l'utilisateur, seulement
 * un nom de colonne ou de sous-requete ecrit en dur par l'appelant.
 */
final class SqlAccentFold
{
    private const AVEC = 'ÀÁÂÃÄÅàáâãäåÇçÈÉÊËèéêëÌÍÎÏìíîïÑñÒÓÔÕÖòóôõöÙÚÛÜùúûüÝŸýÿ';

    private const SANS = 'AAAAAAaaaaaaCcEEEEeeeeIIIIiiiiNnOOOOOoooooUUUUuuuuYYyy';

    private const LIGATURES = ['Œ' => 'OE', 'œ' => 'oe', 'Æ' => 'AE', 'æ' => 'ae'];

    /** Nom de la fonction SQLite enregistree pour le pliage (jamais utilisee en PostgreSQL). */
    private const FONCTION_SQLITE = 'bp_accent_fold';

    /** Expression SQL : `$colonne` sans accent, en minuscules, `''` si NULL. */
    public static function expression(string $colonne, ?string $driver = null): string
    {
        $driver ??= DB::connection()->getDriverName();

        if ($driver === 'sqlite') {
            // Une chaine de `replace()` ici depasse la pile du parseur SQLite (« parser stack
            // overflow » des 58 niveaux) : on enregistre une fonction PHP sur la connexion.
            self::enregistrerPourSqlite();

            return self::FONCTION_SQLITE."({$colonne})";
        }

        $plie = "coalesce({$colonne}, '')";

        if ($driver === 'pgsql') {
            $plie = "translate({$plie}, '".self::AVEC."', '".self::SANS."')";
        }

        foreach (self::LIGATURES as $ligature => $remplacement) {
            $plie = "replace({$plie}, '{$ligature}', '{$remplacement}')";
        }

        return "lower({$plie})";
    }

    /** Le meme pliage, en PHP : la fonction SQLite et la reference des tests. */
    public static function plier(?string $texte): string
    {
        $plie = strtr((string) $texte, self::table());

        return mb_strtolower($plie, 'UTF-8');
    }

    /** @return array<string, string> */
    private static function table(): array
    {
        static $table = null;

        if ($table === null) {
            $de = preg_split('//u', self::AVEC, -1, PREG_SPLIT_NO_EMPTY);
            $vers = preg_split('//u', self::SANS, -1, PREG_SPLIT_NO_EMPTY);
            $table = array_combine($de, $vers) + self::LIGATURES;
        }

        return $table;
    }

    private static function enregistrerPourSqlite(): void
    {
        $pdo = DB::connection()->getPdo();
        $fonction = fn (?string $valeur): string => self::plier($valeur);

        if (method_exists($pdo, 'createFunction')) {
            $pdo->createFunction(self::FONCTION_SQLITE, $fonction, 1);
        } else {
            $pdo->sqliteCreateFunction(self::FONCTION_SQLITE, $fonction, 1);
        }
    }
}
