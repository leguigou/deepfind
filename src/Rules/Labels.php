<?php

declare(strict_types=1);

namespace DeepFind\Rules;

use DeepFind\Db;
use DeepFind\Search\Filter;
use DeepFind\Settings;
use DeepFind\Store\Store;
use DeepFind\Text;

/**
 * Libellés produits : « Promo », « Exclu web »… affichés sur l'image des cartes produits (recherche, carrousels)
 * quand le produit remplit des conditions (mêmes conditions que les règles de boost : marque, catégorie, attributs, prix…).
 * Chaque libellé a son style (déclarations CSS), son emplacement sur l'image (grille 3 × 3) et une priorité :
 * si plusieurs libellés d'un même emplacement concernent un produit, les premiers de la liste sont affichés, dans la limite
 * du nombre maximum de cet emplacement (ex. 2 en haut à gauche, 1 en haut à droite).
 */
final class Labels
{
    /** Emplacements sur l'image : code => libellé (ordre de la grille, ligne par ligne). */
    public const POSITIONS = [
        'tl' => 'En haut à gauche', 'tc' => 'En haut au centre', 'tr' => 'En haut à droite',
        'ml' => 'Au milieu à gauche', 'mc' => 'Au centre', 'mr' => 'Au milieu à droite',
        'bl' => 'En bas à gauche', 'bc' => 'En bas au centre', 'br' => 'En bas à droite',
    ];

    /** Nombre maximum de libellés par emplacement : défaut et bornes. */
    public const MAX_DEFAULT = 2;
    public const MAX_LIMIT = 9;

    /** Style proposé pour un nouveau libellé. */
    public const DEFAULT_CSS = "background: #e30613;\ncolor: #fff;\nborder-radius: 999px;\npadding: 4px 10px;\nfont-weight: 700;";

    /** Variable remplacée dans le texte : remise du produit en %. */
    public const VAR_DISCOUNT = '{remise}';
    /** Casse d'une variable : {code|majuscules}, {code|minuscules}, {code|capitale} (première lettre en majuscule). */
    public const CASES = ['majuscules' => 'MAJUSCULES', 'minuscules' => 'minuscules', 'capitale' => 'Première lettre en majuscule'];
    /** Variables fixes (en plus des attributs du flux, par leur code) */
    public const FIXED_VARS = ['remise' => 'Remise (%)', 'marque' => 'Marque', 'nom' => 'Nom du produit'];
    private const VAR_RE = '/\{([a-z0-9_]+)(?:\|([a-z]+))?\}/i';

    /** Le texte contient-il une variable ({remise}, {marque}, {bon_achat}…) ? */
    public static function hasVars(string $text): bool
    {
        return preg_match(self::VAR_RE, $text) === 1;
    }

    /**
     * Texte du libellé pour ce produit : variables remplacées par ses valeurs (plusieurs valeurs : séparées par une virgule).
     * null si une variable n'a pas de valeur pour ce produit (attribut absent du flux, vide, pas de remise) : libellé non affiché.
     */
    public static function render(string $text, array $doc): ?string
    {
        $missing = false;
        $out = preg_replace_callback(self::VAR_RE, static function (array $m) use ($doc, &$missing): string {
            $code = strtolower($m[1]);
            if ($code === 'remise') {
                $d = (float) ($doc['discount_percent'] ?? 0);
                $v = $d > 0 ? rtrim(rtrim(number_format($d, 1, ',', ''), '0'), ',') : '';
            } elseif ($code === 'marque') {
                $v = trim((string) ($doc['brand'] ?? ''));
            } elseif ($code === 'nom') {
                $v = trim((string) ($doc['name'] ?? ''));
            } else {
                $vals = array_filter(array_map(static fn ($x) => is_scalar($x) ? trim((string) $x) : '', (array) ($doc['attr'][$code] ?? [])), 'strlen');
                $v = implode(', ', array_unique($vals));
            }
            if ($v === '') {
                $missing = true;
                return '';
            }
            return match (strtolower($m[2] ?? '')) {
                'majuscules', 'maj' => mb_strtoupper($v, 'UTF-8'),
                'minuscules', 'min' => mb_strtolower($v, 'UTF-8'),
                'capitale', 'cap' => mb_strtoupper(mb_substr($v, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($v, 1, null, 'UTF-8'),
                default => $v,
            };
        }, $text);
        return $missing || $out === null ? null : $out;
    }

    /**
     * Textes à variables déjà remplacés pour ce produit (les autres libellés gardent leur texte fixe de /config).
     * @param list<int> $ids libellés du produit (forDoc)
     * @return array<int,string>
     */
    public static function textsFor(array $labels, array $ids, array $doc): array
    {
        $out = [];
        foreach ($labels as $l) {
            if (in_array($l['id'], $ids, true) && self::hasVars($l['text'])) {
                $out[$l['id']] = (string) self::render($l['text'], $doc);
            }
        }
        return $out;
    }

    // ------------------------------------------------------------------ Lecture / écriture

    /** @return list<array> libellés du projet et de la langue, par priorité */
    public static function all(string $lang): array
    {
        return array_map([self::class, 'decode'], Db::all(
            'SELECT * FROM product_labels WHERE project_id = ? AND lang = ? ORDER BY priority, id',
            [\DeepFind\Project::id(), $lang]
        ));
    }

    public static function find(string $lang, int $id): ?array
    {
        $row = Db::one('SELECT * FROM product_labels WHERE id = ? AND project_id = ? AND lang = ?', [$id, \DeepFind\Project::id(), $lang]);
        return $row ? self::decode($row) : null;
    }

    /** Libellés actifs aujourd'hui, par priorité (cache invalidé par CacheVersion ; la date du jour fait partie de la clé). @return list<array> */
    public static function active(string $lang): array
    {
        $store = Store::get();
        $today = date('Y-m-d');
        $key = 'labels:' . \DeepFind\Project::id() . ':' . $lang . ':' . $today . ':' . \DeepFind\CacheVersion::get();
        $cached = $store->get($key);
        if (is_array($cached)) {
            return $cached;
        }
        try {
            $labels = array_values(array_filter(self::all($lang), static fn ($l) => $l['active'] && $l['conditions'] !== [] && self::period($l, $today) === 'current'));
        } catch (\Throwable $e) {
            // table absente tant que « php bin/console install » n'a pas été relancé après la mise à jour
            error_log('[deepfind] libellés produits : ' . $e->getMessage());
            $labels = [];
        }
        $store->set($key, $labels, 300);
        return $labels;
    }

    private static function decode(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => (string) $row['name'],
            'text' => (string) $row['text'],
            'css' => (string) $row['css'],
            'position' => isset(self::POSITIONS[$row['position']]) ? (string) $row['position'] : 'tl',
            'priority' => (int) $row['priority'],
            'active' => (int) $row['active'] === 1,
            'starts_at' => $row['starts_at'] ?: null,
            'ends_at' => $row['ends_at'] ?: null,
            'match_all' => (int) $row['match_all'] === 1,
            'conditions' => json_decode((string) $row['conditions'], true) ?: [],
        ];
    }

    /** current | scheduled (pas encore commencé) | expired (terminé) : dates de début et de fin incluses, facultatives. */
    public static function period(array $l, ?string $today = null): string
    {
        return CustomResults::period($l, $today);
    }

    /**
     * Nombre maximum de libellés affichés à chaque emplacement d'un même produit.
     * Réglage enregistré en JSON (emplacement => nombre) ; un ancien nombre seul vaut pour tous les emplacements.
     * @return array<string, int>
     */
    public static function maxes(string $lang): array
    {
        $raw = Settings::get('labels_max_' . $lang);
        $saved = json_decode($raw, true);
        $all = is_numeric($raw) ? (int) $raw : self::MAX_DEFAULT;
        $out = [];
        foreach (array_keys(self::POSITIONS) as $pos) {
            $v = is_array($saved) && isset($saved[$pos]) ? (int) $saved[$pos] : $all;
            $out[$pos] = max(1, min(self::MAX_LIMIT, $v));
        }
        return $out;
    }

    public static function setMax(string $lang, string $position, int $max): void
    {
        if (!isset(self::POSITIONS[$position])) {
            return;
        }
        $all = self::maxes($lang);
        $all[$position] = max(1, min(self::MAX_LIMIT, $max));
        Settings::set('labels_max_' . $lang, Text::json($all));
        \DeepFind\CacheVersion::bump();
    }

    /** Marge (px) entre les libellés et le bord de l'image : 0 = alignés sur le texte de la carte (6 par défaut). */
    public const INSET_DEFAULT = 6;

    public static function inset(string $lang): int
    {
        $v = Settings::get('labels_inset_' . $lang);
        return is_numeric($v) ? max(0, min(30, (int) $v)) : self::INSET_DEFAULT;
    }

    public static function setInset(string $lang, int $px): void
    {
        Settings::set('labels_inset_' . $lang, (string) max(0, min(30, $px)));
        \DeepFind\CacheVersion::bump();
    }

    /**
     * Valide et nettoie un libellé envoyé par le formulaire.
     * @return array{0:?array, 1:list<string>} [libellé propre ou null, erreurs]
     */
    public static function sanitize(array $in, string $lang): array
    {
        $errors = [];
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 190, 'UTF-8');
        $text = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) ($in['text'] ?? ''))), 0, 60, 'UTF-8');
        if ($text === '') {
            $errors[] = 'Le texte du libellé est obligatoire.';
        }
        if ($name === '') {
            $name = $text;
        }
        $position = (string) ($in['position'] ?? 'tl');
        if (!isset(self::POSITIONS[$position])) {
            $position = 'tl';
        }
        $start = $end = null;
        if (($in['duration'] ?? 'always') === 'period') {
            $date = static fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v = trim((string) $v)) && strtotime($v) !== false ? $v : null;
            $start = $date($in['starts_at'] ?? '');
            $end = $date($in['ends_at'] ?? '');
            if ($start === null || $end === null) {
                $errors[] = 'Choisissez la date de début et la date de fin de la période.';
            } elseif ($end < $start) {
                $errors[] = 'La date de fin est antérieure à la date de début.';
            }
        }
        $before = count($errors);
        $conds = BoostRules::sanitizeConditions((array) ($in['conditions'] ?? []), $lang, $errors);
        if ($conds === [] && count($errors) === $before) {
            $errors[] = 'Ajoutez au moins une condition : elle décide quels produits portent ce libellé.';
        }
        if ($errors !== []) {
            return [null, $errors];
        }
        return [[
            'name' => $name, 'text' => $text, 'css' => self::css((string) ($in['css'] ?? '')), 'position' => $position,
            'active' => !empty($in['active']), 'starts_at' => $start, 'ends_at' => $end,
            'match_all' => ($in['match'] ?? 'all') !== 'any', 'conditions' => $conds,
        ], []];
    }

    /**
     * Style d'un libellé : déclarations CSS seulement (« background: red; color: #fff »), sans accolade ni balise,
     * sans @import, url() javascript, expression… ; 2 000 caractères au plus.
     */
    public static function css(string $css): string
    {
        $css = Carousels::css($css);
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
        $css = str_replace(['{', '}', '@', '\\'], '', $css);
        $css = (string) preg_replace('~url\s*\(\s*[\'"]?\s*(?!https://)[^)]*\)~i', '', $css);
        return mb_substr(trim($css), 0, 2000, 'UTF-8');
    }

    /** @return int identifiant */
    public static function save(string $lang, array $l, ?int $id): int
    {
        $row = [
            'name' => $l['name'], 'text' => $l['text'], 'css' => $l['css'], 'position' => $l['position'],
            'active' => $l['active'] ? 1 : 0, 'starts_at' => $l['starts_at'] ?? null, 'ends_at' => $l['ends_at'] ?? null,
            'match_all' => $l['match_all'] ? 1 : 0,
            'conditions' => Text::json($l['conditions']), 'updated_at' => date('Y-m-d H:i:s'),
        ];
        if ($id) {
            Db::update('product_labels', $row, 'id = ? AND project_id = ? AND lang = ?', [$id, \DeepFind\Project::id(), $lang]);
        } else {
            // nouveau libellé : en fin de liste (priorité la plus basse)
            $last = (int) (Db::value('SELECT MAX(priority) FROM product_labels WHERE project_id = ? AND lang = ?', [\DeepFind\Project::id(), $lang]) ?? 0);
            $id = Db::insert('product_labels', $row + ['project_id' => \DeepFind\Project::id(), 'lang' => $lang,
                'priority' => $last + 1, 'created_at' => $row['updated_at']]);
        }
        \DeepFind\CacheVersion::bump();
        return (int) $id;
    }

    /** Nouvel ordre de priorité (identifiants du premier au dernier). */
    public static function reorder(string $lang, array $ids): void
    {
        $known = array_column(self::all($lang), 'id');
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn ($i) => in_array($i, $known, true))));
        foreach ([...$ids, ...array_values(array_diff($known, $ids))] as $pos => $id) {
            Db::exec('UPDATE product_labels SET priority = ? WHERE id = ? AND project_id = ? AND lang = ?', [$pos + 1, $id, \DeepFind\Project::id(), $lang]);
        }
        \DeepFind\CacheVersion::bump();
    }

    public static function setActive(string $lang, int $id, bool $active): void
    {
        Db::exec('UPDATE product_labels SET active = ?, updated_at = ? WHERE id = ? AND project_id = ? AND lang = ?',
            [$active ? 1 : 0, date('Y-m-d H:i:s'), $id, \DeepFind\Project::id(), $lang]);
        \DeepFind\CacheVersion::bump();
    }

    public static function delete(string $lang, int $id): void
    {
        Db::exec('DELETE FROM product_labels WHERE id = ? AND project_id = ? AND lang = ?', [$id, \DeepFind\Project::id(), $lang]);
        \DeepFind\CacheVersion::bump();
    }

    // ------------------------------------------------------------------ Application

    /**
     * Libellés d'un produit : identifiants des libellés dont il remplit les conditions, par priorité,
     * au plus le maximum de chaque emplacement.
     * @param list<array> $labels libellés actifs (par priorité)
     * @param array<string,int>|int $max maximum par emplacement (un nombre seul : le même partout)
     * @return list<int>
     */
    public static function forDoc(array $labels, array $doc, array|int $max): array
    {
        $out = [];
        $used = [];
        foreach ($labels as $l) {
            // « -{remise}% », « {bon_achat} » : sans valeur pour ce produit, le libellé n'aurait pas de sens (il ne prend pas de place)
            if (self::hasVars($l['text']) && self::render($l['text'], $doc) === null) {
                continue;
            }
            $pos = $l['position'] ?? 'tl';
            $limit = is_array($max) ? ($max[$pos] ?? self::MAX_DEFAULT) : $max;
            if (($used[$pos] ?? 0) >= $limit) {
                continue; // emplacement plein : les libellés suivants de cet emplacement ne passent plus
            }
            if (BoostRules::matches($l, $doc)) {
                $out[] = $l['id'];
                $used[$pos] = ($used[$pos] ?? 0) + 1;
            }
        }
        return $out;
    }

    /**
     * Ajoute « labels » aux produits déjà prêts pour le site (carrousels) : relit les champs des conditions en une requête.
     * @param list<list<array>> $lists listes de produits (chacun avec « id »)
     * @return list<list<array>>
     */
    public static function attach(string $lang, array $lists): array
    {
        $labels = self::active($lang);
        if ($labels === []) {
            return $lists;
        }
        $ids = [];
        foreach ($lists as $products) {
            foreach ($products as $p) {
                if (isset($p['id'])) {
                    $ids[(string) $p['id']] = true;
                }
            }
        }
        if ($ids === []) {
            return $lists;
        }
        $ids = array_keys($ids);
        try {
            $res = \DeepFind\Meili\MeiliClient::search()->multiSearch([['indexUid' => \DeepFind\Config::productIndex($lang), 'q' => '',
                'filter' => [Filter::in('id', array_map('strval', $ids))], 'limit' => count($ids),
                'attributesToRetrieve' => ['id', ...BoostRules::DOC_FIELDS]]]);
        } catch (\Throwable $e) {
            error_log('[deepfind] libellés produits : ' . $e->getMessage());
            return $lists;
        }
        $max = self::maxes($lang);
        $byId = [];
        foreach ($res[0]['hits'] ?? [] as $doc) {
            $found = self::forDoc($labels, $doc, $max);
            $byId[(string) $doc['id']] = [$found, self::textsFor($labels, $found, $doc)];
        }
        foreach ($lists as &$products) {
            foreach ($products as &$p) {
                [$found, $texts] = $byId[(string) ($p['id'] ?? '')] ?? [[], []];
                if ($found !== []) {
                    $p['labels'] = $found;
                }
                if ($texts !== []) {
                    $p['label_texts'] = $texts;
                }
            }
            unset($p);
        }
        unset($products);
        return $lists;
    }

    /**
     * Définitions envoyées au widget avec /config : le produit ne porte que les identifiants.
     * @return array{max:array<string,int>, inset:int, list:list<array{id:int, text:string, pos:string, css:string}>}|false
     */
    public static function widgetConfig(string $lang): array|false
    {
        $labels = self::active($lang);
        if ($labels === []) {
            return false;
        }
        return ['max' => self::maxes($lang), 'inset' => self::inset($lang), 'list' => array_map(static fn ($l) => [
            'id' => $l['id'], 'text' => $l['text'], 'pos' => $l['position'], 'css' => $l['css'],
        ], $labels)];
    }
}
