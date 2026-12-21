// Test de bout en bout de l'extranet et du widget dans Chromium (Playwright).
// Usage : node tests/e2e.cjs [URL] [DOSSIER_CAPTURES]   (serveurs démarrés au préalable, cf. README)
const { chromium } = require('playwright');

const BASE = process.argv[2] || 'http://localhost:8080';
const OUT = process.argv[3] || 'tests/_tmp/screens';
const TOKEN = process.env.ADMIN_TOKEN || 'test-admin-token-0123456789abcdef0123';
const fs = require('fs');
fs.mkdirSync(OUT, { recursive: true });

(async () => {
  const browser = await chromium.launch();
  // User-agent de navigateur classique (le navigateur « headless » est volontairement refusé par l'anti-robots).
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1, colorScheme: 'dark',
    userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36' });
  const page = await ctx.newPage();
  const errors = [];
  page.on('pageerror', (e) => errors.push('JS: ' + e.message));
  page.on('console', (m) => { if (m.type() === 'error') errors.push('console: ' + m.text()); });
  let ok = 0; const fail = [];
  // Fenêtre de confirmation de l'extranet (remplace confirm() du navigateur) : bouton de validation
  const confirmModal = async () => { await page.click('dialog.modal-confirm[open] [data-ok]'); };
  // action d'une ligne de liste rangée dans le menu ⋯ (Dupliquer, Supprimer…) : ouvre le menu d'abord
  // (la liste du menu ouvert est rattachée à la page : le bouton est repéré avant l'ouverture)
  const menuClick = async (sel) => {
    const b = await page.locator(sel).first().elementHandle();
    const menu = await b.evaluateHandle((n) => n.closest('details.row-menu'));
    const d = menu.asElement();
    if (d && !(await d.evaluate((x) => x.open))) { await (await d.$('summary')).click(); }
    await b.click();
  };
  const check = (name, cond, detail) => { if (cond) { ok++; console.log('  ✔ ' + name); } else { fail.push(name); console.log('  ✘ ' + name + (detail !== undefined ? '\n      ' + String(detail).slice(0, 600) : '')); } };
  // Fiche enregistrée : « Supprimer » sur la même ligne et à la même hauteur que le bouton « Enregistrer »
  const deleteAligned = async () => page.evaluate(() => {
    const del = document.querySelector('.cr-delete-btn');
    const row = del && del.parentElement;
    const save = row && Array.prototype.filter.call(row.querySelectorAll('button.btn'), (b) => !b.classList.contains('btn-light') && !b.classList.contains('cr-delete-btn'))[0];
    if (!del || !save) { return false; }
    const a = del.getBoundingClientRect();
    const b = save.getBoundingClientRect();
    return Math.abs(a.top - b.top) < 2 && Math.abs(a.height - b.height) < 2 && a.left < b.left;
  });

  await page.goto(BASE + '/admin');
  check('redirection vers la connexion', page.url().includes('/admin/login'));
  await page.fill('input[name=token]', 'mauvais-jeton');
  await page.click('button.btn');
  check('jeton invalide refusé', (await page.textContent('body')).includes('Jeton invalide'));
  await page.fill('input[name=token]', TOKEN);
  await page.click('button.btn');
  check('connexion', page.url().endsWith('/admin'));
  await page.screenshot({ path: OUT + '/01-dashboard-sombre.png', fullPage: true });

  const pages = ['/admin/sources', '/admin/sources/edit?id=1', '/admin/sources/test?id=1', '/admin/imports', '/admin/imports/view?id=1',
    '/admin/synonyms', '/admin/custom-results', '/admin/custom-results/edit', '/admin/page-rules', '/admin/page-rules/edit', '/admin/banners', '/admin/banners/edit', '/admin/popins', '/admin/popins/edit', '/admin/site-banners', '/admin/site-banners/edit', '/admin/site-banner-slots', '/admin/security/alerts', '/admin/imports/compare', '/admin/imports/find?q=C4-PREDATOR-40-41', '/admin/carousels', '/admin/carousels/edit', '/admin/labels', '/admin/labels/edit', '/admin/redirects', '/admin/redirects/edit', '/admin/preview?q=palme', '/admin/preview?q=palme&brand[]=C4&show_disabled=1', '/admin/disabled', '/admin/business-score', '/admin/boost-rules', '/admin/monitor', '/admin/stats', '/admin/audience', '/admin/audience?days=365', '/admin/logs', '/admin/logs?zero=1&nofilter=1&days=30', '/admin/bots', '/admin/security/ips', '/admin/security/widget', '/admin/security/access', '/admin/security/journal', '/admin/security/journal?days=30&reason=user_agent',
    '/admin/keys', '/admin/variables', '/admin/integration', '/admin/integration?tab=filters', '/admin/integration?tab=sorts', '/admin/settings', '/admin/search-engine'];
  for (const p of pages) {
    const resp = await page.goto(BASE + p);
    const txt = await page.textContent('body');
    check('page ' + p, resp.status() === 200 && !/Fatal error|Warning:|Notice:|Deprecated:/.test(txt));
    // Interrupteurs bien formés (case + piste dans le même libellé, aucun « > » parasite)
    const badToggles = await page.$$eval('label.toggle', (ls) => ls.filter((l) => !l.querySelector('input[role=switch]') || !l.querySelector('.toggle-track') || /^\s*>/.test(l.textContent)).length);
    if (badToggles > 0) { check('interrupteurs bien formés sur ' + p, false); }
  }
  // Bouton « Enregistrer » toujours à droite de sa barre de boutons (fiches, réglages)
  const saveRight = [];
  for (const p of ['/admin/sources/edit?id=1', '/admin/relevance', '/admin/business-score', '/admin/sources/mapping?id=1', '/admin/audience', '/admin/push/settings', '/admin/campaigns/edit', '/admin/settings', '/admin/search-engine']) {
    await page.goto(BASE + p);
    const ok = await page.evaluate(() => {
      const b = Array.prototype.find.call(document.querySelectorAll('main button.btn, .main button.btn'), (x) => /^\s*Enregistrer/.test(x.textContent) && !x.classList.contains('btn-light') && x.offsetParent);
      if (!b) { return null; }
      const bar = b.parentElement.getBoundingClientRect();
      return bar.right - b.getBoundingClientRect().right < 40;
    });
    if (ok === false) { saveRight.push(p); }
  }
  check('formulaires : bouton « Enregistrer » à droite', saveRight.length === 0, saveRight.join(', '));
  // Aide (wiki) : menu sous Paramètres, nouvel onglet, rubriques, recherche, 404, raccourci /wiki
  await page.goto(BASE + '/admin');
  const helpLink = page.locator('nav.side a[href$="/admin/wiki"]').first();
  check('aide : lien « Aide » dans le menu, nouvel onglet', (await helpLink.textContent()).includes('Aide') && (await helpLink.getAttribute('target')) === '_blank');
  let wr = await page.goto(BASE + '/wiki/recommandations/carrousels/sources-tri-et-apprentissage');
  check('aide : /wiki redirige vers /admin/wiki', wr.status() === 200 && page.url().endsWith('/admin/wiki/recommandations/carrousels/sources-tri-et-apprentissage'));
  await page.waitForTimeout(400);
  check('aide : rubrique entière à la suite, page demandée affichée et surlignée à gauche, sommaire',
    (await page.textContent('.wk-content h1')).includes('Recommandations') && await page.locator('.wk-section').count() > 5
    && (await page.textContent('#p-recommandations-carrousels-sources-tri-et-apprentissage h2')).includes('Sources, tri et apprentissage')
    && (await page.textContent('.wk-nav a[aria-current=page]')).includes('Sources, tri et apprentissage')
    && await page.locator('.wk-toc ul:not([hidden]) a').count() > 2);
  await page.click('.wk-nav a[data-wk-section$="apercu-direct"]');
  await page.waitForFunction(() => location.pathname.endsWith('/recommandations/apercu-direct'), null, { timeout: 4000 });
  await page.waitForTimeout(700);
  check('aide : clic à gauche = défilement jusqu\'à la page, sans rechargement, page surlignée',
    (await page.textContent('.wk-nav a[aria-current=page]')).includes('Aperçu direct') && await page.locator('.wk-section').count() > 5);
  await page.evaluate(() => window.scrollTo(0, 0));
  // le défilement animé vers la page cliquée peut durer plus longtemps sur une longue rubrique : on attend qu'il se termine
  const wkTop = await page.waitForFunction(() => { const a = document.querySelector('.wk-nav a[aria-current=page]'); return a && a.textContent.includes('Recommandations'); },
    null, { timeout: 4000 }).then(() => true).catch(async () => { await page.evaluate(() => window.scrollTo(0, 0)); await page.waitForTimeout(600);
    return (await page.textContent('.wk-nav a[aria-current=page]')).includes('Recommandations'); });
  check('aide : en remontant, la page lue change à gauche', wkTop);
  await page.fill('[data-wk-search]', 'consentement');
  await page.locator('.wk-result >> nth=0').waitFor({ timeout: 3000 });
  check('aide : recherche (sans accents)', (await page.textContent('[data-wk-results]')).includes('Personnalisation et consentement'));
  await page.screenshot({ path: OUT + '/50-aide.png' });
  await page.keyboard.press('Enter');
  await page.waitForURL(/personnalisation-et-consentement$/, { timeout: 5000 });
  await page.waitForLoadState();
  check('aide : Entrée ouvre le premier résultat', page.url().endsWith('/carrousels/personnalisation-et-consentement'));
  await page.goto(BASE + '/admin/wiki/catalogue/mapping');
  // image chargée à l'approche (lazy) : la page Mapping est plus bas dans la rubrique Catalogue
  await page.locator('#p-catalogue-mapping .wk-img').first().scrollIntoViewIfNeeded();
  await page.waitForFunction(() => { const i = document.querySelector('#p-catalogue-mapping .wk-img'); return i && i.complete && i.naturalWidth > 0; }, null, { timeout: 5000 }).catch(() => {});
  check('aide : capture d\'écran chargée', await page.$eval('#p-catalogue-mapping .wk-img', (i) => i.complete && i.naturalWidth > 0));
  // (requêtes directes : une page 404 ouverte dans l'onglet compterait comme erreur de la console)
  wr = await page.request.get(BASE + '/admin/wiki/inexistante');
  check('aide : page inexistante = 404 avec rubriques', wr.status() === 404 && (await wr.text()).includes('data-wk-nav'));
  wr = await page.request.get(BASE + '/admin/wiki/images/..%2F..%2F.env');
  check('aide : image hors dossier refusée', wr.status() === 404);
  // Fiche carrousel : boutons d'action au-dessus de la liste de contrôle
  await page.goto(BASE + '/admin/carousels/edit');
  check('carrousel : boutons avant la liste de contrôle', await page.evaluate(() => {
    const f = document.querySelector('.cr-foot'); const l = document.querySelector('.ca-preview');
    return !!(f && l && (f.compareDocumentPosition(l) & Node.DOCUMENT_POSITION_FOLLOWING));
  }));

  await page.goto(BASE + '/admin/preview?q=palme');
  check('aperçu : interrupteurs de filtre lisibles', (await page.textContent('form.card')).includes('En stock') && !(await page.textContent('form.card')).includes('> En stock'));
  await page.screenshot({ path: OUT + '/02-apercu-interne.png', fullPage: false });
  check('aperçu : produit épinglé en 1er', (await page.textContent('table.table tbody tr:first-child')).includes('C4-PREDATOR'));

  // Thème clair + menu replié (mémorisés)
  const before = await page.getAttribute('html', 'data-theme');
  if (before === 'light') { await page.click('[data-toggle-theme]'); }
  check('thème sombre par défaut ou choisi', (await page.getAttribute('html', 'data-theme')) === 'dark');
  await page.click('[data-toggle-theme]');
  check('bascule thème clair', (await page.getAttribute('html', 'data-theme')) === 'light');
  await page.goto(BASE + '/admin/bots');
  check('thème mémorisé', (await page.getAttribute('html', 'data-theme')) === 'light');
  await page.screenshot({ path: OUT + '/03-robots-clair.png', fullPage: false });
  await page.click('[data-toggle-menu]');
  check('menu replié', await page.evaluate(() => document.documentElement.classList.contains('menu-collapsed')));
  await page.goto(BASE + '/admin/stats');
  check('menu replié mémorisé', await page.evaluate(() => document.documentElement.classList.contains('menu-collapsed')));
  await page.screenshot({ path: OUT + '/04-stats-clair-menu-replie.png', fullPage: false });
  await page.click('[data-toggle-menu]');
  await page.click('[data-toggle-theme]');

  // Action : ajout d'un groupe de synonymes (une ligne de mots séparés par des virgules)
  await page.goto(BASE + '/admin/synonyms');
  await page.fill('form[action$="/admin/synonyms/add"] input[name=words]', 'lunette, masque');
  await page.click('form[action$="/admin/synonyms/add"] button');
  check('ajout synonyme', (await page.textContent('#synonyms-table')).includes('lunette'));
  await page.fill('form[action$="/admin/synonyms/add"] input[name=words]', 'seulement-un-mot');
  await page.click('form[action$="/admin/synonyms/add"] button');
  check('synonymes : un seul mot refusé', (await page.textContent('body')).includes('au moins deux mots'));
  // Recherche dans le tableau (sans accents ni majuscules) puis modification dans la fenêtre
  const synRows = await page.locator('#synonyms-table tbody tr[data-search]').count();
  await page.fill('[data-table-search]', 'LUNETTÉ');
  const synVisible = await page.locator('#synonyms-table tbody tr[data-search]:visible').count();
  check('synonymes : recherche dans le tableau', synVisible === 1 && (synRows === 1 || synVisible < synRows)
    && (await page.textContent('[data-table-search-count]')).includes('1 / '));
  await page.fill('[data-table-search]', 'zzzz-introuvable');
  check('synonymes : message si aucun résultat', await page.isVisible('[data-table-search-empty]'));
  await page.fill('[data-table-search]', 'lunette');
  await page.click('#synonyms-table tr[data-search]:visible button[data-dialog-open="synonym-dialog"]');
  check('synonymes : fenêtre « Modifier » pré-remplie', (await page.inputValue('#synonym-dialog input[name=words]')) === 'lunette, masque'
    && !(await page.isChecked('#synonym-dialog input[name=one_way]')));
  await page.fill('#synonym-dialog input[name=words]', 'lunette, masque, masques');
  await page.check('#synonym-dialog input[name=one_way]', { force: true });
  await Promise.all([page.waitForNavigation(), page.click('#synonym-dialog .modal-foot button.btn:not(.btn-light)')]);
  const synRow = await page.textContent('#synonyms-table tr[data-search*="lunette"]');
  check('synonymes : modification enregistrée (sens unique)', synRow.includes('masques') && synRow.includes('→') && synRow.includes('Sens unique'));
  // Action : import manuel mis en file d'attente
  await page.goto(BASE + '/admin/sources');
  await page.click('tr:has-text("produits_fr") .kb-toggle');
  await page.waitForSelector('.kb-floating form[action$="/admin/sources/import"] button');
  await page.click('.kb-floating form[action$="/admin/sources/import"] button >> nth=0');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  check('import mis en file d\'attente', /mis en file|déjà en attente/.test(await page.textContent('body')));
  // Action : blocage manuel d'une IP (Sécurité › IP & plages bloquées)
  await page.goto(BASE + '/admin/security/ips');
  check('sécurité : menu', await page.locator('nav.side a[href$="/admin/security/ips"]').count() === 1
    && (await page.locator('a[href$="/admin/bots"]').first().textContent()).includes('Robots & limites'));
  await page.fill('#bloquer input[name=ip]', '203.0.113.50');
  await page.click('#bloquer button.btn');
  check('blocage manuel', (await page.textContent('body')).includes('203.0.113.x') && page.url().includes('/admin/security/ips'));
  // plage : saisie ramenée au début de la plage, listée avec sa taille, puis débloquée
  await page.fill('#bloquer input[name=ip]', '198.51.100.77/24');
  await page.fill('#bloquer input[name=reason]', 'Hébergeur de robots');
  await page.click('#bloquer button.btn');
  const rngTxt = await page.textContent('[data-ranges]');
  check('plage bloquée (ramenée au début, taille)', rngTxt.includes('198.51.100.0/24') && rngTxt.includes('256 adresses') && rngTxt.includes('Hébergeur de robots'), rngTxt);
  await page.screenshot({ path: OUT + '/securite-ip-plages.png', fullPage: true });
  await page.fill('#bloquer input[name=ip]', '198.51.100.0/99');
  await page.click('#bloquer button.btn');
  check('plage invalide refusée', (await page.textContent('body')).includes('Plage invalide'));
  await page.click('[data-ranges] form[action$="/admin/security/ranges/delete"] button');
  check('plage débloquée', (await page.textContent('[data-ranges]')).includes('Aucune plage bloquée'));
  // Robots & limites : réglages des limites sur la même page
  await page.goto(BASE + '/admin/bots');
  await page.click('#limites summary');
  await page.click('#limites label.toggle:has(input[name=block_bad_user_agents])');
  await page.click('#limites form.st .st-foot button.btn');
  await page.click('#limites summary');
  check('robots & limites : réglage enregistré sur la page', page.url().endsWith('/admin/bots') && (await page.isChecked('#limites input[name=block_bad_user_agents][type=checkbox]')) === false);
  await page.click('#limites label.toggle:has(input[name=block_bad_user_agents])');
  await page.click('#limites form.st .st-foot button.btn');
  await page.click('#limites summary');
  check('robots & limites : réglage rétabli', await page.isChecked('#limites input[name=block_bad_user_agents][type=checkbox]'));
  await page.screenshot({ path: OUT + '/securite-robots-limites.png', fullPage: false });
  // Accès à l'extranet : garde-fou (adresse actuelle absente => refus), puis liste vidée
  await page.goto(BASE + '/admin/security/access');
  const myIp = (await page.textContent('[data-my-ip]')).trim();
  await page.fill('textarea[name=admin_ip_allowlist]', '192.0.2.0/24 # siège');
  await page.click('form[action$="/admin/security/access"] button.btn');
  check('accès extranet : garde-fou', (await page.textContent('body')).includes('vous perdriez l\'accès'));
  await page.fill('textarea[name=admin_ip_allowlist]', '192.0.2.0/24 # siège\n' + myIp + ' # moi');
  await page.click('form[action$="/admin/security/access"] button.btn');
  check('accès extranet : liste enregistrée, page toujours ouverte', (await page.textContent('body')).includes('limité à 2 adresse') && (await page.textContent('.badge-ok')).includes('autorisée'));
  await page.screenshot({ path: OUT + '/securite-acces-extranet.png', fullPage: false });
  await page.fill('textarea[name=admin_ip_allowlist]', '');
  await page.click('form[action$="/admin/security/access"] button.btn');
  check('accès extranet : restriction supprimée', (await page.textContent('body')).includes('Restriction supprimée'));
  // Durée de connexion : réglages, puis « Déconnecter tous les navigateurs » (un autre navigateur est déconnecté, celui-ci reste connecté)
  await page.selectOption('select[name=admin_remember_days]', '1');
  await page.selectOption('select[name=admin_idle_hours]', '4');
  await Promise.all([page.waitForNavigation(), page.click('form[action$="/admin/security/sessions"] button.btn')]);
  const sessSaved = (await page.textContent('body')).includes('Connexion mémorisée 1 jour, déconnexion après 4 heures')
    && await page.inputValue('select[name=admin_remember_days]') === '1' && await page.inputValue('select[name=admin_idle_hours]') === '4';
  const other = await browser.newContext();
  const op = await other.newPage();
  await op.goto(BASE + '/admin/login');
  await op.fill('input[name=token]', TOKEN);
  await Promise.all([op.waitForNavigation(), op.click('button.btn')]);
  const otherIn = !op.url().includes('/admin/login');
  await page.click('form[action$="/admin/security/sessions/revoke"] button.btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  const revokedMsg = (await page.textContent('body')).includes('Tous les autres navigateurs sont déconnectés');
  await op.goto(BASE + '/admin/');
  const otherOut = op.url().includes('/admin/login');
  await page.goto(BASE + '/admin/security/access');
  const stillIn = page.url().endsWith('/admin/security/access') && (await page.textContent('body')).includes('connexion mémorisée jusqu');
  await other.close();
  check('accès extranet : durée de connexion enregistrée, « Déconnecter tous les navigateurs » (les autres déconnectés, celui-ci reste connecté)',
    sessSaved && otherIn && revokedMsg && otherOut && stillIn, JSON.stringify([sessSaved, otherIn, revokedMsg, otherOut, stillIn]));
  await page.selectOption('select[name=admin_remember_days]', '10');
  await page.selectOption('select[name=admin_idle_hours]', '2');
  await Promise.all([page.waitForNavigation(), page.click('form[action$="/admin/security/sessions"] button.btn')]);
  // Fiche d'une source : activation mise en avant, enregistrée tout de suite, conservée par « Enregistrer »
  await page.goto(BASE + '/admin/sources/edit?id=1');
  const srcOn = (await page.textContent('.src-status')).includes('Source active') && (await page.textContent('.src-status')).includes('Dernier import');
  await Promise.all([page.waitForNavigation(), page.click('.src-status .toggle')]);
  const srcOff = await page.locator('.src-status.is-off').count() === 1 && (await page.textContent('body')).includes('plus aucun import automatique');
  await Promise.all([page.waitForNavigation(), page.click('form.form .cr-foot button.btn:not(.btn-light):not(.btn-danger)')]);
  const srcStillOff = await page.locator('.src-status.is-off').count() === 1;
  await page.goto(BASE + '/admin/sources');
  const listOff = !(await page.isChecked('tr:has-text("produits_fr") .src-list-switch input[type=checkbox]'));
  await Promise.all([page.waitForNavigation(), page.click('tr:has-text("produits_fr") .src-list-switch .toggle')]);
  const listOn = await page.isChecked('tr:has-text("produits_fr") .src-list-switch input[type=checkbox]');
  check('source : activation en haut de la fiche et dans la liste (immédiate, gardée à l\'enregistrement)', srcOn && srcOff && srcStillOff && listOff && listOn,
    JSON.stringify([srcOn, srcOff, srcStillOff, listOff, listOn]));
  // Planification d'un flux
  await page.goto(BASE + '/admin/sources/edit?id=1');
  await page.selectOption('select[data-cron-preset="cron_delta"]', '*/15 6-23 * * *');
  check('planification : préréglage recopié', (await page.inputValue('#cron_delta')) === '*/15 6-23 * * *');
  await page.click('form.form .cr-foot button.btn:not(.btn-light):not(.btn-danger)');
  check('planification : enregistrée', (await page.inputValue('#cron_delta')) === '*/15 6-23 * * *' && (await page.textContent('body')).includes('Prochaines exécutions'));
  await page.screenshot({ path: OUT + '/05-source-planification.png', fullPage: true });
  await page.goto(BASE + '/admin/sources');
  check('planification : affichée dans la liste', (await page.textContent('table')).includes('Toutes les 15 min de 6 h à 23 h'));

  // Mapping visuel : détection, aller-retour d'enregistrement
  await page.goto(BASE + '/admin/sources/mapping?id=1');
  check('mapping visuel : champs détectés', (await page.$$('select[data-sample-select]')).length > 20);
  check('mapping visuel : SKU pré-rempli', (await page.inputValue('select[name="f[sku][path]"]')) === 'sku');
  check('mapping visuel : exemple affiché', (await page.textContent('.map-sample')).includes('ex.'));
  await page.screenshot({ path: OUT + '/09-mapping-visuel.png', fullPage: false });
  {
    // Attributs simples : un champ déjà choisi plus haut ou sur une autre ligne n'est plus sélectionnable
    const ex = await page.$$eval('select[data-map-extra][data-map-scope="f"]', (s) => s.map((x) => x.name));
    const skuOpt = await page.$eval(`select[name="${ex[0]}"] option[value="sku"]`, (o) => [o.disabled, o.textContent]);
    check('attributs simples : champ du mapping principal non sélectionnable', skuOpt[0] && skuOpt[1].includes('déjà sélectionné (« SKU'), skuOpt[1]);
    const empty = [];
    for (const n of ex) { if ((await page.inputValue(`select[name="${n}"]`)) === '') { empty.push(n); } }
    const free = await page.$eval(`select[name="${empty[0]}"]`, (s) => [...s.options].find((o) => o.value && !o.disabled).value);
    await page.selectOption(`select[name="${empty[0]}"]`, free);
    const other = await page.$eval(`select[name="${empty[1]}"] option[value="${free}"]`, (o) => [o.disabled, o.textContent]);
    check('attributs simples : champ d\'une autre ligne non sélectionnable', other[0] && other[1].includes('un autre attribut simple'), other[1]);
    await page.selectOption(`select[name="${empty[0]}"]`, '');
    check('attributs simples : champ libéré redevient sélectionnable', !(await page.$eval(`select[name="${empty[1]}"] option[value="${free}"]`, (o) => o.disabled)));
  }
  await page.selectOption('select[name="f[type][path]"]', '');
  await page.click('.sticky-actions button.btn');
  check('mapping visuel : enregistré', (await page.textContent('body')).includes('Mapping enregistré'));
  check('mapping visuel : « non mappé » conservé (pas de re-suggestion)', (await page.inputValue('select[name="f[type][path]"]')) === '');
  check('mapping visuel : interprétation du stock affichée', (await page.textContent('body')).includes('= oui'));
  await page.selectOption('select[name="f[type][path]"]', 'type');
  await page.click('.sticky-actions button.btn');
  check('mapping visuel : champ re-mappé', (await page.inputValue('select[name="f[type][path]"]')) === 'type');
  {
    // Exclure des produits de l'import : conditions enregistrées dans le mapping, puis retirées
    await page.click('[data-map-exclude] [data-ex-add]');
    await page.selectOption('[data-map-exclude] .br-cond select.br-field', 'brand');
    await page.click('[data-map-exclude] .ms-toggle');
    await page.locator('[data-map-exclude] .ms-list .ms-item', { hasText: 'C4' }).first().click();
    await page.click('[data-map-exclude] .ms-toggle'); // referme la liste (ouverte vers le haut, elle couvre le titre)
    await Promise.all([page.waitForLoadState('load'), page.click('.sticky-actions button.btn')]);
    // page rechargée après l'enregistrement : la condition réaffichée (et non celle du formulaire envoyé)
    await page.waitForSelector('[data-map-exclude] .br-cond', { timeout: 10000 }).catch(() => {});
    const exSaved = await page.locator('[data-map-exclude] .br-cond').count();
    const exText = await page.textContent('[data-map-exclude] .br-cond');
    const exJson = await page.getAttribute('[data-map-exclude]', 'data-exclude');
    check('mapping visuel : règle d\'exclusion enregistrée', exSaved === 1 && exText.includes('C4') && exJson.includes('"field":"brand"'), JSON.stringify([exSaved, exJson]));
    await page.goto(BASE + '/admin/sources/test?id=1');
    check('test du mapping : produit exclu signalé', (await page.textContent('body')).includes('Exclu par la règle d\'exclusion') || !(await page.textContent('body')).includes('"brand": "C4"'));
    await page.goto(BASE + '/admin/sources/mapping?id=1');
    await page.click('[data-map-exclude] .br-cond [aria-label="Retirer la condition"]');
    await page.click('.sticky-actions button.btn');
    check('mapping visuel : règle d\'exclusion retirée', (await page.locator('[data-map-exclude] .br-cond').count()) === 0
      && !(await page.getAttribute('[data-map-exclude]', 'data-exclude')).includes('brand'));
  }
  {
    // Ne pas considérer en rupture : règle « n'est pas » enregistrée dans le mapping (même éditeur), puis retirée
    await page.click('[data-map-keep] [data-ex-add]');
    await page.selectOption('[data-map-keep] .br-cond select.br-field', 'brand');
    await page.selectOption('[data-map-keep] .br-cond .br-op', 'not_is');
    await page.click('[data-map-keep] .ms-toggle');
    await page.locator('[data-map-keep] .ms-list .ms-item', { hasText: 'C4' }).first().click();
    await page.click('[data-map-keep] .ms-toggle');
    await Promise.all([page.waitForLoadState('load'), page.click('.sticky-actions button.btn')]);
    await page.waitForSelector('[data-map-keep] .br-cond', { timeout: 10000 }).catch(() => {});
    const ksJson = await page.getAttribute('[data-map-keep]', 'data-exclude');
    const ksOp = await page.inputValue('[data-map-keep] .br-cond .br-op').catch(() => '');
    check('mapping visuel : règle « ne pas considérer en rupture » enregistrée (n\'est pas)', ksJson.includes('"field":"brand"') && ksJson.includes('"not":true') && ksOp === 'not_is'
      && (await page.locator('[data-map-exclude] .br-cond').count()) === 0, ksJson);
    await page.click('[data-map-keep] .br-cond [aria-label="Retirer la condition"]');
    await page.click('.sticky-actions button.btn');
    check('mapping visuel : règle « ne pas considérer en rupture » retirée', !(await page.getAttribute('[data-map-keep]', 'data-exclude')).includes('brand'));
  }
  check('mapping visuel : même fichier = pas d\'alerte de structure', await page.locator('[data-map-changes]').count() === 0);

  // Changement de fichier : nouvelle adresse => structure comparée à celle du mapping enregistré
  await page.goto(BASE + '/admin/sources/edit?id=1');
  const srcUrl = await page.inputValue('input[name=url]');
  await page.fill('input[name=url]', 'samples/products_fr_flat.xml');
  await page.click('form.form .cr-foot button.btn:not(.btn-light):not(.btn-danger)');
  check('nouvelle adresse du flux : invitation à vérifier le mapping', (await page.textContent('body')).includes('Adresse du flux modifiée'));
  await page.goto(BASE + '/admin/sources/mapping?id=1');
  const chg = (await page.textContent('[data-map-changes]').catch(() => '')) || '';
  check('mapping visuel : changement de structure signalé (élément produit, champs disparus)', chg.includes('La structure du fichier a changé') && chg.includes('<product>') && chg.includes('<item>') && chg.includes('introuvable'), chg.slice(0, 300));
  check('mapping visuel : lignes des champs disparus signalées', await page.locator('tr.map-changed .map-lost').count() > 0);
  await page.locator('[data-map-changes]').scrollIntoViewIfNeeded();
  await page.screenshot({ path: OUT + '/09b-mapping-structure-changee.png', fullPage: false });
  await page.goto(BASE + '/admin/sources/edit?id=1');
  await page.fill('input[name=url]', srcUrl);
  await page.click('form.form .cr-foot button.btn:not(.btn-light):not(.btn-danger)');
  await page.goto(BASE + '/admin/sources/mapping?id=1');
  check('ancienne adresse remise : plus d\'alerte', await page.locator('[data-map-changes]').count() === 0);

  // Paramètres : interrupteurs marche/arrêt
  await page.goto(BASE + '/admin/settings');
  // Paramètres : journaux, import, livraison offerte (l'anti-robots est dans Sécurité › Robots & limites, la recherche dans Moteur de recherche)
  check('paramètres : réglages généraux seulement', (await page.$$('.toggle input[role=switch]')).length === 1 && await page.locator('input[name=widget_enter_action]').count() === 0
    && await page.locator('input[name=rate_per_minute]').count() === 0 && await page.locator('input[name=free_shipping_threshold]').count() === 1);
  check('menu : « Moteur de recherche » dans Paramètres', await page.locator('.side a[href$="/admin/search-engine"]').count() === 1);
  await page.goto(BASE + '/admin/search-engine');
  // Moteur de recherche : champ vide, touche Entrée, autocomplétion d'origine, photo au survol, résultats
  check('moteur de recherche : page, titre et interrupteurs', (await page.textContent('h1')).trim() === 'Moteur de recherche' && (await page.$$('.toggle input[role=switch]')).length === 2 && await page.locator('input[name=widget_enter_action]').count() === 3
    && await page.locator('input[name=widget_focus_count]').count() === 1 && await page.locator('input[name=posts_limit]').count() === 1);
  await page.click('label.toggle:has(input[name=widget_hover_image])');
  await page.click('form.st .st-foot button.btn');
  check('interrupteur : désactivé et enregistré', (await page.isChecked('input[name=widget_hover_image][type=checkbox]')) === false);
  await page.screenshot({ path: OUT + '/14-parametres-interrupteurs.png', fullPage: false });
  await page.click('label.toggle:has(input[name=widget_hover_image])');
  await page.click('form.st .st-foot button.btn');
  check('interrupteur : réactivé', await page.isChecked('input[name=widget_hover_image][type=checkbox]'));

  // Optimisations › Pertinence de la recherche, puis Score métier (deux pages, chacune n'enregistre que ses réglages)
  await page.goto(BASE + '/admin/relevance');
  check('pertinence : page affichée', (await page.textContent('body')).includes('Comment un produit est classé') && await page.locator('input[name=w_margin]').count() === 0
    && await page.locator('.explain li.is-focus').count() === 4);
  await page.fill('input[name="fields[brand][pos]"]', '1');
  await page.fill('input[name="fields[name][pos]"]', '2');
  await page.click('.sticky-actions button.btn:not(.btn-light)');
  const relTxt = await page.textContent('body');
  check('pertinence : appliquée au moteur', relTxt.includes('appliqués à') && !relTxt.includes('prochain recalcul des scores'));
  check('pertinence : nouvel ordre enregistré', (await page.inputValue('input[name="fields[brand][pos]"]')) === '1');
  await page.goto(BASE + '/admin/business-score');
  check('score métier : page à part (menu), sans les champs de recherche', await page.locator('input[name="fields[brand][pos]"]').count() === 0
    && await page.locator('nav.side a[href$="/admin/business-score"]').count() === 1 && await page.locator('.explain li.is-focus').count() === 2);
  await page.check('input[name=biz_importance][value=medium]');
  await page.fill('input[name=w_margin]', '35');
  await page.click('.sticky-actions button.btn:not(.btn-light)');
  const bizTxt = await page.textContent('body');
  check('pertinence : avertissement poids (recalcul requis)', bizTxt.includes('prochain recalcul des scores') && page.url().endsWith('/admin/business-score'));
  await page.screenshot({ path: OUT + '/13b-score-metier.png', fullPage: false });
  await page.goto(BASE + '/admin/relevance');
  await page.screenshot({ path: OUT + '/13-pertinence.png', fullPage: false });
  await page.locator('.card.rel-opts').scrollIntoViewIfNeeded();
  await page.locator('.card.rel-opts').screenshot({ path: OUT + '/13c-pertinence-reglages.png' });
  check('pertinence : réglages en lignes (titre à gauche, champ à droite)', await page.locator('.card.rel-opts .rel-opt').count() === 3
    && await page.evaluate(() => { const r = document.querySelector('.card.rel-opts .rel-opt'); return r.getBoundingClientRect().height < 110; }));
  // Journal des recherches : filtres sur deux lignes, navigateur résumé.
  // Recherches faites ici (une avec résultats, une sans) : le journal ne dépend pas de ce qu'ont laissé les tests serveur.
  {
    const k = fs.readFileSync('tests/_tmp/key', 'utf8').trim();
    for (const q of ['palme', 'zzqx introuvable e2e']) {
      await page.request.get(BASE + '/api/v1/search?key=' + encodeURIComponent(k) + '&lang=fr&q=' + encodeURIComponent(q) + '&sid=e2ejournal' + String(q.length).padStart(6, '0'),
        { headers: { Origin: BASE, 'User-Agent': 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36' } });
    }
  }
  await page.waitForTimeout(800); // journal écrit après l'envoi de la réponse
  await page.goto(BASE + '/admin/logs?days=30');
  await page.screenshot({ path: OUT + '/journal-recherches.png', fullPage: false });
  check('journal : navigateur résumé, user-agent complet en infobulle, lignes compactes', (await page.locator('.lg-table tbody td.lg-ua').count()) > 0
    && await page.evaluate(() => [...document.querySelectorAll('.lg-table tbody tr')].every((tr) => tr.getBoundingClientRect().height < 70)
      && [...document.querySelectorAll('.lg-ua')].every((td) => td.textContent.length < 40 && td.title.length >= td.textContent.length)));
  await page.goto(BASE + '/admin/relevance');
  // glisser-déposer : la dernière ligne amenée en tête, rangs renumérotés (non enregistré)
  const rankRows = page.locator('[data-rank-list] tr[data-rank-row]');
  const lastField = await rankRows.last().locator('code').textContent();
  const nRank = await rankRows.count();
  await rankRows.nth(nRank - 1).scrollIntoViewIfNeeded();
  const rankHandle = await rankRows.nth(nRank - 1).locator('.ly-handle').boundingBox();
  const rankTarget = await rankRows.nth(nRank - 4).boundingBox();
  await page.mouse.move(rankHandle.x + rankHandle.width / 2, rankHandle.y + rankHandle.height / 2);
  await page.mouse.down();
  for (let i = 1; i <= 12; i++) { await page.mouse.move(rankHandle.x + 5, rankHandle.y + (rankTarget.y + 3 - rankHandle.y) * i / 12); }
  await page.mouse.up();
  const movedTo = await rankRows.nth(nRank - 4).locator('code').textContent();
  const ranks = await page.locator('[data-rank-list] input.rank').evaluateAll((i) => i.map((x) => x.value).join(','));
  check('pertinence : glisser-déposer des champs, rangs renumérotés', movedTo === lastField && ranks === Array.from({ length: nRank }, (_, i) => i + 1).join(','), JSON.stringify([lastField, movedTo, ranks]));
  await page.reload();
  await page.fill('input[name="fields[brand][pos]"]', '2');
  await page.fill('input[name="fields[name][pos]"]', '1');
  await page.click('.sticky-actions button.btn:not(.btn-light)');
  await page.goto(BASE + '/admin/business-score');
  const marginKept = await page.inputValue('input[name=w_margin]');
  check('score métier : poids gardés quand on enregistre la pertinence', marginKept === '35', marginKept);
  await page.check('input[name=biz_importance][value=low]');
  await page.fill('input[name=w_margin]', '20');
  await page.click('.sticky-actions button.btn:not(.btn-light)');
  await page.goto(BASE + '/admin/sources/test?id=1');
  check('mapping visuel : test du résultat sans rejet', !(await page.textContent('body')).includes('Rejeté'));

  // Statistiques : ajout d'un synonyme depuis une requête sans résultat exact
  await page.goto(BASE + '/admin/stats');
  const synBtns = await page.locator('.zero-table [data-dialog-open=zt-syn]').count();
  check('stats : bouton « + Synonyme » sur les requêtes sans résultat, une ligne compacte', synBtns > 0
    && await page.evaluate(() => [...document.querySelectorAll('.zero-table tbody tr')].every((tr) => tr.getBoundingClientRect().height < 90)));
  if (synBtns) {
    const synQ = (await page.getAttribute('.zero-table [data-dialog-open=zt-syn] >> nth=0', 'data-fill-term'));
    await page.click('.zero-table [data-dialog-open=zt-syn] >> nth=0');
    await page.waitForSelector('#zt-syn[open]');
    check('stats : fenêtre synonyme avec la recherche du visiteur', await page.inputValue('#zt-syn input[name=term]') === synQ);
    await page.screenshot({ path: OUT + '/stats-synonyme.png', fullPage: false });
    await page.fill('#zt-syn input[name=synonyms]', 'palme');
    await Promise.all([page.waitForNavigation(), page.click('#zt-syn .modal-foot button.btn:not(.btn-light)')]);
    check('stats : synonyme ajouté et retour sur les statistiques', page.url().includes('/admin/stats') && (await page.textContent('body')).includes('synonymes envoyée'));
  }
  check('stats : produits cliqués', (await page.textContent('body')).includes('Produits les plus cliqués'));
  await page.screenshot({ path: OUT + '/15-stats.png', fullPage: false });

  // Aperçu : boost permanent et épinglage sans quitter la page
  await page.goto(BASE + '/admin/preview?q=masque');
  const firstSku = (await page.textContent('table.table tbody tr:nth-child(3) code')).trim();
  await Promise.all([page.waitForNavigation(), page.selectOption('table.table tbody tr:nth-child(3) select[name=boost]', '5')]);
  check('aperçu : boost en ligne, retour sur la même recherche', page.url().includes('/admin/preview') && page.url().includes('q=masque') && (await page.textContent('body')).includes('Boost ×5 enregistré'));
  check('aperçu : produit boosté remonté', (await page.textContent('table.table tbody tr:first-child code')).trim() === firstSku || (await page.textContent('table.table tbody tr:nth-child(2) code')).trim() === firstSku);
  await Promise.all([page.waitForNavigation(), page.selectOption('table.table tbody tr:has(code:text-is("' + firstSku + '")) select[name=boost]', '1')]);
  check('aperçu : boost retiré', /Boost de .* retiré/.test(await page.textContent('body')));
  await Promise.all([page.waitForNavigation(), page.click('table.table tbody tr:nth-child(4) button:has-text("Épingler")')]);
  check('aperçu : épinglage en ligne', page.url().includes('q=masque') && (await page.textContent('table.table tbody tr:first-child')).includes('retirer'));
  await page.screenshot({ path: OUT + '/19-apercu-boost-epingle.png', fullPage: false });
  await Promise.all([page.waitForNavigation(), page.click('table.table tbody button:has-text("retirer") >> nth=0')]);

  // Règles de boost : création dans la fenêtre
  await page.goto(BASE + '/admin/boost-rules');
  await page.click('button[data-br-open]:not([data-rule])');
  await page.fill('[data-f=name]', 'Test e2e');
  await page.fill('[data-f=boost]', '2');
  await page.selectOption('.br-cond select.br-field', 'brand');
  await page.click('.ms-toggle');
  await page.locator('.ms-list .ms-item').first().click();
  await page.locator('.ms-list .ms-item').nth(1).click();
  const nChips = await page.locator('.ms-toggle .chip').count();
  await page.click('.ms-toggle .chip .chip-x');
  check('conditions : la croix d\'un tag retire la valeur', nChips === 2 && (await page.locator('.ms-toggle .chip').count()) === 1
    && !(await page.locator('.ms-list .ms-item input:checked').nth(1).count()));
  await page.click('[data-f=name]'); // clic hors de la liste : elle se ferme
  await page.click('[data-add-cond]');
  await page.locator('.br-cond select.br-field').nth(1).selectOption('name');
  const nameOps = await page.locator('.br-cond').nth(1).locator('select.br-op option').evaluateAll((o) => o.map((x) => x.value));
  check('conditions : « Nom du produit » en comparaison de texte seule', nameOps[0] === 'contains' && !nameOps.includes('is'));
  const nameText = page.locator('.br-cond').nth(1).locator('input.br-text');
  await nameText.fill('batterie');
  await nameText.press('Enter');
  await nameText.fill('station');
  await nameText.press('Enter');
  await nameText.fill('a');
  await nameText.press('Enter');
  await page.locator('.br-cond').nth(1).locator('.tag-input .chip').nth(1).locator('.chip-x').click();
  check('conditions : plusieurs textes en tags, retrait par la croix', (await page.locator('.br-cond').nth(1).locator('.tag-input .chip').allTextContents()).map((t) => t.replace('✕', '').trim()).join('|') === 'batterie|a');
  // Pages du site : adresse de la page du visiteur
  const pgHidden = await page.locator('[data-pages-box]').isHidden();
  await page.click('.br-section:has([data-f=pages_enabled]) .toggle-track');
  await page.fill('[data-pages] .pr-url-text', '/alimentation');
  await Promise.all([page.waitForNavigation(), page.click('.modal-foot button.btn:not(.btn-light)')]);
  check('règles de boost : règle enregistrée', (await page.textContent('body')).includes('Règle « Test e2e » enregistrée') && (await page.textContent('table')).includes('×2'));
  check('règles de boost : pages du site (masqué par défaut, affiché dans la liste, rouvert dans la fenêtre)', pgHidden
    && (await page.textContent('table')).includes('Pages : contient « /alimentation »'), await page.textContent('table'));
  await page.click('button[data-br-open][data-rule]');
  check('règles de boost : pages du site rechargées', (await page.isChecked('[data-f=pages_enabled]')) && (await page.inputValue('[data-pages] .pr-url-text')) === '/alimentation');
  await page.locator('.br-section:has([data-f=pages_enabled])').screenshot({ path: OUT + '/boost-pages-du-site.png' });
  await page.click('.modal-foot button.btn-light');
  await page.screenshot({ path: OUT + '/16-boosts.png', fullPage: false });
  // Copie des règles cochées vers un autre projet : ajout (désactivée), puis remplacement
  const brCopyOff = await page.isDisabled('[data-br-copy]');
  const brCopy = async (mode) => {
    await page.check('[data-br-all]');
    await page.click('[data-br-copy]');
    await page.waitForSelector('#br-copy-dialog[open]');
    await page.selectOption('#br-copy-dialog select[name=project]', { label: 'Projet Test' });
    await page.check('#br-copy-dialog input[name=on_conflict][value=' + mode + ']');
    await Promise.all([page.waitForNavigation(), page.click('#br-copy-dialog .modal-foot button.btn:not(.btn-light)')]);
    return (await page.textContent('body')).replace(/\s+/g, ' ');
  };
  const brAdd = await brCopy('copy');
  const brRep = await brCopy('replace');
  check('règles de boost : sélection copiée vers un autre projet (ajoutée désactivée), puis remplacée',
    brCopyOff && brAdd.includes('1 règle(s) ajoutée(s) au projet « Projet Test », désactivée(s) : « Test e2e »')
    && brRep.includes('1 règle(s) remplacée(s) dans « Projet Test »') && !brRep.includes('ajoutée(s)'), brAdd.slice(0, 300) + ' | ' + brRep.slice(0, 300));
  await page.screenshot({ path: OUT + '/16-boosts-copie.png', fullPage: false });
  await page.click('form[action$="/admin/boost-rules/delete"] button, .cr-delete-btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  // Règle sur un SKU : nom du produit sous le SKU, fiche complète au clic ; SKU inconnu signalé
  const brCsrf = await page.getAttribute('input[name=_csrf]', 'value');
  await page.request.post(BASE + '/admin/boost-rules/product', { form: { _csrf: brCsrf, sku: 'SEAC-X-VISION', boost: '1.5' } });
  await page.goto(BASE + '/admin/boost-rules');
  const brProd = page.locator('.br-prods .br-prod').first();
  const brProdText = (await brProd.textContent()) || '';
  await brProd.click();
  const brDlg = page.locator('dialog[open]');
  await brDlg.waitFor({ timeout: 5000 });
  const brDlgText = await brDlg.textContent();
  await page.screenshot({ path: OUT + '/16-boosts-fiche-produit.png', fullPage: false });
  await brDlg.locator('[data-dialog-close]').click();
  check('règles de boost : produit nommé sous le SKU, fiche au clic (prix, stock, attributs ; sans « pourquoi trouvé »)',
    brProdText.includes('SEAC-X-VISION') && brProdText.length > 20 && brDlgText.includes('SEAC-X-VISION') && brDlgText.includes('Prix')
    && brDlgText.includes('Attributs') && !brDlgText.includes('Pourquoi ce produit'), brProdText + ' | ' + brDlgText.slice(0, 200));
  await page.request.post(BASE + '/admin/boost-rules/product', { form: { _csrf: brCsrf, sku: 'SEAC-X-VISION', boost: '1' } });

  // Cache : visibilité et purge
  await page.goto(BASE + '/admin/cache');
  check('cache : page affichée', (await page.textContent('body')).includes('Résultats en cache'));
  await page.screenshot({ path: OUT + '/10-cache.png', fullPage: false });
  await page.click('form[action$="/admin/cache/purge"] button.btn >> nth=0');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  check('cache : purge', (await page.textContent('body')).includes('supprimée(s)'));

  // Données enregistrées : volume, place en base, purge
  await page.goto(BASE + '/admin/data');
  const dataText = await page.textContent('body');
  check('données enregistrées : page affichée (volume, place, conservation)', dataText.includes('Journal des recherches') && dataText.includes('Place en base')
    && (await page.locator('.data-table tbody tr').count()) >= 10);
  await page.screenshot({ path: OUT + '/10-donnees.png', fullPage: false });
  await page.selectOption('tr[data-cat=searches] select[name=days]', '365');
  await page.click('tr[data-cat=searches] .dt-purge button');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  check('données enregistrées : purge', (await page.textContent('body')).includes('ligne(s) supprimée(s)'));

  // Import manuel suivi en direct (le worker est lancé par le script de test)
  await page.goto(BASE + '/admin/sources/edit?id=1');
  await page.click('.src-actions form[action$="/admin/sources/import"] button');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  check('import : page de suivi ouverte', page.url().includes('/admin/imports/view'));
  check('import : barre de progression', (await page.$$('.prog-big .prog-bar')).length === 1);
  await page.screenshot({ path: OUT + '/11-import-en-attente.png', fullPage: false });
  if (process.env.E2E_WORKER === '1') {
    await page.waitForFunction(() => /Terminé/.test(document.querySelector('.prog-big [data-f="label"]').textContent), null, { timeout: 60000 });
    await page.waitForSelector('.imp-kpis .badge-ok', { timeout: 15000 });
    check('import : terminé et page actualisée', (await page.textContent('.prog-big')).includes('100') && (await page.textContent('.imp-kpis')).includes('Réussi'));
    await page.screenshot({ path: OUT + '/12-import-termine.png', fullPage: false });
  }

  // Projets : sélecteur, isolation dans l'extranet, copie avec résumé, restauration
  await page.goto(BASE + '/admin/projects');
  check('projets : liste', (await page.$$eval('input.name-input', (i) => i.map((x) => x.value))).includes('Projet Test'));
  await page.screenshot({ path: OUT + '/20-projets.png', fullPage: false });
  await Promise.all([page.waitForNavigation(), page.selectOption('.project-switch select', { label: 'Projet Test' })]);
  check('projets : sélecteur → projet Test actif', (await page.textContent('.project-chip')).includes('Projet Test'));
  // Session perdue (navigateur fermé, session expirée) : reconnexion par « rester connecté » sur le projet choisi, pas sur Production
  const ctxCookies = await page.context().cookies();
  await page.context().clearCookies();
  await page.context().addCookies(ctxCookies.filter((c) => c.name !== 'DFADMIN'));
  await page.goto(BASE + '/admin/redirects');
  check('projets : après perte de la session, le projet choisi est gardé', (await page.textContent('.project-chip')).includes('Projet Test'), await page.textContent('.project-chip'));
  // Page ouverte sur Test, projet changé ailleurs (autre onglet) : l'enregistrement est refusé, rien n'est modifié en Production
  await page.goto(BASE + '/admin/settings');
  const tab2 = await page.context().newPage();
  await tab2.goto(BASE + '/admin/projects');
  await Promise.all([tab2.waitForNavigation(), tab2.selectOption('.project-switch select', { label: 'Production' })]);
  await tab2.close();
  await Promise.all([page.waitForNavigation(), page.click('.st-foot button.btn')]);
  const staleMsg = await page.textContent('body');
  check('projets : formulaire d\'un autre projet refusé (rien enregistré)', staleMsg.includes('Rien n\'a été enregistré') && staleMsg.includes('Projet Test')
    && (await page.textContent('.project-chip')).includes('Production'), staleMsg.slice(0, 300));
  await page.screenshot({ path: OUT + '/projets-garde-fou.png', fullPage: false });
  await Promise.all([page.waitForNavigation(), page.selectOption('.project-switch select', { label: 'Projet Test' })]);
  // Session expirée pendant que la page était ouverte : changer de projet fonctionne quand même (reconnexion « rester connecté »)
  const dropSession = async () => {
    const cks = await page.context().cookies();
    await page.context().clearCookies();
    await page.context().addCookies(cks.filter((c) => c.name !== 'DFADMIN'));
  };
  await page.goto(BASE + '/admin/settings');
  await dropSession();
  await Promise.all([page.waitForNavigation(), page.selectOption('.project-switch select', { label: 'Production' })]);
  const swBody = await page.textContent('body');
  check('session expirée : changement de projet appliqué (pas de « jeton expiré »)', !swBody.includes('Jeton de formulaire expiré') && (await page.textContent('.project-chip')).includes('Production'), swBody.slice(0, 200));
  // … et un autre formulaire : cookie « rester connecté » encore valable → enregistré normalement, rien n'est perdu
  await page.goto(BASE + '/admin/settings');
  await dropSession();
  await Promise.all([page.waitForNavigation(), page.click('.st-foot button.btn')]);
  const exBody = await page.textContent('body');
  check('session expirée : formulaire enregistré grâce au cookie « rester connecté »', exBody.includes('Paramètres enregistrés') && page.url().includes('/admin/settings'), page.url() + ' ' + exBody.slice(0, 200));
  // plus aucun cookie de connexion : retour à la connexion avec un message, rien d'enregistré
  await page.goto(BASE + '/admin/settings');
  const allCk = await page.context().cookies();
  await page.context().clearCookies();
  await page.context().addCookies(allCk.filter((c) => c.name !== 'DFADMIN' && c.name !== 'DFADMIN_REMEMBER'));
  await Promise.all([page.waitForNavigation(), page.click('.st-foot button.btn')]);
  check('session et cookie expirés : retour à la connexion avec un message', page.url().includes('/admin/login') && (await page.textContent('body')).includes('Votre session a expiré'));
  await page.fill('input[name=token]', TOKEN);
  await Promise.all([page.waitForNavigation(), page.click('button.btn')]);
  await Promise.all([page.waitForNavigation(), page.selectOption('.project-switch select', { label: 'Projet Test' })]);
  await page.goto(BASE + '/admin/redirects');
  check('projets : redirection propre au projet Test', (await page.textContent('table')).includes('bonjour test'));
  await page.goto(BASE + '/admin/projects/copy');
  await page.selectOption('select[name=to]', { label: 'Production' });
  for (const sec of ['search', 'synonyms', 'rules', 'redirects', 'boost_rules', 'sources']) {
    await page.click('label.toggle:has(input[value=' + sec + '])');
  }
  await Promise.all([page.waitForNavigation(), page.click('form.card button.btn')]);
  check('copie : résumé des changements', (await page.textContent('body')).includes('Changements dans « Production »'));
  await page.screenshot({ path: OUT + '/21-copie-resume.png', fullPage: false });
  await page.click('form.actions button.btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  check('copie : appliquée avec sauvegarde', (await page.textContent('body')).includes('Sauvegarde #'));
  check('copie : bascule sur le projet cible', (await page.textContent('.project-chip')).includes('Production'));
  await page.click('form[action$="/admin/projects/restore"] button >> nth=0');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  check('sauvegarde : restaurée', (await page.textContent('body')).includes('Sauvegarde restaurée'));
  await page.goto(BASE + '/admin/redirects');
  check('projets : Production sans la redirection de Test', (await page.textContent('table')).includes('cgv#retours') && !(await page.textContent('table')).includes('bonjour test'));

  // Paramètres : les réglages communs à tous les projets sont signalés (ici : conservation des journaux)
  await page.goto(BASE + '/admin/settings');
  check('paramètres : « Tous les projets » sur la conservation des journaux et des fichiers d\'import seulement',
    await page.locator('.st-row:has(#st-log_retention_days) .st-global').count() === 1 && await page.locator('.st-row:has(#st-import_archive_days) .st-global').count() === 1
    && await page.locator('.st-global').count() === 2);
  await page.locator('.st-row:has(#st-log_retention_days)').screenshot({ path: OUT + '/parametres-tous-projets.png' });
  await page.goto(BASE + '/admin/bots');
  check('robots & limites : pas de marque par ligne (tout est commun)', await page.locator('.st-global').count() === 0);

  // Projets › Importer une configuration : fenêtre arborescente, copier, importer à chaque niveau (dans le projet Test)
  await Promise.all([page.waitForNavigation(), page.selectOption('.project-switch select', { label: 'Projet Test' })]);
  await page.goto(BASE + '/admin/projects');
  const ciCurUrl = await page.getAttribute('#ci-dialog', 'data-current-url');
  const ciGet = () => page.evaluate(async (u) => (await fetch(u, { headers: { Accept: 'application/json' } })).json(), ciCurUrl);
  const ciFile = JSON.parse(JSON.stringify(await ciGet()));
  ciFile.boost_rules = (ciFile.boost_rules || []).concat([
    { lang: 'fr', name: 'E2E import élément', active: 1, boost: '3', terms: '["palme"]', pages: 'all', match_all: 1, conditions: '[]' },
    { lang: 'fr', name: 'E2E import rubrique', active: 1, boost: '4', terms: '["masque"]', pages: 'all', match_all: 1, conditions: '[]' }]);
  ciFile.relevance = Object.assign({}, ciFile.relevance, { min_relevance: '0.42' });
  await page.context().grantPermissions(['clipboard-read', 'clipboard-write'], { origin: new URL(BASE).origin });
  await page.setInputFiles('[data-ci-file]', { name: 'config-test.json', mimeType: 'application/json', buffer: Buffer.from(JSON.stringify(ciFile)) });
  await page.waitForSelector('#ci-dialog[open] li.ci-section');
  check('import config : fenêtre ouverte, rubriques du fichier', await page.locator('#ci-dialog li.ci-section').count() >= 10
    && (await page.textContent('[data-ci-file-info]')).includes('config-test.json'));
  const ciRow = (cls, text) => page.locator('#ci-dialog li.' + cls + ' > .ci-row', { hasText: text });
  await ciRow('ci-section', 'Règles de boost').locator('.ci-tog').click();
  const itemRow = ciRow('ci-item', 'E2E import élément');
  check('import config : élément absent du projet signalé « nouveau »', (await itemRow.locator('.ci-badge').textContent()) === 'nouveau');
  await page.screenshot({ path: OUT + '/projets-import.png', fullPage: false });
  await itemRow.locator('.ci-copy').click();
  const ciClip = await page.evaluate(() => navigator.clipboard.readText());
  check('import config : copier un élément (JSON)', (JSON.parse(ciClip).name || '') === 'E2E import élément', ciClip.slice(0, 200));
  // niveau élément : bouton « Importer ceci »
  await itemRow.locator('.ci-import').click();
  await page.waitForSelector('#ci-dialog:not(.is-busy) [data-ci-results]:not([hidden])');
  await page.waitForTimeout(300);
  const ciRes1 = await page.textContent('[data-ci-results]');
  check('import config : élément importé, statut mis à jour', ciRes1.includes('1 ajouté') && ciRes1.includes('sauvegarde')
    && (await itemRow.locator('.ci-badge').textContent()) === 'identique', ciRes1);
  // niveau valeur : réglage coché puis « Importer la sélection » ; valeur du fichier et valeur actuelle affichées
  await ciRow('ci-section', 'Pertinence').locator('.ci-tog').click();
  const leafRow = ciRow('ci-leaf', 'min_relevance');
  await leafRow.locator('.ci-label').click();
  check('import config : valeur du fichier affichée', (await page.locator('#ci-dialog li.ci-leaf.is-open .ci-value pre').first().textContent()).includes('0.42'));
  await leafRow.locator('input[type=checkbox]').check();
  check('import config : sélection comptée', (await page.textContent('[data-ci-count]')).includes('1 valeur') && await page.isEnabled('[data-ci-import-selection]'));
  await page.click('[data-ci-import-selection]');
  await page.waitForFunction(() => /réglage\(s\) importé/.test(document.querySelector('[data-ci-results]').textContent));
  check('import config : valeur seule importée', (await page.textContent('[data-ci-results]')).includes('Pertinence') && !(await page.isEnabled('[data-ci-import-selection]')));
  // recherche dans le fichier
  await page.fill('[data-ci-search]', 'masque');
  await page.waitForSelector('#ci-dialog li.is-hit');
  check('import config : recherche dans les valeurs', await ciRow('ci-item', 'E2E import rubrique').isVisible() && !(await ciRow('ci-item', 'E2E import élément').isVisible()));
  await page.fill('[data-ci-search]', '');
  // niveau rubrique, copie exacte : confirmation demandée
  await page.uncheck('[data-ci-keep]');
  await ciRow('ci-section', 'Règles de boost').locator('.ci-import').click();
  await confirmModal();
  await page.waitForFunction(() => /Règles de boost : 1 ajouté/.test(document.querySelector('[data-ci-results]').textContent));
  check('import config : rubrique importée (copie exacte confirmée)', true);
  await page.check('[data-ci-keep]');
  await page.click('[data-ci-import-all]');
  await page.waitForFunction(() => /tout le fichier terminé/.test(document.querySelector('[data-ci-results]').textContent));
  check('import config : tout importer', (await page.textContent('[data-ci-results]')).includes('Synonymes'));
  await Promise.all([page.waitForNavigation(), page.click('#ci-dialog [data-dialog-close]')]);
  const ciAfter = await ciGet();
  check('import config : projet à jour après fermeture', ciAfter.relevance.min_relevance === '0.42'
    && ciAfter.boost_rules.filter((r) => /^E2E import/.test(r.name)).length === 2 && (await page.textContent('body')).includes('Avant import de'));
  await Promise.all([page.waitForNavigation(), page.selectOption('.project-switch select', { label: 'Production' })]);

  // Catalogues › Articles de blog : liste des articles importés (image, titre, catégories, date), recherche
  await page.goto(BASE + '/admin/posts');
  const pstRows = await page.locator('.pst-table tbody tr').count();
  await page.fill('input[name=q]', 'masque');
  await Promise.all([page.waitForNavigation(), page.click('.jr-filters button.btn')]);
  check('articles de blog : liste et recherche', pstRows > 0 && (await page.textContent('.pst-table')).length > 20 && page.url().includes('q=masque')
    && await page.locator('.pst-table tbody tr').count() >= 1, String(pstRows));
  await page.screenshot({ path: OUT + '/articles-de-blog.png', fullPage: false });

  // Sécurité › Contrôle du widget : en mode blocage, le widget (jeton de sa configuration) cherche toujours normalement
  await page.goto(BASE + '/admin/security/widget');
  await page.check('input[name=widget_check][value=block]');
  await page.click('[data-widget-check] button.btn');
  check('contrôle du widget : mode blocage', (await page.textContent('body')).includes('Contrôle du widget actif'));
  await page.goto(BASE + '/admin/demo');
  await page.fill('#search', 'palme');
  let wcOk = true;
  try { await page.waitForSelector('.df-card', { timeout: 5000 }); } catch (e) { wcOk = false; }
  check('contrôle du widget : recherche du widget acceptée en mode blocage', wcOk);
  check('champ de recherche du site marqué « df-input » (style possible dans le CSS d\'intégration)', await page.evaluate(() => document.querySelector('#search').classList.contains('df-input')));
  await page.goto(BASE + '/admin/security/widget');
  const wcTxt = await page.textContent('[data-widget-counters]');
  check('contrôle du widget : appels avec jeton comptés', /Avec jeton valable\s*[1-9]/.test(wcTxt), wcTxt.replace(/\s+/g, ' '));
  await page.screenshot({ path: OUT + '/securite-controle-widget.png', fullPage: true });
  await page.check('input[name=widget_check][value=observe]');
  await page.click('[data-widget-check] button.btn');
  check('contrôle du widget : retour en observation', (await page.textContent('body')).includes('en observation'));

  // Visiteur bloqué : message modifiable (défaut), puis widget retiré ; la configuration du widget est elle aussi refusée
  await page.goto(BASE + '/admin/bots');
  await page.fill('#visiteur-bloque input[name=blocked_text]', 'Recherche indisponible depuis votre connexion (test).');
  await page.check('#visiteur-bloque input[name=blocked_display][value=message]');
  await page.click('#visiteur-bloque button.btn');
  check('visiteur bloqué : message enregistré', (await page.textContent('body')).includes('le message est affiché')
    && (await page.inputValue('#visiteur-bloque input[name=blocked_text]')) === 'Recherche indisponible depuis votre connexion (test).');
  await page.locator('#visiteur-bloque').screenshot({ path: OUT + '/securite-visiteur-bloque.png' });
  await page.goto(BASE + '/admin/security/ips');
  await page.fill('#bloquer input[name=ip]', '127.0.0.0/8');
  await page.click('#bloquer button.btn');
  check('visiteur bloqué : plage de test bloquée, extranet toujours ouvert', (await page.textContent('[data-ranges]')).includes('127.0.0.0/8')
    && (await page.textContent('body')).includes('Votre propre adresse IP fait partie de cette plage'));
  // configuration gardée 60 s par le navigateur : cache vidé pour voir tout de suite le visiteur bloqué
  const cdp = await page.context().newCDPSession(page);
  // vidage du cache borné à 5 s : la commande du navigateur n'a pas de délai maximal et peut rester bloquée (test figé)
  const clearCache = () => Promise.race([cdp.send('Network.clearBrowserCache').catch(() => {}), new Promise((r) => setTimeout(r, 5000))]);
  await clearCache();
  await page.goto(BASE + '/admin/demo');
  await page.evaluate(() => { try { sessionStorage.clear(); } catch (e) { /* */ } });
  await page.goto(BASE + '/admin/demo');
  await page.fill('#search', 'palme');
  let blkMsg = '';
  try { await page.waitForFunction(() => { const n = document.querySelector('.df-notice'); return n && !n.hidden && n.textContent.length > 0; }, null, { timeout: 5000 }); blkMsg = await page.textContent('.df-notice'); } catch (e) { blkMsg = 'aucun message'; }
  check('visiteur bloqué : message personnalisé à la place des résultats', blkMsg.includes('(test)') && await page.locator('.df-card').count() === 0, blkMsg);
  await page.screenshot({ path: OUT + '/widget-visiteur-bloque-message.png', fullPage: false });
  await page.goto(BASE + '/admin/bots');
  await page.check('#visiteur-bloque input[name=blocked_display][value=native]');
  await page.click('#visiteur-bloque button.btn');
  check('visiteur bloqué : choix « retirer le widget » enregistré', (await page.textContent('body')).includes('le widget se retire'));
  await clearCache();
  await page.goto(BASE + '/admin/demo');
  await page.evaluate(() => { try { sessionStorage.clear(); } catch (e) { /* */ } });
  await page.goto(BASE + '/admin/demo');
  await page.waitForTimeout(800);
  check('visiteur bloqué : widget retiré (recherche du site)', await page.evaluate(() => !!window.DeepFind && window.DeepFind.isActive() === false
    && Object.keys(sessionStorage).some((k) => k.indexOf('df_off_') === 0)));
  // bloqué en pleine visite (widget déjà actif, recherche refusée) : le widget se retire aussi
  await page.goto(BASE + '/admin/security/ips');
  await page.click('[data-ranges] form[action$="/admin/security/ranges/delete"] button');
  await clearCache();
  await page.goto(BASE + '/admin/demo');
  await page.evaluate(() => { try { sessionStorage.clear(); } catch (e) { /* */ } });
  await page.goto(BASE + '/admin/demo');
  await page.waitForFunction(() => window.DeepFind && window.DeepFind.isActive(), null, { timeout: 5000 }).catch(() => {});
  const adminTab = await page.context().newPage();
  await adminTab.goto(BASE + '/admin/security/ips');
  await adminTab.fill('#bloquer input[name=ip]', '127.0.0.0/8');
  await adminTab.click('#bloquer button.btn');
  await adminTab.close();
  const errsBefore = errors.length;
  await page.fill('#search', 'masque');
  await page.waitForFunction(() => window.DeepFind && !window.DeepFind.isActive(), null, { timeout: 5000 }).catch(() => {});
  const midRetired = await page.evaluate(() => !window.DeepFind.isActive() && !document.querySelector('.df-card') && !document.querySelector('.df-input')
    && Object.keys(sessionStorage).some((k) => k.indexOf('df_off_') === 0));
  // le refus 403 de la recherche apparaît dans la console du navigateur : attendu ici
  errors.splice(errsBefore, errors.length - errsBefore, ...errors.slice(errsBefore).filter((x) => !/status of 403/.test(x)));
  check('visiteur bloqué en cours de visite : widget retiré à la recherche suivante', midRetired);
  // remise en état : plage débloquée, message par défaut, onglet sans mémoire du retrait
  await page.goto(BASE + '/admin/security/ips');
  await page.click('[data-ranges] form[action$="/admin/security/ranges/delete"] button');
  await page.goto(BASE + '/admin/bots');
  await page.check('#visiteur-bloque input[name=blocked_display][value=message]');
  await page.fill('#visiteur-bloque input[name=blocked_text]', '');
  await page.click('#visiteur-bloque button.btn');
  check('visiteur bloqué : retour au message par défaut', (await page.inputValue('#visiteur-bloque input[name=blocked_text]')) === '');
  await clearCache();
  await page.goto(BASE + '/admin/demo');
  await page.evaluate(() => { try { sessionStorage.clear(); } catch (e) { /* */ } });
  await page.goto(BASE + '/admin/demo');
  await page.fill('#search', 'palme');
  let backOk = true;
  try { await page.waitForSelector('.df-card', { timeout: 5000 }); } catch (e) { backOk = false; }
  check('visiteur débloqué : recherche du widget de nouveau active', backOk);
  // Tableau de bord : résumé sécurité, connexions refusées notées dans le journal
  await page.goto(BASE + '/admin');
  check('tableau de bord : résumé sécurité (4 cartes)', await page.locator('[data-dash-security] .card').count() === 4
    && (await page.textContent('[data-dash-security]')).includes('Connexions refusées'));
  await page.screenshot({ path: OUT + '/tableau-de-bord-securite.png', fullPage: true });
  await page.goto(BASE + '/admin/security/journal?days=1&reason=admin_login');
  check('journal : connexion refusée (jeton faux du début des tests) notée', (await page.textContent('[data-journal]')).includes('Connexion à l\'extranet refusée'));

  // Intégration › Filtres : valeurs masquées (ex. catégorie « Destockage ») : absentes du filtre, produits toujours là
  const catOf = async () => page.evaluate(() => {
    const sec = Array.prototype.find.call(document.querySelectorAll('.df-side .df-sec'), (x) => /Catégories/.test(x.querySelector('.df-sec-head') ? x.querySelector('.df-sec-head').textContent : ''));
    return { values: sec ? Array.prototype.map.call(sec.querySelectorAll('.df-fv-label'), (l) => l.textContent) : [], total: document.querySelector('.df-title').textContent };
  });
  await page.goto(BASE + '/admin/demo');
  await page.fill('#search', 'palme');
  await page.waitForSelector('.df-card', { timeout: 5000 });
  await page.waitForTimeout(400);
  const catBefore = await catOf();
  const hideCat = catBefore.values[0] || '';
  await page.goto(BASE + '/admin/integration?tab=filters');
  const catRow = page.locator('tr[data-code=category] [data-hv-open]');
  const hasCatRow = await catRow.count() > 0;
  if (hasCatRow && hideCat) {
    // fenêtre « + » : tags séparés par des virgules, aperçu en direct des valeurs du filtre concernées, clic sur une valeur pour la masquer
    await catRow.click();
    await page.waitForSelector('[data-hv-values] li', { timeout: 5000 });
    await page.fill('[data-hv-input]', '*palme*, ');
    await page.press('[data-hv-input]', 'Enter');
    const wildHidden = await page.locator('[data-hv-values] li.is-hidden').count();
    const wildChip = (await page.textContent('[data-hv-tags] .chip')) || '';
    await page.press('[data-hv-input]', 'Backspace');
    const afterBack = await page.locator('[data-hv-values] li.is-hidden').count();
    await page.fill('[data-hv-input]', 'Soldes');
    await page.press('[data-hv-input]', ',');
    await page.locator('[data-hv-values] .hv-value', { hasText: hideCat }).first().click();
    const dlgTags = await page.locator('[data-hv-tags] .chip').count();
    const soldesNone = await page.locator('[data-hv-tags] .chip.chip-none').count();
    await page.locator('[data-hv-dialog]').screenshot({ path: OUT + '/filtre-valeurs-masquees.png' });
    check('filtres : fenêtre des valeurs masquées (joker « * » avec aperçu, virgule, clic sur une valeur, tag sans valeur signalé)',
      wildHidden > 1 && /\*palme\* · \d+/.test(wildChip) && afterBack === 0 && dlgTags === 2 && soldesNone === 1, JSON.stringify([wildHidden, wildChip, afterBack, dlgTags, soldesNone]));
    await Promise.all([page.waitForNavigation(), page.click('[data-hv-save]')]);
    const savedHidden = await page.inputValue('tr[data-code=category] [data-f=hidden]');
    const rowChips = await page.locator('tr[data-code=category] [data-hv-chips] .chip').count();
    await page.locator('tr[data-code=category] .flt-hv').screenshot({ path: OUT + '/filtre-valeurs-masquees-tags.png' });
    await page.goto(BASE + '/admin/demo');
    await page.fill('#search', 'palme');
    await page.waitForSelector('.df-card', { timeout: 5000 });
    await page.waitForTimeout(400);
    const catAfter = await catOf();
    check('filtres : catégorie masquée absente du filtre, mêmes résultats', savedHidden.includes('Soldes') && rowChips === 2 && !catAfter.values.includes(hideCat)
      && catAfter.values.length === catBefore.values.length - 1 && catAfter.total === catBefore.total, JSON.stringify([hideCat, savedHidden, rowChips, catBefore, catAfter]));
    // retrait par la croix d'un tag dans le tableau : enregistré tout de suite
    await page.goto(BASE + '/admin/integration?tab=filters');
    for (let i = 0; i < 2; i++) {
      await Promise.all([page.waitForNavigation(), page.locator('tr[data-code=category] [data-hv-chips] .chip-x').first().click()]);
    }
    check('filtres : valeur masquée retirée par sa croix', (await page.inputValue('tr[data-code=category] [data-f=hidden]')) === '');
  } else {
    check('filtres : ligne « Catégories » et valeurs à masquer présentes', false, JSON.stringify([hasCatRow, catBefore]));
  }

  // Filtres : deux valeurs cochées l'une sous l'autre restent séparées par un petit espace
  await page.goto(BASE + '/admin/demo');
  await page.fill('#search', 'palme');
  await page.waitForSelector('.df-card', { timeout: 5000 });
  await page.waitForTimeout(400);
  const catSec = page.locator('.df-side .df-sec', { hasText: 'Catégories' }).first();
  await catSec.locator('.df-fv').nth(0).click();
  await page.waitForTimeout(700);
  await catSec.locator('.df-fv:not(.df-on)').first().click();
  await page.waitForTimeout(700);
  const fvGap = await page.evaluate(() => {
    const on = Array.from(document.querySelectorAll('.df-side .df-fv.df-on'));
    if (on.length < 2) { return -1; }
    const r = on.map((b) => b.getBoundingClientRect()).sort((a, b) => a.top - b.top);
    return Math.round(r[1].top - r[0].bottom);
  });
  await catSec.screenshot({ path: OUT + '/filtres-valeurs-espacees.png' });
  check('filtres : valeurs cochées séparées par un espace', fvGap >= 3, String(fvGap));

  // Libellés produits : fiche (conditions, emplacement, style avec aperçu en direct), liste, affichage dans la recherche du widget
  await page.goto(BASE + '/admin/labels/edit');
  const lbNameTop = await page.evaluate(() => { const n = document.querySelector('.cr-head .cr-name[data-f=name]'); const c = document.querySelector('.lb-main .cr-card'); return !!n && n.getBoundingClientRect().bottom <= c.getBoundingClientRect().top; });
  const lbState1 = await page.textContent('[data-lb-state]');
  await page.click('.lb-status .toggle-track');
  const lbState2 = await page.textContent('[data-lb-state]');
  await page.click('.lb-status .toggle-track');
  await page.click('input[data-duration][value=period]'); // ouvre le calendrier
  const lbCal = await page.locator('[data-cal]:not([hidden])').count();
  await page.click('input[data-duration][value=always]');
  check('libellés : nom interne en haut, statut « Actif / Inactif », durée en continu ou période (calendrier)', lbNameTop && lbState1 === 'Actif' && lbState2 === 'Inactif' && lbCal === 1,
    JSON.stringify([lbNameTop, lbState1, lbState2, lbCal]));
  await page.keyboard.press('Escape');
  await page.fill('[data-f=text]', 'Exclu e2e');
  await page.selectOption('.br-cond select.br-field', 'brand');
  await page.click('.ms-toggle');
  await page.locator('.ms-list .ms-item', { hasText: 'C4' }).first().click();
  await page.keyboard.press('Escape'); // referme la liste (ouverte vers le haut, elle peut couvrir les champs au-dessus)
  await page.waitForFunction(() => /produit\(s\) concerné|Aucun produit/.test((document.querySelector('[data-pv-matched]') || {}).textContent || ''), null, { timeout: 8000 }).catch(() => {});
  const lbMatched = await page.textContent('[data-pv-matched]');
  const lbInfo = await page.textContent('[data-pv-info]');
  const lbEmptyOps = await page.$$eval('.br-cond .br-op option', o => o.map(x => x.value));
  check('libellés : aperçu selon les conditions en cours de saisie (produits concernés en premier), choix « est vide / n\'est pas vide »',
    /\d+ produit\(s\) concerné/.test(lbMatched) && /porte ce libellé/.test(lbInfo) && lbEmptyOps.includes('empty') && lbEmptyOps.includes('not_empty'),
    JSON.stringify([lbMatched, lbInfo, lbEmptyOps]));
  // saisie d'un texte (contient) : l'aperçu en direct ne coupe pas le mot en tags à chaque lettre ; « n'est pas » proposé sous « est »
  await page.selectOption('.br-cond .br-op', 'contains');
  await page.locator('.br-cond .tag-input input.br-text').pressSequentially('sea', { delay: 120 });
  await page.waitForTimeout(700);
  const lbTyped = [await page.locator('.br-cond .tag-input .chip').count(), await page.inputValue('.br-cond .tag-input input.br-text')];
  await page.fill('.br-cond .tag-input input.br-text', '');
  await page.selectOption('.br-cond .br-op', 'is');
  await page.waitForFunction((m) => ((document.querySelector('[data-pv-matched]') || {}).textContent || '') === m, lbMatched, { timeout: 8000 }).catch(() => {});
  await page.waitForTimeout(300);
  check('conditions : texte tapé lettre à lettre non coupé en tags (aperçu en direct), « n\'est pas » juste après « est »',
    lbTyped[0] === 0 && lbTyped[1] === 'sea' && lbEmptyOps[0] === 'is' && lbEmptyOps[1] === 'not_is', JSON.stringify([lbTyped, lbEmptyOps]));
  await page.selectOption('[data-var-code]', 'marque');
  await page.selectOption('[data-var-case]', 'majuscules');
  await page.evaluate(() => { const i = document.querySelector('[data-f=text]'); i.setSelectionRange(i.value.length, i.value.length); });
  await page.click('[data-var-insert]');
  const lbVarVal = await page.inputValue('[data-f=text]');
  const lbVarLive = await page.textContent('.lb-preview .lb-live');
  check('libellés : bouton « Insérer la variable » (casse) et valeur du produit dans l\'aperçu', lbVarVal === 'Exclu e2e{marque|majuscules}' && lbVarLive === 'Exclu e2eC4',
    JSON.stringify([lbVarVal, lbVarLive]));
  await page.fill('[data-f=text]', 'Exclu e2e');
  await page.click('.lb-cell:has(input[value=tr])');
  await page.click('[data-preset]:has-text("Noir")');
  const lbBg = () => page.evaluate(() => getComputedStyle(document.querySelector('.lb-preview .lb-live')).backgroundColor);
  const lbInTr = await page.locator('.lb-preview .df-lbls-tr .lb-live').count();
  const bgNoir = await lbBg();
  await page.fill('[data-f=css]', 'background: #00aa00;\ncolor: #fff;');
  const bgTyped = await lbBg();
  await page.locator('[data-quick=color]').fill('#ffd400');
  const cssAfterQuick = await page.inputValue('[data-f=css]');
  const liveText = await page.textContent('.lb-preview .lb-live');
  check('libellés : aperçu en direct (emplacement, modèle, saisie CSS, réglage rapide)', lbInTr === 1 && bgNoir === 'rgb(17, 17, 17)' && bgTyped === 'rgb(0, 170, 0)'
    && cssAfterQuick.includes('color: #ffd400;') && !cssAfterQuick.includes('color: #fff;') && liveText === 'Exclu e2e', JSON.stringify([lbInTr, bgNoir, bgTyped, cssAfterQuick, liveText]));
  await page.screenshot({ path: OUT + '/libelle-fiche.png', fullPage: true });
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.btn-light)')]);
  check('libellés : libellé enregistré', (await page.textContent('body')).includes('Libellé « Exclu e2e » enregistré')
    && (await page.locator('.lb-cell input[value=tr]').isChecked()), (await page.textContent('.flash, .alert, body')).slice(0, 300));
  await page.goto(BASE + '/admin/labels');
  check('libellés : liste (aperçu du style, emplacement, conditions)', (await page.textContent('.lb-table')).includes('Exclu e2e')
    && (await page.textContent('.lb-table')).includes('Marque : C4')
    && (await page.evaluate(() => getComputedStyle(document.querySelector('.lb-table .df-lbl')).backgroundColor)) === 'rgb(0, 170, 0)');
  await Promise.all([page.waitForNavigation(), page.selectOption('[data-lb-pos=tr] select[name=max]', '1')]);
  check('libellés : une carte par emplacement, maximum réglé par emplacement', (await page.locator('.lb-pos-card').count()) >= 1
    && (await page.textContent('[data-lb-pos=tr] .lb-pos-head h2')).includes('En haut à droite')
    && (await page.textContent('body')).includes('En haut à droite : au plus 1 libellé(s) par produit')
    && (await page.inputValue('[data-lb-pos=tr] select[name=max]')) === '1');
  await page.screenshot({ path: OUT + '/libelles-liste.png', fullPage: false });
  await page.route('**/api/v1/config*', (r) => r.continue()); // sans cache du navigateur : configuration relue
  await page.goto(BASE + '/admin/demo');
  await page.evaluate(() => { try { sessionStorage.clear(); } catch (e) { /* */ } });
  await page.reload();
  await page.fill('#search', 'palme');
  await page.waitForSelector('.df-card', { timeout: 5000 });
  await page.waitForTimeout(400);
  const lbWidget = await page.evaluate(() => {
    const cards = Array.from(document.querySelectorAll('.df-results .df-card, .df-grid .df-card'));
    const withLbl = cards.filter((c) => c.querySelector('.df-media .df-lbls-tr .df-lbl'));
    const brands = withLbl.map((c) => (c.querySelector('.df-brand') || {}).textContent || '');
    const l = withLbl[0] && withLbl[0].querySelector('.df-lbl');
    return { n: cards.length, withLbl: withLbl.length, brands: Array.from(new Set(brands)), text: l ? l.textContent : '', bg: l ? getComputedStyle(l).backgroundColor : '' };
  });
  check('libellés : affichés dans la recherche du widget sur les seuls produits concernés, avec leur style', lbWidget.n > 0 && lbWidget.withLbl > 0
    && lbWidget.withLbl < lbWidget.n && lbWidget.brands.every((b) => b.trim().toUpperCase() === 'C4') && lbWidget.text === 'Exclu e2e' && lbWidget.bg === 'rgb(0, 170, 0)', JSON.stringify(lbWidget));
  await page.locator('.df-card:has(.df-lbl)').first().screenshot({ path: OUT + '/libelle-widget.png' });
  await page.unroute('**/api/v1/config*');
  {
    // Aperçu interne : fiche « Détails » d'un produit = libellés affichés sur le site (seulement ceux-là)
    await page.goto(BASE + '/admin/preview?q=palme');
    const pv = await page.evaluate(() => {
      const ds = Array.from(document.querySelectorAll('dialog.modal'));
      const withLbl = ds.filter((d) => d.querySelector('.pv-labels .df-lbl'));
      const brands = withLbl.map((d) => (d.querySelector('.modal-title .muted') || {}).textContent || '');
      return { n: ds.length, withLbl: withLbl.length, brands: Array.from(new Set(brands)), text: withLbl[0] ? withLbl[0].querySelector('.pv-labels li').textContent.replace(/\s+/g, ' ').trim() : '' };
    });
    check('libellés : fiche produit de l\'Aperçu interne (libellés affichés seulement)', pv.withLbl > 0 && pv.withLbl < pv.n
      && pv.brands.every((b) => b.trim().toUpperCase() === 'C4') && pv.text.includes('Exclu e2e') && pv.text.includes('en haut à droite'), JSON.stringify(pv));
    const dlg = page.locator('dialog.modal:has(.pv-labels)').first();
    await dlg.evaluate((d) => d.showModal());
    await dlg.locator('.pv-labels').scrollIntoViewIfNeeded();
    await page.screenshot({ path: OUT + '/libelles-fiche-produit.png' });
    await dlg.evaluate((d) => d.close());
  }
  await page.goto(BASE + '/admin/labels');
  await menuClick('form[action$="/admin/labels/delete"] button');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  check('libellés : suppression', !(await page.textContent('body')).includes('Exclu e2e') || (await page.textContent('body')).includes('supprimé'));

  // Widget sur la page de démo
  await page.goto(BASE + '/admin/demo');
  await page.fill('#search', 'palme');
  await page.waitForSelector('.df-card', { timeout: 5000 });
  await page.waitForTimeout(400);
  const n1 = await page.$$eval('.df-card', (c) => c.length);
  check('widget : résultats affichés', n1 > 0);
  check('widget : marques à gauche', (await page.textContent('.df-side')).includes('Marques'));
  check('widget : articles de blog', (await page.textContent('.df-side')).includes('Articles de blog'));
  check('widget : articles de blog dans la colonne des résultats seulement sur mobile', await page.locator('.df-posts-main').evaluateAll((b) => b.every((x) => x.getBoundingClientRect().height === 0)));
  await page.screenshot({ path: OUT + '/06-widget.png' });
  await page.evaluate(() => { const m = document.querySelector('.df-main'); m.scrollTop = m.scrollHeight; });
  await page.waitForTimeout(800);
  const n2 = await page.$$eval('.df-card', (c) => c.length);
  check('widget : chargement au défilement (' + n1 + ' → ' + n2 + ')', n2 > n1);
  await page.click('.df-fv >> nth=0');
  await page.waitForTimeout(600);
  check('widget : filtre marque actif', (await page.$$('.df-fv.df-on')).length === 1);
  await page.check('input[name=on_sale]');
  await page.waitForTimeout(600);
  await page.screenshot({ path: OUT + '/07-widget-filtres.png' });
  await page.keyboard.press('Escape');
  check('widget : fermeture Échap', await page.$eval('.df-overlay', (o) => o.hidden));

  const mobile = await browser.newContext({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 1, isMobile: true, hasTouch: true,
    userAgent: 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) AppleWebKit/605.1.15 Mobile Safari/604.1' });
  const mp = await mobile.newPage();
  await mp.goto(BASE + '/admin/login');
  await mp.fill('input[name=token]', TOKEN);
  await mp.click('button.btn');
  await mp.goto(BASE + '/admin/demo');
  // La démo n'a pas d'URL de résultats configurée par défaut.
  await mp.waitForFunction(() => window.DeepFind?.isActive());
  await mp.evaluate(() => { window.DeepFind.config.resultsUrl = '/admin/demo?q='; });
  await mp.route('**/api/v1/search?*', async (route) => {
    const response = await route.fetch();
    const data = await response.json();
    data.total = data.products.length + 117;
    await route.fulfill({ response, json: data });
  }, { times: 1 });
  await mp.fill('#search', 'masque');
  await mp.waitForSelector('.df-card', { timeout: 5000 });
  check('widget mobile : pas de défilement horizontal', await mp.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  // Articles de blog sur mobile : dans la colonne des résultats, sous les premiers produits (la colonne de gauche est le volet « Filtres »)
  const mPosts = await mp.evaluate(() => {
    const box = document.querySelector('.df-grid .df-posts-main');
    if (!box) { return { found: false }; }
    const before = Array.prototype.indexOf.call(box.parentNode.children, box);
    return { found: true, visible: box.getBoundingClientRect().height > 0, title: box.querySelector('h3').textContent, links: box.querySelectorAll('a.df-post').length, before,
      sideHidden: !document.querySelector('.df-side .df-posts') || getComputedStyle(document.querySelector('.df-side .df-posts')).display === 'none' };
  });
  check('widget mobile : articles de blog sous les premiers produits', mPosts.found && mPosts.visible && mPosts.title === 'Articles de blog' && mPosts.links > 0
    && mPosts.before > 0 && mPosts.before <= 6 && mPosts.sideHidden, JSON.stringify(mPosts));
  const seeAll = mp.locator('.df-see-all[href$="q=masque"]').filter({ hasText: 'Tout voir (+117)' });
  await seeAll.waitFor({ timeout: 5000 });
  for (const width of [390, 320]) {
    await mp.setViewportSize({ width, height: 844 });
    // mesurer une fois l'animation d'ouverture terminée (sinon hauteurs à 43,999 px pendant la transition)
    await mp.waitForFunction(() => document.getAnimations().every((a) => a.playState !== 'running'));
    const aligned = await mp.locator('.df-tools').evaluate((tools) => {
      const [filters, sort, link] = ['.df-filters-btn', '.df-sort', '.df-see-all']
        .map((selector) => tools.querySelector(selector).getBoundingClientRect());
      return filters.top === sort.top && sort.top === link.top
        && filters.height === sort.height && filters.height >= 44
        && filters.right <= sort.left && sort.right <= link.left
        && Math.abs(link.right - tools.getBoundingClientRect().right) < 1;
    });
    check('widget mobile : filtres, tri et lien alignés à ' + width + ' px', aligned);
    await mp.screenshot({ path: OUT + (width === 390 ? '/08-widget-mobile.png' : '/22-widget-mobile-320.png') });
  }
  await mp.setViewportSize({ width: 390, height: 844 });
  const filters = mp.locator('.df-filters-btn');
  const side = mp.locator('.df-side');
  check('widget mobile : filtres masqués au départ', !await side.isVisible() && await filters.getAttribute('aria-expanded') === 'false');
  await filters.tap();
  check('widget mobile : stock, promotion et facettes dans le volet', await side.locator('input[name=in_stock]').isVisible()
    && await side.locator('input[name=on_sale]').isVisible() && await side.locator('.df-fv').first().isVisible());
  await side.locator('input[name=in_stock]').check();
  await side.locator('.df-clear').waitFor();
  await mp.screenshot({ path: OUT + '/09-widget-mobile-filtres.png' });
  const closeFilters = side.getByRole('button', { name: 'Fermer les filtres' });
  const closeTop = (await closeFilters.boundingBox()).y;
  const scrollTop = await side.locator('.df-side-body').evaluate((body) => { body.scrollTop = body.scrollHeight; return body.scrollTop; });
  check('widget mobile : fermeture accessible après défilement', scrollTop > 0 && (await closeFilters.boundingBox()).y === closeTop);
  await closeFilters.tap();
  check('widget mobile : fermeture du volet et retour aux résultats', !await side.isVisible() && await mp.locator('.df-main').isVisible()
    && await filters.getAttribute('aria-expanded') === 'false');
  await filters.tap();
  check('widget mobile : filtre conservé à la réouverture', await side.locator('input[name=in_stock]').isChecked());
  await side.getByRole('button', { name: 'Effacer les filtres' }).tap();
  check('widget mobile : effacement du filtre de stock', !await side.locator('input[name=in_stock]').isChecked());
  await mp.keyboard.press('Escape');
  check('widget mobile : Échap ferme le volet', !await side.isVisible() && await filters.isVisible());
  await filters.tap();
  await mp.locator('.df-side-backdrop').tap({ position: { x: 380, y: 100 } });
  check('widget mobile : un appui à côté du volet revient aux résultats', !await side.isVisible() && await filters.isVisible());

  // Mesure d'audience : page Audience, puis faux site (même domaine) qui charge le widget ; signal « page vue » selon les pages choisies
  await page.goto(BASE + '/admin/audience');
  // données de test : une seule journée complète (la veille) → un point par série au lieu d'une courbe
  check('audience : courbe quotidienne et indicateurs', await page.locator('[data-audience-chart] svg .aud-line, [data-audience-chart] svg .aud-dot:not(.aud-hover)').count() === 2
    && (await page.textContent('.cards')).includes('Visiteurs qui cherchent'));
  const chartBox = await page.locator('[data-audience-chart]').boundingBox();
  await page.mouse.move(chartBox.x + chartBox.width - 30, chartBox.y + 120);
  check('audience : infobulle au survol', await page.isVisible('.aud-tip') && (await page.textContent('.aud-tip')).includes('Visiteurs'));
  // période personnalisée : dates de la veille au jour même
  check('audience : champs de dates masqués par défaut', !await page.isVisible('#aud-custom'));
  await page.click('[data-custom-toggle]');
  // « aujourd'hui » = journée de mesure en cours (elle change à 4 h, heure de Paris) : date maximale proposée par la page
  const tYmd = await page.getAttribute('#aud-custom input[name=to]', 'max');
  const tD = new Date(tYmd + 'T12:00:00Z');
  const yYmd = new Date(tD.getTime() - 86400000).toISOString().slice(0, 10);
  await page.fill('#aud-custom input[name=from]', yYmd);
  await page.fill('#aud-custom input[name=to]', tYmd);
  await Promise.all([page.waitForNavigation(), page.click('#aud-custom button')]);
  check('audience : période personnalisée appliquée (dates, bouton actif, export)', page.url().includes('from=' + yYmd)
    && (await page.textContent('.aud-range')).includes(yYmd.split('-').reverse().join('/')) && await page.isVisible('#aud-custom')
    && (await page.getAttribute('a[href*="/admin/audience/export"]', 'href')).includes('from=' + yYmd));
  const siteKey = fs.readFileSync('tests/_tmp/key', 'utf8').trim();
  const sitePage = async (path) => {
    const sc = await browser.newContext({ userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36' });
    await sc.route(/\/boutique\//, (r) => r.fulfill({ contentType: 'text/html', body: '<!doctype html><html><head><meta charset="utf-8"><title>Boutique</title></head><body>'
      + '<input name="q"><script src="' + BASE + '/widget/deepfind.js?v=24" data-key="' + siteKey + '" data-lang="fr"></script></body></html>' }));
    let n = 0;
    sc.on('request', (r) => { if (r.url().endsWith('/api/v1/visit')) { n++; } });
    const sp = await sc.newPage();
    await sp.goto(BASE + path);
    await sp.waitForTimeout(1500);
    await sc.close();
    return n;
  };
  check('audience : signal « page vue » envoyé par le widget (toutes les pages)', await sitePage('/boutique/plongee/palmes.html') === 1);
  // Réglages de la mesure : page Paramètres › Mesure d'audience (lien depuis Analyse › Audience)
  check('audience : lien vers Paramètres › Mesure d\'audience', await page.locator('.aud-settings-link a[href$="/admin/settings/audience"]').count() === 1
    && await page.locator('#aud-settings').count() === 0);
  await page.goto(BASE + '/admin/settings/audience');
  check('mesure d\'audience : page dans le menu Paramètres', await page.isVisible('#aud-settings')
    && (await page.locator('nav a[href$="/admin/settings/audience"]').first().getAttribute('class') || '').includes('on'));
  check('audience : adresses masquées sauf « Pages choisies »', !await page.isVisible('.aud-paths textarea'));
  await page.check('.aud-pages input[value=paths]');
  await page.fill('.aud-paths textarea', '/boutique/apnee');
  await Promise.all([page.waitForNavigation(), page.click('.aud-settings button.btn')]);
  check('audience : réglages enregistrés', (await page.textContent('body')).includes('Réglages de la mesure d\'audience enregistrés')
    && await page.isVisible('.aud-paths textarea'));
  check('audience : pages choisies (signal seulement sur /boutique/apnee…)', await sitePage('/boutique/plongee.html') === 0 && await sitePage('/boutique/apnee/masques.html') === 1);
  await page.check('.aud-pages input[value=all]');
  await Promise.all([page.waitForNavigation(), page.click('.aud-settings button.btn')]);

  // Filtres par page : création dans l'extranet, puis effet sur un faux site (filtre pré-coché retirable)
  await page.goto(BASE + '/admin/page-rules/edit');
  await page.fill('[data-f=name]', 'Règle C4');
  await page.fill('.pr-url-text', '/boutique/c4/');
  await page.fill('[data-f=label]', 'Marque C4');
  await page.selectOption('.br-cond select.br-field', 'brand');
  await page.click('.br-cond .ms-toggle');
  await page.locator('.ms-list .ms-item', { hasText: 'C4' }).first().click();
  await page.keyboard.press('Escape'); // referme la liste (ouverte vers le haut, elle peut couvrir les champs au-dessus)
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lv-open)')]);
  check('filtres par page : règle créée', (await page.textContent('body')).includes('Filtre « Règle C4 » enregistré'));
  check('filtres par page : nom du menu', (await page.locator('a[href$="/admin/page-rules"]').first().textContent()).includes('Filtres par page'));
  await page.goto(BASE + '/admin/page-rules');
  check('filtres par page : liste (adresse, action)', (await page.textContent('.pr-table')).includes('/boutique/c4/') && (await page.textContent('.pr-table')).includes('Filtre pré-coché'));
  await page.goto(BASE + '/admin/preview?q=palme&page=' + encodeURIComponent('/boutique/c4/x.html'));
  check('filtres par page : aperçu interne avec « Page du site »', (await page.textContent('.flash-info')).includes('Règle C4'));
  const sc = await browser.newContext({ userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36' });
  await sc.route(/\/boutique\//, (r) => r.fulfill({ contentType: 'text/html', body: '<!doctype html><html><head><meta charset="utf-8"><title>Boutique</title></head><body>'
    + '<input name="q"><script src="' + BASE + '/widget/deepfind.js?v=24" data-key="' + siteKey + '" data-lang="fr"></script></body></html>' }));
  const shop = await sc.newPage();
  await shop.goto(BASE + '/boutique/c4/palmes.html');
  await shop.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await shop.fill('input[name=q]', 'palme');
  await shop.waitForSelector('.df-card', { timeout: 5000 });
  await shop.waitForSelector('.df-pagefilter:not([hidden])', { timeout: 5000 });
  const nLimited = await shop.locator('.df-card').count();
  check('filtres par page : widget limité, bandeau « Marque C4 ✕ »', (await shop.textContent('.df-pagefilter')).includes('Marque C4') && nLimited > 0);
  await shop.click('.df-pagefilter-btn');
  await shop.waitForSelector('.df-pagefilter-back', { timeout: 5000 });
  await shop.waitForFunction((n) => document.querySelectorAll('.df-card').length > n, nLimited, { timeout: 5000 }).catch(() => {});
  check('filtres par page : ✕ élargit à tout le catalogue', await shop.locator('.df-card').count() > nLimited && (await shop.textContent('.df-pagefilter')).includes('tout le catalogue'));
  await sc.close();
  await page.goto(BASE + '/admin/page-rules');
  await page.click('form[action$="/admin/page-rules/delete"] button, .cr-delete-btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  check('filtres par page : suppression', (await page.textContent('body')).includes('Filtre supprimé'));
  // « contient » : textes en tags, enregistrés puis réaffichés
  await page.goto(BASE + '/admin/page-rules/edit');
  await page.fill('[data-f=name]', 'Règle contient');
  await page.fill('.pr-url-text', '/alimentation');
  await page.selectOption('.br-cond select.br-field', 'brand');
  const lopOptions = await page.locator('.br-cond select.br-op option').evaluateAll((o) => o.map((x) => x.value));
  await page.selectOption('.br-cond select.br-op', 'contains');
  await page.fill('.br-cond .tag-input input.br-text', 'ress');
  await page.press('.br-cond .tag-input input.br-text', 'Enter');
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lv-open)')]);
  check('fiches : « Supprimer » aligné avec « Enregistrer » (filtre par page)', await deleteAligned());
  check('filtres par page : « contient » proposé, enregistré et réaffiché', lopOptions.join(',') === 'in,not_in,contains,not_contains,empty,not_empty'
    && (await page.textContent('body')).includes('Filtre « Règle contient » enregistré') && await page.inputValue('.br-cond select.br-op') === 'contains'
    && (await page.textContent('.br-cond .tag-input')).includes('ress'));
  page.once('dialog', () => {});
  await page.click('form[action$="/admin/page-rules/delete"] button, .cr-delete-btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);

  // Popins : création dans l'extranet, affichage sur un faux site (pages choisies, fermeture mémorisée, statistiques)
  await page.goto(BASE + '/admin/popins/edit');
  await page.fill('[data-f=name]', 'Popin e2e');
  await page.check('input[name=pp_pages][value=custom]');
  await page.fill('[data-urls=urls] .pr-url-text', '/boutique/promo/');
  await page.click('[data-add-url=exclude_urls]');
  await page.fill('[data-urls=exclude_urls] .pr-url-text', '/boutique/promo/panier');
  await page.fill('[data-f=delay_seconds]', '0');
  await page.fill('[data-f=remember_days]', '2');
  await page.fill('[data-f=image_desktop]', BASE + '/assets/demo/palme.svg');
  await page.fill('[data-f=alt]', 'Soldes sur les palmes');
  await page.fill('[data-f=link_url]', BASE + '/boutique/soldes.html');
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lv-open)')]);
  check('popins : popin créée', (await page.textContent('body')).includes('Popin « Popin e2e » enregistrée'));
  check('fiches : « Supprimer » aligné avec « Enregistrer » (popin)', await deleteAligned());
  check('popins : fiche réaffichée (pages, exclusion, délai)', await page.inputValue('[data-urls=urls] .pr-url-text') === '/boutique/promo/'
    && await page.inputValue('[data-urls=exclude_urls] .pr-url-text') === '/boutique/promo/panier' && await page.inputValue('[data-f=delay_seconds]') === '0');
  await page.screenshot({ path: OUT + '/popin-fiche.png', fullPage: true });
  await page.goto(BASE + '/admin/popins');
  check('popins : liste (pages, exclusion)', (await page.textContent('.pp-table')).includes('/boutique/promo/') && (await page.textContent('.pp-table')).includes('sauf /boutique/promo/panier'));
  const shopHtml = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Boutique</title></head><body>'
    + '<input name="q"><h1>Boutique</h1><script src="' + BASE + '/widget/deepfind.js?v=25" data-key="' + siteKey + '" data-lang="fr"></script></body></html>';
  const popinCtx = async () => {
    const c = await browser.newContext({ userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36' });
    await c.route(/\/boutique\//, (r) => r.fulfill({ contentType: 'text/html', body: shopHtml }));
    const pg = await c.newPage();
    pg.on('pageerror', (e) => errors.push('JS boutique : ' + e.message));
    return [c, pg];
  };
  const [pc1, pp1] = await popinCtx();
  await pp1.goto(BASE + '/boutique/plongee.html');
  await pp1.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await pp1.waitForTimeout(800);
  const nOther = await pp1.locator('.df-popin').count();
  await pp1.goto(BASE + '/boutique/promo/panier.html');
  await pp1.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await pp1.waitForTimeout(800);
  const nExcluded = await pp1.locator('.df-popin').count();
  check('popins : absente des autres pages et des pages exclues', nOther === 0 && nExcluded === 0);
  await pp1.goto(BASE + '/boutique/promo/palmes.html');
  await pp1.waitForSelector('.df-popin .df-popin-box', { timeout: 5000 });
  check('popins : affichée sur la page choisie (image, texte alternatif, lien, fenêtre accessible)',
    (await pp1.getAttribute('.df-popin-img', 'src')).endsWith('/assets/demo/palme.svg') && await pp1.getAttribute('.df-popin-img', 'alt') === 'Soldes sur les palmes'
    && (await pp1.getAttribute('.df-popin-link', 'href')).endsWith('/boutique/soldes.html') && await pp1.getAttribute('.df-popin-frame', 'role') === 'dialog'
    && await pp1.evaluate(() => document.activeElement && document.activeElement.classList.contains('df-popin-close')));
  await pp1.waitForTimeout(400); // fin de l'animation d'ouverture
  const xBox = await pp1.locator('.df-popin-close').boundingBox();
  const pBox = await pp1.locator('.df-popin-box').boundingBox();
  check('popins : croix de fermeture à l\'extérieur, au-dessus de la popin', xBox.y + xBox.height <= pBox.y && Math.abs((xBox.x + xBox.width) - (pBox.x + pBox.width)) < 2);
  await pp1.waitForTimeout(300);
  await pp1.screenshot({ path: OUT + '/popin-site.png' });
  await pp1.click('.df-popin-close');
  check('popins : fermeture', await pp1.locator('.df-popin').count() === 0);
  await pp1.reload();
  await pp1.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await pp1.waitForTimeout(800);
  const remembered = await pp1.evaluate(() => Object.keys(localStorage).filter((k) => k.indexOf('df-popin:') === 0).map((k) => Number(localStorage.getItem(k))));
  check('popins : fermeture mémorisée 2 jours (pas de réaffichage)', await pp1.locator('.df-popin').count() === 0 && remembered.length === 1
    && remembered[0] > Date.now() + 1.9 * 86400000 && remembered[0] < Date.now() + 2.1 * 86400000);
  await pc1.close();
  // autre visiteur : clic sur le lien de la popin (compté), touche Échap sur mobile
  const [pc2, pp2] = await popinCtx();
  await pp2.goto(BASE + '/boutique/promo/masques.html');
  await pp2.waitForSelector('.df-popin .df-popin-link', { timeout: 5000 });
  await Promise.all([pp2.waitForNavigation(), pp2.click('.df-popin-link')]);
  check('popins : clic sur le lien → page de destination', pp2.url().endsWith('/boutique/soldes.html'));
  await pc2.close();
  const pmc = await browser.newContext({ ...require('playwright').devices['iPhone 13'] });
  await pmc.route(/\/boutique\//, (r) => r.fulfill({ contentType: 'text/html', body: shopHtml }));
  const pmp = await pmc.newPage();
  await pmp.goto(BASE + '/boutique/promo/tubas.html');
  await pmp.waitForSelector('.df-popin .df-popin-box', { timeout: 5000 });
  const pmBox = await pmp.locator('.df-popin-box').boundingBox();
  await pmp.screenshot({ path: OUT + '/popin-mobile.png' });
  await pmp.keyboard.press('Escape');
  check('popins : mobile (largeur de l\'écran) et fermeture par Échap', pmBox && pmBox.width <= 390 - 31 && await pmp.locator('.df-popin').count() === 0);
  await pmc.close();
  await page.waitForTimeout(500);
  // mesures envoyées en arrière-plan (sendBeacon) : laissées arriver quelques secondes au plus
  let ppNums = [];
  for (let i = 0; i < 8; i++) {
    await page.goto(BASE + '/admin/popins');
    ppNums = await page.locator('.pp-table tbody tr:first-child td.num').evaluateAll((tds) => tds.map((td) => td.textContent.trim()));
    if (ppNums[1] === '3' && ppNums[2] === '1' && ppNums[4] === '2') { break; }
    await page.waitForTimeout(750);
  }
  // N°, affichages, clics, CTR, fermetures
  check('popins : statistiques (3 affichages, 1 clic, 2 fermetures)', ppNums[1] === '3' && ppNums[2] === '1' && ppNums[4] === '2');
  await page.screenshot({ path: OUT + '/popin-liste.png', fullPage: true });
  await menuClick('form[action$="/admin/popins/delete"] button, .cr-delete-btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  check('popins : suppression', (await page.textContent('body')).includes('Popin supprimée'));

  // Popin HTML : modèle 2 colonnes (éditeur visuel), bouton « Afficher le code promo » compté, affichage à la sortie du site
  await page.goto(BASE + '/admin/popins/edit');
  await page.fill('[data-f=name]', 'Popin sortie e2e');
  await page.check('input[name=pp_pages][value=custom]');
  await page.fill('[data-urls=urls] .pr-url-text', '/boutique/sortie/');
  await page.selectOption('[data-f=trigger_mode]', 'exit');
  check('popins : déclencheur « à la sortie » (aide et libellé du délai adaptés)', await page.textContent('[data-delay-label]') === 'Temps minimal sur la page (secondes)'
    && await page.isVisible('small[data-trigger-help=exit]') && !(await page.isVisible('small[data-trigger-help=delay]')));
  await page.fill('[data-f=delay_seconds]', '0');
  await page.selectOption('[data-f=mode]', 'code');
  await page.click('.wy-btn-tpl');
  await page.click('.wy-tpl [data-wy-tpl="b:promo2"]');
  await page.waitForSelector('.wy-area .df-pp2 .df-pp2-media');
  await page.click('.wy-area .df-pp2-media', { position: { x: 20, y: 20 } });
  await page.fill('[data-wy-url]', BASE + '/assets/demo/palme.svg');
  await page.fill('[data-wy-text]', 'Robot de piscine');
  await page.click('.wy-pop-actions .btn:not(.btn-light)');
  // image déplacée puis agrandie à la souris (coin bas droit) : placement libre, proportions gardées
  await page.waitForTimeout(200);
  const mImg = page.locator('.wy-area .df-pp2-media img');
  let mb = await mImg.boundingBox();
  await page.mouse.click(mb.x + mb.width / 2, mb.y + 30);
  await page.click('.wy-pop-actions .btn-light:not(.btn-danger-soft)');
  mb = await mImg.boundingBox();
  await page.mouse.move(mb.x + mb.width / 2, mb.y + 30); await page.mouse.down(); await page.mouse.move(mb.x + mb.width / 2 + 30, mb.y + 50, { steps: 6 }); await page.mouse.up();
  await page.evaluate(() => document.querySelector('.wy-area').scrollIntoView({ block: 'center' }));
  await page.waitForTimeout(150);
  const r1 = await mImg.boundingBox();
  const hSe = await page.locator('.wy-img-h-se').boundingBox();
  await page.mouse.move(hSe.x + 6, hSe.y + 6); await page.mouse.down(); await page.mouse.move(hSe.x - 40, hSe.y + 6, { steps: 6 }); await page.mouse.up();
  const r2 = await mImg.boundingBox();
  const freeStyle = await mImg.getAttribute('style') || '';
  check('popins : image de gauche déplacée et redimensionnée à la souris (proportions gardées, placement libre en %)',
    /left: [\d.]+%; top: [\d.]+%; width: [\d.]+%/.test(freeStyle) && (await page.getAttribute('.wy-area .df-pp2-media', 'class')).includes('df-pp2-free')
    && r2.width < r1.width - 20 && Math.abs(r2.height / r2.width - r1.height / r1.width) < 0.02 && await page.isVisible('.wy-img-frame'), freeStyle + ' ' + JSON.stringify([r1, r2]));
  // deuxième image ajoutée depuis le panneau, puis supprimée par le bouton rouge ; une troisième gardée
  const addImg = async (src) => {
    await page.evaluate(() => document.querySelector('.wy-area .df-pp2-media').scrollIntoView({ block: 'center' }));
    await page.waitForTimeout(100);
    const fb = await page.locator('.wy-area .df-pp2-media img').first().boundingBox();
    await page.mouse.click(fb.x + fb.width / 4, fb.y + fb.height / 2);
    await page.click('.wy-pop-actions .btn:has-text("Ajouter une autre image")');
    await page.fill('[data-wy-url]', BASE + src);
    await page.click('.wy-pop-actions .btn:not(.btn-light)');
    await page.waitForTimeout(300);
  };
  await addImg('/assets/demo/masque.svg');
  const nAfterAdd = await page.locator('.wy-area .df-pp2-media img').count();
  await page.locator('.wy-img-del').scrollIntoViewIfNeeded();
  await page.click('.wy-img-del');
  const nAfterDel = await page.locator('.wy-area .df-pp2-media img').count();
  await addImg('/assets/demo/tuba.svg');
  const multiStyles = await page.locator('.wy-area .df-pp2-media img').evaluateAll((a) => a.map((i) => i.getAttribute('style') || ''));
  check('popins : plusieurs images dans la colonne de gauche (ajout, suppression par le bouton rouge, placement libre pour chacune)',
    nAfterAdd === 2 && nAfterDel === 1 && multiStyles.length === 2 && multiStyles.every((st) => /left: [\d.]+%; top: [\d.]+%; width: [\d.]+%/.test(st)), JSON.stringify([nAfterAdd, nAfterDel, multiStyles]));
  await page.click('.wy-area button[data-df-code]');
  check('popins : panneau du code promo (titre, code prérempli)', await page.textContent('.wy-pop-title') === 'Bouton « Afficher le code promo »'
    && await page.inputValue('[data-wy-url]') === 'CODE15');
  await page.fill('[data-wy-url]', 'T15 !');
  await page.click('.wy-pop-actions .btn:not(.btn-light)');
  const badCode = await page.textContent('.wy-pop .wy-msg');
  await page.fill('[data-wy-url]', 'T15');
  await page.click('.wy-pop-actions .btn:not(.btn-light)');
  // bouton d'action : lance la recherche DeepFind avec des mots choisis (sans page de secours)
  await page.click('.wy-area a.df-pp2-cta');
  await page.selectOption('.wy-pop select >> nth=0', 'search');
  await page.fill('[data-wy-search]', 'palme');
  await page.fill('[data-wy-url]', '');
  await page.click('.wy-pop-actions .btn:not(.btn-light)');
  const tplHtml = await page.inputValue('[data-f=html]');
  check('popins : modèle 2 colonnes inséré (image de gauche, code promo contrôlé)', /Code promo : 1 à 40/.test(badCode) && tplHtml.includes('class="df-pp2"')
    && tplHtml.includes('data-df-search="palme"') && tplHtml.includes('df-pp2-free') && tplHtml.includes('/assets/demo/tuba.svg') && !tplHtml.includes('masque.svg') && tplHtml.includes('data-df-code="T15"') && tplHtml.includes('alt="Robot de piscine"') && tplHtml.includes('/assets/demo/palme.svg'), tplHtml.slice(0, 300));
  await page.screenshot({ path: OUT + '/popin-modele.png', fullPage: true });
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lv-open)')]);
  check('popins : popin HTML enregistrée (déclencheur, code promo gardés)', (await page.textContent('body')).includes('Popin « Popin sortie e2e » enregistrée')
    && await page.inputValue('[data-f=trigger_mode]') === 'exit' && (await page.inputValue('[data-f=html]')).includes('data-df-code="T15"'));
  const [pxc, pxp] = await popinCtx();
  await pxc.grantPermissions(['clipboard-read', 'clipboard-write'], { origin: BASE });
  await pxp.goto(BASE + '/boutique/sortie/robots.html');
  await pxp.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await pxp.waitForTimeout(1200);
  const beforeExit = await pxp.locator('.df-popin').count();
  // la souris quitte la page par le haut
  await pxp.evaluate(() => document.dispatchEvent(new MouseEvent('mouseout', { bubbles: true, clientX: 400, clientY: -2, relatedTarget: null })));
  await pxp.waitForSelector('.df-popin .df-pp2', { timeout: 3000 });
  check('popins : à la sortie seulement (rien avant, affichée quand la souris quitte la page par le haut)', beforeExit === 0);
  const twoCols = await pxp.evaluate(() => { const m = document.querySelector('.df-pp2-media').getBoundingClientRect(); const b = document.querySelector('.df-pp2-body').getBoundingClientRect(); return Math.abs(m.width - b.width) < 2 && Math.abs(m.top - b.top) < 1; });
  await pxp.click('.df-code-btn');
  await pxp.waitForSelector('.df-code-msg:not(:empty)');
  const shown = await pxp.evaluate(() => ({ text: document.querySelector('.df-code-btn').textContent, cls: document.querySelector('.df-code-btn').className, type: document.querySelector('.df-code-btn').type,
    open: !!document.querySelector('.df-popin'), msg: document.querySelector('.df-code-msg').textContent }));
  await pxp.click('.df-code-btn'); // deuxième clic : recopié, pas recompté
  await pxp.screenshot({ path: OUT + '/popin-code.png' });
  await pxp.click('.df-pp2-cta');
  await pxp.waitForFunction(() => !document.querySelector('.df-popin') && document.querySelector('.df-overlay') && !document.querySelector('.df-overlay').hidden, null, { timeout: 4000 }).catch(() => {});
  const searchOpened = await pxp.evaluate(() => ({ popin: !!document.querySelector('.df-popin'), overlay: !!document.querySelector('.df-overlay:not([hidden])'),
    q: (document.querySelector('input[name=q]') || {}).value, url: location.pathname }));
  check('popins : bouton « lancer une recherche » → popin fermée, fenêtre de recherche ouverte avec les mots choisis', !searchOpened.popin && searchOpened.overlay
    && searchOpened.q === 'palme' && searchOpened.url === '/boutique/sortie/robots.html', JSON.stringify(searchOpened));
  check('popins : 2 colonnes 50/50 ; code affiché et copié au clic, popin restée ouverte', twoCols && shown.text === 'T15' && shown.cls.includes('df-code-shown') && shown.type === 'button'
    && shown.open && /Code (copié|à recopier)/.test(shown.msg), JSON.stringify(shown));
  await pxc.close();
  let pxNums = [];
  for (let i = 0; i < 8; i++) {
    await page.goto(BASE + '/admin/popins');
    pxNums = await page.locator('.pp-table tbody tr:first-child td.num').evaluateAll((tds) => tds.map((td) => td.textContent.trim()));
    if (pxNums[5] === '1') { break; }
    await page.waitForTimeout(750);
  }
  // N°, affichages, clics, CTR, fermetures, codes
  check('popins : code affiché compté une fois (colonne « Codes »), affichage « à la sortie » dans la liste', pxNums[1] === '1' && pxNums[5] === '1'
    && (await page.textContent('.pp-table')).includes('à la sortie'), JSON.stringify(pxNums));
  await menuClick('form[action$="/admin/popins/delete"] button, .cr-delete-btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);

  // Gabarits de popin : page des gabarits (fournis, aperçu), popin créée depuis un gabarit, gabarit inséré et enregistré depuis l'éditeur,
  // modification, copie d'un gabarit fourni, suppression
  await page.goto(BASE + '/admin/popins/templates');
  while (await page.locator('form[action$="/admin/popins/templates/delete"] button').count()) {
    await page.click('form[action$="/admin/popins/templates/delete"] button');
    await Promise.all([page.waitForNavigation(), confirmModal()]);
  }
  const ptCards = await page.locator('[data-template-card^="b:"]').count();
  await page.click('[data-template-card="b:search1"] .pt-actions button[data-dialog-open]');
  const ptDlg = page.locator('dialog.pt-dialog[open]');
  await ptDlg.waitFor();
  const ptChips = await ptDlg.locator('.df-pp1 a.df-pp1-chip[data-df-search]').count();
  await page.screenshot({ path: OUT + '/popin-gabarits-apercu.png' });
  await ptDlg.locator('.modal-foot [data-dialog-close]').click();
  check('gabarits : 20 gabarits fournis (2 colonnes, contenu unique), aperçu à la taille réelle', ptCards === 20 && ptChips === 4
    && (await page.textContent('body')).includes('Aucun gabarit enregistré'), ptCards + ' / ' + ptChips);
  await page.screenshot({ path: OUT + '/popin-gabarits.png', fullPage: true });
  await page.click('[data-template-card="b:product2"] a[href*="template="]');
  await page.waitForSelector('.wy-area .df-pp2 a[data-df-search]');
  check('gabarits : popin créée à partir d\'un gabarit (contenu HTML, largeur conseillée)', await page.inputValue('[data-f=mode]') === 'code'
    && await page.inputValue('[data-f=max_width]') === '760' && (await page.inputValue('[data-f=html]')).includes('data-df-search="nouveautés"'));
  await page.click('.wy-btn-tpl');
  await page.click('.wy-tpl [data-wy-tpl="b:promo1"]');
  await confirmModal();
  await page.waitForSelector('.wy-area .df-pp1 button[data-df-code="FLASH20"]');
  check('gabarits : bouton « Gabarits » de l\'éditeur (remplacement confirmé, largeur reprise)', await page.inputValue('[data-f=max_width]') === '480'
    && await page.locator('.wy-tpl').isHidden());
  await page.click('.wy-area .df-pp1-title');
  await page.keyboard.press('End');
  await page.keyboard.type(' e2e');
  await page.click('.wy-btn-tpl');
  await page.fill('[data-wy-tpl-name]', 'Gabarit e2e');
  await page.click('[data-wy-tpl-save]');
  await page.waitForSelector('.wy-tpl [data-wy-tpl]:not([data-wy-tpl^="b:"])');
  const ptMsg1 = await page.textContent('.wy-tpl .wy-msg');
  await page.fill('[data-wy-tpl-name]', 'gabarit E2E');
  await page.click('[data-wy-tpl-save]');
  await confirmModal();
  await page.waitForFunction(() => /enregistré/.test(document.querySelector('.wy-tpl .wy-msg').textContent));
  check('gabarits : contenu enregistré comme gabarit depuis l\'éditeur (même nom : remplacement confirmé)', ptMsg1.includes('« Gabarit e2e » enregistré')
    && await page.locator('.wy-tpl [data-wy-tpl]:not([data-wy-tpl^="b:"])').count() === 1, ptMsg1);
  await page.screenshot({ path: OUT + '/popin-gabarits-editeur.png', fullPage: true });
  await page.goto(BASE + '/admin/popins/templates');
  const ptSaved = page.locator('[data-template-card]:not([data-template-card^="b:"])');
  check('gabarits : enregistré visible dans « Mes gabarits » (contenu modifié gardé)', await ptSaved.count() === 1
    && (await ptSaved.locator('.pt-name').textContent()) === 'gabarit E2E' && (await ptSaved.locator('.pt-thumb').innerHTML()).includes('-20 % pendant 48 h e2e'));
  await ptSaved.locator('a[href*="templates/edit"]').click();
  await page.waitForSelector('.wy-area .df-pp1');
  await page.fill('input[name=name]', 'Gabarit e2e modifié');
  await page.fill('[data-f=max_width]', '500');
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not([form])')]);
  check('gabarits : modification (nom, largeur, contenu gardé)', (await page.textContent('body')).includes('Gabarit « Gabarit e2e modifié » enregistré')
    && await page.inputValue('[data-f=max_width]') === '500' && (await page.inputValue('[data-f=html]')).includes('data-df-code="FLASH20"'));
  await page.goto(BASE + '/admin/popins/templates');
  await Promise.all([page.waitForNavigation(), page.click('[data-template-card="b:promo2r"] form[action$="/duplicate"] button')]);
  check('gabarits : gabarit fourni copié pour être modifié', await page.inputValue('input[name=name]') === 'Code promo · image à droite (copie)'
    && (await page.inputValue('[data-f=html]')).includes('df-pp2-rev'));
  await page.click('.cr-delete-btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  check('gabarits : suppression', (await page.textContent('body')).includes('Gabarit « Code promo · image à droite (copie) » supprimé')
    && await page.locator('[data-template-card]:not([data-template-card^="b:"])').count() === 1);
  await page.click('form[action$="/admin/popins/templates/delete"] button');
  await Promise.all([page.waitForNavigation(), confirmModal()]);

  // Popin « Produit » : gabarit fiche, référence saisie, données du flux sur le site, popin absente si produit introuvable
  const mkPfPopin = async (name, ref, path) => {
    await page.goto(BASE + '/admin/popins/edit');
    await page.fill('[data-f=name]', name);
    await page.check('input[name=pp_pages][value=custom]');
    await page.fill('[data-urls=urls] .pr-url-text', path);
    await page.fill('[data-f=delay_seconds]', '0');
    await page.selectOption('[data-f=mode]', 'code');
    await page.click('.wy-btn-tpl');
    await page.click('.wy-tpl [data-wy-tpl="b:pcard1"]');
    await page.waitForSelector('.wy-area .df-pf .df-pf-sku');
    await page.click('.wy-area .df-pf-sku', { clickCount: 3 });
    await page.keyboard.type(ref);
    await page.click('[data-f=name]');
    await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lv-open)')]);
    return (await page.textContent('body')).replace(/\s+/g, ' ');
  };
  const msgOk = await mkPfPopin('Popin produit ok', 'c4-predator-40-41', '/boutique/produit-ok/');
  const pfHtml = await page.inputValue('[data-f=html]');
  check('popin produit : référence enregistrée dans le HTML, enregistrement sans avertissement', pfHtml.includes('<p class="df-pf-ref df-pf-sku">c4-predator-40-41</p>') && !msgOk.includes('introuvable'), pfHtml.slice(-260));
  const msgKo = await mkPfPopin('Popin produit ko', 'REF-ZZ-INCONNUE', '/boutique/produit-ko/');
  check('popin produit : avertissement à l\'enregistrement si référence introuvable', msgKo.includes('produit introuvable, masqué ou en rupture de stock (REF-ZZ-INCONNUE)'), (msgKo.match(/Popin « Popin produit ko[^.]*.[^.]*.[^.]*/) || [msgKo.slice(0,100)])[0]);
  const [pfc, pp] = await popinCtx();
  const pfReqs = [];
  pp.on('request', (r) => { if (r.url().includes('df-product.svg')) { pfReqs.push(r.url()); } });
  await pp.goto(BASE + '/boutique/produit-ok/page.html');
  await pp.waitForSelector('.df-popin .df-pf', { timeout: 6000 }).catch(() => {});
  const pfShown = await pp.evaluate(() => { const q = (s) => (document.querySelector('.df-popin ' + s) || {}); return {
    name: q('.df-pf-name').textContent, price: q('.df-pf-price').textContent, old: q('.df-pf-old').textContent || null, img: q('img.df-pf-img').src,
    href: q('a.df-pf-link').href, brand: q('.df-pf-brand').textContent || null, stock: q('.df-pf-stock').textContent }; });
  await pp.waitForTimeout(500);
  await pp.screenshot({ path: OUT + '/popin-produit.png' });
  check('popin produit : nom, prix (€), image et lien du produit remplis sur le site, image d\'exemple jamais chargée',
    pfShown.name && pfShown.name !== 'Nom du produit' && /€/.test(pfShown.price || '') && pfShown.price !== '39,90 €' && /^https?:/.test(pfShown.img || '') && !/df-product\.svg/.test(pfShown.img)
    && pfShown.href && !pfShown.href.endsWith('#') && pfReqs.length === 0, JSON.stringify(pfShown) + ' ' + pfReqs.join(','));
  await pp.goto(BASE + '/boutique/produit-ko/page.html');
  await pp.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await pp.waitForTimeout(1500);
  check('popin produit : référence introuvable → popin non affichée', await pp.locator('.df-popin').count() === 0);
  await pfc.close();
  for (const nm of ['Popin produit ok', 'Popin produit ko']) {
    await page.goto(BASE + '/admin/popins');
    await menuClick('.row-menu-danger[data-confirm*="' + nm + '"]');
    await Promise.all([page.waitForNavigation(), confirmModal()]);
  }

  // Gabarit « Produit » : choix du produit dans l'éditeur (recherche dans le catalogue, SKU enfant)
  await page.goto(BASE + '/admin/popins/edit');
  await page.fill('[data-f=name]', 'Popin choix produit');
  await page.selectOption('[data-f=mode]', 'code');
  await page.click('.wy-btn-tpl');
  await page.click('.wy-tpl [data-wy-tpl="b:pcompact1"]');
  await page.waitForSelector('.wy-pf-pop:not([hidden]) [data-pf-search]');
  const pkFocused = await page.evaluate(() => document.activeElement && document.activeElement.hasAttribute('data-pf-search'));
  await page.fill('[data-pf-search]', 'predator');
  await page.waitForSelector('.wy-pf-item');
  await page.screenshot({ path: OUT + '/pick-list.png' });
  const pkFirst = await page.textContent('.wy-pf-item');
  await page.click('.wy-pf-item >> nth=0');
  const pkEd = await page.evaluate(() => { const b = document.querySelector('.wy-area .df-pf'); return { sku: b.querySelector('.df-pf-sku').textContent, name: b.querySelector('.df-pf-name').textContent,
    price: b.querySelector('.df-pf-price').textContent, img: b.querySelector('img.df-pf-img').getAttribute('src'), href: b.querySelector('a.df-pf-link').getAttribute('href'), closed: document.querySelector('.wy-pf-pop').hidden }; });
  check('choix du produit : panneau ouvert à l\'insertion (recherche active), produit choisi → référence et aperçu remplis', pkFocused && pkEd.sku === 'C4-PREDATOR' && /Predator/.test(pkEd.name)
    && /378,99/.test(pkEd.price) && /palme\.svg/.test(pkEd.img) && /c4-predator/.test(pkEd.href) && pkEd.closed, JSON.stringify([pkFirst, pkEd]));
  await page.screenshot({ path: OUT + '/pick-done.png' });
  // zoom photo : clic sur la photo → panneau, bouton 160 %
  await page.click('.wy-area img.df-pf-img');
  await page.waitForSelector('.wy-pf-pop:not([hidden]) [data-pf-zoom="160"]');
  await page.click('[data-pf-zoom="160"]');
  const pkZoom = await page.evaluate(() => { const m = document.querySelector('.wy-area .df-pf-media'); const img = m.querySelector('img');
    return { cls: m.className, pressed: document.querySelector('[data-pf-zoom="160"]').getAttribute('aria-pressed'), tr: getComputedStyle(img).transform,
      html: document.querySelector('[data-f=html]').value.includes('df-pf-zoom-160') }; });
  check('choix du produit : zoom photo 160 % (classe enregistrée, image agrandie, bouton actif)', /df-pf-zoom-160/.test(pkZoom.cls) && pkZoom.pressed === 'true' && /matrix\(1\.6/.test(pkZoom.tr) && pkZoom.html, JSON.stringify(pkZoom));
  await page.screenshot({ path: OUT + '/pick-zoom.png' });
  await page.keyboard.press('Escape');
  check('choix du produit : Échap ferme le panneau (focus sur un bouton du panneau)', await page.evaluate(() => document.querySelector('.wy-pf-pop').hidden));
  // changer : clic sur la référence, SKU enfant
  await page.click('.wy-area .df-pf-sku');
  await page.waitForSelector('.wy-pf-pop:not([hidden])');
  await page.fill('[data-pf-search]', 'c4-predator-40-41');
  await page.waitForSelector('.wy-pf-item[data-pf-ref="C4-PREDATOR-40-41"]');
  await page.keyboard.press('Enter');
  const pkSku2 = await page.textContent('.wy-area .df-pf-sku');
  const pkHtml = await page.inputValue('[data-f=html]');
  check('choix du produit : clic sur la référence, SKU enfant choisi (Entrée), enregistré dans le HTML', pkSku2 === 'C4-PREDATOR-40-41' && pkHtml.includes('<p class="df-pf-ref df-pf-sku">C4-PREDATOR-40-41</p>'), pkSku2 + ' ' + pkHtml.slice(-200));
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lv-open)')]);
  const pkBody = (await page.textContent('body')).replace(/\s+/g, ' ');
  check('choix du produit : popin enregistrée sans avertissement, référence gardée', pkBody.includes('Popin « Popin choix produit » enregistrée') && !pkBody.includes('introuvable')
    && (await page.inputValue('[data-f=html]')).includes('C4-PREDATOR-40-41') && (await page.inputValue('[data-f=html]')).includes('df-pf-zoom-160'));
  await page.goto(BASE + '/admin/popins');
  await menuClick('.row-menu-danger[data-confirm*="Popin choix produit"]');
  await Promise.all([page.waitForNavigation(), confirmModal()]);

  // Imports › Trouver un produit dans les flux (SKU enfant) : flux, extrait XML, ligne surlignée visible
  await page.goto(BASE + '/admin/imports');
  await page.fill('#imp-find-q', 'c4-predator-40-41');
  await Promise.all([page.waitForNavigation(), page.click('.imp-find button')]);
  await page.waitForLoadState('load');
  const ffInfo = await page.evaluate(() => { const pre = document.querySelector('.ff-xml'); const hit = pre && pre.querySelector('.ff-hit');
    const pr = pre && pre.getBoundingClientRect(); const hr = hit && hit.getBoundingClientRect();
    return { summary: (document.querySelector('.ff-summary') || {}).textContent || '', hit: hit ? hit.textContent : '', visible: !!(pr && hr && hr.top >= pr.top && hr.bottom <= pr.bottom),
      path: (document.querySelector('.ff-file code') || {}).textContent || '' }; });
  await page.screenshot({ path: OUT + '/imports-trouver.png' });
  check('imports : produit trouvé dans le flux par SKU enfant (parent indiqué, extrait XML, ligne surlignée visible)', /déclinaison \(SKU enfant\) du produit C4-PREDATOR/.test(ffInfo.summary.replace(/\s+/g, ' '))
    && ffInfo.hit.includes('<sku>C4-PREDATOR-40-41</sku>') && ffInfo.visible && ffInfo.path === 'product/variants/variant[2]/sku', JSON.stringify(ffInfo).slice(0, 400));
  // Historique des modifications du produit dans les fichiers gardés (page, filtre, export CSV)
  await Promise.all([page.waitForNavigation(), page.click('.ff-changes >> nth=0')]);
  const ffhText = (await page.textContent('main')).replace(/\s+/g, ' ');
  const ffhCsv = await (await page.request.get(page.url() + '&csv=1')).text();
  check('imports : historique des modifications du produit (fichiers gardés lus, déclinaison suivie, export CSV)',
    /C4-PREDATOR-40-41 dans le flux produits_fr : \d+ modification\(s\) de champ, sur [2-9]\d* import\(s\) lus/i.test(ffhText) && ffhText.includes('seule cette déclinaison est suivie')
    && ffhText.includes('premier fichier lu') && ffhCsv.includes('Date;Import;Type;Événement'), ffhText.slice(0, 500) + ' | ' + ffhCsv.slice(0, 120));

  // Menu ⋯ des listes : dupliquer, copier vers un autre projet (ajoutée désactivée, puis remplacement)
  await page.goto(BASE + '/admin/popins/edit');
  await page.fill('[data-f=name]', 'Popin menu e2e');
  await page.fill('[data-f=image_desktop]', BASE + '/assets/demo/palme.svg');
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lv-open):not([form])')]);
  await page.goto(BASE + '/admin/popins');
  await page.click('.pp-table tbody tr:first-child .row-menu > summary');
  await page.locator('body > .row-menu-list [role=menuitem]').first().waitFor();
  const rmItems = await page.locator('body > .row-menu-list [role=menuitem]').allTextContents();
  const rmBox = await page.locator('body > .row-menu-list').boundingBox();
  const rmBtn = await page.locator('.pp-table tbody tr:first-child .row-menu > summary').boundingBox();
  await page.screenshot({ path: OUT + '/menu-actions.png' });
  check('menu ⋯ : Modifier, Dupliquer, Copier vers un projet, Supprimer (affiché sous le bouton)', rmItems.map((t) => t.trim()).join('|') === 'Modifier|Dupliquer|Copier vers un projet…|Supprimer'
    && rmBox && rmBox.width > 150 && rmBox.x >= 0 && rmBox.x + rmBox.width <= 1440 && Math.abs(rmBox.y - (rmBtn.y + rmBtn.height + 4)) < 2, JSON.stringify([rmItems, rmBox, rmBtn]));
  await page.keyboard.press('Escape');
  await Promise.all([page.waitForNavigation(), menuClick('.pp-table tbody tr:first-child .row-menu-list button:has-text("Dupliquer")')]);
  check('menu ⋯ : dupliquer → copie désactivée ouverte', await page.inputValue('[data-f=name]') === 'Popin menu e2e (copie)' && !(await page.isChecked('[data-f=active]')));
  for (const mode of ['copy', 'replace']) {
    await page.goto(BASE + '/admin/popins');
    await menuClick('.pp-table tbody tr:first-child .row-menu-list button[data-dialog-open=copy-dialog]');
    await page.waitForSelector('#copy-dialog[open]');
    await page.selectOption('#copy-dialog select[name=project]', { label: 'Projet Test' });
    await page.check('#copy-dialog input[name=on_conflict][value=' + mode + ']');
    await Promise.all([page.waitForNavigation(), page.click('#copy-dialog .modal-foot button.btn:not(.btn-light)')]);
  }
  const cpMsg = await page.textContent('body');
  check('menu ⋯ : copie vers le projet Test (même nom : remplacée)', cpMsg.includes('« Popin menu e2e » remplacé dans le projet « Projet Test »'), cpMsg.slice(0, 200));
  await Promise.all([page.waitForNavigation(), page.selectOption('.project-switch select', { label: 'Projet Test' })]);
  await page.goto(BASE + '/admin/popins');
  const tRows = await page.locator('.pp-table tbody tr[data-row]').count();
  const tOff = !(await page.isChecked('.pp-table tbody tr:first-child input[role=switch]'));
  check('menu ⋯ : popin présente une seule fois dans le projet Test, désactivée', tRows === 1 && tOff && (await page.textContent('.pp-table tbody')).includes('Popin menu e2e'), tRows);
  await menuClick('.pp-table tbody tr:first-child form[action$="/admin/popins/delete"] button');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  await Promise.all([page.waitForNavigation(), page.selectOption('.project-switch select', { label: 'Production' })]);
  await page.goto(BASE + '/admin/popins');
  while (await page.locator('.pp-table form[action$="/admin/popins/delete"] button').count()) {
    await menuClick('.pp-table form[action$="/admin/popins/delete"] button');
    await Promise.all([page.waitForNavigation(), confirmModal()]);
  }

  // Bannières du site : création (emplacement, classe, CSS, nouvel onglet), insertion sur un faux site, vue et clic comptés,
  // recherche et statut dans la liste, duplication
  await page.goto(BASE + '/admin/site-banners/edit');
  await page.fill('[data-f=name]', 'Bannière site e2e');
  await page.check('input[name=pp_pages][value=custom]');
  await page.fill('[data-urls=urls] .pr-url-text', '/boutique/');
  await page.fill('[data-f=selector]', 'h1');
  await page.selectOption('[data-f=insert_mode]', 'after');
  await page.fill('[data-f=image_desktop]', BASE + '/assets/demo/palme.svg');
  await page.fill('[data-f=alt]', 'Bannière soldes');
  await page.fill('[data-f=link_url]', BASE + '/boutique/soldes.html');
  await page.selectOption('[data-f=link_target]', '_blank');
  await page.fill('[data-f=css_class]', 'promo-x  mb-4 <b>');
  await page.fill('[data-f=custom_css]', '.promo-x { outline: 3px solid rgb(255, 0, 0); }\n@import url(x.css);');
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not([form])')]);
  check('bannières du site : créée (CSS nettoyé)', (await page.textContent('body')).includes('Bannière « Bannière site e2e » enregistrée')
    && await page.inputValue('[data-f=css_class]') === 'promo-x mb-4' && !(await page.inputValue('[data-f=custom_css]')).includes('@import')
    && await page.inputValue('[data-f=link_target]') === '_blank');
  const sbId = Number(new URL(page.url()).searchParams.get('id'));
  const [sbc, sbp] = await popinCtx();
  await sbp.goto(BASE + '/boutique/palmes.html');
  await sbp.waitForSelector('.df-site-banner .df-sb-img', { timeout: 6000 });
  const sbInfo = await sbp.evaluate(() => {
    const b = document.querySelector('.df-site-banner');
    return { afterH1: b.previousElementSibling && b.previousElementSibling.tagName === 'H1', cls: b.className, target: b.querySelector('a').target,
      outline: getComputedStyle(b).outlineColor, alt: b.querySelector('img').alt };
  });
  check('bannières du site : insérée après le bloc, classes, CSS et nouvel onglet', sbInfo.afterH1 && sbInfo.cls.includes('df-site-banner-' + sbId)
    && sbInfo.cls.includes('promo-x') && sbInfo.cls.includes('mb-4') && sbInfo.target === '_blank' && sbInfo.outline === 'rgb(255, 0, 0)' && sbInfo.alt === 'Bannière soldes', JSON.stringify(sbInfo));
  // thème qui recopie le bloc après le chargement (innerHTML) : la bannière d'origine, image chargée, est remise avant l'affichage
  const sbKeep = await sbp.evaluate(() => new Promise((resolve) => {
    const b = document.querySelector('.df-site-banner');
    b.__dfOrig = true;
    const p = b.parentNode;
    p.innerHTML = p.innerHTML;
    requestAnimationFrame(() => {
      const all = document.querySelectorAll('.df-site-banner');
      const img = all[0] && all[0].querySelector('img');
      resolve({ n: all.length, same: !!(all[0] && all[0].__dfOrig), loaded: !!(img && img.complete && img.naturalWidth > 0) });
    });
  }));
  check('bannières du site : bloc reconstruit par le thème → bannière d\'origine remise aussitôt (pas de clignotement)', sbKeep.n === 1 && sbKeep.same && sbKeep.loaded, JSON.stringify(sbKeep));
  await sbp.screenshot({ path: OUT + '/banniere-site.png' });
  const [sbPopup] = await Promise.all([sbc.waitForEvent('page'), sbp.click('.df-site-banner a')]);
  await sbPopup.waitForLoadState();
  check('bannières du site : clic → page de destination dans un nouvel onglet', sbPopup.url().endsWith('/boutique/soldes.html'));
  await sbc.close();
  await page.waitForTimeout(500);
  await page.goto(BASE + '/admin/site-banners?q=site+e2e');
  const sbNums = await page.locator('.sb-table tbody tr:first-child td.num').evaluateAll((tds) => tds.map((td) => td.textContent.trim()));
  // N°, vues, clics, CTR
  check('bannières du site : recherche, statut « En ligne », vue(s) et 1 clic comptés', (await page.textContent('.sb-table tbody')).includes('En ligne')
    && Number(sbNums[1]) >= 1 && sbNums[2] === '1', JSON.stringify(sbNums));
  await page.screenshot({ path: OUT + '/bannieres-site-liste.png', fullPage: true });
  await Promise.all([page.waitForNavigation(), menuClick('.sb-table tbody tr:first-child form[action$="/items/duplicate"] button')]);
  check('bannières du site : duplication (copie désactivée)', await page.inputValue('[data-f=name]') === 'Bannière site e2e (copie)'
    && !(await page.isChecked('[data-f=active]')) && await page.inputValue('[data-f=selector]') === 'h1');
  await page.goto(BASE + '/admin/site-banners?status=off');
  check('bannières du site : onglet « Désactivée » (la copie seule)', (await page.locator('.sb-table tbody tr[data-row]').count()) === 1
    && (await page.textContent('.sb-table tbody')).includes('(copie)'));
  await page.goto(BASE + '/admin/site-banners?q=aucune-banniere-zz');
  check('bannières du site : recherche sans résultat', (await page.textContent('.sb-table tbody')).includes('Aucune bannière ne correspond'));
  for (let i = 0; i < 2; i++) {
    await page.goto(BASE + '/admin/site-banners');
    await menuClick('.sb-table tbody tr:first-child form[action$="/delete"] button');
    await Promise.all([page.waitForNavigation(), confirmModal()]);
  }
  check('bannières du site : suppression', (await page.textContent('body')).includes('Bannière supprimée') && await page.locator('.sb-table tbody tr[data-row]').count() === 0);

  // Popin au contenu HTML rédigé dans l'éditeur visuel (titre, texte, bouton), puis vérifié en code et sur le site
  await page.goto(BASE + '/admin/popins/edit');
  await page.fill('[data-f=name]', 'Popin éditeur');
  await page.selectOption('[data-f=mode]', 'code');
  await page.fill('[data-f=delay_seconds]', '0');
  await page.fill('[data-f=min_height]', '360');
  await page.click('.wy-area');
  await page.keyboard.type('Livraison offerte');
  await page.selectOption('.wy-block', 'h2');
  await page.keyboard.press('End');
  await page.keyboard.press('Enter');
  await page.keyboard.type('Dès 50 € d\'achat, ');
  await page.click('.wy-btn[aria-label="Gras"]');
  await page.keyboard.type('partout en France');
  await page.keyboard.press('Enter');
  await page.click('.wy-btn[aria-label="Bouton (lien mis en avant)"]');
  await page.fill('[data-wy-url]', BASE + '/boutique/soldes.html');
  await page.fill('[data-wy-text]', 'J\'en profite');
  await page.click('.wy-pop .btn:not(.btn-light)');
  const wyHtml = await page.inputValue('[data-f=html]');
  check('éditeur visuel : titre, gras et bouton écrits dans le HTML', /<h2>Livraison offerte<\/h2>/.test(wyHtml) && /<b>partout en France<\/b>|<strong>partout en France<\/strong>/.test(wyHtml)
    && wyHtml.includes('/boutique/soldes.html') && wyHtml.includes('J\'en profite') && !/<p><br><\/p>$/.test(wyHtml));
  await page.screenshot({ path: OUT + '/editeur-visuel.png', fullPage: false, clip: { x: 0, y: Math.max(0, (await page.locator('.wy').boundingBox()).y - 140), width: 1440, height: 700 } });
  await page.click('[data-wy-tab=code]');
  await page.fill('[data-f=html]', wyHtml + '<p>Ajout en code</p><script>alert(1)</script>');
  await page.click('[data-wy-tab=visual]');
  check('éditeur visuel : modification du code reprise, script ignoré', (await page.textContent('.wy-area')).includes('Ajout en code') && await page.locator('.wy-area script').count() === 0);
  await page.click('.wy-area h2');
  // aperçu direct : la popin non enregistrée, dessinée par le vrai widget, en format ordinateur puis mobile
  await page.click('[data-live-preview]');
  const lpf = page.frameLocator('.lv-dialog .lv-frame');
  await lpf.locator('.df-popin .df-popin-html h2').waitFor({ timeout: 5000 });
  const lpDesk = await lpf.locator('.df-popin-box').boundingBox();
  const lpTitle = await lpf.locator('.df-popin-html h2').textContent();
  await page.waitForTimeout(400);
  await page.screenshot({ path: OUT + '/apercu-popin-ordinateur.png' });
  await page.click('.lv-sw[data-device=mobile]');
  await page.waitForTimeout(500);
  const lpMob = await page.frameLocator('.lv-dialog .lv-frame').locator('.df-popin-box').evaluate((n) => n.getBoundingClientRect().width);
  const lpFrameW = await page.evaluate(() => document.querySelector('.lv-dialog .lv-frame').style.width);
  await page.screenshot({ path: OUT + '/apercu-popin-mobile.png' });
  check('aperçu direct : popin non enregistrée dessinée par le widget, ordinateur puis mobile', lpTitle === 'Livraison offerte' && lpDesk !== null
    && lpFrameW === '390px' && lpMob <= 390 - 31 && lpMob > 300);
  await page.click('.lv-dialog .lv-actions .btn:not(.btn-light)');
  await page.evaluate(() => localStorage.removeItem('df-lp-device'));
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lv-open)')]);
  check('éditeur visuel : popin enregistrée, contenu réaffiché', (await page.textContent('body')).includes('Popin « Popin éditeur » enregistrée')
    && (await page.textContent('.wy-area')).includes('Livraison offerte') && !(await page.inputValue('[data-f=html]')).includes('script'));
  const [pc3, pp3] = await popinCtx();
  await pp3.goto(BASE + '/boutique/plongee.html');
  await pp3.waitForSelector('.df-popin .df-popin-html h2', { timeout: 5000 });
  check('éditeur visuel : contenu affiché sur le site (titre, bouton)', (await pp3.textContent('.df-popin-html h2')) === 'Livraison offerte'
    && (await pp3.getAttribute('.df-popin-html a', 'href')).endsWith('/boutique/soldes.html')
    && await pp3.evaluate(() => getComputedStyle(document.querySelector('.df-popin-html a.df-btn')).textDecorationLine) === 'none');
  await pp3.waitForTimeout(400); // fin de l'animation d'ouverture
  const hBox = await pp3.locator('.df-popin-box').boundingBox();
  check('popins : hauteur minimale respectée (360 px), contenu centré', Math.round(hBox.height) >= 360
    && await pp3.evaluate(() => { const b = document.querySelector('.df-popin-box').getBoundingClientRect(); const c = document.querySelector('.df-popin-html').getBoundingClientRect(); return c.top - b.top > 20 && Math.abs((c.top - b.top) - (b.bottom - c.bottom)) < 3; }));
  await pp3.waitForTimeout(400);
  await pp3.screenshot({ path: OUT + '/popin-html-site.png' });
  await pc3.close();
  await menuClick('form[action$="/admin/popins/delete"] button, .cr-delete-btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);

  // Carrousels de produits : création (produit épinglé, tri), aperçu, affichage sur un faux site (emplacement, défilement, glisser,
  // vues et clics), mobile, historique personnalisé avec consentement
  await page.goto(BASE + '/admin/carousels/edit');
  await page.fill('[data-f=name]', 'Carrousel e2e');
  await page.fill('[data-f=selector]', '#reco');
  await page.selectOption('[data-f=insert_mode]', 'after');
  await page.fill('[data-f=title]', 'Nos coups de cœur');
  await page.fill('[data-f=title_class]', 'titre-theme md:text-3xl');
  await page.fill('[data-f=more_url]', '/boutique/promos.html');
  await page.fill('[data-item-search]', 'predator');
  await page.waitForSelector('.ca-result');
  await page.click('.ca-result >> nth=0');
  await page.selectOption('[data-f=sort_by]', 'sales');
  await page.fill('[data-f=max_items]', '8');
  await page.click('[data-preview-run]');
  await page.waitForSelector('.ca-pcard');
  const pinnedSku = await page.getAttribute('.ca-item', 'data-sku');
  const pvCount = await page.locator('.ca-pcard').count();
  check('carrousels : aperçu des produits (épinglé en tête, nombre)', pvCount === 8 && (await page.textContent('.ca-pcard >> nth=0')).includes(pinnedSku));
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lv-open)')]);
  check('carrousels : carrousel créé et réaffiché', (await page.textContent('body')).includes('Carrousel « Carrousel e2e » enregistré')
    && await page.inputValue('[data-f=selector]') === '#reco' && await page.locator('.ca-item').count() === 1);
  await page.screenshot({ path: OUT + '/carrousel-fiche.png', fullPage: true });
  check('fiches : « Supprimer » aligné avec « Enregistrer » (carrousel)', await deleteAligned());
  check('carrousels : liste de contrôle nommée comme telle', (await page.textContent('.ca-preview-head')).includes('Liste des produits sélectionnés (contrôle)'));
  await page.click('[data-live-preview-alt]'); // « Voir le rendu réel » depuis la liste de contrôle
  const lcf = page.frameLocator('.lv-dialog .lv-frame');
  await lcf.locator('#df-preview-slot .df-carousel .df-card >> nth=0').waitFor({ timeout: 5000 });
  const lcCards = await lcf.locator('.df-carousel .df-card').count();
  const lcTitle = await lcf.locator('.df-car-title').textContent();
  await page.waitForTimeout(400);
  await page.screenshot({ path: OUT + '/apercu-carrousel-ordinateur.png' });
  await page.click('.lv-sw[data-device=mobile]');
  await page.waitForTimeout(600);
  const lcMob = await page.frameLocator('.lv-dialog .lv-frame').locator('.df-car-next').evaluate((n) => getComputedStyle(n).display);
  await page.screenshot({ path: OUT + '/apercu-carrousel-mobile.png' });
  check('aperçu direct : carrousel dessiné dans une page fictive (8 produits, titre), mobile sans flèches', lcCards === 8 && lcTitle === 'Nos coups de cœur' && lcMob === 'none');
  await page.click('.lv-dialog .lv-actions .btn:not(.btn-light)');
  await page.evaluate(() => localStorage.removeItem('df-lp-device'));
  // modèle de carte propre au carrousel : visible dans l'aperçu, puis retour au modèle par défaut
  const tplDefault = await page.getAttribute('[data-card-tpl]', 'data-default-desktop');
  const tplStart = await page.inputValue('[data-f=card_template]');
  const wrapShown = (await page.textContent('[data-card-tpl] .tpl-wrap')).includes('<a class="df-card" href="') && await page.getAttribute('[data-f=card_link]', 'placeholder') === '{{url}}';
  await page.fill('[data-f=card_template]', '<div class="df-name perso-nom">{{name}}</div>\n<div class="perso-prix">{{price}}</div>\n<small class="perso-url">{{url}}</small>');
  await page.click('[data-live-preview]');
  await page.frameLocator('.lv-dialog .lv-frame').locator('.df-carousel .df-card .perso-prix >> nth=0').waitFor({ timeout: 5000 });
  const persoN = await page.frameLocator('.lv-dialog .lv-frame').locator('.df-carousel .perso-prix').count();
  const persoImg = await page.frameLocator('.lv-dialog .lv-frame').locator('.df-carousel .df-media').count();
  const persoUrl = await page.frameLocator('.lv-dialog .lv-frame').locator('.df-carousel .perso-url >> nth=0').textContent();
  await page.waitForTimeout(300);
  await page.screenshot({ path: OUT + '/apercu-carrousel-modele.png' });
  await page.click('.lv-dialog .lv-actions .btn:not(.btn-light)');
  // lien de la carte du carrousel : paramètres ajoutés à l'adresse du produit, puis chemin seul
  await page.fill('[data-f=card_link]', '{{url}}?utm_campaign=carrousel&ref={{sku}}');
  await page.click('[data-live-preview]');
  await page.frameLocator('.lv-dialog .lv-frame').locator('.df-carousel .df-card >> nth=0').waitFor({ timeout: 5000 });
  await page.waitForTimeout(300);
  const linkParams = await page.frameLocator('.lv-dialog .lv-frame').locator('.df-carousel .df-card >> nth=0').getAttribute('href');
  await page.click('.lv-dialog .lv-actions .btn:not(.btn-light)');
  await page.fill('[data-f=card_link]', '{{url_path}}');
  await page.click('[data-live-preview]');
  await page.waitForTimeout(800);
  const linkPath = await page.frameLocator('.lv-dialog .lv-frame').locator('.df-carousel .df-card >> nth=0').getAttribute('href');
  await page.click('.lv-dialog .lv-actions .btn:not(.btn-light)');
  check('carrousels : lien de la carte modifiable ({{url}} + paramètres, {{url_path}})', /^https:\/\/www\.example\.com\/[^?#]+\?utm_campaign=carrousel&ref=[A-Z0-9-]+$/.test(linkParams)
    && new URL(linkPath).origin === new URL(BASE).origin && new URL(linkPath).pathname.endsWith('.html'));
  await page.click('[data-tpl-reset]');
  check('carrousels : modèle de carte modifiable (aperçu, lien {{url}} affiché et utilisable), « revenir au modèle par défaut »', tplStart === tplDefault && persoN === 8 && persoImg === 0
    && wrapShown && /^https:\/\/www\.example\.com\//.test(persoUrl)
    && await page.inputValue('[data-f=card_template]') === tplDefault);
  const hFrame = (await page.request.get(BASE + '/admin/live-preview?type=carousel')).headers();
  const hOther = (await page.request.get(BASE + '/admin/carousels')).headers();
  check('aperçu direct : seule la page d\'aperçu peut s\'afficher dans un cadre, et seulement dans l\'extranet',
    hFrame['x-frame-options'] === 'SAMEORIGIN' && hFrame['content-security-policy'].includes("frame-ancestors 'self'")
    && hOther['x-frame-options'] === 'DENY' && hOther['content-security-policy'].includes("frame-ancestors 'none'"));
  const shopCar = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Boutique</title>'
    + '<style>body{font-family:system-ui,sans-serif;margin:0;padding:24px;max-width:1200px;margin:auto}</style></head><body>'
    + '<input name="q"><h1>Boutique</h1><div id="reco"><p>Bloc du thème</p></div><div id="reco2"></div><p>Suite de la page</p>'
    + '<script src="' + BASE + '/widget/deepfind.js?v=28" data-key="' + siteKey + '" data-lang="fr"></script></body></html>';
  const carCtx = async (opts) => {
    const cc = await browser.newContext(Object.assign({ userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36', viewport: { width: 1280, height: 900 } }, opts || {}));
    await cc.route(/\/boutique\//, (r) => r.fulfill({ contentType: 'text/html', body: shopCar }));
    await cc.route(/www\.example\.com/, (r) => r.fulfill({ contentType: 'text/html', body: '<!doctype html><title>Produit</title><h1>Fiche produit</h1>' }));
    const cp = await cc.newPage();
    cp.on('pageerror', (e) => errors.push('JS carrousel : ' + e.message));
    return [cc, cp];
  };
  const [cc1, cp1] = await carCtx();
  await cp1.goto(BASE + '/boutique/plongee.html');
  await cp1.waitForSelector('.df-carousel .df-card', { timeout: 5000 });
  const placed = await cp1.evaluate(() => { const r = document.getElementById('reco'); return r.nextElementSibling && r.nextElementSibling.classList.contains('df-carousel'); });
  const nCards = await cp1.locator('.df-carousel .df-card').count();
  check('carrousels : inséré après le bloc #reco, titre, lien, produits (épinglé en tête)', placed && nCards === 8
    && (await cp1.textContent('.df-car-title')) === 'Nos coups de cœur' && (await cp1.getAttribute('.df-car-more', 'href')) === '/boutique/promos.html'
    && (await cp1.getAttribute('.df-car-title', 'class')) === 'df-car-title df-car-title-own titre-theme md:text-3xl'
    && (await cp1.textContent('.df-carousel .df-card >> nth=0')).length > 0);
  await cp1.waitForTimeout(400);
  await cp1.screenshot({ path: OUT + '/carrousel-site.png' });
  const left0 = await cp1.evaluate(() => document.querySelector('.df-car-track').scrollLeft);
  const prevHidden = await cp1.evaluate(() => document.querySelector('.df-car-prev').disabled);
  await cp1.click('.df-car-next');
  await cp1.waitForTimeout(700);
  const left1 = await cp1.evaluate(() => document.querySelector('.df-car-track').scrollLeft);
  const tb = await cp1.locator('.df-car-track').boundingBox();
  // au bout du bandeau après « suivant » : glisser vers la droite ramène en arrière
  await cp1.mouse.move(tb.x + tb.width * 0.3, tb.y + tb.height / 2);
  await cp1.mouse.down();
  await cp1.mouse.move(tb.x + tb.width * 0.6, tb.y + tb.height / 2, { steps: 8 });
  await cp1.mouse.up();
  await cp1.waitForTimeout(500);
  const left2 = await cp1.evaluate(() => document.querySelector('.df-car-track').scrollLeft);
  check('carrousels : flèche suivante, glisser à la souris sans ouvrir de produit', prevHidden && left1 > left0 && left2 < left1 - 100 && cp1.url().includes('/boutique/plongee.html'));
  await Promise.all([cp1.waitForNavigation(), cp1.click('.df-carousel .df-card >> nth=0')]);
  check('carrousels : clic sur un produit → sa page', cp1.url().includes('www.example.com'));
  await cc1.close();
  const [cc2, cp2] = await carCtx(Object.assign({}, require('playwright').devices['iPhone 13']));
  await cp2.goto(BASE + '/boutique/plongee.html');
  await cp2.waitForSelector('.df-carousel .df-card', { timeout: 5000 });
  await cp2.waitForTimeout(400);
  const mob = await cp2.evaluate(() => {
    const t = document.querySelector('.df-car-track').getBoundingClientRect();
    const c0 = document.querySelector('.df-carousel .df-card').getBoundingClientRect();
    return { track: t.width, card: c0.width, btn: getComputedStyle(document.querySelector('.df-car-next')).display };
  });
  await cp2.screenshot({ path: OUT + '/carrousel-mobile.png' });
  check('carrousels : mobile (2 produits et un bout du suivant, sans flèches)', mob.btn === 'none' && mob.card * 2 < mob.track && mob.card * 2.5 > mob.track);
  await cc2.close();
  await page.waitForTimeout(500);
  await page.goto(BASE + '/admin/carousels');
  const caNums = await page.locator('.ca-table tbody tr:first-child td.num').evaluateAll((tds) => tds.map((td) => td.textContent.trim()));
  check('carrousels : statistiques (2 vues, 1 clic)', caNums[1] === '2' && caNums[2] === '1');
  await page.screenshot({ path: OUT + '/carrousel-liste.png', fullPage: true });
  // personnalisé « vus récemment » : rien sans consentement (sélection automatique), historique après consentement
  await page.goto(BASE + '/admin/carousels/edit');
  await page.fill('[data-f=name]', 'Vus récemment e2e');
  await page.fill('[data-f=selector]', '#reco2');
  await page.fill('[data-f=title]', 'Vus récemment');
  await page.check('input[name=ca_source][value=personal]');
  await page.check('input[name=ca_personal][value=recent]');
  await page.fill('[data-f=max_items]', '4');
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lv-open)')]);
  const [cc3, cp3] = await carCtx();
  await cp3.goto(BASE + '/boutique/plongee.html');
  await cp3.waitForSelector('#reco2 .df-carousel .df-card', { timeout: 5000 });
  const noHist = await cp3.evaluate(() => Object.keys(localStorage).filter((k) => k.indexOf('df-hist:') === 0).length);
  const firstCar = await cp3.evaluate(() => Array.prototype.map.call(document.querySelectorAll('.df-carousel-' + document.querySelector('[data-df-carousel]').getAttribute('data-df-carousel') + ' .df-card'), (a) => a.href));
  await cp3.evaluate(() => window.DeepFind.consent(true));
  const picked = firstCar[3];
  await Promise.all([cp3.waitForNavigation(), cp3.click('.df-carousel >> nth=0 >> .df-card >> nth=3')]);
  await cp3.goto(BASE + '/boutique/plongee.html');
  await cp3.waitForSelector('#reco2 .df-carousel .df-card', { timeout: 5000 });
  const recent = await cp3.evaluate(() => document.querySelector('#reco2 .df-carousel .df-card').href);
  const hist = await cp3.evaluate(() => Object.keys(localStorage).filter((k) => k.indexOf('df-hist:') === 0).map((k) => JSON.parse(localStorage.getItem(k)).length));
  await cp3.evaluate(() => window.DeepFind.consent(false));
  const cleared = await cp3.evaluate(() => Object.keys(localStorage).filter((k) => k.indexOf('df-hist:') === 0 || k === 'df-consent').length);
  check('carrousels : personnalisé (sans consentement : aucun historique ; avec : produit cliqué en tête ; retrait : historique effacé)',
    noHist === 0 && recent === picked && hist[0] === 1 && cleared === 0);
  await cp3.screenshot({ path: OUT + '/carrousel-perso.png', fullPage: true });
  await cc3.close();
  // durée de l'historique dans le navigateur (réglage) : un produit vu il y a plus longtemps n'est plus envoyé
  await page.goto(BASE + '/admin/carousels');
  await page.fill('#ca-personal input[name=carousel_history_days]', '2');
  await Promise.all([page.waitForNavigation(), page.click('#ca-personal button.btn')]);
  const hdSaved = await page.inputValue('#ca-personal input[name=carousel_history_days]');
  const [cc4, cp4] = await carCtx();
  const hSent = [];
  cp4.on('request', (r) => { if (/\/api\/v1\/carousels/.test(r.url())) { hSent.push(new URL(r.url()).searchParams.get('h')); } });
  await cp4.goto(BASE + '/boutique/plongee.html');
  await cp4.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await cp4.evaluate(() => {
    window.DeepFind.consent(true);
    const k = 'df-hist:' + window.DeepFind.config.key + ':' + window.DeepFind.config.lang;
    localStorage.setItem(k, JSON.stringify([{ id: 'recent-1', t: Date.now() - 3600000 }, { id: 'old-1', t: Date.now() - 5 * 86400000 }]));
  });
  await cp4.reload();
  await cp4.waitForSelector('#reco2 .df-carousel', { timeout: 5000 }).catch(() => null);
  await cp4.waitForTimeout(500);
  await cc4.close();
  await page.fill('#ca-personal input[name=carousel_history_days]', '30');
  await Promise.all([page.waitForNavigation(), page.click('#ca-personal button.btn')]);
  check('carrousels : durée de l\'historique réglable (produit vu il y a 5 jours ignoré avec une durée de 2 jours)',
    hdSaved === '2' && hSent.length >= 2 && hSent[hSent.length - 1] === 'recent-1', JSON.stringify([hdSaved, hSent]));
  for (let k = 0; k < 2; k++) {
    await page.goto(BASE + '/admin/carousels');
    await menuClick('form[action$="/admin/carousels/delete"] button, .cr-delete-btn');
    await Promise.all([page.waitForNavigation(), confirmModal()]);
  }
  check('carrousels : suppression', (await page.textContent('body')).includes('Carrousel supprimé') && await page.locator('.ca-table tbody tr[data-row]').count() === 0);

  // Parcours d'achat et Parcours (Analyse) : activés dans Paramètres › Mesure d'audience, puis un visiteur sur un faux site
  await page.goto(BASE + '/admin/settings/audience');
  await page.check('#aud-settings input[name=journeys]', { force: true });
  await Promise.all([page.waitForNavigation(), page.click('#aud-settings .form-foot > button.btn')]);
  check('parcours : activés depuis Paramètres › Mesure d\'audience', await page.isChecked('#aud-settings input[name=journeys]'));
  const [jc, jp] = await carCtx();
  await jp.goto(BASE + '/boutique/plongee.html');
  await jp.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await jp.click('input[name=q]');
  await jp.keyboard.type('masque', { delay: 40 });
  await jp.waitForSelector('.df-card', { timeout: 5000 });
  await jp.waitForTimeout(500);
  await jp.keyboard.press('Escape'); // fermée sans clic
  await jp.evaluate(() => {
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({ event: 'add_to_cart', ecommerce: { items: [{ item_id: 'SEAC-X-VISION', item_name: 'Masque X-Vision', quantity: 1, price: 59.9 }] } });
    window.DeepFind.track('cart', { sku: 'SEAC-X-VISION', qty: 1, price: 59.9 }); // même ajout signalé deux fois : un seul compté
    window.DeepFind.track('order', { id: 'E2E-1', total: 59.9, items: [{ sku: 'SEAC-X-VISION', qty: 1, price: 59.9 }] });
  });
  await jp.waitForTimeout(1200);
  await jc.close();
  await page.goto(BASE + '/admin/journeys');
  const jrRows = await page.locator('.jr-table tbody tr').filter({ hasText: 'masque' }).count();
  await page.locator('.jr-table tbody tr').filter({ hasText: 'masque' }).first().locator('a').first().click();
  await page.waitForSelector('.jr-timeline');
  let tl = await page.textContent('.jr-timeline');
  // événements envoyés en arrière-plan (sendBeacon) : chronologie relue tant qu'il en manque, quelques secondes au plus
  for (let i = 0; i < 8 && !(tl.includes('fermée sans clic') && tl.includes('Commande : 59,90') && (tl.match(/Ajout au panier :/g) || []).length === 1); i++) {
    await page.waitForTimeout(750);
    await page.reload();
    await page.waitForSelector('.jr-timeline');
    tl = await page.textContent('.jr-timeline');
  }
  check('parcours : chronologie (page, barre ouverte, recherche, fermeture sans clic, panier dédoublonné, commande)', jrRows >= 1
    && tl.includes('Boutique') && tl.includes('Barre de recherche ouverte') && tl.includes('Recherche « masque »') && tl.includes('fermée sans clic')
    && (tl.match(/Ajout au panier :/g) || []).length === 1 && tl.includes('Commande : 59,90') && (await page.title()).includes('Visiteur'), tl.replace(/\s+/g, ' ').slice(-600));
  await page.screenshot({ path: OUT + '/parcours.png', fullPage: true });
  // ordre de la chronologie : plus récent en haut par défaut, plus ancien en haut au choix (gardé au rechargement)
  const jrFirst = async () => ((await page.locator('.jr-timeline .jr-ev').first().getAttribute('class')) || '').replace('jr-ev ', '');
  const jrDesc = await jrFirst();
  await Promise.all([page.waitForNavigation(), page.click('.jr-order a:has-text("Plus ancien en haut")')]);
  const jrAsc = await jrFirst();
  await page.goto(page.url().replace(/&order=asc/, ''));
  const jrKept = await jrFirst();
  await Promise.all([page.waitForNavigation(), page.click('.jr-order a:has-text("Plus récent en haut")')]);
  check('parcours : plus récent en haut par défaut, plus ancien en haut au choix (choix gardé)', jrDesc !== 'jr-page' && jrAsc === 'jr-page' && jrKept === 'jr-page'
    && (await jrFirst()) === jrDesc, [jrDesc, jrAsc, jrKept].join(' '));
  await page.goto(BASE + '/admin/audience');
  check('parcours d\'achat : section de la page Audience', (await page.textContent('#parcours-achat + .flash, .aud-kpis')).length > 0
    && (await page.textContent('body')).includes('Recherches qui rapportent') && (await page.textContent('body')).includes('59,90'));
  const topCart = await page.textContent('#mis-au-panier');
  const topCsvHref = await page.getAttribute('#mis-au-panier a[href*="/admin/audience/export-carted"]', 'href');
  const topCsv = topCsvHref ? await page.evaluate(async (h) => (await fetch(h)).text(), topCsvHref) : '';
  check('parcours d\'achat : produits les plus mis au panier (ajouts, commandes, CA) et export CSV', topCart.includes('X-Vision') && topCart.includes('59,90')
    && topCsv.includes('ajouts_panier_apres_clic_deepfind') && topCsv.includes('X-Vision'), topCart.replace(/\s+/g, ' ').slice(0, 300));
  await page.locator('#mis-au-panier').screenshot({ path: OUT + '/produits-mis-au-panier.png' });
  await page.goto(BASE + '/admin/settings/audience');
  await page.uncheck('#aud-settings input[name=journeys]', { force: true });
  await Promise.all([page.waitForNavigation(), page.click('#aud-settings .form-foot > button.btn')]);

  // Campagne de produits à pousser : création depuis l'écran (recherche d'un produit + liste de SKU collée), tableau de bord
  await page.goto(BASE + '/admin/campaigns/edit');
  await page.fill('input[name=name]', 'Campagne e2e');
  await page.fill('[data-item-search]', 'masque');
  await page.locator('.ca-result >> nth=0').click();
  await page.keyboard.press('Escape');
  await page.click('.cp-bulk summary');
  await page.fill('[data-bulk]', 'SEAC-X-VISION\nINCONNU-E2E');
  await page.click('[data-bulk-add]');
  await Promise.all([page.waitForNavigation(), page.click('.cp-form .cr-foot button.btn:not(.btn-danger)')]);
  const cpBody = await page.textContent('body');
  check('campagnes : création, tableau de bord par produit et par emplacement, SKU introuvable signalé',
    cpBody.includes('Campagne « Campagne e2e » enregistrée') && await page.locator('.cp-table tbody tr').count() >= 2
    && cpBody.includes('introuvable dans le catalogue') && cpBody.includes('Où les ventes ont été faites'));
  await page.screenshot({ path: OUT + '/campagne.png', fullPage: true });
  await page.goto(BASE + '/admin/campaigns');
  check('campagnes : liste', (await page.textContent('.cp-table')).includes('Campagne e2e'));
  await page.locator('.cp-table').screenshot({ path: OUT + '/campagnes-liste.png' });
  // Campagne par règles seules : même éditeur de conditions que les boosts (Marque est …)
  await page.goto(BASE + '/admin/campaigns/edit');
  await page.fill('input[name=name]', 'Règles e2e');
  await page.click('[data-add-cond]');
  await page.selectOption('.cp-rules .br-cond select.br-field', 'brand');
  await page.click('.cp-rules .br-cond .ms-toggle');
  await page.locator('.cp-rules .ms-list .ms-item', { hasText: 'C4' }).first().click();
  await page.keyboard.press('Escape'); // referme la liste (ouverte vers le haut, elle peut couvrir les champs au-dessus)
  await page.locator('.cp-rules').screenshot({ path: OUT + '/campagne-regles.png' });
  // Mise en avant : message de période après les dates, options affichées quand on active
  const cpDay = (n) => new Date(Date.now() + n * 86400000).toISOString().slice(0, 10); // dates futures : campagne « à venir »
  await page.fill('input[name=starts_at]', cpDay(30));
  await page.fill('input[name=ends_at]', cpDay(32));
  const cpWhen = await page.textContent('[data-cp-when]');
  const optHidden = await page.locator('[data-cp-hl-opt=carousels]').isHidden();
  await page.locator('input[name=highlight_carousels]').check({ force: true });
  await page.locator('input[name=highlight_search]').check({ force: true });
  check('campagnes : mise en avant (période rappelée à 0 h / 23 h 59, places en tête par défaut 2)', cpWhen.includes('à 0 h') && cpWhen.includes('23 h 59')
    && optHidden && await page.locator('[data-cp-hl-opt=carousels]').isVisible() && await page.inputValue('input[name=carousel_slots]') === '2', cpWhen);
  await page.locator('.cp-highlight').screenshot({ path: OUT + '/campagne-mise-en-avant.png' });
  await Promise.all([page.waitForNavigation(), page.click('.cp-form .cr-foot button.btn:not(.btn-danger)')]);
  const cpRBody = await page.textContent('body');
  check('campagnes : produits par règles (enregistrée, produits correspondants comptés, badge « règle »)', cpRBody.includes('Campagne « Règles e2e » enregistrée')
    && /Règles : \d+ produit\(s\)/.test(cpRBody) && await page.locator('.cp-table .badge:has-text("règle")').count() > 0, cpRBody.slice(0, 400));
  // Résultats seuls ; « Modifier la campagne » ouvre le formulaire seul (règles gardées), sans tableau de bord
  const cpResultsNoForm = await page.locator('[data-campaign-form]').count() === 0;
  const cpHlStatus = (await page.textContent('.cp-hl-status').catch(() => '')) || '';
  await Promise.all([page.waitForNavigation(), page.click('a:has-text("Modifier la campagne")')]);
  check('campagnes : résultats et formulaire sur deux pages (Modifier → formulaire seul, règles gardées)', cpResultsNoForm && cpHlStatus.includes('Mise en avant à venir') && cpHlStatus.includes('2 place(s)')
    && await page.locator('.cp-table').count() === 0 && await page.inputValue('input[name=name]') === 'Règles e2e'
    && (await page.locator('.cp-rules .br-cond').count()) === 1 && (await page.textContent('.cp-rules')).includes('produit(s) correspondent'));
  await page.goto(BASE + '/admin/campaigns');
  await Promise.all([page.waitForNavigation(), page.locator('.cp-table tr', { hasText: 'Règles e2e' }).locator('a:has-text("Modifier")').click()]);
  check('campagnes : bouton « Modifier » de la liste', await page.inputValue('input[name=name]') === 'Règles e2e');
  await page.click('.cr-delete-btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);

  // Carrousel « page panier » : panier lu dans les données Magento du navigateur, message de livraison offerte
  await page.goto(BASE + '/admin/settings');
  const csrfS = await page.getAttribute('input[name=_csrf]', 'value');
  await page.request.post(BASE + '/admin/settings/save', { form: { _csrf: csrfS, free_shipping_threshold: '200' } });
  await page.goto(BASE + '/admin/carousels/edit');
  const csrfC = await page.getAttribute('[data-carousel-form]', 'data-csrf');
  const payloadC = { name: 'Panier e2e', active: true, duration: 'always', pages: 'all', selector: '#reco', insert_mode: 'after', title: 'Complétez votre panier',
    source: 'cart', items: [], match: 'all', conditions: [], sort_by: 'biz', max_items: 6, per_view_desktop: 4, per_view_mobile: 2, in_stock_only: false,
    segments: { channels: [], utm: [] } };
  const savedC = await page.request.post(BASE + '/admin/carousels/save', { form: { _csrf: csrfC, payload: JSON.stringify(payloadC) } });
  const cartCarId = new URL(savedC.url()).searchParams.get('id');
  const [kc, kp] = await carCtx();
  await kp.addInitScript(() => { try { localStorage.setItem('mage-cache-storage', JSON.stringify({ cart: { items: [{ product_sku: 'C4-PREDATOR', qty: 1 }], subtotalAmount: '120.00' } })); } catch (e) { /* */ } });
  await kp.goto(BASE + '/boutique/plongee.html');
  await kp.waitForSelector('.df-car-ship', { timeout: 8000 });
  const shipTxt = await kp.textContent('.df-car-ship');
  check('page panier : panier Magento lu, « plus que 80 € pour la livraison offerte », produits du panier exclus', shipTxt.includes('Plus que') && shipTxt.includes('80,00')
    && !(await kp.evaluate(() => Array.prototype.some.call(document.querySelectorAll('.df-carousel .df-card'), (a) => /c4-predator/i.test(a.href)))), shipTxt);
  await kp.locator('.df-carousel').screenshot({ path: OUT + '/carrousel-panier.png' });
  await kc.close();
  await page.request.post(BASE + '/admin/carousels/delete', { form: { _csrf: csrfC, id: cartCarId } });
  await page.request.post(BASE + '/admin/settings/save', { form: { _csrf: csrfS, free_shipping_threshold: '0' } });

  // Notifications : réglages (forme, appareils), invitation sur le site, abonnement, puis message programmé
  await page.goto(BASE + '/admin/push/settings');
  await page.check('input[name=push_enabled]', { force: true });
  await page.check('input[name=push_form][value=banner_bottom]');
  await page.selectOption('select[name=push_devices]', 'all');
  await page.fill('input[name=push_delay]', '0');
  await Promise.all([page.waitForNavigation(), page.click('.ps-form .cr-foot button.btn')]);
  check('notifications : réglages enregistrés', (await page.textContent('body')).includes('Réglages des notifications enregistrés'));
  const crypto = require('crypto');
  const ecdh = crypto.createECDH('prime256v1');
  ecdh.generateKeys();
  const b64u = (buf) => buf.toString('base64').replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');
  const fakeSub = { endpoint: 'http://127.0.0.1:7796/e2e/' + Date.now(), p256dh: b64u(ecdh.getPublicKey()), auth: b64u(crypto.randomBytes(16)) };
  const [nc, np] = await carCtx();
  await nc.grantPermissions(['notifications'], { origin: BASE });
  await nc.route(/\/sw\.js$/, (r) => r.fulfill({ contentType: 'application/javascript', body: "importScripts('" + BASE + "/widget/push-sw.js');" }));
  // le service d'envoi réel du navigateur (Google…) n'est pas joignable ici, et Chromium sans affichage refuse toujours les notifications :
  // accord du navigateur et abonnement simulés, avec les clés du test
  const pushStub = (sub) => {
    if (!window.PushManager || !window.Notification) { return; }
    let perm = 'default';
    Object.defineProperty(Notification, 'permission', { configurable: true, get: function () { return perm; } });
    Notification.requestPermission = function () { perm = 'granted'; return Promise.resolve(perm); };
    let current = null;
    PushManager.prototype.getSubscription = function () { return Promise.resolve(current); };
    PushManager.prototype.subscribe = function () {
      current = { endpoint: sub.endpoint, toJSON: function () { return { endpoint: sub.endpoint, keys: { p256dh: sub.p256dh, auth: sub.auth } }; },
        unsubscribe: function () { current = null; return Promise.resolve(true); } };
      return Promise.resolve(current);
    };
  };
  await np.addInitScript(pushStub, fakeSub);
  await np.goto(BASE + '/boutique/plongee.html');
  await np.waitForSelector('.df-push', { timeout: 8000 });
  const invite = await np.textContent('.df-push');
  const hasClose = await np.locator('.df-push .df-push-x').count() === 1;
  await np.waitForTimeout(400); // fondu d'apparition
  await np.screenshot({ path: OUT + '/notifications-invitation.png' });
  await np.click('.df-push-yes');
  await np.waitForSelector('.df-push-thanks', { timeout: 8000 });
  await nc.close();
  await page.goto(BASE + '/admin/push/settings');
  check('notifications : invitation affichée (avec croix de fermeture), accord du navigateur, abonnement enregistré', hasClose && invite.includes('Ne ratez aucune bonne affaire')
    && /Abonnés\s*1(?!\d)/.test(await page.textContent('.cards')), invite);
  // Cloche : réglage « Cacher la cloche une fois le visiteur abonné » (activé par défaut) : montrée avant, retirée dès l'accord
  await page.check('input[name=push_form][value=bell]');
  const bellHideDefault = await page.isChecked('input[name=push_bell_hide]');
  await Promise.all([page.waitForNavigation(), page.click('.ps-form .cr-foot button.btn')]);
  const [bc, bp] = await carCtx();
  await bc.grantPermissions(['notifications'], { origin: BASE });
  await bc.route(/\/sw\.js$/, (r) => r.fulfill({ contentType: 'application/javascript', body: "importScripts('" + BASE + "/widget/push-sw.js');" }));
  await bp.addInitScript(pushStub, fakeSub);
  await bp.goto(BASE + '/boutique/plongee.html');
  await bp.waitForSelector('.df-push-bell', { timeout: 8000 });
  await bp.click('.df-push-bell');
  await bp.click('.df-push-yes');
  await bp.waitForSelector('.df-push-thanks', { timeout: 8000 });
  await bp.waitForSelector('.df-push-bell', { state: 'detached', timeout: 8000 }).catch(() => {});
  const bellGone = await bp.locator('.df-push-bell').count() === 0;
  await bc.close();
  check('notifications : cloche cachée une fois abonné (réglage activé par défaut)', bellHideDefault && bellGone, JSON.stringify([bellHideDefault, bellGone]));
  await page.check('input[name=push_form][value=banner_bottom]');
  await Promise.all([page.waitForNavigation(), page.click('.ps-form .cr-foot button.btn')]);
  await page.goto(BASE + '/admin/push/edit');
  await page.fill('input[name=title]', 'Test e2e');
  await page.fill('textarea[name=body]', 'Message de test');
  check('notifications : aperçu du message et nombre d\'abonnés visés', (await page.textContent('[data-pe-out=title]')) === 'Test e2e'
    && (await page.textContent('[data-pe-count]')).startsWith('1 abonné'));
  await page.check('input[name=when][value=now]');
  await page.click('[data-pe-submit]');
  await confirmModal().catch(() => {});
  await page.waitForURL(/\/admin\/push$/, { timeout: 8000 });
  check('notifications : message programmé (envoi par la tâche planifiée)', (await page.textContent('body')).includes('envoi dans la minute à 1 abonné')
    && (await page.textContent('.table')).includes('Programmé'));
  // Voir un message (lecture seule, aperçu), le dupliquer en brouillon ; importer une image (aperçu mis à jour)
  await Promise.all([page.waitForNavigation(), page.locator('.table tbody tr', { hasText: 'Test e2e' }).first().locator('a:has-text("Voir")').click()]);
  const pvText = await page.textContent('main');
  await Promise.all([page.waitForNavigation(), page.click('.pv-btns button:has-text("Dupliquer")')]);
  const dupTitle = await page.inputValue('input[name=title]');
  await page.setInputFiles('[data-pu="image"] [data-pu-file]', { name: 'visuel.png', mimeType: 'image/png',
    buffer: require('fs').readFileSync(require('path').join(__dirname, '..', 'public', 'favicon-32.png')) });
  await page.waitForFunction(() => /importée/.test(document.querySelector('[data-pu="image"] [data-pu-msg]').textContent), null, { timeout: 5000 });
  const upUrl = await page.inputValue('input[name=image]');
  const upPreview = await page.getAttribute('[data-pe-out=image]', 'src');
  check('notifications : voir un message, le dupliquer, importer une image (adresse remplie, aperçu)', pvText.includes('Test e2e') && pvText.includes('Message de test')
    && dupTitle === 'Test e2e (copie)' && /\/uploads\/banners\/\d+\/[0-9a-f]{40}\.png$/.test(upUrl) && upPreview === upUrl, JSON.stringify([dupTitle, upUrl, upPreview]));
  await page.locator('.pe-layout').screenshot({ path: OUT + '/notifications-copie-image.png' });
  await page.check('input[name=when][value=draft]');
  await Promise.all([page.waitForNavigation(), page.click('[data-pe-submit]')]);
  check('notifications : copie enregistrée en brouillon avec l\'image', (await page.textContent('.table')).includes('Test e2e (copie)') && await page.locator('.table img.pm-thumb').count() >= 1);
  await page.screenshot({ path: OUT + '/notifications-messages.png', fullPage: true });
  // Abonnés : liste masquée, filtre, pause puis réactivation
  await page.goto(BASE + '/admin/push/subscribers?device=desktop');
  const psbRow = await page.textContent('.psb-table tbody tr');
  check('notifications : liste des abonnés (appareil, adresse et clé masquées, statut)', psbRow.includes('Ordinateur') && psbRow.includes('****')
    && psbRow.includes('Actif') && !psbRow.includes(fakeSub.p256dh), psbRow.replace(/\s+/g, ' '));
  // actions regroupées dans le menu « ⋮ » de la ligne
  await page.click('.psb-table tbody tr .kb-toggle');
  await page.waitForSelector('.kb-floating .kb-item');
  const kbItems = await page.locator('.kb-floating .kb-item').allTextContents();
  const kbBox = await page.locator('.kb-floating').boundingBox();
  await page.screenshot({ path: OUT + '/notifications-abonnes-menu.png' });
  check('notifications : menu « ⋮ » des actions d\'un abonné (liste, visible en entier)', kbItems.map((x) => x.trim()).join('|') === 'Envoyer un test|Ajouter au groupe de test|Mettre en pause|Supprimer'
    && kbBox !== null && kbBox.y + kbBox.height <= 900 && kbBox.y >= 0, JSON.stringify([kbItems, kbBox]));
  await page.keyboard.press('Escape');
  const kbClosed = !(await page.locator('.psb-table tbody tr details.kebab').evaluate((d) => d.open));
  await page.click('.psb-table tbody tr .kb-toggle');
  await Promise.all([page.waitForNavigation(), page.click('.kb-floating button:has-text("Mettre en pause")')]);
  check('notifications : menu « ⋮ » fermé par Échap', kbClosed);
  const paused = (await page.textContent('.psb-table tbody tr')).includes('En pause');
  await page.click('.psb-table tbody tr .kb-toggle');
  await Promise.all([page.waitForNavigation(), page.click('.kb-floating button:has-text("Réactiver")')]);
  check('notifications : abonné mis en pause puis réactivé', paused && (await page.textContent('.psb-table tbody tr')).includes('Actif') && page.url().includes('device=desktop'));
  // Groupe de test : appareil nommé, filtre, puis essai depuis la fiche d'un message (contenu gardé, message non enregistré)
  await page.click('.psb-table tbody tr .kb-toggle');
  await page.fill('.kb-floating .kb-form input[name=label]', 'Ordi e2e');
  await Promise.all([page.waitForNavigation(), page.click('.kb-floating button:has-text("Ajouter au groupe de test")')]);
  await page.goto(BASE + '/admin/push/subscribers?group=test');
  const grpRow = await page.textContent('.psb-table tbody tr');
  await page.goto(BASE + '/admin/push/subscribers');
  await page.screenshot({ path: OUT + '/notifications-abonnes.png', fullPage: true });
  await page.goto(BASE + '/admin/push/edit');
  await page.fill('input[name=title]', 'Essai groupe e2e');
  await page.fill('textarea[name=body]', 'Texte essai');
  await Promise.all([page.waitForNavigation(), page.click('[data-pe-test]')]);
  const grpFlash = await page.textContent('.flash');
  const grpKept = await page.inputValue('input[name=title]');
  await page.locator('.pe-test').screenshot({ path: OUT + '/notifications-groupe-test.png' });
  await page.goto(BASE + '/admin/push');
  check('notifications : groupe de test (appareil nommé, filtre, essai depuis un message sans l\'enregistrer)', grpRow.includes('Test') && grpRow.includes('Ordi e2e')
    && grpFlash.includes('Groupe de test') && grpKept === 'Essai groupe e2e' && !(await page.textContent('.table')).includes('Essai groupe e2e'),
    JSON.stringify([grpRow.replace(/\s+/g, ' '), grpFlash]));
  // page « Voir » d'un message (programmé ou envoyé) : renvoi au groupe de test
  await page.goto(BASE + '/admin/push');
  await Promise.all([page.waitForNavigation(), page.locator('.table tbody tr', { hasText: 'Test e2e' }).first().locator('a:has-text("Voir")').click()]);
  await Promise.all([page.waitForNavigation(), page.click('.pv-btns button:has-text("Envoyer au groupe de test")')]);
  check('notifications : page « Voir » → envoyer au groupe de test', (await page.textContent('.flash')).includes('Groupe de test') && page.url().includes('/admin/push/view'));
  await page.goto(BASE + '/admin/push/subscribers?group=test');
  await page.click('.psb-table tbody tr .kb-toggle');
  await Promise.all([page.waitForNavigation(), page.click('.kb-floating button:has-text("Retirer du groupe de test")')]);
  await page.goto(BASE + '/admin/push/settings');
  await page.uncheck('input[name=push_enabled]', { force: true });
  await Promise.all([page.waitForNavigation(), page.click('.ps-form .cr-foot button.btn')]);

  // Adapter les produits selon la page : adresse → conditions en plus, vérifiées dans la liste de contrôle, gardées à l'enregistrement
  await page.goto(BASE + '/admin/carousels/edit');
  await page.fill('[data-f=name]', 'Selon la page e2e');
  await page.fill('[data-f=selector]', '#reco');
  await page.click('[data-add-pf]');
  await page.fill('.ca-pf .pr-url-text', '/palmes');
  const pfInput = page.locator('.ca-pf .br-cond input:visible').first();
  await pfInput.fill('Palmes réglables');
  await pfInput.press('Enter');
  await page.fill('[data-preview-page]', '/fr/palmes/');
  await page.click('[data-preview-run]');
  await page.waitForFunction(() => /produit/.test(document.querySelector('[data-preview-note]').textContent), null, { timeout: 5000 });
  const pfNote = await page.textContent('[data-preview-note]');
  const pfCount = await page.locator('.ca-pcard').count();
  await page.locator('.ca-pf').screenshot({ path: OUT + '/carrousel-selon-la-page.png' });
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lv-open)')]);
  await page.goto(BASE + '/admin/carousels');
  await page.click('.ca-table tbody tr[data-row] a[href*="carousels/edit?id="]');
  await page.waitForSelector('.ca-pf');
  check('carrousels : adapter selon la page (appliquée dans la liste de contrôle, gardée à l\'enregistrement)',
    pfNote.includes('Adaptation selon la page appliquée') && pfCount > 0 && await page.inputValue('.ca-pf .pr-url-text') === '/palmes'
    && (await page.textContent('.ca-pf .br-cond')).includes('Palmes réglables'), pfNote);
  await page.click('.cr-delete-btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);

  // Intégration › layer › Modèle de carte produit : lien de la carte rappelé autour du code, variable {{url}} listée
  // (layer de test créé puis supprimé : le reste du test garde l'affichage par défaut)
  await page.goto(BASE + '/admin/integration');
  const lyCsrf = await page.getAttribute('input[name=_csrf]', 'value');
  const lyResp = await page.request.post(BASE + '/admin/integration/layer/create', { form: { _csrf: lyCsrf, name: 'Layer e2e modèle', type: 'below' } });
  await page.goto(lyResp.url());
  const lyId = new URL(page.url()).searchParams.get('id');
  const tplTxt = await page.textContent('#lp-card-tpl');
  check('intégration : modèle de carte avec le lien {{url}} affiché et la variable listée', !!lyId && tplTxt.includes('<a class="df-card" href="') && tplTxt.includes('</a>')
    && await page.inputValue('#lp-card-tpl input[name=card_link]') === '{{url}}'
    && (await page.locator('#lp-card-tpl .lp-vars code', { hasText: '{{url}}' }).count()) === 1);
  await page.evaluate(() => document.getElementById('lp-card-tpl').showModal());
  await page.waitForTimeout(200);
  await page.screenshot({ path: OUT + '/modele-carte-url.png' });
  // lien de la carte : refusé (javascript:) puis accepté (paramètres), réaffiché après enregistrement
  await page.fill('#lp-card-tpl input[name=card_link]', 'javascript:alert(1)');
  await Promise.all([page.waitForNavigation(), page.click('#lp-card-tpl .modal-foot .btn:not(.btn-light)')]);
  const linkRefused = (await page.textContent('body')).includes('Lien de la carte refusé') && await page.inputValue('#lp-card-tpl input[name=card_link]') === '{{url}}';
  await page.evaluate(() => document.getElementById('lp-card-tpl').showModal());
  await page.fill('#lp-card-tpl input[name=card_link]', '{{url}}?utm_source=deepfind');
  await Promise.all([page.waitForNavigation(), page.click('#lp-card-tpl .modal-foot .btn:not(.btn-light)')]);
  check('intégration : lien de la carte modifiable (refusé si dangereux, enregistré sinon)', linkRefused
    && await page.inputValue('#lp-card-tpl input[name=card_link]') === '{{url}}?utm_source=deepfind');
  await page.request.post(BASE + '/admin/integration/layer/delete', { form: { _csrf: lyCsrf, id: lyId } });

  // Paramètres › Touche Entrée : lancer un autre layer (ici un layer « Intégré »), sur la page en cours puis sur la page de résultats
  // layer habituel « Sous la barre » (actif : premier layer du projet), puis le layer « Intégré » lancé par Entrée
  const enBase = await page.request.post(BASE + '/admin/integration/layer/create', { form: { _csrf: lyCsrf, name: 'Layer e2e saisie', type: 'below' } });
  const enBaseId = new URL(enBase.url()).searchParams.get('id');
  const enResp = await page.request.post(BASE + '/admin/integration/layer/create', { form: { _csrf: lyCsrf, name: 'Layer e2e Entrée', type: 'embedded' } });
  const enId = new URL(enResp.url()).searchParams.get('id');
  await page.request.post(BASE + '/admin/integration/layer/save', { form: { _csrf: lyCsrf, id: enId, name: 'Layer e2e Entrée', type: 'embedded', container: 'main#maincontent' } });
  await page.goto(BASE + '/admin/search-engine');
  check('touche Entrée : 3 choix, layer et emplacement masqués tant que « autre layer » n\'est pas choisi',
    await page.locator('input[name=widget_enter_action]').count() === 3 && !(await page.isVisible('select[name=widget_enter_layer]')));
  await page.check('input[name=widget_enter_action][value=layer]');
  await page.selectOption('select[name=widget_enter_layer]', enId);
  await page.check('input[name=widget_enter_where][value=here]');
  await page.check('input[name=widget_see_all][value=enter]');
  await page.locator('[data-st-enter]').screenshot({ path: OUT + '/parametres-touche-entree.png' });
  await page.click('form.st .st-foot button.btn');
  check('touche Entrée : « autre layer » enregistré', await page.isChecked('input[name=widget_enter_action][value=layer]')
    && await page.inputValue('select[name=widget_enter_layer]') === enId);
  const enCdp = await page.context().newCDPSession(page);
  const enDemo = async (path) => {
    await enCdp.send('Network.clearBrowserCache');
    await page.goto(BASE + '/admin/demo');
    await page.evaluate(() => sessionStorage.clear());
    await page.goto(BASE + path);
  };
  await enDemo('/admin/demo');
  await page.fill('#search', 'palme');
  await page.waitForSelector('.df-overlay:not([hidden]) .df-card');
  const enBefore = await page.getAttribute('.df-overlay', 'class');
  await page.press('#search', 'Enter');
  await page.waitForSelector('main#maincontent > .df-overlay.df-type-embedded:not([hidden]) .df-card');
  check('touche Entrée : layer intégré lancé sur la page en cours (contenu du bloc remplacé)', !enBefore.includes('df-type-embedded')
    && page.url().endsWith('/admin/demo') && await page.locator('main#maincontent > [data-df-hidden]').count() > 0, enBefore);
  await page.screenshot({ path: OUT + '/touche-entree-layer-integre.png', fullPage: false });
  await page.click('.df-overlay .df-close');
  // « Tout voir » réglé « comme la touche Entrée » : lance le même layer
  await page.fill('#search', 'palmes');
  await page.waitForSelector('.df-overlay.df-type-below:not([hidden]) .df-see-all:not([hidden])');
  await page.click('.df-overlay .df-see-all');
  await page.waitForSelector('main#maincontent > .df-overlay.df-type-embedded:not([hidden]) .df-card');
  check('« Tout voir » comme la touche Entrée : layer intégré lancé, bouton masqué dans ce layer', page.url().endsWith('/admin/demo')
    && !(await page.isVisible('.df-overlay .df-see-all')));
  await page.click('.df-overlay .df-close');
  check('touche Entrée : fermeture = layer habituel de retour', (await page.getAttribute('.df-overlay', 'class')) === enBefore
    && await page.locator('main#maincontent > [data-df-hidden]').count() === 0, await page.getAttribute('.df-overlay', 'class'));
  // sur la page de résultats du site : Entrée ouvre l'adresse du formulaire (#df-search=…), le layer y est lancé
  await page.goto(BASE + '/admin/search-engine');
  check('page de résultats : adresse masquée pour « sur la page en cours »', !(await page.isVisible('input[name=widget_results_url]')));
  await page.check('input[name=widget_enter_where][value=results]');
  await page.fill('input[name=widget_results_url]', 'javascript:alert(1)');
  await page.click('form.st .st-foot button.btn');
  check('page de résultats : adresse dangereuse refusée', (await page.textContent('body')).includes('Adresse de la page de résultats non enregistrée')
    && await page.inputValue('input[name=widget_results_url]') === '');
  await page.fill('input[name=widget_results_url]', '/admin/demo?depuis=reglage&q=');
  await page.click('form.st .st-foot button.btn');
  check('page de résultats : adresse enregistrée', await page.inputValue('input[name=widget_results_url]') === '/admin/demo?depuis=reglage&q=');
  await enDemo('/admin/demo');
  await page.fill('#search', 'masque');
  await page.waitForSelector('.df-overlay:not([hidden]) .df-card');
  await Promise.all([page.waitForURL(/#df-search=masque$/), page.press('#search', 'Enter')]);
  let enRes = true;
  try { await page.waitForSelector('main#maincontent > .df-overlay.df-type-embedded:not([hidden]) .df-card', { timeout: 10000 }); } catch (e) { enRes = false; }
  const enDiag = await page.evaluate(() => {
    const o = document.querySelector('.df-overlay');
    return JSON.stringify({ url: location.href, cls: o && o.className, hidden: o && o.hidden, parent: o && o.parentNode && o.parentNode.id, text: o && o.textContent.slice(0, 200),
      input: document.querySelector('#search').value });
  });
  check('touche Entrée : page de résultats (adresse réglée dans l\'extranet) ouverte, layer intégré lancé avec la recherche', enRes
    && page.url().includes('/admin/demo?depuis=reglage&q=masque#df-search=masque')
    && await page.inputValue('#search') === 'masque', enDiag);
  await page.goto(BASE + '/admin/search-engine');
  await page.check('input[name=widget_see_all][value=hidden]');
  await page.click('form.st .st-foot button.btn');
  await enDemo('/admin/demo');
  await page.fill('#search', 'palme');
  await page.waitForSelector('.df-overlay:not([hidden]) .df-card');
  check('« Tout voir » masqué si choisi', !(await page.isVisible('.df-overlay .df-see-all')));
  await page.goto(BASE + '/admin/search-engine');
  await page.check('input[name=widget_see_all][value=results]');
  await page.check('input[name=widget_enter_action][value=results]');
  await page.fill('input[name=widget_results_url]', '');
  await page.click('form.st .st-foot button.btn');
  check('touche Entrée : retour à « page de résultats du site »', await page.isChecked('input[name=widget_enter_action][value=results]'));

  // Clic dans le champ vide : recherches choisies et 8 premiers produits du moteur
  await page.check('input[name=widget_focus_queries][value=list]');
  await page.fill('textarea[name=widget_focus_queries_list]', 'palmes\nmasque');
  await page.fill('input[name=widget_focus_count]', '8');
  // conditions sur les produits, comme les carrousels : marque C4 seulement
  await page.click('.st-fp-rule [data-add-cond]');
  await page.selectOption('.st-fp-rule .br-cond select.br-field', 'brand');
  await page.click('.st-fp-rule .br-cond .ms-toggle');
  await page.locator('.st-fp-rule .ms-list .ms-item', { hasText: 'C4' }).first().click();
  await page.keyboard.press('Escape'); // referme la liste (ouverte vers le haut, elle peut couvrir les champs au-dessus)
  await page.locator('[data-st-focus]').screenshot({ path: OUT + '/parametres-champ-vide.png' });
  await page.click('form.st .st-foot button.btn');
  check('champ vide : réglages enregistrés (avec la condition sur la marque)', await page.isChecked('input[name=widget_focus_queries][value=list]')
    && await page.inputValue('input[name=widget_focus_count]') === '8' && await page.inputValue('select[name=widget_focus_sort]') === 'relevance'
    && await page.locator('.st-fp-rule .br-cond').count() === 1);
  // Bannière de recherche affichée au clic dans le champ vide (Recommandations › Bannières de recherche), sans terme
  await page.goto(BASE + '/admin/banners/edit');
  await page.fill('[data-f=name]', 'Bannière champ vide');
  await page.check('[data-f=on_focus]', { force: true });
  await page.fill('[data-f=image_desktop]', BASE + '/apple-touch-icon.png');
  await Promise.all([page.waitForNavigation(), page.click('form[data-banner-form] .cr-foot > button.btn:not(.btn-light):not(.btn-danger)')]);
  const fbId = new URL(page.url()).searchParams.get('id');
  check('bannière champ vide : enregistrée sans terme, case cochée', !!fbId && await page.isChecked('[data-f=on_focus]'), page.url());
  await enDemo('/admin/demo');
  await page.click('#search');
  await page.waitForSelector('.df-overlay:not([hidden]) .df-zero-q');
  await page.waitForTimeout(300);
  check('bannière champ vide : affichée en haut de la fenêtre avant la saisie', await page.isVisible('.df-overlay .df-banner.df-banner-zero img'));
  await page.fill('#search', 'zzqqxx');
  await page.waitForFunction(() => !document.querySelector('.df-layer').classList.contains('df-zero-on'));
  await page.waitForTimeout(300);
  check('bannière champ vide : retirée dès la saisie (aucune bannière pour cette recherche)', !await page.isVisible('.df-overlay .df-banner'));
  await page.fill('#search', '');
  await page.keyboard.press('Escape');
  await page.request.post(BASE + '/admin/banners/delete', { form: { _csrf: lyCsrf, id: fbId } });
  await enDemo('/admin/demo'); // propositions du champ vide demandées une fois par page : nouvelle page, sans la bannière supprimée
  await page.click('#search');
  await page.waitForSelector('.df-overlay:not([hidden]) .df-zero-q');
  await page.waitForTimeout(300);
  const zq = await page.locator('.df-zero-q').allTextContents();
  const zc = await page.locator('.df-overlay .df-grid .df-card').count();
  const zBrands = await page.locator('.df-overlay .df-grid .df-card .df-brand').allTextContents();
  check('champ vide : produits proposés limités par la condition (marque C4)', zBrands.length > 0 && zBrands.every((t) => t.trim().toUpperCase() === 'C4'), zBrands.join('|'));
  check('champ vide : recherches et produits proposés au clic, sans filtres ni tri', zq.join('|') === 'palmes|masque' && zc > 0 && zc <= 8
    && !(await page.isVisible('.df-overlay .df-side')) && !(await page.isVisible('.df-overlay .df-tools')), zq.join('|') + ' / ' + zc);
  await page.screenshot({ path: OUT + '/champ-vide.png' });
  await page.click('.df-zero-q >> nth=0');
  await page.waitForFunction(() => !document.querySelector('.df-layer').classList.contains('df-zero-on') && document.querySelector('.df-overlay .df-card'));
  check('champ vide : une recherche proposée lance la recherche', await page.inputValue('#search') === 'palmes'
    && /\(\d+\)/.test(await page.textContent('.df-overlay .df-title')) && await page.isVisible('.df-overlay .df-tools'));
  await page.fill('#search', '');
  await page.waitForSelector('.df-overlay:not([hidden]) .df-layer.df-zero-on .df-zero-q');
  check('champ vidé : les propositions reviennent', (await page.locator('.df-zero-q').count()) === 2);
  await page.keyboard.press('Escape');
  // Dernières recherches gardées par empreinte du jour (côté serveur) : reproposées après rechargement, rien dans le navigateur
  await page.goto(BASE + '/admin/search-engine');
  await page.check('input[name=widget_focus_recent_top_on][type=checkbox]');
  await page.check('input[name=widget_focus_recent_store][value=server]');
  await page.click('form.st .st-foot button.btn');
  check('dernières recherches : réglage « empreinte du jour » enregistré', await page.isChecked('input[name=widget_focus_recent_store][value=server]'));
  const [rsc, rsp] = await carCtx({ userAgent: 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36 RecentE2E' });
  await rsp.goto(BASE + '/boutique/plongee.html');
  await rsp.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await rsp.click('input[name=q]');
  await rsp.keyboard.type('palmes', { delay: 40 });
  await rsp.waitForSelector('.df-overlay .df-card', { timeout: 5000 });
  await rsp.waitForTimeout(800);
  await rsp.reload();
  await rsp.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await rsp.click('input[name=q]');
  await rsp.waitForSelector('.df-overlay:not([hidden]) .df-zero-rq-q', { timeout: 5000 });
  const rsPills = await rsp.locator('.df-zero-rq-q').allTextContents();
  const rsStored = await rsp.evaluate(() => Object.keys(localStorage).filter((k) => k.indexOf('df_recent_') === 0).length);
  check('dernières recherches côté serveur : reproposées après rechargement, rien dans le navigateur', rsPills.join('|') === 'palmes' && rsStored === 0, rsPills.join('|') + ' / ' + rsStored);
  await rsp.click('.df-zero-rq-clear');
  await rsp.waitForTimeout(500);
  await rsp.reload();
  await rsp.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await rsp.click('input[name=q]');
  await rsp.waitForTimeout(1200);
  check('dernières recherches côté serveur : « Tout effacer » les retire aussi du serveur', await rsp.locator('.df-zero-rq-q').count() === 0);
  await rsc.close();
  // Empreinte enrichie (Paramètres › Mesure d'audience) : langue et résolution d'écran jointes aux appels du widget
  await page.goto(BASE + '/admin/settings/audience');
  await page.check('#aud-settings input[name=fp_extra]', { force: true });
  await Promise.all([page.waitForNavigation(), page.click('#aud-settings .form-foot > button.btn')]);
  const fpSaved = await page.isChecked('#aud-settings input[name=fp_extra]');
  const [fpc, fpp] = await carCtx({ locale: 'fr-FR', viewport: { width: 1280, height: 900 }, screen: { width: 1920, height: 1080 } });
  const fpSeen = [];
  fpp.on('request', (r) => { if (/\/api\/v1\/(visit|search)/.test(r.url())) { fpSeen.push(new URL(r.url()).searchParams.get('fp') || new URLSearchParams(r.postData() || '').get('fp') || ''); } });
  await fpp.goto(BASE + '/boutique/plongee.html');
  await fpp.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await fpp.click('input[name=q]');
  await fpp.keyboard.type('palmes', { delay: 40 });
  await fpp.waitForSelector('.df-overlay .df-card', { timeout: 5000 });
  await fpp.waitForTimeout(500);
  await fpc.close();
  check('empreinte enrichie : réglage enregistré, langue et écran joints aux appels (page vue, recherche)', fpSaved && fpSeen.length >= 2 && fpSeen.every((v) => v === 'fr-fr|1080x1920'), fpSeen.join(' ; '));
  await page.uncheck('#aud-settings input[name=fp_extra]', { force: true });
  await Promise.all([page.waitForNavigation(), page.click('#aud-settings .form-foot > button.btn')]);
  // Consentement : cookie du bandeau (format Axeptio) lu par le widget ; réponse envoyée avec la page vue, puis au changement
  await page.fill('#aud-settings input[name=consent_cookie]', 'axeptio_cookies');
  await page.selectOption('#aud-settings select[name=consent_type]', 'json');
  await page.fill('#aud-settings input[name=consent_key]', 'DeepFind');
  await Promise.all([page.waitForNavigation(), page.click('#aud-settings .form-foot > button.btn')]);
  const csSaved = await page.inputValue('#aud-settings input[name=consent_cookie]');
  const [csc, csp] = await carCtx({});
  const csSeen = [];
  csp.on('request', (r) => { if (/\/api\/v1\/visit/.test(r.url())) { const b = new URLSearchParams(r.postData() || ''); csSeen.push((b.get('co') === '1' ? 'co:' : 'page:') + (b.get('cs') || '')); } });
  await csp.goto(BASE + '/boutique/plongee.html');
  await csp.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await csp.waitForTimeout(800);
  // le visiteur valide le bandeau : DeepFind accepté, un autre service refusé → « partiel », accord DeepFind (historique dans le navigateur)
  await csp.evaluate(() => {
    const v = { axeptio: true, DeepFind: true, clarity: false, $$completed: true, $$token: 'x' };
    document.cookie = 'axeptio_cookies=' + encodeURIComponent(JSON.stringify(v)) + '; path=/';
  });
  await csp.waitForTimeout(3800);
  const csLocal = await csp.evaluate(() => window.localStorage.getItem('df-consent'));
  // retrait de l'accord DeepFind : historique effacé
  await csp.evaluate(() => {
    window.localStorage.setItem('df-hist:x', '[]');
    document.cookie = 'axeptio_cookies=' + encodeURIComponent(JSON.stringify({ axeptio: false, DeepFind: false, $$completed: true })) + '; path=/';
  });
  await csp.reload();
  await csp.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
  await csp.waitForTimeout(800);
  const csLocal2 = await csp.evaluate(() => window.localStorage.getItem('df-consent'));
  await csc.close();
  check('consentement : cookie du bandeau lu (sans réponse → partiel au clic, puis refusé), accord DeepFind gardé puis retiré',
    csSaved === 'axeptio_cookies' && csSeen[0] === 'page:u' && csSeen.includes('co:p') && csSeen.includes('page:r') && csLocal === '1' && csLocal2 === null, JSON.stringify([csSeen, csLocal, csLocal2]));
  await page.goto(BASE + '/admin/audience?days=1');
  const csCard = await page.textContent('#aud-consent').catch(() => '');
  check('consentement : réponses au bandeau affichées dans l\'Audience', /Partiel/.test(csCard) && /Refusé/.test(csCard), csCard.slice(0, 200));
  const csGap = await page.evaluate(() => {
    const c = document.getElementById('aud-consent'), prev = c && c.previousElementSibling;
    return c && prev ? Math.round(c.getBoundingClientRect().top - prev.getBoundingClientRect().bottom) : -1;
  });
  check('audience : espace entre les cartes du bas de page', csGap >= 12, String(csGap));
  await page.goto(BASE + '/admin/settings/audience');
  await page.fill('#aud-settings input[name=consent_cookie]', '');
  await Promise.all([page.waitForNavigation(), page.click('#aud-settings .form-foot > button.btn')]);
  await page.goto(BASE + '/admin/search-engine');
  await page.uncheck('input[name=widget_focus_recent_top_on][type=checkbox]');
  await page.check('input[name=widget_focus_recent_store][value=browser]');
  await page.check('input[name=widget_focus_queries][value=off]');
  await page.fill('input[name=widget_focus_count]', '0');
  await page.click('.st-fp-rule .br-cond .br-rm');
  await page.click('form.st .st-foot button.btn');
  check('champ vide : retour à « rien »', await page.isChecked('input[name=widget_focus_queries][value=off]'));
  await page.request.post(BASE + '/admin/integration/layer/delete', { form: { _csrf: lyCsrf, id: enId } });
  await page.request.post(BASE + '/admin/integration/layer/delete', { form: { _csrf: lyCsrf, id: enBaseId } });

  // Supervision : indicateurs et graphiques, données du site (requêtes faites par le test), changement de période
  await page.goto(BASE + '/admin/monitor');
  await page.waitForSelector('.mon-kpi');
  await page.waitForSelector('[data-chart=activity] svg path');
  const monReq = await page.evaluate(() => {
    const t = Array.prototype.find.call(document.querySelectorAll('.mon-kpi'), (k) => k.querySelector('.mon-kpi-label').textContent === 'Requêtes API');
    return t ? Number(t.querySelector('.mon-kpi-value').textContent.replace(/\s/g, '')) : -1;
  });
  const monKpis = await page.locator('.mon-kpi').count();
  const monCharts = await page.locator('.mon-chart svg').count();
  const monHeat = await page.locator('.mon-heat-c').count();
  await page.hover('[data-chart=activity] svg rect >> nth=-1', { position: { x: 300, y: 80 } });
  const monTip = await page.isVisible('.mon-tip');
  await page.screenshot({ path: OUT + '/supervision.png', fullPage: true });
  await page.click('[data-range="24h"]');
  await page.waitForFunction(() => document.querySelector('[data-step]').textContent.includes('15 min'));
  check('supervision : 9 indicateurs, 5 graphiques, carte 5 jours × 24 h, requêtes du site comptées, infobulle, période 24 h',
    monKpis === 9 && monCharts === 5 && monHeat === 120 && monReq > 0 && monTip);
  await page.click('[data-range="1h"]');

  // Popin en fréquence « toujours » : réaffichée après fermeture et rechargement, rien n'est mémorisé
  await page.goto(BASE + '/admin/popins/edit');
  await page.fill('[data-f=name]', 'Popin toujours');
  await page.selectOption('[data-f=mode]', 'code');
  await page.fill('[data-f=delay_seconds]', '0');
  await page.click('[data-wy-tab=code]');
  await page.fill('[data-f=html]', '<h2>Toujours</h2>');
  await page.check('input[name=pp_repeat][value=always]');
  const rememberHidden = await page.isHidden('.pp-remember');
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lp-open):not(.lv-open):not(.cr-delete-btn)')]);
  const savedAlways = (await page.textContent('body')).includes('Popin « Popin toujours » enregistrée') && await page.isChecked('input[name=pp_repeat][value=always]');
  const [pc4, pp4] = await popinCtx();
  await pp4.goto(BASE + '/boutique/plongee.html');
  await pp4.waitForSelector('.df-popin-html h2', { timeout: 5000 });
  await pp4.click('.df-popin-close');
  await pp4.reload();
  await pp4.waitForSelector('.df-popin-html h2', { timeout: 5000 }).catch(() => {});
  const again = await pp4.locator('.df-popin').count();
  const memo = await pp4.evaluate(() => Object.keys(localStorage).concat(Object.keys(sessionStorage)).filter((k) => k.indexOf('df-popin:') === 0).length);
  await pc4.close();
  check('popins : fréquence « toujours » (durée masquée, réaffichée après fermeture, rien de mémorisé)', rememberHidden && savedAlways && again === 1 && memo === 0);
  await page.click('.cr-delete-btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);

  // Paramètres › Variables : texte modifié (bouton des filtres, « dès »), variable personnalisée dans une popin, sur un faux site
  await page.goto(BASE + '/admin/variables');
  await page.fill('input[name="texts[filters]"]', 'Affiner');
  await page.fill('input[name="texts[from]"]', 'À partir de :');
  await page.click('[data-var-add]');
  await page.fill('[data-var-rows] tr:last-child input[name$="[code]"]', 'Livraison Été');
  const codeTyped = await page.inputValue('[data-var-rows] tr:last-child input[name$="[code]"]');
  await page.fill('[data-var-rows] tr:last-child input[name$="[value]"]', 'Livraison offerte dès 50 €');
  await Promise.all([page.waitForNavigation(), page.click('.var-form .cr-foot button.btn')]);
  const varsSaved = (await page.textContent('body')).includes('Variables enregistrées') && await page.inputValue('input[name="texts[filters]"]') === 'Affiner'
    && await page.locator('.var-text.is-changed').count() === 2;
  await page.screenshot({ path: OUT + '/variables.png', fullPage: true });
  await page.goto(BASE + '/admin/popins/edit');
  await page.fill('[data-f=name]', 'Popin variable');
  await page.selectOption('[data-f=mode]', 'code');
  await page.fill('[data-f=delay_seconds]', '0');
  await page.click('[data-wy-tab=code]');
  await page.fill('[data-f=html]', '<p class="var-test">{{livraison_ete}} – {{inconnue}}</p>');
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.lv-open):not(.cr-delete-btn)')]);
  const [pc5, pp5] = await popinCtx();
  // un produit à prix variable (le catalogue de test n'en a pas) : « dès » / texte modifié affiché
  await pc5.route('**/api/v1/search?*', async (route) => {
    const resp = await route.fetch();
    const json = await resp.json();
    if (json.products && json.products[0]) { json.products[0].has_price_range = true; }
    await route.fulfill({ response: resp, json });
  });
  await pp5.goto(BASE + '/boutique/plongee.html');
  await pp5.waitForSelector('.df-popin .var-test', { timeout: 5000 });
  const popinVar = await pp5.textContent('.df-popin .var-test');
  await pp5.click('.df-popin-close');
  await pp5.fill('input[name=q]', 'palme');
  await pp5.waitForSelector('.df-card', { timeout: 5000 });
  const filtersTxt = await pp5.textContent('.df-filters-btn');
  const fromTxt = await pp5.evaluate(() => Array.prototype.some.call(document.querySelectorAll('.df-from'), (n) => n.textContent === 'À partir de :'));
  await pc5.close();
  check('variables : enregistrées (code nettoyé), texte modifié et variable personnalisée affichés sur le site',
    codeTyped === 'livraison_ete' && varsSaved && popinVar === 'Livraison offerte dès 50 € – {{inconnue}}' && filtersTxt === 'Affiner' && fromTxt);
  await page.click('.cr-delete-btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  await page.goto(BASE + '/admin/variables');
  await page.fill('input[name="texts[filters]"]', '');
  await page.fill('input[name="texts[from]"]', '');
  await page.click('[data-var-rows] tr:last-child [data-var-remove]');
  await Promise.all([page.waitForNavigation(), page.click('.var-form .cr-foot button.btn')]);

  // Flux protégé par mot de passe (.htaccess) : test de connexion, enregistrement, mot de passe jamais réaffiché
  const feedSrv = require('child_process').spawn('php', ['-S', '127.0.0.1:7797', 'tests/fake-feed.php'], { stdio: 'ignore' });
  await new Promise((r) => setTimeout(r, 500));
  await page.goto(BASE + '/admin/sources/edit?kind=products');
  await page.fill('input[name=code]', 'flux_protege');
  await page.fill('input[name=url]', 'http://127.0.0.1:7797/protected/feed.xml');
  await page.click('[data-src-check]');
  await page.waitForSelector('.src-result');
  check('flux : test sans identifiants → protégé (401)', (await page.textContent('.src-check-results')).includes('protégé par mot de passe'));
  await page.fill('input[name=auth_user]', 'flux');
  await page.fill('input[name=auth_password]', 's3cret');
  await page.click('[data-src-check]');
  await page.waitForFunction(() => document.querySelector('.src-result.is-ok'));
  check('flux : test avec identifiants → connexion réussie (HTTP 200)', (await page.textContent('.src-check-results')).includes('HTTP 200'));
  await Promise.all([page.waitForNavigation(), page.click('.cr-foot button.btn:not(.btn-light):not(.btn-danger)')]);
  const srcHtml = await page.content();
  check('flux : source enregistrée, mot de passe jamais réaffiché', srcHtml.includes('Source enregistrée') && !srcHtml.includes('s3cret')
    && (await page.getAttribute('input[name=auth_password]', 'placeholder')).includes('enregistré'));
  check('fiches : « Supprimer la source » sur la ligne des boutons, même hauteur', await page.evaluate(() => {
    const del = document.querySelector('.cr-delete-btn');
    const save = document.querySelector('.cr-foot .btn:not(.btn-light):not(.btn-danger)');
    if (!del || !save) { return false; }
    const a = del.getBoundingClientRect();
    const b = save.getBoundingClientRect();
    return Math.abs(a.top - b.top) < 2 && Math.abs(a.height - b.height) < 2;
  }));
  await page.click('[data-src-check]');
  await page.waitForSelector('.src-result');
  check('flux : nouveau test avec le mot de passe enregistré', (await page.textContent('.src-check-results')).includes('protection par mot de passe acceptée'));
  await page.click('form[action$="/admin/sources/delete"] button, .cr-delete-btn');
  await Promise.all([page.waitForNavigation(), confirmModal()]);
  feedSrv.kill();

  // Photo au survol d'un produit : activée par défaut, désactivable dans Paramètres › Widget sur le site
  const hoverTest = async () => {
    const hc = await browser.newContext({ userAgent: 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36' });
    await hc.route(/\/boutique\//, (r) => r.fulfill({ contentType: 'text/html', body: '<!doctype html><html><head><meta charset="utf-8"><title>Boutique</title></head><body>'
      + '<input name="q"><script src="' + BASE + '/widget/deepfind.js?v=24" data-key="' + siteKey + '" data-lang="fr"></script></body></html>' }));
    // deuxième photo injectée dans la réponse (les produits de test n'en ont pas)
    await hc.route('**/api/v1/search?*', async (route) => {
      const resp = await route.fetch();
      const json = await resp.json();
      (json.products || []).forEach((p) => { p.image_hover = BASE + '/assets/demo/blog.svg'; });
      await route.fulfill({ response: resp, json });
    });
    const hp = await hc.newPage();
    await hp.goto(BASE + '/boutique/plongee.html');
    await hp.waitForFunction(() => window.DeepFind && window.DeepFind.isActive());
    await hp.fill('input[name=q]', 'palme');
    await hp.waitForSelector('.df-card img.df-img');
    const before = await hp.getAttribute('.df-card >> nth=0 >> img.df-img', 'src');
    await hp.hover('.df-card >> nth=0');
    await hp.waitForTimeout(200);
    const during = await hp.evaluate(() => document.querySelector('.df-card img.df-img').src);
    await hc.close();
    return [before, during];
  };
  const [hb1, hd1] = await hoverTest();
  check('widget : deuxième photo au survol (réglage activé)', hd1.endsWith('/assets/demo/blog.svg') && !String(hb1).endsWith('blog.svg'));
  await page.goto(BASE + '/admin/search-engine');
  await page.uncheck('input[type=checkbox][name=widget_hover_image]', { force: true });
  await Promise.all([page.waitForNavigation(), page.click('.st-foot button')]);
  const [, hd0] = await hoverTest();
  check('widget : photo fixe au survol (réglage désactivé)', !hd0.endsWith('/assets/demo/blog.svg'));
  await page.check('input[type=checkbox][name=widget_hover_image]', { force: true });
  await Promise.all([page.waitForNavigation(), page.click('.st-foot button')]);

  check('aucune erreur JavaScript', errors.length === 0);
  if (errors.length) { console.log(errors.join('\n')); }
  await browser.close();
  console.log(`\n${ok} réussi(s), ${fail.length} échec(s)`);
  process.exit(fail.length ? 1 : 0);
})();
