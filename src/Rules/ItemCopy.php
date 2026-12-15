<?php

declare(strict_types=1);

namespace DeepFind\Rules;

use DeepFind\Db;

/**
 * Copie d'un élément (popin, carrousel, bannière du site, bannière de recherche, libellé produit, règle de boost) dans le projet courant (« Dupliquer ») ou dans un autre projet
 * (« Copier vers un projet », ex. du projet Test vers la Production), depuis le menu ⋯ des listes.
 * - Nouvel élément : toujours désactivé, en fin de liste, statistiques à zéro, jamais « bannière par défaut » ; nom déjà pris → « Nom (copie) », « Nom (copie 2) »…
 * - $replace (autre projet) : l'élément de même langue et même nom du projet cible reçoit le contenu et les réglages copiés,
 *   et garde son statut, sa position et ses statistiques.
 */
final class ItemCopy
{
    /** type => [table, libellé, liste, colonne d'ordre dans la liste (null : aucune)] */
    public const TYPES = [
        'popin' => ['popins', 'Popin', '/admin/popins', 'position'],
        'carousel' => ['carousels', 'Carrousel', '/admin/carousels', 'position'],
        'site_banner' => ['site_banners', 'Bannière', '/admin/site-banners', 'position'],
        'banner' => ['banners', 'Bannière', '/admin/banners', null],
        // libellés : « position » est l'emplacement sur l'image (copié), l'ordre est « priority »
        'label' => ['product_labels', 'Libellé', '/admin/labels', 'priority'],
        // règles de boost : copie de la sélection (cases à cocher de la liste)
        'boost_rule' => ['boost_rules', 'Règle de boost', '/admin/boost-rules', null],
    ];

    /** Colonnes jamais reprises telles quelles (plus la colonne d'ordre du type) */
    private const KEEP = ['id', 'project_id', 'lang', 'name', 'active', 'created_at', 'updated_at', 'rev', 'slot_id', 'is_default'];

    /**
     * @return array{id: int, name: string, replaced: bool}|null null : élément ou projet introuvable
     */
    public static function copy(string $type, int $id, int $to, bool $replace = false): ?array
    {
        if (!isset(self::TYPES[$type]) || \DeepFind\Project::find($to) === null) {
            return null;
        }
        [$table, , , $order] = self::TYPES[$type];
        $from = \DeepFind\Project::id();
        $row = Db::one("SELECT * FROM `$table` WHERE id = ? AND project_id = ?", [$id, $from]);
        if ($row === null) {
            return null;
        }
        $now = date('Y-m-d H:i:s');
        $data = array_diff_key($row, array_flip(array_merge(self::KEEP, $order !== null ? [$order] : [])));
        $data['updated_at'] = $now;
        $same = $to !== $from && $replace
            ? Db::value("SELECT id FROM `$table` WHERE project_id = ? AND lang = ? AND LOWER(name) = LOWER(?) ORDER BY id LIMIT 1", [$to, $row['lang'], $row['name']])
            : null;
        if ($same !== null) {
            Db::update($table, $data, 'id = ? AND project_id = ?', [(int) $same, $to]);
            $newId = (int) $same;
            $name = (string) $row['name'];
        } else {
            $name = self::freeName($table, $to, (string) $row['lang'], (string) $row['name']);
            $data += ['project_id' => $to, 'lang' => $row['lang'], 'name' => $name, 'active' => 0, 'created_at' => $now];
            if ($order !== null) {
                $data[$order] = (int) Db::value("SELECT COALESCE(MAX(`$order`), 0) + 1 FROM `$table` WHERE project_id = ? AND lang = ?", [$to, $row['lang']]);
            }
            if (array_key_exists('rev', $row)) {
                $data['rev'] = 1;
            }
            $newId = Db::insert($table, $data);
        }
        if ($type === 'site_banner') {
            SiteBannerSlots::relink($to); // emplacement du projet cible de même sélecteur et position (ou aucun)
        }
        \DeepFind\CacheVersion::bump($to);
        return ['id' => $newId, 'name' => $name, 'replaced' => $same !== null];
    }

    /** Nom libre dans le projet et la langue : le même, sinon « Nom (copie) », « Nom (copie 2) »… */
    private static function freeName(string $table, int $pid, string $lang, string $name): string
    {
        $taken = static fn (string $n): bool => Db::value("SELECT 1 FROM `$table` WHERE project_id = ? AND lang = ? AND LOWER(name) = LOWER(?) LIMIT 1", [$pid, $lang, $n]) !== null;
        if (!$taken($name)) {
            return $name;
        }
        $base = mb_substr($name, 0, 170, 'UTF-8') . ' (copie';
        for ($i = 1; $i < 100; $i++) {
            $n = $base . ($i > 1 ? ' ' . $i : '') . ')';
            if (!$taken($n)) {
                return $n;
            }
        }
        return $base . ' ' . date('His') . ')';
    }
}
