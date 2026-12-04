<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * TASK-1932 — aucune cle en double dans les fichiers de langue.
 *
 * En PHP, une cle repetee dans un meme tableau ECRASE la precedente sans rien
 * dire : le texte d'en haut est mort, et si les deux different, personne ne
 * voit lequel s'affiche. Le test lit chaque `lang/<langue>/*.php` avec le
 * lexeur de PHP (pas d'execution) et echoue des qu'un meme tableau porte deux
 * fois la meme cle, en donnant le fichier, la cle et les lignes.
 */
class TASK1932LangSansCleDupliqueeTest extends TestCase
{
    /** @return array<string, list<string>> */
    public static function fichiers(): array
    {
        $liste = [];
        foreach (glob(dirname(__DIR__, 2).'/lang/*/*.php') ?: [] as $fichier) {
            $liste[substr($fichier, strlen(dirname(__DIR__, 2)) + 1)] = [$fichier];
        }

        return $liste;
    }

    #[DataProvider('fichiers')]
    public function test_aucune_cle_n_est_repetee_dans_un_meme_tableau(string $fichier): void
    {
        $this->assertSame([], $this->doublons($fichier), 'Cle repetee (la derniere ecrase les autres) dans '.basename(dirname($fichier)).'/'.basename($fichier));
    }

    /** La page Transactions cherche un acheteur ou un vendeur : elle a son propre libelle (la cle partagee l'avait perdu). */
    public function test_la_page_transactions_a_son_propre_libelle_de_recherche(): void
    {
        $racine = dirname(__DIR__, 2);
        $vue = (string) file_get_contents($racine.'/resources/views/admin/org/transactions.blade.php');

        $this->assertStringContainsString("__('navigation.org_admin_search_transaction_user')", $vue);
        $this->assertSame('Rechercher acheteur ou vendeur...', (require $racine.'/lang/fr/navigation.php')['org_admin_search_transaction_user']);
        $this->assertSame('Search buyer or seller name...', (require $racine.'/lang/en/navigation.php')['org_admin_search_transaction_user']);
    }

    public function test_le_lexeur_trouve_bien_un_doublon(): void
    {
        $tmp = tempnam(sys_get_temp_dir(), 'lang');
        file_put_contents($tmp, "<?php\nreturn [\n    'a' => 1,\n    'groupe' => [\n        'x' => 1,\n        'x' => 2,\n    ],\n    'a' => 3,\n];\n");

        $this->assertSame(['a : lignes 3, 8', 'groupe.x : lignes 5, 6'], $this->doublons($tmp));
        unlink($tmp);
    }

    /** @return list<string> */
    private function doublons(string $fichier): array
    {
        $jetons = token_get_all((string) file_get_contents($fichier));
        $pile = [];
        $trouves = [];

        foreach ($jetons as $i => $jeton) {
            if (is_string($jeton)) {
                if ($jeton === '[' || $jeton === '(') {
                    $parent = $pile === [] ? '' : (string) end($pile)['cleCourante'];
                    $pile[] = ['cles' => [], 'debut' => true, 'chemin' => $parent, 'cleCourante' => null];
                } elseif ($jeton === ']' || $jeton === ')') {
                    $niveau = array_pop($pile);
                    foreach ($niveau['cles'] ?? [] as $cle => $lignes) {
                        if (count($lignes) > 1) {
                            $trouves[] = ($niveau['chemin'] !== '' ? $niveau['chemin'].'.' : '').$cle.' : lignes '.implode(', ', $lignes);
                        }
                    }
                } elseif ($jeton === ',' && $pile !== []) {
                    $pile[count($pile) - 1]['debut'] = true;
                }

                continue;
            }

            if (in_array($jeton[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true) || $pile === []) {
                continue;
            }

            $k = count($pile) - 1;

            if ($pile[$k]['debut'] && $jeton[0] === T_CONSTANT_ENCAPSED_STRING) {
                $j = $i + 1;
                while (isset($jetons[$j]) && is_array($jetons[$j]) && in_array($jetons[$j][0], [T_WHITESPACE, T_COMMENT], true)) {
                    $j++;
                }

                if (isset($jetons[$j]) && is_array($jetons[$j]) && $jetons[$j][0] === T_DOUBLE_ARROW) {
                    $cle = (string) eval('return '.$jeton[1].';');
                    $pile[$k]['cles'][$cle][] = $jeton[2];
                    $pile[$k]['cleCourante'] = ($pile[$k]['chemin'] !== '' ? $pile[$k]['chemin'].'.' : '').$cle;
                }
            }

            $pile[$k]['debut'] = false;
        }

        sort($trouves);

        return $trouves;
    }
}
