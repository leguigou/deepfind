<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Features;

/** Paramètres › Interrupteurs : couper ou rallumer une fonction du site, sans toucher aux autres. */
final class SwitchesController
{
    public function index(): void
    {
        View::render('switches', ['active' => 'switches'], 'Interrupteurs');
    }

    public function toggle(): void
    {
        $f = (string) ($_POST['feature'] ?? '');
        if (!isset(Features::LIST[$f])) {
            Auth::flash('error', 'Fonction inconnue.');
        } else {
            $on = ($_POST['on'] ?? '0') === '1';
            Features::set($f, $on);
            Auth::flash('ok', sprintf('%s : %s. Effet sur le site en 1 minute au plus (visiteurs déjà sur le site : à la page suivante après ce délai).',
                Features::LIST[$f][0], $on ? 'rallumé' : 'coupé'));
        }
        App::back('/admin/switches');
    }
}
