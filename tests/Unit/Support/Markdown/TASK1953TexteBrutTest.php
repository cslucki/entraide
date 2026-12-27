<?php

namespace Tests\Unit\Support\Markdown;

use App\Support\Markdown\TexteBrut;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** TASK-1953 — le texte d'un message sans ses marques de mise en forme. */
class TASK1953TexteBrutTest extends TestCase
{
    #[DataProvider('messages')]
    public function test_le_texte_perd_ses_marques_et_rien_d_autre(string $markdown, string $attendu): void
    {
        $this->assertSame($attendu, TexteBrut::depuis($markdown));
    }

    public static function messages(): array
    {
        return [
            'texte simple' => ['Bonjour, ça va ?', 'Bonjour, ça va ?'],
            'lignes' => ["un\ndeux\n\ntrois", "un\ndeux\n\ntrois"],
            'gras et italique' => ['un **gras** et *italique*', 'un gras et italique'],
            'titre' => ["## Atelier\n\nBonjour", "Atelier\nBonjour"],
            'puces' => ["Voici :\n\n- un\n- **deux**", "Voici :\n\n- un\n- deux"],
            'numéros' => ["1. un\n2. deux", "1. un\n2. deux"],
            'lien' => ['voir [ici](https://example.com/a_b)', 'voir ici'],
            'adresse nue' => ['voir https://example.com/a_b_c?x=1&y=2', 'voir https://example.com/a_b_c?x=1&y=2'],
            'vidéo' => ["La vidéo :\n\nhttps://www.youtube.com/watch?v=dQw4w9WgXcQ", "La vidéo :\n\nhttps://www.youtube.com/watch?v=dQw4w9WgXcQ"],
            'mention avec tiret bas' => ['@Jean_Paul **oui**', '@Jean_Paul oui'],
            'pas des marques' => ['5 * 3, snake_case, #sujet', '5 * 3, snake_case, #sujet'],
            'signes et accents' => ['a < b & **ç** 👍', 'a < b & ç 👍'],
            'html tapé : du texte' => ['<b>x</b> **y**', '<b>x</b> y'],
            'vide' => ['', ''],
        ];
    }

    public function test_l_apercu_tient_sur_une_ligne_et_se_coupe_apres_nettoyage(): void
    {
        $this->assertSame('Atelier Bonjour', TexteBrut::apercu("## Atelier\n\n**Bonjour**", 120));
        $this->assertSame('Atel…', TexteBrut::apercu('**Atelier**', 4, '…'));
        $this->assertSame('', TexteBrut::apercu(null, 120));
    }
}
