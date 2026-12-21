<?php

declare(strict_types=1);

namespace DeepFind\Admin;

use DeepFind\Http\Response;
use DeepFind\Wiki\Wiki;

require_once __DIR__ . '/helpers.php';

/** Routeur de l'extranet. */
final class App
{
    private const ROUTES = [
        'GET /admin' => [DashboardController::class, 'index'],
        'GET /admin/sources' => [SourcesController::class, 'index'],
        'GET /admin/sources/edit' => [SourcesController::class, 'edit'],
        'POST /admin/sources/save' => [SourcesController::class, 'save'],
        'POST /admin/sources/delete' => [SourcesController::class, 'delete'],
        'POST /admin/sources/active' => [SourcesController::class, 'active'],
        'POST /admin/sources/check' => [SourcesController::class, 'check'],
        'POST /admin/sources/import' => [SourcesController::class, 'import'],
        'GET /admin/sources/test' => [SourcesController::class, 'test'],
        'POST /admin/sources/test' => [SourcesController::class, 'test'],
        'GET /admin/sources/mapping' => [MappingController::class, 'edit'],
        'POST /admin/sources/mapping/save' => [MappingController::class, 'save'],
        'GET /admin/imports' => [SourcesController::class, 'imports'],
        'GET /admin/imports/view' => [SourcesController::class, 'importView'],
        'GET /admin/imports/status' => [SourcesController::class, 'importStatus'],
        'GET /admin/imports/file' => [SourcesController::class, 'importFile'],
        'GET /admin/imports/compare' => [SourcesController::class, 'importCompare'],
        'GET /admin/imports/find' => [SourcesController::class, 'importFind'],
        'GET /admin/imports/changes' => [SourcesController::class, 'importChanges'],
        'GET /admin/boost-rules' => [BoostRulesController::class, 'index'],
        'GET /admin/boost-rules/values' => [BoostRulesController::class, 'values'],
        'POST /admin/boost-rules/save' => [BoostRulesController::class, 'save'],
        'POST /admin/boost-rules/product' => [BoostRulesController::class, 'product'],
        'POST /admin/boost-rules/toggle' => [BoostRulesController::class, 'toggle'],
        'POST /admin/boost-rules/delete' => [BoostRulesController::class, 'delete'],
        'POST /admin/boost-rules/copy' => [BoostRulesController::class, 'copy'],
        'GET /admin/relevance' => [RelevanceController::class, 'index'],
        'POST /admin/relevance/save' => [RelevanceController::class, 'save'],
        'GET /admin/business-score' => [RelevanceController::class, 'business'],
        'POST /admin/business-score/save' => [RelevanceController::class, 'saveBusiness'],
        'POST /admin/project' => [ProjectsController::class, 'switch'],
        'GET /admin/projects' => [ProjectsController::class, 'index'],
        'POST /admin/projects/create' => [ProjectsController::class, 'create'],
        'POST /admin/projects/rename' => [ProjectsController::class, 'rename'],
        'POST /admin/projects/active' => [ProjectsController::class, 'active'],
        'POST /admin/projects/delete' => [ProjectsController::class, 'delete'],
        'GET /admin/projects/copy' => [ProjectsController::class, 'copy'],
        'POST /admin/projects/copy' => [ProjectsController::class, 'copyApply'],
        'POST /admin/projects/restore' => [ProjectsController::class, 'restore'],
        'POST /admin/projects/snapshot' => [ProjectsController::class, 'snapshotNow'],
        'GET /admin/projects/export' => [ProjectsController::class, 'export'],
        'GET /admin/projects/current-config' => [ProjectsController::class, 'currentConfig'],
        'POST /admin/projects/import' => [ProjectsController::class, 'import'],
        'GET /admin/cache' => [CacheController::class, 'index'],
        'POST /admin/cache/purge' => [CacheController::class, 'purge'],
        'GET /admin/search-engine' => [SettingsController::class, 'engine'],
        'POST /admin/search-engine/save' => [SettingsController::class, 'engineSave'],
        'GET /admin/data' => [DataController::class, 'index'],
        'POST /admin/data/purge' => [DataController::class, 'purge'],
        'POST /admin/data/retention' => [DataController::class, 'retention'],
        'POST /admin/data/optimize' => [DataController::class, 'optimize'],
        'GET /admin/synonyms' => [RulesController::class, 'synonyms'],
        'POST /admin/synonyms/add' => [RulesController::class, 'synonymAdd'],
        'POST /admin/synonyms/update' => [RulesController::class, 'synonymUpdate'],
        'POST /admin/synonyms/delete' => [RulesController::class, 'synonymDelete'],
        'POST /admin/synonyms/import' => [RulesController::class, 'synonymImport'],
        'POST /admin/synonyms/sync' => [RulesController::class, 'synonymSync'],
        'GET /admin/redirects' => [RedirectionsController::class, 'index'],
        'GET /admin/redirects/edit' => [RedirectionsController::class, 'edit'],
        'POST /admin/redirects/save' => [RedirectionsController::class, 'save'],
        'POST /admin/redirects/toggle' => [RedirectionsController::class, 'toggle'],
        'POST /admin/redirects/delete' => [RedirectionsController::class, 'delete'],
        'POST /admin/redirects/import' => [RedirectionsController::class, 'import'],
        'GET /admin/banners' => [BannersController::class, 'index'],
        'GET /admin/banners/edit' => [BannersController::class, 'edit'],
        'POST /admin/banners/save' => [BannersController::class, 'save'],
        'POST /admin/banners/toggle' => [BannersController::class, 'toggle'],
        'POST /admin/banners/delete' => [BannersController::class, 'delete'],
        'POST /admin/banners/upload' => [BannersController::class, 'upload'],
        'GET /admin/live-preview' => [PreviewController::class, 'live'],
        'POST /admin/popins/preview' => [PopinsController::class, 'preview'],
        'GET /admin/carousels' => [CarouselsController::class, 'index'],
        'GET /admin/carousels/edit' => [CarouselsController::class, 'edit'],
        'POST /admin/carousels/save' => [CarouselsController::class, 'save'],
        'POST /admin/carousels/toggle' => [CarouselsController::class, 'toggle'],
        'POST /admin/carousels/reorder' => [CarouselsController::class, 'reorder'],
        'POST /admin/carousels/delete' => [CarouselsController::class, 'delete'],
        'POST /admin/carousels/settings' => [CarouselsController::class, 'settings'],
        'POST /admin/carousels/preview' => [CarouselsController::class, 'preview'],
        'GET /admin/labels' => [LabelsController::class, 'index'],
        'GET /admin/labels/edit' => [LabelsController::class, 'edit'],
        'POST /admin/labels/save' => [LabelsController::class, 'save'],
        'POST /admin/labels/samples' => [LabelsController::class, 'samplesLive'],
        'POST /admin/labels/toggle' => [LabelsController::class, 'toggle'],
        'POST /admin/labels/reorder' => [LabelsController::class, 'reorder'],
        'POST /admin/labels/settings' => [LabelsController::class, 'settings'],
        'POST /admin/labels/delete' => [LabelsController::class, 'delete'],
        'POST /admin/items/duplicate' => [ItemsController::class, 'duplicate'],
        'POST /admin/items/copy' => [ItemsController::class, 'copy'],
        'GET /admin/popins' => [PopinsController::class, 'index'],
        'GET /admin/popins/edit' => [PopinsController::class, 'edit'],
        'POST /admin/popins/save' => [PopinsController::class, 'save'],
        'POST /admin/popins/toggle' => [PopinsController::class, 'toggle'],
        'POST /admin/popins/reorder' => [PopinsController::class, 'reorder'],
        'POST /admin/popins/delete' => [PopinsController::class, 'delete'],
        'POST /admin/popins/upload' => [PopinsController::class, 'upload'],
        'GET /admin/popins/products' => [PopinsController::class, 'products'],
        'GET /admin/popins/templates' => [PopinsController::class, 'templates'],
        'GET /admin/popins/templates/edit' => [PopinsController::class, 'templateEdit'],
        'POST /admin/popins/templates/save' => [PopinsController::class, 'templateSave'],
        'POST /admin/popins/templates/duplicate' => [PopinsController::class, 'templateDuplicate'],
        'POST /admin/popins/templates/delete' => [PopinsController::class, 'templateDelete'],
        'GET /admin/site-banners' => [SiteBannersController::class, 'index'],
        'GET /admin/site-banners/edit' => [SiteBannersController::class, 'edit'],
        'POST /admin/site-banners/save' => [SiteBannersController::class, 'save'],
        'POST /admin/site-banners/duplicate' => [SiteBannersController::class, 'duplicate'],
        'POST /admin/site-banners/toggle' => [SiteBannersController::class, 'toggle'],
        'POST /admin/site-banners/reorder' => [SiteBannersController::class, 'reorder'],
        'POST /admin/site-banners/delete' => [SiteBannersController::class, 'delete'],
        'POST /admin/site-banners/upload' => [SiteBannersController::class, 'upload'],
        'GET /admin/site-banner-slots' => [SiteBannerSlotsController::class, 'index'],
        'POST /admin/site-banner-slots/save' => [SiteBannerSlotsController::class, 'save'],
        'POST /admin/site-banner-slots/reorder' => [SiteBannerSlotsController::class, 'reorder'],
        'POST /admin/site-banner-slots/delete' => [SiteBannerSlotsController::class, 'delete'],
        'GET /admin/page-rules' => [PageRulesController::class, 'index'],
        'GET /admin/page-rules/edit' => [PageRulesController::class, 'edit'],
        'POST /admin/page-rules/save' => [PageRulesController::class, 'save'],
        'POST /admin/page-rules/toggle' => [PageRulesController::class, 'toggle'],
        'POST /admin/page-rules/reorder' => [PageRulesController::class, 'reorder'],
        'POST /admin/page-rules/delete' => [PageRulesController::class, 'delete'],
        'GET /admin/custom-results' => [CustomResultsController::class, 'index'],
        'GET /admin/custom-results/edit' => [CustomResultsController::class, 'edit'],
        'GET /admin/custom-results/search' => [CustomResultsController::class, 'search'],
        'POST /admin/custom-results/save' => [CustomResultsController::class, 'save'],
        'POST /admin/custom-results/toggle' => [CustomResultsController::class, 'toggle'],
        'POST /admin/custom-results/delete' => [CustomResultsController::class, 'delete'],
        'POST /admin/custom-results/import' => [CustomResultsController::class, 'import'],
        'POST /admin/custom-results/pin' => [CustomResultsController::class, 'pin'],
        'POST /admin/custom-results/unpin' => [CustomResultsController::class, 'unpin'],
        'GET /admin/keys' => [KeysController::class, 'index'],
        'POST /admin/keys/create' => [KeysController::class, 'create'],
        'POST /admin/keys/update' => [KeysController::class, 'update'],
        'POST /admin/keys/delete' => [KeysController::class, 'delete'],
        'GET /admin/integration' => [IntegrationController::class, 'index'],
        'GET /admin/integration/layer' => [IntegrationController::class, 'layer'],
        'POST /admin/integration/layer/create' => [IntegrationController::class, 'createLayer'],
        'POST /admin/integration/layer/save' => [IntegrationController::class, 'saveLayer'],
        'POST /admin/integration/layer/active' => [IntegrationController::class, 'activateLayer'],
        'POST /admin/integration/layer/delete' => [IntegrationController::class, 'deleteLayer'],
        'POST /admin/integration/filters' => [IntegrationController::class, 'saveFilters'],
        'POST /admin/integration/filters/add' => [IntegrationController::class, 'addFilter'],
        'GET /admin/integration/filter-values' => [IntegrationController::class, 'filterValues'],
        'POST /admin/integration/sorts' => [IntegrationController::class, 'saveSorts'],
        'GET /admin/stats' => [StatsController::class, 'stats'],
        'GET /admin/logs' => [StatsController::class, 'logs'],
        'GET /admin/monitor' => [MonitorController::class, 'index'],
        'GET /admin/monitor/data' => [MonitorController::class, 'data'],
        'GET /admin/audience' => [AudienceController::class, 'index'],
        'GET /admin/journeys' => [JourneysController::class, 'index'],
        'GET /admin/push' => [PushController::class, 'index'],
        'GET /admin/push/edit' => [PushController::class, 'edit'],
        'POST /admin/push/save' => [PushController::class, 'save'],
        'POST /admin/push/delete' => [PushController::class, 'delete'],
        'POST /admin/push/test' => [PushController::class, 'test'],
        'GET /admin/push/view' => [PushController::class, 'view'],
        'POST /admin/push/duplicate' => [PushController::class, 'duplicate'],
        'POST /admin/push/view/test' => [PushController::class, 'testSaved'],
        'POST /admin/push/upload' => [PushController::class, 'upload'],
        'GET /admin/push/subscribers' => [PushController::class, 'subscribers'],
        'POST /admin/push/subscribers/action' => [PushController::class, 'subscriberAction'],
        'GET /admin/push/settings' => [PushController::class, 'settings'],
        'POST /admin/push/settings/save' => [PushController::class, 'saveSettings'],
        'GET /admin/campaigns' => [CampaignsController::class, 'index'],
        'GET /admin/campaigns/edit' => [CampaignsController::class, 'edit'],
        'GET /admin/campaigns/results' => [CampaignsController::class, 'results'],
        'POST /admin/campaigns/save' => [CampaignsController::class, 'save'],
        'POST /admin/campaigns/delete' => [CampaignsController::class, 'delete'],
        'GET /admin/journeys/view' => [JourneysController::class, 'view'],
        'GET /admin/audience/export' => [AudienceController::class, 'export'],
        'GET /admin/audience/export-carted' => [AudienceController::class, 'exportCarted'],
        'POST /admin/audience/settings' => [AudienceController::class, 'settings'],
        'GET /admin/settings/audience' => [AudienceController::class, 'settingsPage'],
        'GET /admin/logs/export' => [StatsController::class, 'export'],
        'GET /admin/bots' => [BotsController::class, 'index'],
        'POST /admin/bots/block' => [BotsController::class, 'block'],
        'POST /admin/bots/unblock' => [BotsController::class, 'unblock'],
        'POST /admin/bots/settings' => [BotsController::class, 'settings'],
        'POST /admin/bots/display' => [BotsController::class, 'display'],
        'GET /admin/security/ips' => [SecurityController::class, 'ips'],
        'POST /admin/security/ranges/delete' => [SecurityController::class, 'deleteRange'],
        'GET /admin/security/widget' => [SecurityController::class, 'widget'],
        'POST /admin/security/widget' => [SecurityController::class, 'saveWidget'],
        'GET /admin/security/access' => [SecurityController::class, 'access'],
        'POST /admin/security/access' => [SecurityController::class, 'saveAccess'],
        'POST /admin/security/sessions' => [SecurityController::class, 'saveSessions'],
        'POST /admin/security/sessions/revoke' => [SecurityController::class, 'revokeSessions'],
        'GET /admin/security/journal' => [SecurityController::class, 'journal'],
        'GET /admin/switches' => [SwitchesController::class, 'index'],
        'POST /admin/switches/toggle' => [SwitchesController::class, 'toggle'],
        'GET /admin/security/alerts' => [AlertsController::class, 'index'],
        'POST /admin/security/alerts/save' => [AlertsController::class, 'save'],
        'POST /admin/security/alerts/delete' => [AlertsController::class, 'delete'],
        'POST /admin/security/alerts/settings' => [AlertsController::class, 'settings'],
        'POST /admin/security/alerts/test' => [AlertsController::class, 'test'],
        'GET /admin/variables' => [VariablesController::class, 'index'],
        'POST /admin/variables/save' => [VariablesController::class, 'save'],
        'GET /admin/settings' => [SettingsController::class, 'index'],
        'POST /admin/settings/save' => [SettingsController::class, 'save'],
        'GET /admin/preview' => [PreviewController::class, 'preview'],
        'POST /admin/preview/toggle' => [PreviewController::class, 'toggle'],
        'GET /admin/disabled' => [PreviewController::class, 'disabledList'],
        'GET /admin/posts' => [PostsController::class, 'index'],
        'POST /admin/disabled/enable-all' => [PreviewController::class, 'enableAll'],
        'GET /admin/demo' => [PreviewController::class, 'demo'],
    ];

    public function handle(string $method, string $path): void
    {
        // Seule la page d'aperçu (popins, carrousels) peut s'afficher dans un cadre, et seulement dans l'extranet lui-même
        $framable = $path === '/admin/live-preview';
        header('X-Frame-Options: ' . ($framable ? 'SAMEORIGIN' : 'DENY'));
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
        header("Content-Security-Policy: default-src 'self'; img-src * data:; style-src 'self' 'unsafe-inline'; script-src 'self'; connect-src 'self'; frame-ancestors "
            . ($framable ? "'self'" : "'none'") . "; form-action 'self'");
        header('Cache-Control: no-store');

        // Sécurité › Accès à l'extranet : IP autorisées (aucune restriction si la liste est vide)
        $clientIp = \DeepFind\Security\ClientIp::resolve($_SERVER);
        if (!\DeepFind\Security\AdminAccess::allowed($clientIp)) {
            // Journal de sécurité (une ligne par IP et par minute au plus)
            (new \DeepFind\Security\BotGuard(\DeepFind\Store\Store::get()))->note($clientIp, (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 'admin_ip');
            http_response_code(403);
            header('Content-Type: text/html; charset=utf-8');
            echo '<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Accès refusé</title>'
                . '<body style="font-family:system-ui,sans-serif;max-width:560px;margin:4rem auto;padding:0 16px;line-height:1.5">'
                . '<h1>Accès à l\'extranet refusé</h1><p>L\'extranet DeepFind n\'est ouvert que depuis certaines adresses IP (siège, VPN…). '
                . 'Votre adresse : <code>' . htmlspecialchars($clientIp, ENT_QUOTES) . '</code>.</p>'
                . '<p>Connectez-vous au VPN de l\'entreprise, ou demandez au service informatique d\'ajouter cette adresse.</p></body>';
            return;
        }

        Auth::start();
        if ($method === 'POST' && $path === '/admin/login' && !Auth::checkCsrf()) {
            Auth::flash('error', 'Page de connexion restée ouverte trop longtemps : saisissez de nouveau le jeton.');
            Response::redirect(url('/admin/login'));
            return;
        }
        if ($method === 'POST' && !Auth::checkCsrf()) {
            // Jeton inconnu : session expirée pendant que la page était ouverte. Reconnexion par « rester connecté » si possible
            // (les cookies de l'extranet sont SameSite=Strict : un autre site ne peut pas envoyer ce formulaire).
            if (!Auth::check(true)) {
                Auth::flash('error', 'Votre session a expiré : reconnectez-vous. Rien n\'a été enregistré.');
                Response::redirect(url('/admin/login'));
                return;
            }
            // Cookie « rester connecté » valable et formulaire envoyé depuis l'extranet lui-même (même adresse) : enregistré
            // normalement, rien n'est perdu. Le projet et la langue de la page restent vérifiés plus bas (scopeMismatch).
            // Changer de projet ou de langue : toujours appliqué.
            $origin = (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
            $originHost = (string) parse_url($origin, PHP_URL_HOST) . (parse_url($origin, PHP_URL_PORT) ? ':' . parse_url($origin, PHP_URL_PORT) : '');
            $fromAdmin = $origin !== '' && strcasecmp($originHost, (string) ($_SERVER['HTTP_HOST'] ?? '')) === 0
                && count(explode('.', (string) ($_POST['_csrf'] ?? ''))) === 3;
            if (!$fromAdmin && !in_array($path, ['/admin/project', '/admin/lang'], true)) {
                Auth::flash('warn', 'Votre session avait expiré pendant que la page était ouverte : rien n\'a été enregistré. La page a été rechargée, recommencez.');
                $ref = (string) ($_SERVER['HTTP_REFERER'] ?? '');
                $refPath = (string) (parse_url($ref, PHP_URL_PATH) ?? '');
                $refQuery = (string) (parse_url($ref, PHP_URL_QUERY) ?? '');
                $base = rtrim((string) \DeepFind\Config::get('APP_BASE_PATH', ''), '/');
                $refHost = (string) parse_url($ref, PHP_URL_HOST) . (parse_url($ref, PHP_URL_PORT) ? ':' . parse_url($ref, PHP_URL_PORT) : '');
                $sameHost = $ref === '' || strcasecmp($refHost, (string) ($_SERVER['HTTP_HOST'] ?? '')) === 0;
                Response::redirect($sameHost && str_starts_with($refPath, $base . '/admin') ? $refPath . ($refQuery !== '' ? '?' . $refQuery : '') : url('/admin'));
                return;
            }
        }

        if ($path === '/admin/login') {
            $this->login($method);
            return;
        }
        if ($path === '/admin/logout' && $method === 'POST') {
            Auth::logout();
            Response::redirect(url('/admin/login'));
            return;
        }
        // Une reconnexion par cookie doit recharger le formulaire avant tout POST.
        if (!Auth::check($method === 'GET')) {
            Response::redirect(url('/admin/login'));
            return;
        }
        // Projet choisi dans le sélecteur : session, sinon cookie (session recréée : navigateur fermé, session expirée),
        // sinon le premier projet. Jamais de retour silencieux sur la production quand un autre projet était choisi.
        $pid = (int) ($_SESSION['project_id'] ?? 0);
        if (\DeepFind\Project::find($pid) === null) {
            $pid = Auth::rememberedProject();
            if (\DeepFind\Project::find($pid) === null) {
                $pid = \DeepFind\Project::defaultId();
            }
            $_SESSION['project_id'] = $pid;
        }
        \DeepFind\Project::use($pid);
        // Formulaire ouvert sur un autre projet ou une autre langue que ceux en cours : refusé, rien n'est enregistré
        if ($method === 'POST' && !in_array($path, ['/admin/project', '/admin/lang'], true) && ($scope = Auth::scopeMismatch()) !== null) {
            $from = \DeepFind\Project::find($scope['project']);
            Auth::flash('error', sprintf('Rien n\'a été enregistré : cette page avait été ouverte sur le projet « %s » (%s), mais le projet actif est maintenant « %s » (%s). '
                . 'Vérifiez le projet en haut à gauche, puis recommencez.', $from['name'] ?? '?', strtoupper($scope['lang']), \DeepFind\Project::current()['name'], strtoupper(Auth::lang())));
            if (str_contains((string) ($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') || str_contains((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json')) {
                Response::json(['error' => 'Le projet actif a changé depuis l\'ouverture de cette page : rechargez-la avant d\'enregistrer. Rien n\'a été enregistré.'], 409);
                return;
            }
            Response::redirect(url('/admin'));
            return;
        }
        if ($path === '/admin/lang' && $method === 'POST') {
            $l = (string) ($_POST['lang'] ?? '');
            if (in_array($l, Auth::langs(), true)) {
                $_SESSION['lang'] = $l;
                Auth::rememberScope(null, $l);
            }
            $back = (string) ($_POST['back'] ?? '');
            Response::redirect(str_starts_with($back, '/') && !str_starts_with($back, '//') ? $back : url('/admin'));
            return;
        }

        if ($method === 'GET' && ($path === Wiki::BASE || str_starts_with($path, Wiki::BASE . '/'))) {
            (new WikiController())->show($path);
            return;
        }
        $route = self::ROUTES[$method . ' ' . $path] ?? null;
        if ($route === null) {
            http_response_code(404);
            View::render('error', ['message' => 'Page introuvable.'], 'Introuvable');
            return;
        }
        try {
            [$class, $action] = $route;
            (new $class())->$action();
        } catch (\Throwable $e) {
            error_log('[deepfind admin] ' . $e->getMessage() . ' @' . $e->getFile() . ':' . $e->getLine());
            http_response_code(500);
            View::render('error', ['message' => $e->getMessage()], 'Erreur');
        }
    }

    private function login(string $method): void
    {
        $error = null;
        if ($method === 'POST') {
            $res = Auth::attempt((string) ($_POST['token'] ?? ''));
            if ($res === true) {
                Response::redirect(url('/admin'));
                return;
            }
            $error = $res;
        } elseif (Auth::check($method === 'GET')) {
            Response::redirect(url('/admin'));
            return;
        }
        View::render('login', ['error' => $error], 'Connexion', false);
    }

    public static function back(string $path, array $query = []): void
    {
        Response::redirect(url($path, $query));
    }

    /** Retour vers la page indiquée dans le champ « back » (interne à l'extranet), sinon vers $default. */
    public static function backTo(string $default): void
    {
        $back = (string) ($_POST['back'] ?? '');
        if (preg_match('#^/admin/[a-z/]*(\?[\w=&%.+\-\[\]]*)?$#', $back)) {
            Response::redirect(url($back));
            return;
        }
        self::back($default);
    }
}
