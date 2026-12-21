<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Logging\Journeys;

/** Analyse › Parcours : visiteurs qui ont cherché ou cliqué sur un carrousel (empreinte du jour), et leur chronologie. */
final class JourneysController
{
    public function index(): void
    {
        $filter = (string) ($_GET['f'] ?? 'all');
        $filter = isset(Journeys::FILTERS[$filter]) ? $filter : 'all';
        $q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 100, 'UTF-8');
        $days = Journeys::days();
        $day = (string) ($_GET['day'] ?? '');
        $day = in_array($day, $days, true) ? $day : '';
        $page = max(1, (int) ($_GET['page'] ?? 1));
        $consent = (string) ($_GET['c'] ?? '');
        $consent = \DeepFind\Logging\Consent::valid($consent) || $consent === '-' ? $consent : '';
        $list = Journeys::list($filter, $q, $day, $page, 50, $consent);
        View::render('journeys', [
            'active' => 'journeys', 'enabled' => Journeys::enabled(), 'filter' => $filter, 'q' => $q, 'day' => $day, 'days' => $days, 'consent' => $consent,
            'page' => $page, 'rows' => $list['rows'], 'total' => $list['total'],
        ], 'Parcours');
    }

    public function view(): void
    {
        $found = Journeys::find((int) ($_GET['id'] ?? 0));
        if ($found === null) {
            http_response_code(404);
            View::render('error', ['message' => 'Parcours introuvable : il a peut-être été supprimé (conservation ' . Journeys::RETENTION_HOURS . ' h).'], 'Parcours');
            return;
        }
        // ordre de la chronologie : le plus récent en haut ou le plus ancien en haut (choix gardé)
        $order = Auth::pref('journey_order', ['desc', 'asc'], 'desc', isset($_GET['order']) ? (string) $_GET['order'] : null);
        $events = $order === 'desc' ? array_reverse($found['events']) : $found['events'];
        View::render('journey', ['active' => 'journeys', 'j' => $found['journey'], 'events' => $events, 'back' => (string) ($_GET['back'] ?? ''), 'order' => $order],
            $found['journey']['label']);
    }
}
