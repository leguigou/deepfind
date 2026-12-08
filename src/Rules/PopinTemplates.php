<?php

declare(strict_types=1);

namespace DeepFind\Rules;

use DeepFind\Db;
use DeepFind\Security\HtmlSanitizer;

/**
 * Gabarits de popin (Recommandations › Popins › Gabarits) : contenus HTML prêts à l'emploi, insérés dans l'éditeur d'une popin.
 * - gabarits fournis (BUILTIN, clé « b:<nom> ») : dans le code, non modifiables (on peut les dupliquer) ;
 * - gabarits enregistrés (table popin_templates, clé numérique) : par projet, communs à toutes les langues.
 * Le HTML est nettoyé comme celui des popins (HtmlSanitizer) ; textes et images d'exemple à remplacer.
 */
final class PopinTemplates
{
    public const GROUPS = ['two' => 'Deux colonnes', 'one' => 'Contenu unique', 'saved' => 'Mes gabarits'];

    /** @var array<string, array{name: string, group: string, description: string, max_width: int, min_height: int, html: string}> */
    public const BUILTIN = [
        'promo2' => [
            'name' => 'Code promo · image à gauche', 'group' => 'two', 'max_width' => 760, 'min_height' => 0,
            'description' => 'Visuel et accroche à gauche ; titre, texte, bouton « Afficher le code promo » et bouton vers une page à droite.',
            'html' => '<div class="df-pp2">'
                . '<div class="df-pp2-media" style="background-color: #0b2545;"><div class="df-pp2-over">'
                . '<span class="df-pp2-tag" style="background: #e4003a;">Dernier jour</span>'
                . '<p class="df-pp2-big">-15 % sur une sélection</p>'
                . '<p class="df-pp2-sub">L\'offre se termine ce soir à minuit</p></div></div>'
                . '<div class="df-pp2-body">'
                . '<p class="df-pp2-kicker">Sélection du moment</p>'
                . '<h3 class="df-pp2-title">Titre de votre offre</h3>'
                . '<p class="df-pp2-text">Une phrase qui donne envie : le bénéfice principal, pour qui, jusqu\'à quand.</p>'
                . '<div class="df-pp2-code"><span class="df-pp2-code-label">Votre code promo</span>'
                . '<button class="df-code-btn" data-df-code="CODE15" type="button">Afficher le code promo</button></div>'
                . '<p class="df-pp2-cta-wrap"><a class="df-btn df-pp2-cta" href="https://www.example.com/" style="background: #e4003a;">J\'en profite</a></p>'
                . '<p class="df-pp2-legal">Offre valable jusqu\'au JJ/MM inclus sur la sélection, dans la limite des stocks. Non cumulable.</p>'
                . '</div></div>',
        ],
        'promo2r' => [
            'name' => 'Code promo · image à droite', 'group' => 'two', 'max_width' => 760, 'min_height' => 0,
            'description' => 'Le même modèle, colonnes inversées : textes et code promo à gauche, visuel à droite (au-dessus sur mobile).',
            'html' => '<div class="df-pp2 df-pp2-rev">'
                . '<div class="df-pp2-media" style="background-color: #1b4332;"><div class="df-pp2-over">'
                . '<span class="df-pp2-tag" style="background: #f59e0b;">Offre de bienvenue</span>'
                . '<p class="df-pp2-big">-10 % sur votre première commande</p>'
                . '<p class="df-pp2-sub">Dès 50 € d\'achat</p></div></div>'
                . '<div class="df-pp2-body">'
                . '<p class="df-pp2-kicker">Bienvenue</p>'
                . '<h3 class="df-pp2-title">Profitez de votre code</h3>'
                . '<p class="df-pp2-text">Un avantage réservé aux nouveaux clients, à utiliser lors du paiement.</p>'
                . '<div class="df-pp2-code"><span class="df-pp2-code-label">Votre code promo</span>'
                . '<button class="df-code-btn" data-df-code="BIENVENUE10" type="button">Afficher le code promo</button></div>'
                . '<p class="df-pp2-cta-wrap"><a class="df-btn df-pp2-cta" href="https://www.example.com/" style="background: #1b4332;">Je commande</a></p>'
                . '<p class="df-pp2-legal">Code valable une fois par client jusqu\'au JJ/MM inclus. Non cumulable.</p>'
                . '</div></div>',
        ],
        'product2' => [
            'name' => 'Mise en avant produit · recherche', 'group' => 'two', 'max_width' => 760, 'min_height' => 0,
            'description' => 'Photo du produit à gauche (cliquez sur le fond pour la choisir) ; à droite, un bouton qui ferme la popin et lance la recherche.',
            'html' => '<div class="df-pp2">'
                . '<div class="df-pp2-media df-pp2-fit" style="background-color: #e8eef6;"><div class="df-pp2-over">'
                . '<span class="df-pp2-tag" style="background: #1069f9;">Nouveauté</span>'
                . '<p class="df-pp2-big">Nom du produit</p></div></div>'
                . '<div class="df-pp2-body">'
                . '<p class="df-pp2-kicker">Coup de cœur</p>'
                . '<h3 class="df-pp2-title">La nouvelle collection est arrivée</h3>'
                . '<p class="df-pp2-text">Deux ou trois atouts du produit : matière, usage, ce qui le rend unique.</p>'
                . '<p class="df-pp2-cta-wrap"><a class="df-btn df-pp2-cta" href="#" data-df-search="nouveautés" style="background: #1069f9;">Voir les nouveautés</a></p>'
                . '<p class="df-pp2-legal">Le bouton ouvre la recherche du site avec les mots choisis et ferme la popin.</p>'
                . '</div></div>',
        ],
        'promo1' => [
            'name' => 'Code promo · contenu unique', 'group' => 'one', 'max_width' => 480, 'min_height' => 0,
            'description' => 'Une seule colonne centrée : accroche, titre, bouton « Afficher le code promo » et bouton vers une page.',
            'html' => '<div class="df-pp1">'
                . '<span class="df-pp1-tag" style="background: #e4003a;">Ventes flash</span>'
                . '<h3 class="df-pp1-title">-20 % pendant 48 h</h3>'
                . '<p class="df-pp1-text">Sur toute une sélection d\'articles, avec le code ci-dessous.</p>'
                . '<div class="df-pp1-code"><span class="df-pp1-code-label">Votre code promo</span>'
                . '<button class="df-code-btn" data-df-code="FLASH20" type="button">Afficher le code promo</button></div>'
                . '<p class="df-pp1-cta-wrap"><a class="df-btn df-pp1-cta" href="https://www.example.com/" style="background: #e4003a;">J\'en profite</a></p>'
                . '<p class="df-pp1-legal">Offre valable jusqu\'au JJ/MM inclus, dans la limite des stocks.</p>'
                . '</div>',
        ],
        'product1' => [
            'name' => 'Mise en avant produit · contenu unique', 'group' => 'one', 'max_width' => 480, 'min_height' => 0,
            'description' => 'Une seule colonne : accroche, titre, texte et un bouton qui ferme la popin et lance la recherche.',
            'html' => '<div class="df-pp1">'
                . '<span class="df-pp1-tag" style="background: #1069f9;">Nouveauté</span>'
                . '<h3 class="df-pp1-title">Découvrez notre sélection</h3>'
                . '<p class="df-pp1-text">Deux ou trois atouts de la sélection : ce qui la rend unique, pour qui, à quel prix.</p>'
                . '<p class="df-pp1-cta-wrap"><a class="df-btn df-pp1-cta" href="#" data-df-search="nouveautés" style="background: #1069f9;">Voir la sélection</a></p>'
                . '</div>',
        ],
        'search1' => [
            'name' => 'Recherches par mots-clés', 'group' => 'one', 'max_width' => 520, 'min_height' => 0,
            'description' => 'Une seule colonne : des boutons de recherche rapide (mots-clés), chacun ferme la popin et ouvre la recherche.',
            'html' => '<div class="df-pp1">'
                . '<p class="df-pp1-kicker">Idées du moment</p>'
                . '<h3 class="df-pp1-title">Que recherchez-vous ?</h3>'
                . '<p class="df-pp1-text">Accédez directement aux rayons les plus demandés.</p>'
                . '<p class="df-pp1-chips">'
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="promotions">Promotions</a> '
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="nouveautés">Nouveautés</a> '
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="meilleures ventes">Meilleures ventes</a> '
                . '<a class="df-btn df-pp1-chip" href="#" data-df-search="idées cadeaux">Idées cadeaux</a>'
                . '</p></div>',
        ],
    ];

    /** Gabarits enregistrés du projet, par nom. @return list<array> */
    public static function saved(): array
    {
        return array_map([self::class, 'decode'], Db::all('SELECT * FROM popin_templates WHERE project_id = ? ORDER BY name, id', [\DeepFind\Project::id()]));
    }

    public static function find(int $id): ?array
    {
        $r = Db::one('SELECT * FROM popin_templates WHERE id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]);
        return $r === null ? null : self::decode($r);
    }

    private static function decode(array $r): array
    {
        return [
            'key' => (string) $r['id'], 'id' => (int) $r['id'], 'name' => (string) $r['name'], 'group' => 'saved', 'description' => '',
            'html' => (string) $r['html'], 'max_width' => (int) $r['max_width'], 'min_height' => (int) $r['min_height'],
            'updated_at' => (string) $r['updated_at'], 'builtin' => false,
        ];
    }

    /** Un gabarit fourni (« b:promo2 » ou « promo2 ») ou enregistré (« 12 »). */
    public static function get(string $key): ?array
    {
        $b = str_starts_with($key, 'b:') ? substr($key, 2) : $key;
        if (isset(self::BUILTIN[$b])) {
            return ['key' => 'b:' . $b, 'id' => 0, 'builtin' => true, 'updated_at' => ''] + self::BUILTIN[$b];
        }
        return ctype_digit($key) ? self::find((int) $key) : null;
    }

    /** Tous les gabarits (fournis puis enregistrés), pour l'éditeur et la page des gabarits. @return list<array> */
    public static function all(): array
    {
        $out = [];
        foreach (array_keys(self::BUILTIN) as $k) {
            $out[] = self::get($k);
        }
        return array_merge($out, self::saved());
    }

    /**
     * Contrôle d'un gabarit saisi (nom, HTML nettoyé, dimensions).
     * @return array{0: ?array, 1: list<string>} [gabarit propre ou null, erreurs]
     */
    public static function sanitize(array $in): array
    {
        $errors = [];
        $name = trim(preg_replace('/\s+/u', ' ', (string) ($in['name'] ?? '')) ?? '');
        if ($name === '') {
            $errors[] = 'Donnez un nom au gabarit.';
        }
        $html = HtmlSanitizer::clean((string) ($in['html'] ?? ''));
        if ($html === '') {
            $errors[] = 'Le gabarit est vide : rédigez son contenu.';
        }
        if ($errors !== []) {
            return [null, $errors];
        }
        return [[
            'name' => mb_substr($name, 0, 190, 'UTF-8'), 'html' => $html,
            'max_width' => max(280, min(1200, (int) ($in['max_width'] ?? 600) ?: 600)),
            'min_height' => max(0, min(1200, (int) ($in['min_height'] ?? 0))),
        ], []];
    }

    /** Enregistre (création, ou modification si $id existe) ; renvoie l'identifiant. */
    public static function save(array $t, ?int $id): int
    {
        $pid = \DeepFind\Project::id();
        $now = date('Y-m-d H:i:s');
        $row = ['name' => $t['name'], 'html' => $t['html'], 'max_width' => $t['max_width'], 'min_height' => $t['min_height'], 'updated_at' => $now];
        if ($id !== null && self::find($id) !== null) {
            Db::update('popin_templates', $row, 'id = ? AND project_id = ?', [$id, $pid]);
            return $id;
        }
        return Db::insert('popin_templates', $row + ['project_id' => $pid, 'created_at' => $now]);
    }

    /** Identifiant du gabarit enregistré portant ce nom (casse ignorée), sinon null. */
    public static function idByName(string $name): ?int
    {
        $id = Db::value('SELECT id FROM popin_templates WHERE project_id = ? AND LOWER(name) = LOWER(?) ORDER BY id LIMIT 1', [\DeepFind\Project::id(), trim($name)]);
        return $id === null ? null : (int) $id;
    }

    public static function delete(int $id): bool
    {
        return Db::exec('DELETE FROM popin_templates WHERE id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]) > 0;
    }

    /** Nom libre pour une copie : « Nom (copie) », « Nom (copie 2) »… */
    public static function copyName(string $name): string
    {
        $base = mb_substr($name, 0, 170, 'UTF-8') . ' (copie';
        for ($i = 1; $i < 100; $i++) {
            $n = $base . ($i > 1 ? ' ' . $i : '') . ')';
            if (self::idByName($n) === null) {
                return $n;
            }
        }
        return $base . ' ' . date('His') . ')';
    }
}
