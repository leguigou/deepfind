<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Alerts\Alerts;
use DeepFind\Mail\AlertMail;
use DeepFind\Mail\Smtp;
use DeepFind\Settings;

/** Sécurité › Alertes e-mail : destinataires (popin), seuils, e-mail de test, journal des envois. */
final class AlertsController
{
    public function index(): void
    {
        $values = [];
        foreach (Alerts::SETTINGS as $k => $_) {
            $values[$k] = Alerts::setting($k);
        }
        View::render('security_alerts', [
            'active' => 'alerts',
            'recipients' => Alerts::recipients(),
            'values' => $values,
            'smtp' => Smtp::describe(),
            'logs' => Alerts::logs(30),
        ], 'Alertes e-mail');
    }

    public function save(): void
    {
        $id = (int) ($_POST['id'] ?? 0);
        [$r, $errors] = Alerts::sanitize($_POST, $id);
        if ($r === null) {
            Auth::flash('error', implode(' ', $errors));
        } else {
            Alerts::save($r, $id > 0 ? $id : null);
            Auth::flash('ok', sprintf('Destinataire « %s » %s.', $r['email'], $id > 0 ? 'enregistré' : 'ajouté'));
        }
        App::back('/admin/security/alerts');
    }

    public function delete(): void
    {
        Alerts::delete((int) ($_POST['id'] ?? 0));
        Auth::flash('ok', 'Destinataire supprimé.');
        App::back('/admin/security/alerts');
    }

    public function settings(): void
    {
        foreach (Alerts::SETTINGS as $k => $default) {
            $v = trim((string) ($_POST[$k] ?? $default));
            $n = ctype_digit($v) ? (int) $v : (int) $default;
            $max = str_ends_with($k, '_percent') ? 100 : 100000;
            Settings::set($k, (string) max(0, min($max, $n)));
        }
        Auth::flash('ok', 'Seuils d\'alerte enregistrés (communs à tous les projets).');
        App::back('/admin/security/alerts');
    }

    /** E-mail de test à une adresse de la liste (id) ou à une adresse saisie (email) : vérifie le réglage SMTP. */
    public function test(): void
    {
        $email = '';
        $format = 'html';
        if (isset($_POST['email'])) {
            $email = filter_var(trim((string) $_POST['email']), FILTER_VALIDATE_EMAIL) ?: '';
        }
        foreach (Alerts::recipients() as $r) {
            if ($r['id'] === (int) ($_POST['id'] ?? 0)) {
                $email = $r['email'];
                $format = $r['format'];
            }
        }
        if ($email === '') {
            Auth::flash('error', isset($_POST['email']) ? 'Adresse e-mail invalide.' : 'Destinataire introuvable.');
        } else {
            try {
                $msg = ['title' => 'E-mail de test', 'level' => 'success', 'badge' => 'Test',
                    'lead' => 'Ceci est un e-mail de test envoyé depuis Sécurité › Alertes e-mail.',
                    'facts' => [['Destinataire', $email], ['Format', $format === 'text' ? 'texte brut' : 'HTML'], ['Expéditeur', Smtp::from()], ['Date', date('d/m/Y à H:i')]],
                    'paragraphs' => ['Si vous le recevez, les alertes arriveront bien à cette adresse.', 'Pensez à vérifier qu\'il n\'est pas classé en courrier indésirable.'],
                    'action' => ['Ouvrir les alertes e-mail', '/admin/security/alerts'],
                    'reason' => 'Envoyé à la demande depuis l\'administration DeepFind.'];
                Smtp::send([$email], '[DeepFind] E-mail de test', AlertMail::text($msg), $format === 'html' ? AlertMail::html($msg) : null);
                Auth::flash('ok', 'E-mail de test envoyé à ' . $email . '. Vérifiez la boîte de réception (et les indésirables).');
            } catch (\Throwable $e) {
                Auth::flash('error', 'E-mail de test non envoyé : ' . $e->getMessage());
            }
        }
        App::back('/admin/security/alerts');
    }
}
