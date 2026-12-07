<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Rules\SiteBannerSlots;

/**
 * Paramètres › Emplacements des bannières : l'administrateur nomme les blocs du site (sélecteur CSS + position) ;
 * le webmaster choisit ensuite l'emplacement par son nom dans la fiche d'une bannière du site.
 */
final class SiteBannerSlotsController
{
    public function index(): void
    {
        View::render('site_banner_slots', ['active' => 'site_banner_slots', 'slots' => SiteBannerSlots::all()], 'Emplacements des bannières');
    }

    public function save(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        [$s, $errors] = SiteBannerSlots::sanitize($_POST, $id);
        if ($s === null) {
            Auth::flash('error', implode(' ', $errors));
            App::back('/admin/site-banner-slots');
            return;
        }
        $old = $id > 0 ? SiteBannerSlots::find($id) : null;
        SiteBannerSlots::save($s, $id > 0 ? $id : null);
        $moved = $old !== null && ($old['selector'] !== $s['selector'] || $old['insert_mode'] !== $s['insert_mode']);
        Auth::flash('ok', sprintf('Emplacement « %s » %s.', $s['name'], $old === null ? 'créé : il est proposé dans la fiche des bannières du site' : 'enregistré')
            . ($moved ? ' Les bannières qui l\'utilisent suivent le changement (visible sur le site d\'ici quelques minutes).' : ''));
        App::back('/admin/site-banner-slots');
    }

    public function reorder(): void
    {
        SiteBannerSlots::reorder(array_map('intval', explode(',', (string) ($_POST['ids'] ?? ''))));
        Auth::flash('ok', 'Ordre enregistré : c\'est celui de la liste de choix dans la fiche des bannières.');
        App::back('/admin/site-banner-slots');
    }

    public function delete(): void
    {
        $users = SiteBannerSlots::delete((int) ($_POST['id'] ?? 0));
        if ($users !== []) {
            Auth::flash('error', 'Emplacement utilisé par ' . count($users) . ' bannière(s) : ' . implode(', ', array_slice($users, 0, 5)) . (count($users) > 5 ? '…' : '')
                . '. Choisissez-leur un autre emplacement avant de le supprimer.');
        } else {
            Auth::flash('ok', 'Emplacement supprimé.');
        }
        App::back('/admin/site-banner-slots');
    }
}
