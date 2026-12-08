<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Rules\ItemCopy;

/** Menu ⋯ des listes (popins, carrousels, bannières du site, bannières de recherche) : dupliquer, copier vers un autre projet. */
final class ItemsController
{
    public function duplicate(): void
    {
        $type = (string) ($_POST['type'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        if ($type === 'site_banner') {
            // bannière du site : copie placée juste après l'originale (même comportement que le bouton de la fiche)
            $new = \DeepFind\Rules\SiteBanners::duplicate($id, Auth::lang());
            $b = $new !== null ? \DeepFind\Rules\SiteBanners::find($new, Auth::lang()) : null;
            $r = $b !== null ? ['id' => $new, 'name' => $b['name']] : null;
        } else {
            $r = ItemCopy::copy($type, $id, \DeepFind\Project::id());
        }
        $list = ItemCopy::TYPES[$type][2] ?? '/admin';
        if ($r === null) {
            Auth::flash('error', 'Élément introuvable.');
            App::back($list);
            return;
        }
        Auth::flash('ok', sprintf('Copie « %s » créée, désactivée : vérifiez-la puis activez-la.', $r['name']));
        App::back($list . '/edit', ['id' => $r['id']]);
    }

    public function copy(): void
    {
        $type = (string) ($_POST['type'] ?? '');
        $to = (int) ($_POST['project'] ?? 0);
        $list = ItemCopy::TYPES[$type][2] ?? '/admin';
        $target = \DeepFind\Project::find($to);
        if ($target === null || $to === \DeepFind\Project::id()) {
            Auth::flash('error', 'Choisissez un autre projet que le projet actuel.');
            App::back($list);
            return;
        }
        $r = ItemCopy::copy($type, (int) ($_POST['id'] ?? 0), $to, ($_POST['on_conflict'] ?? '') === 'replace');
        if ($r === null) {
            Auth::flash('error', 'Élément introuvable.');
        } elseif ($r['replaced']) {
            Auth::flash('ok', sprintf('« %s » remplacé dans le projet « %s » (statut, ordre et statistiques de ce projet gardés). Visible sur son site d\'ici quelques minutes s\'il est actif.',
                $r['name'], $target['name']));
        } else {
            Auth::flash('ok', sprintf('« %s » copié dans le projet « %s », désactivé : passez dans ce projet (menu en haut à gauche) pour le vérifier puis l\'activer.',
                $r['name'], $target['name']));
        }
        App::back($list);
    }
}
