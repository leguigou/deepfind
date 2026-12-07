<?php

declare(strict_types=1);

namespace DeepFind\Rules;

use DeepFind\Db;

/**
 * Emplacements des bannières du site (Paramètres › Emplacements) : un nom compréhensible
 * (« Haut de la page d'accueil ») pour un bloc de la page (sélecteur CSS + position), créé par l'administrateur.
 * Le webmaster choisit l'emplacement par son nom dans la fiche d'une bannière, sans connaître le CSS.
 * Les bannières gardent une copie du sélecteur et de la position, mise à jour quand l'emplacement change
 * (le widget et les exports n'ont donc besoin que de la bannière). Commun à toutes les langues du projet.
 */
final class SiteBannerSlots
{
    public const INSERTS = Carousels::INSERTS;

    /** @return list<array{id:int,name:string,note:string,selector:string,insert_mode:string,position:int,used:int}> */
    public static function all(): array
    {
        $pid = \DeepFind\Project::id();
        $used = [];
        foreach (Db::all('SELECT slot_id, COUNT(*) n FROM site_banners WHERE project_id = ? AND slot_id IS NOT NULL GROUP BY slot_id', [$pid]) as $r) {
            $used[(int) $r['slot_id']] = (int) $r['n'];
        }
        return array_map(static fn (array $r) => self::decode($r) + ['used' => $used[(int) $r['id']] ?? 0],
            Db::all('SELECT * FROM site_banner_slots WHERE project_id = ? ORDER BY position, name, id', [$pid]));
    }

    public static function find(int $id): ?array
    {
        $r = $id > 0 ? Db::one('SELECT * FROM site_banner_slots WHERE id = ? AND project_id = ?', [$id, \DeepFind\Project::id()]) : null;
        return $r ? self::decode($r) : null;
    }

    private static function decode(array $r): array
    {
        return [
            'id' => (int) $r['id'], 'name' => (string) $r['name'], 'note' => (string) $r['note'], 'selector' => (string) $r['selector'],
            'insert_mode' => isset(self::INSERTS[(string) $r['insert_mode']]) ? (string) $r['insert_mode'] : 'prepend', 'position' => (int) $r['position'],
            'css_class' => (string) ($r['css_class'] ?? ''), 'custom_css' => (string) ($r['custom_css'] ?? ''),
        ];
    }

    /** @return array{0:?array, 1:list<string>} */
    public static function sanitize(array $in, int $id = 0): array
    {
        $errors = [];
        $name = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($in['name'] ?? '')) ?? ''), 0, 120, 'UTF-8');
        if ($name === '') {
            $errors[] = 'Le nom de l\'emplacement est obligatoire (ex. « Haut de la page d\'accueil »).';
        } elseif (Db::value('SELECT 1 FROM site_banner_slots WHERE project_id = ? AND name = ? AND id <> ?', [\DeepFind\Project::id(), $name, $id]) !== null) {
            $errors[] = 'Un emplacement porte déjà le nom « ' . $name . ' ».';
        }
        $selector = Carousels::selector((string) ($in['selector'] ?? ''));
        if ($selector === '') {
            $errors[] = 'Indiquez le sélecteur CSS du bloc de la page (ex. #contentarea, .category-view).';
        } elseif ($selector === null) {
            $errors[] = 'Sélecteur CSS non valide (accolades, point-virgule, « < » et guillemets non fermés refusés).';
        }
        if ($errors !== []) {
            return [null, $errors];
        }
        $mode = (string) ($in['insert_mode'] ?? '');
        return [[
            'name' => $name, 'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 300, 'UTF-8'), 'selector' => (string) $selector,
            'insert_mode' => isset(self::INSERTS[$mode]) ? $mode : 'prepend',
            // classes et CSS communs à toutes les bannières de l'emplacement (ajoutés à ceux de chaque bannière)
            'css_class' => Carousels::classes((string) ($in['css_class'] ?? '')), 'custom_css' => Carousels::css((string) ($in['custom_css'] ?? '')),
        ], []];
    }

    /** Enregistre l'emplacement et recopie sélecteur et position dans les bannières qui l'utilisent. @return int identifiant */
    public static function save(array $s, ?int $id): int
    {
        $pid = \DeepFind\Project::id();
        $now = date('Y-m-d H:i:s');
        $row = ['name' => $s['name'], 'note' => $s['note'], 'selector' => $s['selector'], 'insert_mode' => $s['insert_mode'],
            'css_class' => $s['css_class'] ?? '', 'custom_css' => $s['custom_css'] ?? '', 'updated_at' => $now];
        if ($id !== null && self::find($id) !== null) {
            Db::update('site_banner_slots', $row, 'id = ? AND project_id = ?', [$id, $pid]);
        } else {
            $pos = (int) Db::value('SELECT COALESCE(MAX(position), 0) + 1 FROM site_banner_slots WHERE project_id = ?', [$pid]);
            $id = Db::insert('site_banner_slots', $row + ['project_id' => $pid, 'position' => $pos, 'created_at' => $now]);
        }
        Db::exec('UPDATE site_banners SET selector = ?, insert_mode = ? WHERE project_id = ? AND slot_id = ?', [$s['selector'], $s['insert_mode'], $pid, $id]);
        \DeepFind\CacheVersion::bump(); // sélecteur, position, classes ou CSS : bannières du site relues
        return $id;
    }

    /** @param list<int> $ids ordre de la liste (celui du menu déroulant de la fiche bannière) */
    public static function reorder(array $ids): void
    {
        $pid = \DeepFind\Project::id();
        foreach (array_values(array_filter($ids, static fn ($i) => $i > 0)) as $i => $id) {
            Db::exec('UPDATE site_banner_slots SET position = ? WHERE id = ? AND project_id = ?', [$i + 1, $id, $pid]);
        }
    }

    /**
     * Supprime un emplacement inutilisé. @return list<string> noms des bannières qui l'utilisent (suppression refusée), vide si supprimé
     */
    public static function delete(int $id): array
    {
        $pid = \DeepFind\Project::id();
        $users = array_map(static fn ($r) => (string) $r['name'] . ' (' . strtoupper((string) $r['lang']) . ')',
            Db::all('SELECT name, lang FROM site_banners WHERE project_id = ? AND slot_id = ? ORDER BY lang, position', [$pid, $id]));
        if ($users === []) {
            Db::exec('DELETE FROM site_banner_slots WHERE id = ? AND project_id = ?', [$id, $pid]);
        }
        return $users;
    }

    /**
     * Après une copie ou un import de configuration : chaque bannière est rattachée à l'emplacement du projet de même sélecteur
     * et même position (les numéros d'emplacement diffèrent d'un projet à l'autre), sinon elle garde son sélecteur en « Autre ».
     */
    public static function relink(int $pid): void
    {
        $slots = [];
        foreach (Db::all('SELECT id, selector, insert_mode FROM site_banner_slots WHERE project_id = ? ORDER BY position, id', [$pid]) as $s) {
            $slots[(int) $s['id']] = $s;
        }
        foreach (Db::all('SELECT id, slot_id, selector, insert_mode FROM site_banners WHERE project_id = ?', [$pid]) as $b) {
            $cur = $b['slot_id'] !== null ? (int) $b['slot_id'] : null;
            if ($cur !== null && isset($slots[$cur]) && $slots[$cur]['selector'] === $b['selector'] && $slots[$cur]['insert_mode'] === $b['insert_mode']) {
                continue;
            }
            $match = null;
            foreach ($slots as $sid => $s) {
                if ($s['selector'] === $b['selector'] && $s['insert_mode'] === $b['insert_mode']) {
                    $match = $sid;
                    break;
                }
            }
            if ($match !== $cur) {
                Db::exec('UPDATE site_banners SET slot_id = ? WHERE id = ?', [$match, (int) $b['id']]);
            }
        }
    }
}
