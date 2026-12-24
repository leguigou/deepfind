<?php

declare(strict_types=1);

/*
 * Tests automatisés (sans PHPUnit). Lancement : bash tests/run.sh
 * Partie 1 : tests unitaires (aucune dépendance).
 * Partie 2 : tests d'intégration (MySQL de test + faux Meilisearch + serveur web PHP), si TEST_BASE_URL est défini.
 */

require dirname(__DIR__) . '/src/bootstrap.php';

use DeepFind\Import\Mapper;
use DeepFind\Import\ProductBuilder;
use DeepFind\Import\XmlItemReader;
use DeepFind\Search\Filter;
use DeepFind\Search\SearchService;
use DeepFind\Security\ApiKeys;
use DeepFind\Security\ClientIp;
use DeepFind\Text;

$passed = 0;
$failed = [];
function check(string $name, bool $cond, string $detail = ''): void
{
    global $passed, $failed;
    if ($cond) {
        $passed++;
        echo "  \033[32m✔\033[0m $name\n";
    } else {
        $failed[] = $name;
        echo "  \033[31m✘ $name\033[0m" . ($detail !== '' ? " — $detail" : '') . "\n";
    }
}

echo "Tests unitaires\n";

// Texte
check('normalize : minuscules, accents, espaces', Text::normalize('  Palmes  Réglables ÉTÉ ') === 'palmes reglables ete');
check('stripHtml', Text::stripHtml('<p>Bonjour<br>le <strong>monde</strong> &amp; co</p><script>x()</script>') === 'Bonjour le monde & co');

// Transformations
check('to_float virgule française', Mapper::toFloat('1 234,56 €') === 1234.56);
check('to_float point + séparateur milliers', Mapper::toFloat('1,234.56') === 1234.56);
check('to_bool « En stock »', Mapper::toBool('En stock') === 1 && Mapper::toBool('Rupture') === 0);
check('stock Google Shopping (in_stock / out_of_stock / preorder)', Mapper::toBool('in_stock') === 1 && Mapper::toBool('out_of_stock') === 0 && Mapper::toBool('preorder') === 1);
check('stock schema.org et quantités', Mapper::toBool('https://schema.org/InStock') === 1 && Mapper::toBool('http://schema.org/OutOfStock') === 0 && Mapper::toBool('12') === 1 && Mapper::toBool('0') === 0);
// Blog en sitemap (<urlset><url><loc>…) : espaces de noms (cabesto:, image:), sans identifiant → calculé depuis l'URL
$smFile = __DIR__ . '/fixtures/sitemap_blog_fr.xml';
$smIns = DeepFind\Import\FeedInspector::inspect($smFile);
$smOpts = DeepFind\Import\FeedInspector::options($smIns);
$smGroups = DeepFind\Import\FieldCatalog::groups('posts');
$smSug = [];
foreach ($smGroups['required'] + $smGroups['secondary'] as $k => $info) {
    $p = DeepFind\Import\FeedInspector::suggest($info['synonyms'], $smOpts);
    if ($p !== '') {
        $smSug[$k] = $p;
    }
}
$smMapper = new Mapper(['item_element' => 'url', 'fields' => $smSug + ['image' => 'image:image/image:loc']], 'posts');
$smPosts = [];
$smErr = null;
try {
    foreach (DeepFind\Import\XmlItemReader::items($smFile, ['url']) as [, $el]) {
        $smPosts[] = $smMapper->mapPost($el);
    }
} catch (Throwable $e) {
    $smErr = $e->getMessage();
}
$smId = DeepFind\Import\Importer::postIdFromUrl(...);
check('blog en sitemap : loc / lastmod / cabesto:title reconnus, identifiant facultatif, image absente sans erreur, id stable depuis l\'URL',
    $smErr === null && !isset($smGroups['required']['id']) && ($smSug['url'] ?? '') === 'loc' && ($smSug['published_at'] ?? '') === 'lastmod' && ($smSug['title'] ?? '') === 'cabesto:title'
    && ($smIns['item'] ?? '') === 'url' && count($smPosts) === 2 && !isset($smPosts[0]['image']) && str_ends_with($smPosts[1]['image'] ?? '', 'piscine-au-sel.jpg') && $smPosts[1]['categories'] === ['Piscine']
    && $smPosts[0]['published_at'] > 0 && $smId('https://www.example.com/fr/a/b/') === $smId('https://autre.example/fr/a/b?x=1') && str_starts_with($smId('https://x/fr/a'), 'u'),
    json_encode([$smErr, $smSug, $smPosts], JSON_UNESCAPED_UNICODE));
$gxml = '<rss xmlns:g="http://base.google.com/ns/1.0"><channel><item><g:id>1</g:id><g:availability>out_of_stock</g:availability></item>'
    . '<item><g:id>2</g:id><g:availability>in_stock</g:availability></item></channel></rss>';
$gtmp = tempnam(sys_get_temp_dir(), 'df');
file_put_contents($gtmp, $gxml);
$gm = new Mapper(['item_element' => 'item', 'fields' => ['in_stock' => ['path' => 'g:availability'], 'id' => ['path' => 'g:id']]]);
$gvals = [];
foreach (XmlItemReader::items($gtmp, ['item']) as [, $gel]) {
    $gvals[] = $gm->mapProduct($gel)['fields']['in_stock'] ?? null;
}
unlink($gtmp);
check('flux Google (g:availability) : stock lu correctement', $gvals === [0, 1], json_encode($gvals));
$pw = DeepFind\Search\Relevance::words('pompe paddle', 'fr');
check('bonus début du nom : « Pompe électrique… » devant « Pack Paddle … Pompe »',
    DeepFind\Search\Relevance::namePositionBonus($pw, 'Pompe électrique Haute Pression Pour Sup Gonflable', 'fr')
    > DeepFind\Search\Relevance::namePositionBonus($pw, 'Pack Paddle Gonflable Regent Horizon (sup. Pompe. Pagaie. Leash)', 'fr'));
check('bonus début du nom : pluriel et accents', DeepFind\Search\Relevance::namePositionBonus(['palme'], 'Palmes de plongée', 'fr') === 1.0);
check('pertinence : priorité au champ', DeepFind\Search\Relevance::rankingRules('low', true)[2] === 'attribute');
check('pertinence : importance du score métier', DeepFind\Search\Relevance::rankingRules('low')[6] === 'biz_score:desc' && DeepFind\Search\Relevance::rankingRules('high')[2] === 'biz_score:desc');
check('transform divide:100', Mapper::transform(['to_float', 'divide:100'], '42') === 0.42);
check('transform split', Mapper::transform(['split:|'], 'a| b |c') === ['a', 'b', 'c']);
check('transform replace', Mapper::transform(['replace:-| '], 'a-b') === 'a b');
check('transform default', Mapper::transform(['default:simple'], '') === 'simple');
// Aide (wiki) : Markdown sûr, liens, arborescence, toutes les pages et leurs liens valides
$wm = new DeepFind\Wiki\Markdown('/admin/wiki/recommandations/popins', '/admin/wiki/images');
$wh = $wm->render("# Titre\n\n## Section <b>\n\nTexte <script>alert(1)</script> **gras** `<i>` [a](../catalogue/imports) [b](javascript:alert(1)) [c](https://ex.com)\n\n"
    . "![Capture](docs/screenshots/14-imports.png) ![x](../../.env)\n\n| A | B |\n|---|---|\n| `a|b` | 2 |\n\n> ⚠️ Attention\n\n- un\n  - deux\n\n```html\n<div>\n```");
check('wiki : HTML échappé partout (texte, code, titres)', !str_contains($wh, '<script') && !str_contains($wh, '<b>') && !str_contains($wh, '<i>') && !str_contains($wh, '<div>')
    && str_contains($wh, '&lt;script&gt;') && str_contains($wh, '<code>&lt;i&gt;</code>'), $wh);
check('wiki : liens relatifs résolus, javascript: refusé, externe en nouvel onglet', str_contains($wh, 'href="/admin/wiki/recommandations/../catalogue/imports"') === false
    && str_contains($wh, 'href="/admin/wiki/catalogue/imports"') && !str_contains($wh, 'javascript') && str_contains($wh, 'href="https://ex.com" target="_blank" rel="noopener"'), $wh);
check('wiki : image réduite à son nom (pas de chemin), extension non image refusée', str_contains($wh, 'src="/admin/wiki/images/14-imports.png"') && !str_contains($wh, '.env"'), $wh);
check('wiki : tableau (| dans le code), encadré, sous-liste, sommaire', str_contains($wh, '<td><code>a|b</code></td>') && str_contains($wh, 'wk-callout wk-warn')
    && str_contains($wh, '<li>un<ul><li>deux</li></ul>') && array_column($wm->toc, 'id') === ['section-b'], $wh);
$wm2 = (new DeepFind\Wiki\Markdown())->at('/admin/wiki/a/b', 1);
$wh2 = $wm2->render("# Page\n\n## Partie\n\nVoir <https://ex.com/a?b=1&c=2> et <javascript:alert(1)>");
check('wiki : titres décalés dans la lecture continue, lien entre chevrons (http seulement)', str_starts_with($wh2, '<h2 id="page">') && str_contains($wh2, '<h3 id="partie">')
    && str_contains($wh2, 'href="https://ex.com/a?b=1&amp;c=2"') && !str_contains($wh2, 'href="javascript'), $wh2);
check('wiki : adresse sans préfixe d\'ordre', DeepFind\Wiki\Wiki::slug('02-installation.md') === 'installation' && DeepFind\Wiki\Wiki::find('/admin/wiki/../../.env') === null);
$wkBad = [];
$wkNodes = DeepFind\Wiki\Wiki::flat();
foreach ([...$wkNodes, DeepFind\Wiki\Wiki::find('/admin/wiki')] as $wn) {
    if ($wn === null || $wn['file'] === null) {
        $wkBad[] = $wn['path'] ?? 'accueil';
        continue;
    }
    $wr = new DeepFind\Wiki\Markdown(rtrim($wn['path'], '/') . ($wn['type'] === 'page' ? '' : '/index'));
    $whtml = $wr->render((string) file_get_contents($wn['file']));
    preg_match_all('/(?:href|src)="([^"#]+)/', $whtml, $wl);
    foreach ($wl[1] as $u) {
        $u = html_entity_decode($u);
        if (str_starts_with($u, '/admin/wiki/images/')) {
            $ok = is_file(APP_ROOT . '/docs/screenshots/' . basename($u)) || is_file(APP_ROOT . '/docs/wiki/_images/' . basename($u));
        } elseif (str_starts_with($u, '/admin/wiki')) {
            $ok = DeepFind\Wiki\Wiki::find($u) !== null;
        } else {
            $ok = (bool) preg_match('#^(https?://|/)#', $u);
        }
        if (!$ok) {
            $wkBad[] = $wn['path'] . ' → ' . $u;
        }
    }
}
// L'aide suit le code : chaque menu de l'extranet y est décrit, la version du widget figure dans le tableau des versions
preg_match_all("~=> \\['/admin[^']*', '((?:[^'\\\\]|\\\\.)+)'~", (string) file_get_contents(APP_ROOT . '/templates/admin/_layout.php'), $wkMenu);
$wkMenu[1] = array_map('stripslashes', $wkMenu[1]); // « Accès à l\'extranet »
$wkMenuPage = (string) file_get_contents(APP_ROOT . '/docs/wiki/01-demarrage/05-utiliser-l-extranet.md');
$wkMissing = array_values(array_filter($wkMenu[1], static fn ($l) => !str_contains($wkMenuPage, $l)));
check('wiki : chaque menu de l\'extranet est décrit dans « Utiliser l\'extranet »', count($wkMenu[1]) > 20 && $wkMissing === [], implode(', ', $wkMissing));
check('wiki : version actuelle du widget dans le tableau des versions (Mettre à jour)',
    str_contains((string) file_get_contents(APP_ROOT . '/docs/wiki/01-demarrage/03-mettre-a-jour.md'), '| ' . DeepFind\Widget\WidgetConfig::WIDGET_VERSION . ' |'));
check('wiki : chaque page a un titre, tous les liens et images internes existent', count($wkNodes) > 30 && $wkBad === []
    && !in_array('', array_column($wkNodes, 'title'), true), implode(', ', $wkBad));
$threw = false;
try {
    Mapper::transform(['inconnue'], 'x');
} catch (InvalidArgumentException) {
    $threw = true;
}
check('transformation inconnue refusée', $threw);

// Mapping imbriqué
$xml = <<<XML
<product id="7"><sku>ABC-1</sku><name><![CDATA[Palme <b>Test</b>]]></name><brand>  Cressi </brand>
<url>https://ex.com/p</url><price>100</price><final_price>80</final_price>
<categories><category id="3" path="Plongée &gt; Palmes">Palmes</category></categories>
<attributes><attribute code="Couleur" label="Couleur" filterable="1">Noir</attribute></attributes>
<variants>
  <variant><sku>ABC-1-S</sku><price>100</price><final_price>80</final_price><in_stock>0</in_stock><attributes><attribute code="taille" label="Taille" filterable="1">S</attribute></attributes></variant>
  <variant><sku>ABC-1-M</sku><price>110</price><final_price>90</final_price><in_stock>1</in_stock><salable_qty>4</salable_qty><attributes><attribute code="taille" label="Taille" filterable="1">M</attribute></attributes></variant>
</variants></product>
XML;
$map = Mapper::defaultProducts();
$map['fields']['id'] = ['path' => '@id'];
$mapper = new Mapper(json_decode(json_encode($map), true));
$m = $mapper->mapProduct(new SimpleXMLElement($xml));
check('mapping : attribut XML @id', $m['fields']['id'] === '7');
check('mapping : champ absent non renseigné', !array_key_exists('enabled', $m['fields']));
check('mapping : catégorie avec chemin', $m['categories'][0]['path'] === ['Plongée', 'Palmes']);
check('mapping : code attribut normalisé', isset($m['attributes']['couleur']));
check('mapping : 2 variantes', count($m['variants']) === 2);

$b = new ProductBuilder(['stock' => 30, 'margin' => 20, 'popularity' => 30, 'new' => 10, 'boost' => 5, 'popularity_ref' => 100, 'new_days' => 45], 1_800_000_000);
$doc = $b->build($m, $m['variants']);
check('agrégat : document construit', is_array($doc), is_string($doc) ? $doc : '');
check('agrégat : prix « dès » = variante en stock la moins chère', $doc['final_price'] === 90.0 && $doc['price'] === 110.0);
check('agrégat : en stock si un enfant en stock', $doc['in_stock'] === 1 && $doc['salable_qty'] === 4);
check('agrégat : promotion et pourcentage', $doc['on_sale'] === 1 && $doc['discount_percent'] === 18);
check('agrégat : SKU enfants recherchables', $doc['all_skus'] === ['ABC-1', 'ABC-1-S', 'ABC-1-M']);
check('agrégat : attributs des enfants remontés', $doc['attr']['taille'] === ['S', 'M']);
check('agrégat : HTML retiré du nom', $doc['name'] === 'Palme Test' || $doc['name'] === 'Palme <b>Test</b>');
check('agrégat : identifiant Meilisearch valide', preg_match('/^[a-zA-Z0-9_\-]+$/', $doc['id']) === 1);
check('rejet si prix manquant', $b->build(['fields' => ['sku' => 'X', 'name' => 'X', 'url' => 'https://x'], 'categories' => [], 'attributes' => []], []) === 'prix manquant ou nul');
check('rejet si désactivé', $b->build(['fields' => ['sku' => 'X', 'name' => 'X', 'url' => 'https://x', 'enabled' => 0], 'categories' => [], 'attributes' => []], []) === 'désactivé');
$okDoc = $b->build(['fields' => ['sku' => 'AV1', 'name' => 'Palme AV', 'url' => 'https://x', 'price' => 10], 'categories' => [], 'attributes' => []], []);
check('produit du flux : vendable (available = 1)', is_array($okDoc) && $okDoc['available'] === 1);
check('recalcul (scores, delta) : un produit désactivé auto le reste', is_array($okDoc) && $b->computeDerived(['available' => 0] + $okDoc)['available'] === 0);
$ksRule = ['match_all' => true, 'conditions' => [['field' => 'attr.uniquement_magasin', 'values' => ['1']], ['field' => 'attr.stock_uniquement_magasin', 'values' => ['0'], 'not' => true]]];
$ksIn = static fn (string $sku, string $um, ?string $stock) => ['fields' => ['sku' => $sku, 'name' => 'Mag ' . $sku, 'url' => 'https://x', 'price' => 10, 'in_stock' => 0], 'categories' => [],
    'attributes' => array_filter(['uniquement_magasin' => ['label' => 'Uniquement magasin', 'filterable' => false, 'values' => [$um]], 'stock_uniquement_magasin' => $stock === null ? null : ['label' => 'Stock magasin', 'filterable' => false, 'values' => [$stock]]])];
$bKs = (new ProductBuilder(null, time()))->withKeepInStock($ksRule);
$ks1 = $bKs->build($ksIn('KS1', '1', '4'), []);
$ks2 = $bKs->build($ksIn('KS2', '1', '0'), []);
$ks3 = $bKs->build($ksIn('KS3', '0', '4'), []);
$ksScore = (new ProductBuilder(null, time()))->computeDerived($ks1); // recalcul des scores (règle non chargée) : marquage gardé
$ksOff = (new ProductBuilder(null, time()))->withKeepInStock([])->computeDerived($ks1); // règle retirée du mapping : de nouveau en rupture
check('ne pas considérer en rupture : produit vendu en magasin compté en stock (stock du flux gardé), autres en rupture ; gardé au recalcul, retiré sans règle',
    is_array($ks1) && $ks1['in_stock'] === 1 && $ks1['stock_forced'] === 1 && $ks1['raw_in_stock'] === 0 && $ks2['in_stock'] === 0 && $ks3['in_stock'] === 0
    && $ksScore['in_stock'] === 1 && $ksOff['in_stock'] === 0 && $ksOff['stock_forced'] === 0, json_encode([$ks1['in_stock'] ?? $ks1, $ks1['attr'] ?? null, $ks2['in_stock'] ?? $ks2, $ks3['in_stock'] ?? $ks3, $ksScore['in_stock'], $ksOff['in_stock']]));

// Lecture XML en flux
$tmp = tempnam(sys_get_temp_dir(), 'df');
file_put_contents($tmp, '<?xml version="1.0"?><catalog><product><sku>A</sku></product><deleted><sku>B</sku></deleted><product><sku>C</sku></product></catalog>');
$names = [];
foreach (XmlItemReader::items($tmp, ['product', 'deleted']) as [$n, $el]) {
    $names[] = $n . ':' . trim((string) $el->sku);
}
check('XMLReader : éléments extraits dans l\'ordre', $names === ['product:A', 'deleted:B', 'product:C'], implode(',', $names));
file_put_contents($tmp, gzencode('<?xml version="1.0"?><c><product><sku>Z</sku></product></c>'));
$n = 0;
foreach (XmlItemReader::items($tmp, ['product']) as $_) {
    $n++;
}
check('XMLReader : fichier .gz lu', $n === 1);
file_put_contents($tmp, '<?xml version="1.0"?><c><product><sku>Z</sku></product><product><sku>');
$threw = false;
try {
    foreach (XmlItemReader::items($tmp, ['product']) as $_) {
    }
} catch (RuntimeException) {
    $threw = true;
}
check('XMLReader : XML tronqué => import en erreur (pas d\'index à moitié vide)', $threw);
file_put_contents($tmp, '<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><c><product><sku>&x;</sku></product></c>');
$val = '';
try {
    foreach (XmlItemReader::items($tmp, ['product']) as [, $el]) {
        $val = (string) $el->sku;
    }
} catch (RuntimeException) {
}
check('XMLReader : entités externes non résolues (XXE)', !str_contains($val, 'root:'));
unlink($tmp);

// Filtres et sécurité
check('échappement des filtres', Filter::eq('brand', 'A "B" \\') === 'brand = "A \\"B\\" \\\\"');
check('détection SKU', SearchService::looksLikeSku('C4-PRED-42') && !SearchService::looksLikeSku('palme') && !SearchService::looksLikeSku('palme c4'));
check('IP masquée IPv4', ClientIp::mask('203.0.113.42') === '203.0.113.x');
check('IP masquée IPv6', ClientIp::mask('2001:db8:abcd:12::1') === '2001:db8:abcd::/48');
check('CIDR', ClientIp::inCidr('10.1.2.3', '10.0.0.0/8') && !ClientIp::inCidr('11.1.2.3', '10.0.0.0/8'));
check('IP hachée (pas en clair)', strlen(ClientIp::hash('1.2.3.4')) === 16 && !str_contains(ClientIp::hash('1.2.3.4'), '1.2.3.4'));
$key = ['allowed_origins' => 'example.com'];
check('origine autorisée (sous-domaine)', ApiKeys::checkOrigin($key, ['HTTP_ORIGIN' => 'https://www.example.com', 'HTTP_HOST' => 'search.x']) === 'https://www.example.com');
check('origine refusée', ApiKeys::checkOrigin($key, ['HTTP_ORIGIN' => 'https://example.com.evil.io', 'HTTP_HOST' => 'search.x']) === null);
check('origine refusée sans en-tête', ApiKeys::checkOrigin($key, ['HTTP_HOST' => 'search.x']) === null);
check('même domaine sans Origin (Referer) accepté', ApiKeys::checkOrigin($key, ['HTTP_REFERER' => 'https://search.x/admin/demo', 'HTTP_HOST' => 'search.x']) === '');

// Planification (cron)
use DeepFind\Import\Cron;
check('cron : expression valide / invalide', Cron::isValid('*/15 6-23 * * 1-5') && !Cron::isValid('61 * * * *') && !Cron::isValid('* * *'));
check('cron : correspondance', Cron::matches('*/15 6-23 * * *', new DateTimeImmutable('2026-11-12 23:45')) && !Cron::matches('*/15 6-23 * * *', new DateTimeImmutable('2026-11-12 05:45')));
check('cron : dimanche = 0 ou 7', Cron::matches('0 9 * * 7', new DateTimeImmutable('2026-11-15 09:00')));
$nx = Cron::nextRuns('15 3 * * *', 2, new DateTimeImmutable('2026-11-12 13:20'));
check('cron : prochaines exécutions', count($nx) === 2 && $nx[0]->format('Y-m-d H:i') === '2026-11-13 03:15');

// Mapping visuel : TOUTES les balises du flux (au-delà des 300 premiers produits, balises vides ou absentes quand vides)
$bigFeed = sys_get_temp_dir() . '/df_inspect_' . getmypid() . '.xml';
$x = "<?xml version=\"1.0\"?>\n<products xmlns:g=\"http://base.google.com/ns/1.0\">\n";
for ($i = 1; $i <= 400; $i++) {
    $x .= "<product><sku>S$i</sku><name>Produit $i</name><ean></ean><g:color/>"
        . ($i === 350 ? '<promo_label>Soldes</promo_label><extra><code lang="fr">X1</code></extra>' : '')
        . ($i > 380 ? '<rare_flag>oui</rare_flag>' : '')
        . "</product>\n";
}
file_put_contents($bigFeed, $x . "</products>\n");
$FI = DeepFind\Import\FeedInspector::class;
$bigIns = $FI::inspect($bigFeed, 'product', 300);
$bigOpts = array_column($FI::options($bigIns), null, 'value');
check('mapping visuel : balises au-delà des 300 premiers produits, avec exemple et présence réelle',
    $bigIns['scanned'] === 300 && $bigIns['total'] === 400 && !$bigIns['partial']
    && isset($bigOpts['promo_label'], $bigOpts['rare_flag'], $bigOpts['extra/code'], $bigOpts['extra/code/@lang'])
    && $bigOpts['promo_label']['sample'] === 'Soldes' && $bigOpts['promo_label']['coverage'] === 1 && $bigOpts['rare_flag']['coverage'] === 5
    && $bigOpts['sku']['coverage'] === 100 && !isset($bigOpts['@xmlns:g']), json_encode(array_keys($bigOpts)));
check('mapping visuel : balises toujours vides listées, jamais pré-sélectionnées', isset($bigOpts['ean'], $bigOpts['g:color'])
    && $bigOpts['ean']['empty'] === true && $FI::suggest(['ean'], array_values($bigOpts)) === '' && $FI::suggest(['sku'], array_values($bigOpts)) === 'sku'
    && (require_once __DIR__ . '/../src/Admin/helpers.php') !== false && str_contains(select_paths('x', array_values($bigOpts), ''), 'ean (toujours vide)'));
$t0 = microtime(true);
$again = $FI::inspect($bigFeed, 'product', 300);
check('mapping visuel : analyse mise en cache tant que le fichier ne change pas', $again === $bigIns);
@unlink($bigFeed);

// Flux type Google Shopping : parent avec la liste de ses SKU enfants (<skus_enfants>), sans ligne propre pour les enfants
$PB = DeepFind\Import\ProductBuilder::class;
check('SKU enfants : liste découpée (virgule, point-virgule, |), majuscules, doublons', $PB::childSkus(['su-1, SU-2;su-3|SU-1', ' ']) === ['SU-1', 'SU-2', 'SU-3']);
$gIns = DeepFind\Import\FeedInspector::inspect(__DIR__ . '/fixtures/google_parent_fr.xml');
$gOpts = DeepFind\Import\FeedInspector::options($gIns);
$gCat = DeepFind\Import\FieldCatalog::groups('products');
$gSug = static fn (string $f) => DeepFind\Import\FeedInspector::suggest(($gCat['required'][$f] ?? $gCat['secondary'][$f])['synonyms'], $gOpts);
check('SKU enfants : mapping visuel (g:id, skus_enfants, vente_web, prix g:)', $gIns['item'] === 'item' && $gSug('sku') === 'g:id' && $gSug('child_skus') === 'skus_enfants'
    && $gSug('enabled') === 'vente_web' && $gSug('price') === 'g:price' && $gSug('final_price') === 'g:sale_price' && $gSug('in_stock') === 'g:availability',
    json_encode(['sku' => $gSug('sku'), 'child' => $gSug('child_skus'), 'enabled' => $gSug('enabled')]));
$gMap = new DeepFind\Import\Mapper(['item_element' => 'item', 'fields' => ['sku' => ['path' => 'g:id'], 'name' => ['path' => 'title'], 'url' => ['path' => 'link'],
    'price' => ['path' => 'g:price'], 'final_price' => ['path' => 'g:sale_price'], 'in_stock' => ['path' => 'g:availability'], 'enabled' => ['path' => 'vente_web'],
    'child_skus' => ['path' => 'skus_enfants', 'multiple' => true]], 'categories' => ['path' => 'category', 'name_path' => '.', 'separator' => '>']], 'products');
$gDocs = [];
foreach (DeepFind\Import\XmlItemReader::items(__DIR__ . '/fixtures/google_parent_fr.xml', ['item']) as [, $el]) {
    $mp = $gMap->mapProduct($el);
    $gDocs[] = (new DeepFind\Import\ProductBuilder(null, time()))->build($mp, []);
}
[$gP, $gS] = $gDocs;
check('SKU enfants : chercher un SKU enfant trouve le parent, prix « dès », promo, stock, catégories', is_array($gP) && $gP['sku'] === 'PCPL-16'
    && in_array('SU-0002637', $gP['all_skus'], true) && count($gP['all_skus']) === 6 && $gP['has_price_range'] === 1
    && $gP['final_price'] === 349.99 && $gP['price'] === 499.9 && $gP['discount_percent'] === 30 && $gP['in_stock'] === 1
    && in_array('Combinaisons de plongée homme', $gP['category_names'], true)
    && is_array($gS) && $gS['all_skus'] === ['PMT-22'] && $gS['has_price_range'] === 0 && $gS['in_stock'] === 0, json_encode([$gP['all_skus'] ?? $gP, $gS['all_skus'] ?? $gS]));
$gRe = (new DeepFind\Import\ProductBuilder(null, time()))->computeDerived($gP);
check('SKU enfants : conservés au recalcul des scores (sans relire le flux)', $gRe['all_skus'] === $gP['all_skus'] && $gRe['has_price_range'] === 1);

// Mapping visuel : détection des champs du flux
use DeepFind\Import\FeedInspector;
use DeepFind\Admin\MappingController;
$ins = FeedInspector::inspect(APP_ROOT . '/samples/products_fr.xml');
check('inspection : élément produit détecté', $ins['item'] === 'product' && $ins['scanned'] > 10);
check('inspection : groupe des variantes détecté', in_array('variants/variant', FeedInspector::repeatedGroups($ins), true));
check('inspection : attributs par code détectés', isset($ins['codes']['attributes/attribute']['code']['couleur']));
$opts = FeedInspector::options($ins, '');
check('inspection : attribut XML proposé', in_array('categories/category/@path', array_column($opts, 'value'), true));
check('inspection : attribut par code proposé', in_array("attributes/attribute[@code='couleur']", array_column($opts, 'value'), true));
$insFlat = FeedInspector::inspect(APP_ROOT . '/samples/products_fr_flat.xml');
$fo = FeedInspector::options($insFlat, '');
check('inspection flux à plat : élément <item>', $insFlat['item'] === 'item');
check('pré-sélection : url_key pour l\'URL, special_price pour le prix final, entity_id pour l\'id',
    FeedInspector::suggest(['url', 'link', 'product_url', 'url_key'], $fo) === 'url_key'
    && FeedInspector::suggest(['final_price', 'special_price'], $fo) === 'special_price'
    && FeedInspector::suggest(['id', 'entity_id'], $fo) === 'entity_id');
// Changement de structure du flux : champs mappés disparus, élément produit renommé, nouvelles balises
use DeepFind\Import\FeedStructure;
$fsMap = ['item_element' => 'product', 'fields' => ['sku' => ['path' => 'sku'], 'name' => ['path' => 'name'], 'brand' => ['path' => 'brand'],
    'color' => ['path' => "attributes/attribute[@code='couleur']"], 'adv' => ['path' => 'foo[contains(.,"x")]'], 'fixe' => ['value' => '1']],
    'variants' => ['path' => 'variants/variant', 'fields' => ['sku' => ['path' => 'sku']]]];
$fsSaved = FeedStructure::fromInspection($ins);
$fsSame = FeedStructure::compare($fsMap, 'products', $fsSaved, FeedStructure::fromInspection($ins));
check('structure : même fichier = aucun changement (XPath avancé et valeur fixe ignorés)', !$fsSame['changed'], json_encode($fsSame));
$fsFlat = FeedStructure::compare($fsMap, 'products', $fsSaved, FeedStructure::fromInspection($insFlat));
check('structure : autre fichier = élément produit renommé détecté', $fsFlat['item'] === ['product', 'item'], json_encode($fsFlat['item']));
$fsMissing = array_column($fsFlat['missing'], 'path');
check('structure : champs mappés disparus listés (marque, attribut par code, variantes), pas ceux encore présents',
    in_array('brand', $fsMissing, true) && in_array("attributes/attribute[@code='couleur']", $fsMissing, true) && in_array('variants/variant/sku', $fsMissing, true)
    && !in_array('sku', $fsMissing, true) && !in_array('name', $fsMissing, true), implode(', ', $fsMissing));
$fsLess = $fsSaved;
unset($fsLess['paths']['brand']);
$fsLess['paths']['nouvelle_balise'] = 80;
$fsCmp = FeedStructure::compare($fsMap, 'products', $fsLess, $fsSaved);
check('structure : nouvelles balises et balises disparues', in_array('brand', $fsCmp['added'], true) && in_array('nouvelle_balise', $fsCmp['removed'], true));
$fsRare = $fsSaved;
$fsRare['paths']['brand'] = 10;
$fsNoBrand = $fsSaved;
unset($fsNoBrand['paths']['brand']);
check('structure à l\'import (premiers éléments) : balise rare absente non signalée, balise courante signalée',
    FeedStructure::compare($fsMap, 'products', $fsRare, $fsNoBrand, true)['missing'] === []
    && array_column(FeedStructure::compare($fsMap, 'products', $fsSaved, $fsNoBrand, true)['missing'], 'path') === ['brand']);
$fsSrc = ['code' => 'zz_struct_test', 'url' => 'https://exemple.test/a.xml', 'auth_header' => '', 'auth_user' => ''];
DeepFind\Import\FeedFetcher::forget('zz_struct_test');
$fsCache = DeepFind\Import\FeedFetcher::cachePath('zz_struct_test', 'full');
file_put_contents($fsCache, '<a/>');
$fsRef = new ReflectionMethod(DeepFind\Import\FeedFetcher::class, 'origin');
file_put_contents($fsCache . '.src', $fsRef->invoke(null, $fsSrc, 'full'));
$nc1 = DeepFind\Import\FeedFetcher::noCache('https://exemple.test/flux.xml');
$nc2 = DeepFind\Import\FeedFetcher::noCache('https://exemple.test/flux.php?lang=fr#x');
check('flux : paramètre anti-cache ajouté (aléatoire), sauf adresse signée ou fichier local',
    preg_match('#^https://exemple\.test/flux\.xml\?_df=\d+[0-9a-f]{6}$#', $nc1) === 1 && $nc1 !== DeepFind\Import\FeedFetcher::noCache('https://exemple.test/flux.xml')
    && preg_match('#^https://exemple\.test/flux\.php\?lang=fr&_df=\w+\#x$#', $nc2) === 1
    && DeepFind\Import\FeedFetcher::noCache('https://b.s3.amazonaws.com/f.xml?X-Amz-Signature=abc') === 'https://b.s3.amazonaws.com/f.xml?X-Amz-Signature=abc'
    && DeepFind\Import\FeedFetcher::noCache('samples/products_fr.xml') === 'samples/products_fr.xml', $nc1 . ' ' . $nc2);
// Trouver un produit dans les flux : SKU enfant, EAN, casse ignorée, valeur exacte seulement, fichier compressé
$FFd = DeepFind\Import\FeedFinder::class;
$ffMap = ['item_element' => 'product'];
$ffLimit = microtime(true) + 30;
$ffChild = $FFd::search(APP_ROOT . '/samples/products_fr.xml', $ffMap, 'products', 'c4-predator-40-41', $ffLimit);
$ffEan = $FFd::search(APP_ROOT . '/samples/products_fr.xml', $ffMap, 'products', '3000000010101', $ffLimit);
$ffPart = $FFd::search(APP_ROOT . '/samples/products_fr.xml', $ffMap, 'products', 'C4-PREDATOR-40', $ffLimit);
$ffGz = sys_get_temp_dir() . '/df-ff-' . getmypid() . '.xml.gz';
file_put_contents($ffGz, gzencode((string) file_get_contents(APP_ROOT . '/samples/products_fr.xml')));
$ffZ = $FFd::search($ffGz, $ffMap, 'products', 'C4-PREDATOR-40-41', $ffLimit);
@unlink($ffGz);
$ffXmlLines = explode("\n", $ffChild['xml']);
check('flux : produit trouvé par SKU enfant ou EAN (extrait XML, chemin, ligne), valeur partielle ignorée, fichier compressé lu',
    $ffChild['found'] && $ffChild['element'] === 'product' && $ffChild['matches'] === ['product/variants/variant[2]/sku'] && str_starts_with($ffChild['xml'], '<product>')
    && count($ffChild['lines']) === 1 && str_contains($ffXmlLines[$ffChild['lines'][0] - 1], 'C4-PREDATOR-40-41')
    && $ffEan['found'] && $ffEan['matches'] === ['product/variants/variant[2]/ean'] && !$ffPart['found'] && $ffZ['found'] && $ffZ['position'] === $ffChild['position']
    && $FFd::clean('  ab  c ') === 'ab c' && $FFd::clean('<x>') === '' && !$FFd::search(APP_ROOT . '/samples/products_fr.xml', $ffMap, 'products', 'ZZ-INEXISTANT', $ffLimit)['found'],
    json_encode([$ffChild['matches'], $ffChild['lines'], $ffEan['matches'] ?? null, $ffPart['found'], $ffZ['found']]));
// Cas « référence construite » : SKU enfants listés dans une balise, SKU parent préfixé par le mapping
$ffTmp = sys_get_temp_dir() . '/df-ff2-' . getmypid() . '.xml';
file_put_contents($ffTmp, '<?xml version="1.0" encoding="UTF-8"?><products><product><sku>AB-1</sku><name>Autre</name></product>'
    . '<product><sku>NU-0022419</sku><name>Interrupteur</name><enfants>NU-0022419-7064,NU-0022419-7065</enfants></product></products>');
$ffMap2 = ['item_element' => 'product', 'fields' => ['sku' => ['path' => 'sku', 'transform' => ['prefix:PC']], 'name' => 'name', 'child_skus' => ['path' => 'enfants', 'transform' => ['split:,']]]];
$ffList = $FFd::search($ffTmp, $ffMap2, 'products', 'nu-0022419-7064', microtime(true) + 30);
$ffPref = $FFd::search($ffTmp, $ffMap2, 'products', 'PCNU-0022419', microtime(true) + 30);
$ffPrefLines = explode("\n", $ffPref['xml']);
@unlink($ffTmp);
check('flux : SKU enfant trouvé dans une liste, SKU parent construit par le mapping (préfixe) retrouvé et expliqué',
    $ffList['found'] && !$ffList['mapped'] && $ffList['matches'] === ['product/enfants (dans une liste)'] && $ffList['position'] === 2 && count($ffList['lines']) === 1
    && $ffPref['found'] && $ffPref['mapped'] && $ffPref['position'] === 2 && str_contains($ffPref['note'], 'prefix:PC') && count($ffPref['lines']) === 1
    && str_contains($ffPrefLines[$ffPref['lines'][0] - 1], '<sku>NU-0022419</sku>'),
    json_encode([$ffList['matches'] ?? null, $ffList['lines'] ?? null, $ffPref['found'], $ffPref['note'] ?? '', $ffPref['lines'] ?? null]));
// Historique des modifications d'un produit : valeurs balise par balise, attribut repéré par son code, seule la déclinaison suivie
$fhTmp = sys_get_temp_dir() . '/df-fh-' . getmypid();
$fhXml = static fn (string $price, string $dispo, string $v2stock, string $v1price) => '<?xml version="1.0" encoding="UTF-8"?><products><product id="P1"><sku>NU-1</sku><price currency="EUR">' . $price . '</price>'
    . '<attributes><attribute code="dispo_produit">' . $dispo . '</attribute><attribute code="desactivation">0</attribute></attributes>'
    . '<variants><variant><sku>NU-1-A</sku><price>' . $v1price . '</price></variant><variant><sku>NU-1-B</sku><stock>' . $v2stock . '</stock></variant></variants></product></products>';
file_put_contents($fhTmp . '-1.xml', $fhXml('10.00', 'oui', '5', '9'));
file_put_contents($fhTmp . '-2.xml', $fhXml('12.50', 'non', '0', '9.5'));
$fhRaw = new ReflectionMethod(DeepFind\Import\FeedHistory::class, 'rawSnapshot');
$fhMapper = new Mapper(['item_element' => 'product'], 'products');
$fh1 = $fhRaw->invoke(null, $fhTmp . '-1.xml', $fhMapper, 'nu-1-b', microtime(true) + 30);
$fh2 = $fhRaw->invoke(null, $fhTmp . '-2.xml', $fhMapper, 'NU-1-B', microtime(true) + 30);
$fhNo = $fhRaw->invoke(null, $fhTmp . '-2.xml', $fhMapper, 'NU-1-C', microtime(true) + 30);
$fhP = $fhRaw->invoke(null, $fhTmp . '-2.xml', $fhMapper, 'NU-1', microtime(true) + 30);
$fhDiff = DeepFind\Import\FeedHistory::diff($fh1['leaves'], $fh2['leaves'], false);
file_put_contents($fhTmp . '-3.xml', '<?xml version="1.0" encoding="UTF-8"?><products><product><sku>NT-1</sku><price>5</price><skus_enfants><![CDATA[NT-1-XS_M,NT-1-M_L]]></skus_enfants></product></products>');
$fhL = $fhRaw->invoke(null, $fhTmp . '-3.xml', $fhMapper, 'nt-1-m_l', microtime(true) + 30);
@unlink($fhTmp . '-3.xml');
@unlink($fhTmp . '-1.xml');
@unlink($fhTmp . '-2.xml');
check('historique produit : champs du flux comparés (prix, attribut dispo_produit), seule la déclinaison cherchée suivie',
    $fh1['state'] === 'found' && ($fh1['leaves']['attributes/attribute[code=dispo_produit]'] ?? '') === 'oui' && ($fh1['leaves']['price/@currency'] ?? '') === 'EUR'
    && ($fh1['leaves']['variants/variant/stock'] ?? '') === '5' && !isset($fh1['leaves']['variants/variant/price']) && $fh1['variant'] !== ''
    && $fhDiff === [['attributes/attribute[code=dispo_produit]', 'oui', 'non'], ['price', '10.00', '12.50'], ['variants/variant/stock', '5', '0']]
    && $fhNo['state'] === 'absent' && $fhP['state'] === 'found' && $fhP['variant'] === '' && isset($fhP['leaves']['variants/variant[1]/price'], $fhP['leaves']['variants/variant[2]/stock'])
    && DeepFind\Import\FeedHistory::diff(['a' => '1', 'b' => '2'], ['a' => '3'], true) === [['a', '1', '3']]
    && DeepFind\Import\FeedHistory::diff(['a' => '1', 'b' => '2'], ['a' => '1'], false) === [['b', '2', null]]
    && $fhL['state'] === 'found' && $fhL['list'] === 'skus_enfants' && $fhL['parent'] === 'NT-1' && $fhL['variant'] === '' && ($fhL['leaves']['price'] ?? '') === '5'
    && DeepFind\Import\FeedHistory::diff(['x' => '1'], ['x' => '1', 'at[code=d]' => 'oui', 'at[code=d]/@label' => 'Dispo'], false) === [['at[code=d]', null, 'oui']],
    json_encode([$fh1, $fhDiff, $fhP['variant'] ?? null]));
check('cache du flux réutilisé seulement pour la même adresse', DeepFind\Import\FeedFetcher::cacheMatches($fsSrc, 'full')
    && !DeepFind\Import\FeedFetcher::cacheMatches(['url' => 'https://exemple.test/b.xml'] + $fsSrc, 'full'));
DeepFind\Import\FeedFetcher::forget('zz_struct_test');
check('cache du flux oublié', !is_file($fsCache) && !is_file($fsCache . '.src'));
check('transformations saisies', MappingController::transforms('to_float, divide:100') === ['to_float', 'divide:100'] && MappingController::transforms('split:,, trim') === ['split:,', 'trim']);
$codeOpt = new Mapper(['fields' => ['brand' => ['path' => "attributes/attribute[@code='couleur']"]]]);
$el = null;
foreach (XmlItemReader::items(APP_ROOT . '/samples/products_fr.xml', ['product'], 1) as [, $el]) {
}
check('chemin « attribut par code » lu par le mapping', ($codeOpt->mapProduct($el)['fields']['brand'] ?? '') !== '');

// ---------------------------------------------------------------- Intégration
$base = getenv('TEST_BASE_URL');
if ($base) {
    echo "\nTests d'intégration ($base)\n";
    $key = trim((string) getenv('TEST_KEY'));
    $get = static function (string $path, array $headers = []) use ($base): array {
        $ch = curl_init($base . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => false, CURLOPT_NOPROXY => '*',
            CURLOPT_HTTPHEADER => array_values(array_merge(['origin' => 'Origin: http://localhost:8080', 'user-agent' => 'User-Agent: Mozilla/5.0 Tests'],
                array_combine(array_map(static fn ($h) => strtolower(strstr($h, ':', true)), $headers), $headers) ?: []))]);
        $body = (string) curl_exec($ch);
        return [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), json_decode($body, true) ?? $body];
    };
    [$c, $d] = $get("/api/v1/search?key=$key&q=palme&limit=5");
    check('API : 200 et résultats', $c === 200 && $d['total'] > 0, (string) $c);
    check('API : règle « épingler » (C4-PREDATOR en 1re position)', ($d['products'][0]['sku'] ?? '') === 'C4-PREDATOR');
    check('API : marge jamais exposée', !str_contains(json_encode($d), 'margin'));
    check('API : marques à gauche', ($d['facets'][0]['code'] ?? '') === 'brand');
    check('API : articles de blog', count($d['posts']) > 0);
    $pInfoId = (string) ($d['posts'][0]['id'] ?? '');
    $pInfo = DeepFind\Admin\StatsController::postsInfo('fr', [$pInfoId, 'b-inconnu']);
    check('statistiques : titre et lien des articles de blog cliqués lus dans l\'index, article inconnu ignoré',
        $pInfoId !== '' && ($pInfo[$pInfoId]['title'] ?? '') === ($d['posts'][0]['title'] ?? 'x') && !isset($pInfo['b-inconnu']), json_encode($pInfo));
    [$c2, $d2] = $get("/api/v1/search?key=$key&q=palme&limit=5&offset=5&posts=0");
    $ids1 = array_column($d['products'], 'id');
    $ids2 = array_column($d2['products'], 'id');
    check('API : page 2 sans doublon (défilement)', $c2 === 200 && array_intersect($ids1, $ids2) === [] && count($ids2) === 5);
    [, $d] = $get("/api/v1/search?key=$key&q=plame&limit=3");
    check('API : faute de frappe tolérée (plame)', $d['total'] > 0);
    [, $d] = $get("/api/v1/search?key=$key&q=c4-predator-40-41");
    check('API : recherche par SKU enfant => parent + variante', ($d['products'][0]['sku'] ?? '') === 'C4-PREDATOR' && ($d['products'][0]['matched_variant']['sku'] ?? '') === 'C4-PREDATOR-40-41');
    [, $d] = $get("/api/v1/search?key=$key&q=palme&brand%5B%5D=SEAC&limit=48");
    check('API : filtre marque', $d['total'] > 0 && count(array_unique(array_column($d['products'], 'brand'))) === 1);
    $brandFacet = $d['facets'][0]['values'] ?? [];
    check('API : compteurs marques disjonctifs (autres marques toujours listées)', count($brandFacet) > 1);
    [, $d] = $get("/api/v1/search?key=$key&q=palme&in_stock=1&limit=48");
    check('API : filtre en stock', !in_array(false, array_column($d['products'], 'in_stock'), true));
    [, $d] = $get("/api/v1/search?key=$key&q=palme&on_sale=1&limit=48");
    check('API : filtre promotion', $d['total'] > 0 && !in_array(false, array_column($d['products'], 'on_sale'), true));
    [, $d] = $get("/api/v1/search?key=$key&q=palme&sort=price_asc&in_stock=1&limit=48");
    $prices = array_column($d['products'], 'final_price');
    $sorted = $prices;
    sort($sorted);
    check('API : tri prix croissant', $prices === $sorted);
    [, $d] = $get("/api/v1/search?key=$key&q=retour");
    check('API : redirection (ancien format converti, automatique)', ($d['redirect'] ?? '') === 'https://www.example.com/cgv#retours' && ($d['redirect_auto'] ?? false) === true
        && ($d['redirect_new_tab'] ?? true) === false);
    $RD = DeepFind\Rules\Redirections::class;
    [$rdl, $rdErr] = $RD::sanitize(['name' => 'Livraison', 'active' => true, 'auto' => false, 'new_tab' => true, 'url' => 'https://www.example.com/livraison',
        'terms' => [['term' => 'livraison', 'match' => 'broad']]]);
    $rdId = $RD::save('fr', $rdl, null);
    [, $d] = $get("/api/v1/search?key=$key&q=" . rawurlencode('délai de livraison') . "&limit=3");
    check('redirection : terme large, lien proposé (non automatique)', $rdErr === [] && ($d['redirect'] ?? '') === 'https://www.example.com/livraison' && ($d['redirect_auto'] ?? true) === false);
    check('redirection : ouverture dans un nouvel onglet enregistrée et transmise', ($d['redirect_new_tab'] ?? false) === true && $RD::find($rdId, 'fr')['new_tab'] === true);
    $rdl['starts_at'] = '2099-01-01';
    $rdl['ends_at'] = '2099-12-31';
    $RD::save('fr', $rdl, $rdId);
    [, $d] = $get("/api/v1/search?key=$key&q=livraison&limit=3");
    check('redirection : période à venir → pas encore active', ($d['redirect'] ?? null) === null);
    [, $rdBad] = $RD::sanitize(['name' => 'x', 'url' => 'javascript:alert(1)', 'terms' => []]);
    check('redirection : URL non http(s) et sans terme refusée', count($rdBad) === 2);
    $RD::delete($rdId, 'fr');
    [, $d] = $get("/api/v1/search?key=$key&q=nageoire");
    check('API : synonymes', $d['total'] > 0);

    // ---- Sécurité : contrôle du widget (jeton signé délivré par la configuration)
    $secLimits = [DeepFind\Settings::get('same_query_per_minute'), DeepFind\Settings::get('rate_per_minute')];
    DeepFind\Settings::set('same_query_per_minute', '500'); // requêtes répétées ci-dessous : pas de refus anti-robots
    DeepFind\Settings::set('rate_per_minute', '1000');
    $WC = DeepFind\Security\WidgetCheck::class;
    $t0 = 1_800_000_000;
    $vt = $WC::issue($key, $t0);
    check('contrôle du widget : jeton valable / absent / faux / expiré / autre clé',
        $WC::verify($key, $vt, $t0 + 60) === 'valid' && $WC::verify($key, '', $t0) === 'missing'
        && $WC::verify($key, substr($vt, 0, -1) . (str_ends_with($vt, 'a') ? 'b' : 'a'), $t0) === 'invalid'
        && $WC::verify($key, $vt, $t0 + $WC::TTL + 1) === 'invalid' && $WC::verify($key, $vt, $t0 - 3600) === 'invalid'
        && $WC::verify('autre-cle', $vt, $t0) === 'invalid' && $WC::verify($key, 'abc.def', $t0) === 'invalid');
    // Interrupteurs (Paramètres › Interrupteurs) : chaque fonction se coupe seule
    $FT = DeepFind\Features::class;
    [, $swOn] = $get("/api/v1/config?key=$key&lang=fr");
    $FT::set('search', false);
    [, $swCfg] = $get("/api/v1/config?key=$key&lang=fr");
    [$swC, $swD] = $get("/api/v1/search?key=$key&q=combinaison&limit=1");
    [, $swSg] = $get("/api/v1/suggest?key=$key&lang=fr");
    $swOff1 = $FT::off();
    $FT::set('search', true);
    $FT::set('carousels', false);
    $FT::set('site_banners', false);
    $FT::set('popins', false);
    $FT::set('labels', false);
    [, $swCfg2] = $get("/api/v1/config?key=$key&lang=fr");
    [$swCc, $swCd] = $get("/api/v1/carousels?key=$key&lang=fr&page=/");
    [$swC2] = $get("/api/v1/search?key=$key&q=combinaison&limit=1");
    foreach (array_keys($FT::LIST) as $swF) {
        $FT::set($swF, true);
    }
    check('interrupteurs : moteur de recherche coupé seul (config search=false, champ vide vide, recherche 403 search_disabled)',
        ($swOn['search'] ?? null) === true && ($swCfg['search'] ?? null) === false && ($swCfg['focus'] ?? null) === false && ($swCfg['enabled'] ?? null) === true
        && $swC === 403 && ($swD['error'] ?? '') === 'search_disabled' && ($swSg['products'] ?? null) === [] && $swOff1 === ['search'], json_encode([$swC, $swD]));
    check('interrupteurs : carrousels, bannières du site, popins et libellés coupés sans toucher à la recherche',
        ($swCfg2['search'] ?? null) === true && ($swCfg2['carousels'] ?? null) === false && ($swCfg2['site_banners'] ?? null) === []
        && ($swCfg2['popins'] ?? null) === [] && ($swCfg2['labels'] ?? null) === false && $swCc === 200 && ($swCd['carousels'] ?? null) === [] && $swC2 === 200
        && $FT::off() === [], json_encode([$swCc, $swC2]));
    [$c, $cfgW] = $get("/api/v1/config?key=$key&lang=fr");
    $vtLive = (string) ($cfgW['vt'] ?? '');
    check('contrôle du widget : jeton dans la configuration', $c === 200 && $WC::verify($key, $vtLive) === 'valid');
    check('contrôle du widget : observation par défaut (appel sans jeton accepté)', $WC::mode() === 'observe' && $get("/api/v1/search?key=$key&q=combinaison&limit=1")[0] === 200);
    DeepFind\Settings::set('widget_check', 'block');
    [$c1, $d1] = $get("/api/v1/search?key=$key&q=combinaison&limit=1");
    [$c2] = $get("/api/v1/search?key=$key&q=combinaison&limit=1&vt=" . rawurlencode($vtLive));
    [$c3] = $get("/api/v1/search?key=$key&q=combinaison&limit=1&vt=" . rawurlencode(substr($vtLive, 0, -2) . 'zz'));
    [$c4] = $get("/api/v1/config?key=$key&lang=fr");
    [$c5] = $get("/api/v1/carousels?key=$key&lang=fr&page=/");
    check('contrôle du widget (blocage) : sans jeton 403 not_widget, avec jeton 200, jeton faux 403, configuration toujours servie',
        $c1 === 403 && ($d1['error'] ?? '') === 'not_widget' && $c2 === 200 && $c3 === 403 && $c4 === 200 && $c5 === 403, "$c1 $c2 $c3 $c4 $c5");
    check('contrôle du widget (blocage) : alerte notée dans le journal de sécurité',
        (int) DeepFind\Db::value("SELECT COUNT(*) FROM bot_events WHERE reason = 'not_widget'") >= 1);
    DeepFind\Settings::set('widget_check', 'observe');
    check('contrôle du widget : retour en observation', $get("/api/v1/search?key=$key&q=combinaison&limit=1")[0] === 200);
    check('contrôle du widget : le widget renvoie le jeton dans chaque appel',
        substr_count((string) file_get_contents(APP_ROOT . '/public/widget/deepfind.js'), "vt: cfg.vt || ''") >= 9
        && str_contains((string) file_get_contents(APP_ROOT . '/public/widget/deepfind.js'), "p.set('vt', cfg.vt)"));

    // ---- Sécurité : plages d'IP bloquées
    $BG = DeepFind\Security\BotGuard::class;
    check('plages : écriture normalisée et tailles refusées',
        $BG::normalizeCidr('203.0.113.57/24') === '203.0.113.0/24' && $BG::normalizeCidr('10.1.2.3/8') === '10.0.0.0/8'
        && $BG::normalizeCidr('2001:db8:abcd::1/32') === '2001:db8::/32' && $BG::normalizeCidr('203.0.113.0/7') === null
        && $BG::normalizeCidr('203.0.113.0/33') === null && $BG::normalizeCidr('203.0.113.0') === null && $BG::normalizeCidr('abc/24') === null
        && $BG::normalizeCidr('2001:db8::/8') === null);
    $BG::saveRanges([['cidr' => '127.0.0.0/8', 'reason' => 'test', 'until' => 0, 'created_at' => time()], ['cidr' => '192.0.2.0/24', 'reason' => 'expirée', 'until' => time() - 10, 'created_at' => time() - 100]]);
    [$c, $d] = $get("/api/v1/search?key=$key&q=combinaison&limit=1");
    check('plages : IP d\'une plage bloquée refusée (403), plage expirée ignorée', $c === 403 && ($d['error'] ?? '') === 'ip_blocked'
        && $BG::rangeFor('127.0.0.1') !== null && $BG::rangeFor('192.0.2.10') === null && count($BG::ranges(true)) === 2, (string) $c);
    check('plages : alerte « IP d\'une plage bloquée » (une par minute au plus)', (int) DeepFind\Db::value("SELECT COUNT(*) FROM bot_events WHERE reason = 'ip_range'") === 1
        && $get("/api/v1/search?key=$key&q=combinaison&limit=1")[0] === 403 && (int) DeepFind\Db::value("SELECT COUNT(*) FROM bot_events WHERE reason = 'ip_range'") === 1);
    [$c, $cfgB] = $get("/api/v1/config?key=$key&lang=fr");
    check('configuration protégée : IP bloquée => configuration minimale (message), sans jeton ni contenus',
        $c === 200 && ($cfgB['blocked'] ?? false) === true && ($cfgB['blocked_display'] ?? '') === 'message' && ($cfgB['enabled'] ?? false) === true
        && !isset($cfgB['vt']) && !isset($cfgB['popins']) && !isset($cfgB['carousels']) && ($cfgB['retry_after'] ?? 0) > 0, json_encode(array_keys((array) $cfgB)));
    DeepFind\Settings::set('blocked_display', 'native');
    [, $cfgB] = $get("/api/v1/config?key=$key&lang=fr");
    check('configuration protégée : choix « retirer le widget » => widget non activé', ($cfgB['blocked'] ?? false) === true && ($cfgB['enabled'] ?? true) === false);
    DeepFind\Settings::set('blocked_display', 'message');
    DeepFind\Settings::set('ip_allowlist', '127.0.0.1');
    check('plages : « IP jamais limitées » prioritaires', $get("/api/v1/search?key=$key&q=combinaison&limit=1")[0] === 200);
    DeepFind\Settings::set('ip_allowlist', '');
    $BG::saveRanges([]);
    check('plages : débloquée', $get("/api/v1/search?key=$key&q=combinaison&limit=1")[0] === 200);
    [$c, $cfgU] = $get("/api/v1/config?key=$key&lang=fr", ['User-Agent: curl/8.4.0']);
    check('configuration protégée : robot reconnu => configuration minimale', $c === 200 && ($cfgU['blocked'] ?? false) === true);
    [$c, $cfgOk] = $get("/api/v1/config?key=$key&lang=fr");
    check('configuration : visiteur normal => jeton et choix d\'affichage', $c === 200 && empty($cfgOk['blocked']) && ($cfgOk['blocked_display'] ?? '') === 'message' && isset($cfgOk['vt']));
    // limite de vitesse propre à la configuration (compteurs « config », séparés de la recherche)
    $guard = new DeepFind\Security\BotGuard(DeepFind\Store\Store::get());
    DeepFind\Settings::set('rate_per_minute', '3');
    $cfgCodes = [];
    for ($i = 0; $i < 5; $i++) {
        $cfgCodes[] = ($guard->check('198.51.100.33', 'Mozilla/5.0', '', 'config')['status'] ?? 200);
    }
    $searchAfter = $guard->check('198.51.100.33', 'Mozilla/5.0', 'x', 'search');
    check('configuration : limite de vitesse à part (429 au-delà, recherche non comptée avec)', $cfgCodes === [200, 200, 200, 429, 429] && $searchAfter === null, json_encode($cfgCodes));
    DeepFind\Settings::set('rate_per_minute', '1000');

    // ---- Sécurité : accès à l'extranet limité à certaines IP
    $AA = DeepFind\Security\AdminAccess::class;
    [$aOk, $aBad] = $AA::parse("203.0.113.0/24  # siège\n198.51.100.7, 10.0.0.1/8\n\n# commentaire seul\nn'importe quoi\n203.0.113.9/40");
    check('accès extranet : lecture de la liste (commentaires, virgules, plages normalisées, erreurs)',
        $aOk === ['203.0.113.0/24', '198.51.100.7', '10.0.0.0/8'] && $aBad === ["n'importe quoi", '203.0.113.9/40'], json_encode([$aOk, $aBad]));
    DeepFind\Settings::set('admin_ip_allowlist', "192.0.2.0/24 # siège");
    [$c, $body] = $get('/admin/login');
    check('accès extranet : adresse hors liste refusée (403, message clair)', $c === 403 && str_contains((string) $body, 'Accès à l\'extranet refusé') && str_contains((string) $body, '127.0.0.1'), (string) $c);
    DeepFind\Settings::set('admin_ip_allowlist', "192.0.2.0/24\n127.0.0.0/8 # tests");
    check('accès extranet : adresse dans une plage autorisée', $get('/admin/login')[0] === 200 && $AA::allowed('127.0.0.1') && !$AA::allowed('198.51.100.1'));
    DeepFind\Settings::set('admin_ip_allowlist', '192.0.2.0/24');
    exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(APP_ROOT . '/bin/console') . ' security:admin-access-reset 2>&1', $resetOut, $resetCode);
    check('accès extranet : remise à zéro de secours par la console', $resetCode === 0 && $get('/admin/login')[0] === 200 && $AA::entries() === [], implode(' ', $resetOut));
    check('journal : extranet ouvert depuis une IP non autorisée noté', (int) DeepFind\Db::value("SELECT COUNT(*) FROM bot_events WHERE reason = 'admin_ip'") >= 1);
    $_SERVER['REMOTE_ADDR'] = '198.51.100.44';
    $_SERVER['HTTP_USER_AGENT'] = 'Mozilla/5.0 Tests';
    $loginRes = DeepFind\Admin\Auth::attempt('jeton-faux');
    check('journal : connexion refusée (jeton faux) notée', $loginRes === 'Jeton invalide.'
        && (int) DeepFind\Db::value("SELECT COUNT(*) FROM bot_events WHERE reason = 'admin_login' AND ip_hash = ?", [DeepFind\Security\ClientIp::hash('198.51.100.44')]) === 1);
    unset($_SERVER['REMOTE_ADDR'], $_SERVER['HTTP_USER_AGENT']);
    $exp = DeepFind\Admin\ProjectsController::withoutSecrets(['sources' => [['code' => 'p', 'url' => 'https://u:p@feed.example.com/x.xml?token=abc&lang=fr',
        'delta_url' => 'https://feed.example.com/d.xml?api_key=ZZ&monkey=2', 'auth_header' => 'Authorization: Bearer x', 'auth_user' => 'cabesto', 'auth_password' => 'enc']]]);
    $es = $exp['sources'][0];
    check('export : aucun identifiant d\'accès aux flux (mot de passe, en-tête, utilisateur, secrets dans l\'adresse)',
        $es['auth_password'] === null && $es['auth_header'] === null && $es['auth_user'] === null
        && $es['url'] === 'https://***@feed.example.com/x.xml?token=***&lang=fr' && $es['delta_url'] === 'https://feed.example.com/d.xml?api_key=***&monkey=2', json_encode($es));
    check('API : le widget ne dépend pas de l\'accès à l\'extranet', $get("/api/v1/search?key=$key&q=combinaison&limit=1")[0] === 200);
    DeepFind\Settings::set('same_query_per_minute', $secLimits[0]);
    DeepFind\Settings::set('rate_per_minute', $secLimits[1]);
    // Modification d'un synonyme (fenêtre « Modifier » de la page Synonymes & alias)
    DeepFind\Rules\RulesRepository::addSynonym('fr', 'equivalent', 'ecoflau', 'ecoflo');
    $synId = (int) DeepFind\Db::value('SELECT id FROM synonyms WHERE term = ? AND project_id = ?', ['ecoflau', DeepFind\Project::id()]);
    $synOk = DeepFind\Rules\RulesRepository::updateSynonym($synId, 'fr', 'alias', ' ecoflaw ', 'ecoflow|eco flow');
    $synRow = DeepFind\Db::one('SELECT type, term, synonyms FROM synonyms WHERE id = ?', [$synId]);
    check('synonymes : modification (type, terme, synonymes)', $synOk && $synRow === ['type' => 'alias', 'term' => 'ecoflaw', 'synonyms' => 'ecoflow|eco flow']);
    check('synonymes : modification refusée hors langue ou identifiant inconnu', !DeepFind\Rules\RulesRepository::updateSynonym($synId, 'en', 'alias', 'x', 'y')
        && !DeepFind\Rules\RulesRepository::updateSynonym(999999, 'fr', 'alias', 'x', 'y'));
    DeepFind\Db::exec('DELETE FROM synonyms WHERE id = ?', [$synId]);
    // Sens unique avec accent : « canoë » → kayak, aussi sans l'accent ; synonymes de la recherche (aperçu interne)
    DeepFind\Rules\RulesRepository::addSynonym('fr', 'alias', 'Canoë', 'kayak');
    DeepFind\Rules\RulesRepository::addSynonym('fr', 'equivalent', 'glacière', 'frigo');
    $synMap = DeepFind\Rules\RulesRepository::meiliSynonyms('fr');
    $synFor = DeepFind\Rules\RulesRepository::synonymsFor('fr', 'CANOE gonflable');
    $synFor2 = DeepFind\Rules\RulesRepository::synonymsFor('fr', 'frigo');
    check('synonymes : variantes sans accents envoyées au moteur, sens unique gardé ; synonymes de la recherche retrouvés (majuscules, accents)',
        ($synMap['canoë'] ?? null) === ['kayak'] && ($synMap['canoe'] ?? null) === ['kayak'] && !isset($synMap['kayak'])
        && in_array('glaciere', $synMap['frigo'] ?? [], true) && in_array('frigo', $synMap['glaciere'] ?? [], true)
        && $synFor === [['term' => 'Canoë', 'synonyms' => ['kayak'], 'one_way' => true]] && $synFor2 === [['term' => 'frigo', 'synonyms' => ['glacière'], 'one_way' => false]]
        && DeepFind\Rules\RulesRepository::synonymsFor('fr', 'canoes') === [], json_encode([$synMap, $synFor, $synFor2], JSON_UNESCAPED_UNICODE));
    DeepFind\Db::exec("DELETE FROM synonyms WHERE term IN ('Canoë', 'glacière')");
    check('synonymes : découpage d\'une ligne de mots (virgules, |, doublons, espaces)',
        DeepFind\Rules\RulesRepository::splitWords(' ecoflow, EcoFlau |ecoflau,, eco  flo ') === ['ecoflow', 'EcoFlau', 'eco flo']);
    [$c] = $get("/api/v1/search?key=pk_00000000000000000000000000000000&q=palme");
    check('API : clé invalide => 401', $c === 401);
    [$c] = $get("/api/v1/search?key=$key&q=palme", ['Origin: https://evil.example']);
    check('API : domaine non autorisé => 403', $c === 403);
    [$c] = $get("/api/v1/search?key=$key&q=palme", ['User-Agent: python-requests/2.31']);
    check('API : user-agent de robot => 403', $c === 403);
    // Cache : une règle ajoutée (autre processus que le serveur web) est visible immédiatement
    [, $before] = $get("/api/v1/search?key=$key&q=masque&limit=3");
    [, $again] = $get("/api/v1/search?key=$key&q=masque&limit=3");
    check('cache : 2e réponse servie depuis le cache', ($again['cached'] ?? false) === true);
    $first = $before['products'][0]['sku'] ?? '';
    DeepFind\Rules\RulesRepository::addRule('fr', 'masque', $first, 'hide', null, '', '');
    DeepFind\Rules\RulesRepository::bumpVersion();
    [, $after] = $get("/api/v1/search?key=$key&q=masque&limit=3");
    check('cache : invalidé immédiatement après une modification', $first !== '' && ($after['cached'] ?? true) === false && !in_array($first, array_column($after['products'], 'sku'), true));
    DeepFind\Db::exec("DELETE FROM query_rules WHERE query = 'masque' AND action = 'hide'");
    DeepFind\Rules\RulesRepository::bumpVersion();

    // Aperçu interne : champs trouvés, fiche détaillée, produit désactivé partout (règle « masquer » sur « * »)
    $svc = new DeepFind\Search\SearchService(DeepFind\Meili\MeiliClient::search());
    $int = $svc->search(DeepFind\Search\SearchRequest::fromArray(['q' => 'palme', 'lang' => 'fr', 'limit' => 10], true), true);
    $p0 = $int['products'][0] ?? [];
    check('aperçu : champs où la recherche est trouvée', in_array('name', array_column($p0['matched'] ?? [], 'field'), true), json_encode($p0['matched'] ?? null));
    check('aperçu : fiche détaillée (attributs, catégories)', isset($p0['details']['attr'], $p0['details']['category_paths']));
    $off = $int['products'][1]['sku'] ?? '';
    DeepFind\Rules\RulesRepository::addRule('fr', '*', $off, 'hide', null, '', '');
    DeepFind\Rules\RulesRepository::bumpVersion();
    [, $pub] = $get("/api/v1/search?key=$key&q=palme&limit=48");
    check('désactivation : produit absent de la recherche publique', $off !== '' && !in_array($off, array_column($pub['products'], 'sku'), true));
    check('API : ni fiche détaillée ni champs trouvés exposés', !str_contains(json_encode($pub), '"details"') && !str_contains(json_encode($pub), '"matched"'));
    $int = $svc->search(DeepFind\Search\SearchRequest::fromArray(['q' => 'palme', 'lang' => 'fr', 'limit' => 48], true), true);
    check('désactivation : listé dans « produits désactivés » de l\'aperçu', in_array($off, array_column($int['disabled'] ?? [], 'sku'), true)
        && !in_array($off, array_column($int['products'], 'sku'), true));
    $intAll = $svc->search(DeepFind\Search\SearchRequest::fromArray(['q' => 'palme', 'lang' => 'fr', 'limit' => 48], true), true, true);
    $mark = array_column($intAll['products'], 'disabled', 'sku');
    check('aperçu « Désactivés » : produit gardé à sa place et signalé', ($mark[$off] ?? null) === true && count(array_filter($mark)) === 1);
    [, $pub2] = $get("/api/v1/search?key=$key&q=palme&limit=48&show_disabled=1");
    check('API : un paramètre show_disabled ne fait pas réapparaître le produit', !in_array($off, array_column($pub2['products'], 'sku'), true) && !str_contains(json_encode($pub2), '"disabled"'));
    DeepFind\Db::exec("DELETE FROM query_rules WHERE query = '*' AND action = 'hide'");
    DeepFind\Rules\RulesRepository::bumpVersion();
    [, $pub] = $get("/api/v1/search?key=$key&q=palme&limit=48");
    check('réactivation : produit de retour dans la recherche', in_array($off, array_column($pub['products'], 'sku'), true));

    // Résultats personnalisés : produits en premier (ordre choisi), uniquement les sélectionnés, exclusions, période, suivi
    $CR = DeepFind\Rules\CustomResults::class;
    // le jeu d'exemple a déjà un résultat « masque » (converti depuis samples/boosts.csv) : mis de côté pendant ces tests
    $savedMasque = array_values(array_filter($CR::all('fr'), static fn ($c) => in_array('masque', array_column($c['terms'], 'term'), true)));
    foreach ($savedMasque as $c) {
        $CR::delete($c['id'], 'fr');
    }
    [, $nat] = $get("/api/v1/search?key=$key&q=masque&limit=48&posts=0");
    $natSkus = array_column($nat['products'], 'sku');
    $last = end($natSkus);
    $beforeLast = $natSkus[count($natSkus) - 2] ?? '';
    [$crFirst] = $CR::sanitize(['name' => 'Test en premier', 'active' => true, 'mode' => 'first', 'terms' => [['term' => 'masque', 'match' => 'exact']],
        'include_items' => [$last, $beforeLast]], 'fr');
    $idFirst = $CR::save('fr', $crFirst, null);
    [, $d] = $get("/api/v1/search?key=$key&q=masque&limit=48&posts=0&sid=sidcr000000000001");
    check('résultat perso : produits choisis en premier, dans l\'ordre', array_slice(array_column($d['products'], 'sku'), 0, 2) === [$last, $beforeLast]
        && count($d['products']) === count($natSkus), json_encode(array_slice(array_column($d['products'], 'sku'), 0, 3)));
    check('résultat perso : identifiant de suivi sur les produits mis en avant, rien d\'interne exposé', ($d['products'][0]['cr'] ?? 0) === $idFirst
        && !isset($d['products'][2]['cr']) && !array_key_exists('_cr', $d));
    [, $d] = $get("/api/v1/search?key=$key&q=masque&limit=48&posts=0&sort=price_asc");
    check('résultat perso : ordre imposé ignoré si le visiteur trie par prix', ($d['products'][0]['sku'] ?? '') !== $last || $natSkus[0] === $last);
    // suivi : 1 impression (recherche finale journalisée) et 1 clic sur un produit mis en avant
    $ch = curl_init($base . '/api/v1/click');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOPROXY => '*', CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Origin: http://localhost:8080', 'User-Agent: Mozilla/5.0 Tests'],
        CURLOPT_POSTFIELDS => http_build_query(['key' => $key, 'lang' => 'fr', 'q' => 'masque', 'doc_type' => 'product', 'doc_id' => 'x', 'position' => 1, 'sid' => 'sidcr000000000001', 'cr' => $idFirst])]);
    curl_exec($ch);
    usleep(300000);
    $st = $CR::stats('fr', [$idFirst], 30)[$idFirst];
    // 2 recherches où le résultat s'appliquait (dont le tri par prix), 1 clic sur un produit mis en avant
    check('résultat perso : impressions, clics et CTR', $st['impressions'] === 2 && $st['clicks'] === 1 && $st['ctr'] === 50.0, json_encode($st));

    // mode « uniquement » avec une règle (marque) + exclusion par règle ; terme large
    $brand = $nat['products'][0]['brand'] ?? '';
    [$crOnly, $errOnly] = $CR::sanitize(['name' => 'Test uniquement', 'active' => true, 'mode' => 'only', 'terms' => [['term' => 'masque', 'match' => 'broad']],
        'include_rules' => [['match' => 'all', 'conditions' => [['field' => 'brand', 'op' => 'in', 'values' => [$brand]]]]]], 'fr');
    $CR::delete($idFirst, 'fr');
    $idOnly = $CR::save('fr', $crOnly, null);
    [, $d] = $get("/api/v1/search?key=$key&q=" . rawurlencode('masque plongée') . "&limit=48&posts=0");
    $brands = array_values(array_unique(array_column($d['products'], 'brand')));
    check('résultat perso « uniquement » (terme large, règle marque) : seulement la marque choisie', $errOnly === [] && $brands === [$brand] && $d['total'] >= 1, json_encode($brands));
    $crOnly['exclude_rules'] = [['match_all' => true, 'conditions' => [['field' => 'final_price', 'op' => 'gte', 'value' => 0]]]];
    $CR::save('fr', $crOnly, $idOnly);
    [, $d] = $get("/api/v1/search?key=$key&q=masque&limit=48&posts=0");
    check('résultat perso : exclusion par règle (prix ≥ 0 → plus rien)', $d['total'] === 0 && $d['products'] === []);
    // période terminée : sans effet
    $crOnly['starts_at'] = '2000-01-01';
    $crOnly['ends_at'] = '2000-12-31';
    $CR::save('fr', $crOnly, $idOnly);
    [, $d] = $get("/api/v1/search?key=$key&q=masque&limit=48&posts=0");
    check('résultat perso : période terminée sans effet', array_column($d['products'], 'sku') === $natSkus);
    [, $errs] = $CR::sanitize(['name' => 'x', 'mode' => 'only', 'terms' => [['term' => 'a', 'match' => 'exact']]], 'fr');
    check('résultat perso : « uniquement » sans produit refusé', $errs !== []);
    // épingler depuis l'aperçu : position dans la liste, retrait
    $CR::delete($idOnly, 'fr');
    $pid = $CR::pin('fr', 'masque', $last, 1);
    [, $d] = $get("/api/v1/search?key=$key&q=masque&limit=48&posts=0");
    $pins = $CR::pinsFor('fr', 'masque');
    check('épingler (aperçu) : produit en 1re position', ($d['products'][0]['sku'] ?? '') === $last && ($pins[mb_strtoupper($last)]['position'] ?? 0) === 1);
    $CR::unpin('fr', $pid, $last);
    check('retirer l\'épinglage : résultat vide supprimé', $CR::find($pid, 'fr') === null);
    foreach ($savedMasque as $c) {
        $CR::save('fr', $c, null);
    }

    // Bannières : sélection par termes, bannière par défaut, période, HTML nettoyé, suivi affichages / clics / CTR
    $BN = DeepFind\Rules\Banners::class;
    [$bDef] = $BN::sanitize(['name' => 'Défaut', 'active' => true, 'is_default' => true, 'mode' => 'visual', 'image_desktop' => 'https://cdn.example/def.jpg'], 'fr');
    $idDef = $BN::save('fr', $bDef, null);
    [$bPal, $errPal] = $BN::sanitize(['name' => 'Palmes', 'active' => true, 'mode' => 'visual', 'terms' => [['term' => 'palme', 'match' => 'broad']],
        'image_desktop' => 'https://cdn.example/d.jpg', 'image_mobile' => 'https://cdn.example/m.jpg', 'link_url' => 'https://www.example.com/palmes', 'new_window' => true], 'fr');
    $idPal = $BN::save('fr', $bPal, null);
    [, $d] = $get("/api/v1/search?key=$key&q=" . rawurlencode('palmes de plongée') . "&limit=5&sid=sidbanner00000001");
    check('bannière : choisie par terme large, image mobile et lien envoyés', $errPal === [] && ($d['banner']['id'] ?? 0) === $idPal
        && ($d['banner']['mobile'] ?? '') === 'https://cdn.example/m.jpg' && ($d['banner']['new_window'] ?? false) === true && !isset($d['banner']['name']));
    [, $d] = $get("/api/v1/search?key=$key&q=masque&limit=5");
    check('bannière : par défaut quand aucune ne correspond', ($d['banner']['id'] ?? 0) === $idDef);
    [, $d] = $get("/api/v1/search?key=$key&q=palme&limit=5&offset=5");
    check('bannière : pas sur les pages suivantes', ($d['banner'] ?? null) === null);
    $ch = curl_init($base . '/api/v1/click');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOPROXY => '*', CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Origin: http://localhost:8080', 'User-Agent: Mozilla/5.0 Tests'],
        CURLOPT_POSTFIELDS => http_build_query(['key' => $key, 'lang' => 'fr', 'q' => 'palmes de plongée', 'doc_type' => 'banner', 'doc_id' => $idPal, 'position' => 0, 'sid' => 'sidbanner00000001'])]);
    curl_exec($ch);
    usleep(300000);
    $bs = $BN::stats('fr', [$idPal], 30)[$idPal];
    check('bannière : affichages, clics, CTR', $bs['impressions'] === 1 && $bs['clicks'] === 1 && $bs['ctr'] === 100.0, json_encode($bs));
    [$bCode] = $BN::sanitize(['name' => 'Code', 'active' => true, 'mode' => 'code', 'terms' => [['term' => 'tuba', 'match' => 'exact']],
        'html' => '<a href="javascript:alert(1)" onclick="x()">A</a><script>alert(1)</script><img src="https://cdn.example/t.jpg" onerror="y()" alt="T">'], 'fr');
    check('bannière HTML : scripts, événements et javascript: retirés', $bCode !== null && !preg_match('/script|onclick|onerror|javascript/i', $bCode['html'])
        && str_contains($bCode['html'], 'https://cdn.example/t.jpg'));
    $bPal['starts_at'] = '2000-01-01';
    $bPal['ends_at'] = '2000-01-31';
    $BN::save('fr', $bPal, $idPal);
    [, $d] = $get("/api/v1/search?key=$key&q=palme&limit=5");
    check('bannière : période terminée → bannière par défaut', ($d['banner']['id'] ?? 0) === $idDef);
    [, $errB] = $BN::sanitize(['name' => 'x', 'mode' => 'visual', 'terms' => [], 'image_desktop' => 'javascript:alert(1)'], 'fr');
    check('bannière : sans terme ni défaut, ou image non http(s), refusée', count($errB) === 2, json_encode($errB));
    // Bannière au clic dans le champ vide : sans terme, jamais sur une recherche, renvoyée par /suggest (affichage compté)
    [$bFoc, $errFoc] = $BN::sanitize(['name' => 'Champ vide', 'active' => true, 'on_focus' => true, 'mode' => 'visual', 'image_desktop' => 'https://cdn.example/f.jpg'], 'fr');
    $idFoc = $bFoc !== null ? $BN::save('fr', $bFoc, null) : 0;
    [, $dFocS] = $get("/api/v1/search?key=$key&q=tuba&limit=5");
    [, $dFoc] = $get("/api/v1/suggest?key=$key&lang=fr");
    [, $dCfgF] = $get("/api/v1/config?key=$key&lang=fr");
    usleep(300000);
    check('bannière au clic dans le champ vide : sans terme, /suggest, ouverture du champ vide, pas sur une recherche, affichage compté',
        $errFoc === [] && $BN::find($idFoc, 'fr')['on_focus'] === true && ($dFoc['banner']['id'] ?? 0) === $idFoc && ($dFoc['banner']['desktop'] ?? '') === 'https://cdn.example/f.jpg'
        && ($dFocS['banner']['id'] ?? 0) === $idDef && ($dCfgF['focus']['banner'] ?? false) === true
        && $BN::stats('fr', [$idFoc], 30)[$idFoc]['impressions'] === 1, json_encode([$errFoc, $dFoc['banner'] ?? null, $dFocS['banner'] ?? null, $dCfgF['focus'] ?? null]));
    DeepFind\Db::exec('DELETE FROM banner_focus_views');
    DeepFind\Db::exec('DELETE FROM banners');
    DeepFind\Db::exec("DELETE FROM search_logs WHERE sid = 'sidbanner00000001'");
    DeepFind\Db::exec("DELETE FROM click_logs WHERE doc_type = 'banner'");
    DeepFind\CacheVersion::bump();
    DeepFind\Db::exec("DELETE FROM search_logs WHERE sid = 'sidcr000000000001'");
    DeepFind\Db::exec('DELETE FROM click_logs WHERE custom_result_id IS NOT NULL');
    DeepFind\CacheVersion::bump();

    // Règles de boost : termes exacts / larges, conditions toutes / au moins une, effet sur l'ordre
    $BR = DeepFind\Rules\BoostRules::class;
    $qw = DeepFind\Search\Relevance::words('palmes de plongée', 'fr');
    check('boost : terme large « palme » couvre « palmes de plongée »', $BR::termsMatch([['term' => 'palme', 'match' => 'broad']], 'palmes de plongee', $qw, 'fr'));
    check('boost : terme exact « palme » ne couvre pas « palmes de plongée »', !$BR::termsMatch([['term' => 'palme', 'match' => 'exact']], 'palmes de plongee', $qw, 'fr'));
    check('boost : sans terme = toutes les recherches', $BR::termsMatch([], 'masque', ['masque'], 'fr'));
    $doc = ['brand' => 'Cressi', 'category_names' => ['Palmes', 'Plongée'], 'final_price' => 80, 'margin_rate' => 0.4, 'in_stock' => 1, 'attr' => ['couleur' => ['Jaune']]];
    $rule = ['match_all' => true, 'conditions' => [['field' => 'category_names', 'values' => ['plongée']], ['field' => 'final_price', 'op' => 'gte', 'value' => 50]]];
    check('boost : toutes les conditions remplies', $BR::matches($rule, $doc));
    $rule['conditions'][] = ['field' => 'attr.couleur', 'values' => ['Noir']];
    check('boost : une condition manquante => non', !$BR::matches($rule, $doc));
    check('boost : « au moins une » condition => oui', $BR::matches(['match_all' => false] + $rule, $doc));
    check('boost : marge en %', $BR::matches(['match_all' => true, 'conditions' => [['field' => 'margin_rate', 'op' => 'gte', 'value' => 35]]], $doc)
        && $BR::matches(['match_all' => true, 'conditions' => [['field' => 'in_stock', 'values' => ['1']]]], $doc));
    $niErr = [];
    $niConds = $BR::sanitizeConditions([['field' => 'attr.couleur', 'match' => 'not_is', 'values' => ['Noir', 'Rouge']], ['field' => 'brand', 'values' => ['Cressi'], 'not' => true]], 'fr', $niErr);
    check('boost : « n\'est pas » (aucune des valeurs cochées ; attribut absent = vrai), gardé à l\'enregistrement, résumé lisible',
        $niConds === [['field' => 'attr.couleur', 'values' => ['Noir', 'Rouge'], 'not' => true], ['field' => 'brand', 'values' => ['Cressi'], 'not' => true]]
        && $BR::matches(['match_all' => true, 'conditions' => [$niConds[0]]], $doc) && !$BR::matches(['match_all' => true, 'conditions' => [$niConds[1]]], $doc)
        && !$BR::matches(['match_all' => true, 'conditions' => [['field' => 'attr.couleur', 'values' => ['jaune'], 'not' => true]]], $doc)
        && $BR::matches(['match_all' => true, 'conditions' => [['field' => 'attr.taille', 'values' => ['XL'], 'not' => true]]], $doc)
        && str_contains($BR::describe(['match_all' => true, 'conditions' => [$niConds[1]]], 'fr'), 'n\'est pas : Cressi'), json_encode([$niConds, $niErr]));
    $tc = static fn (string $field, string $match, string $text) => ['match_all' => true, 'conditions' => [['field' => $field, 'match' => $match, 'text' => $text]]];
    check('boost : texte contient / commence par / finit par (sans majuscules)', $BR::matches($tc('brand', 'contains', 'ESS'), $doc)
        && $BR::matches($tc('brand', 'starts', 'cre'), $doc) && $BR::matches($tc('brand', 'ends', 'SSI'), $doc) && !$BR::matches($tc('brand', 'starts', 'ssi'), $doc));
    check('boost : texte sur un champ à plusieurs valeurs et un attribut', $BR::matches($tc('category_names', 'starts', 'plong'), $doc)
        && $BR::matches($tc('attr.couleur', 'ends', 'une'), $doc) && $BR::matches($tc('category_names', 'contains', 'PLONGEE'), $doc)
        && $BR::matches($tc('brand', 'starts', 'Crèss'), $doc) && !$BR::matches($tc('attr.taille', 'contains', 'x'), $doc));
    check('boost : texte ne contient pas', $BR::matches($tc('category_names', 'not_contains', 'chaussure'), $doc)
        && !$BR::matches($tc('category_names', 'not_contains', 'palm'), $doc) && $BR::matches($tc('attr.taille', 'not_contains', 'x'), $doc));
    [$okText] = $BR::sanitize(['name' => 'x', 'boost' => '1.5', 'conditions' => [['field' => 'brand', 'match' => 'ends', 'text' => ' ssi '], ['field' => 'in_stock', 'match' => 'contains', 'text' => '1']]], 'fr');
    check('boost : condition texte enregistrée, refusée sur un champ oui/non', $okText !== null && $okText['conditions'] === [['field' => 'brand', 'match' => 'ends', 'texts' => ['ssi']]]);
    [$bad, $errs] = $BR::sanitize(['name' => 'x', 'boost' => '1.5', 'conditions' => [['field' => 'brand', 'match' => 'contains', 'text' => '  ']]], 'fr');
    check('boost : condition texte vide refusée', $bad === null && $errs !== []);
    check('boost : résumé d\'une condition texte', str_contains($BR::describe($tc('brand', 'not_contains', 'Cressi'), 'fr'), 'Marque ne contient pas « Cressi »'));
    // Nom du produit : comparaison de texte uniquement (ex. batteries d'une marque sans ses accessoires)
    $batt = ['name' => 'Batterie nomade EcoFlow River 2', 'brand' => 'ECOFLOW'];
    $cable = ['name' => 'Câble de recharge voiture EcoFlow', 'brand' => 'ECOFLOW'];
    $nameRule = ['match_all' => true, 'conditions' => [['field' => 'brand', 'values' => ['EcoFlow']], ['field' => 'name', 'match' => 'contains', 'text' => 'batterie']]];
    check('boost : nom du produit contient (marque + nom)', $BR::matches($nameRule, $batt) && !$BR::matches($nameRule, $cable)
        && $BR::matches($tc('name', 'contains', 'cable'), $cable) && $BR::matches($tc('name', 'starts', 'batterie'), $batt) && $BR::matches($tc('name', 'not_contains', 'câble'), $batt));
    [$okName] = $BR::sanitize(['name' => 'x', 'boost' => '3', 'conditions' => [['field' => 'name', 'match' => 'contains', 'text' => ' batterie ']]], 'fr');
    [$badName, $errName] = $BR::sanitize(['name' => 'x', 'boost' => '3', 'conditions' => [['field' => 'name', 'values' => ['Batterie']]]], 'fr');
    check('boost : nom du produit enregistré en texte, refusé en liste de valeurs', $okName !== null && $okName['conditions'] === [['field' => 'name', 'match' => 'contains', 'texts' => ['batterie']]]
        && $badName === null && $errName !== [] && in_array('name', $BR::DOC_FIELDS, true)
        && str_contains($BR::describe($tc('name', 'contains', 'batterie'), 'fr'), 'Nom du produit contient « batterie »'));
    // Plusieurs textes dans une condition : OU (« ne contient pas » = aucun des textes)
    $tm = static fn (string $match, array $texts) => ['match_all' => true, 'conditions' => [['field' => 'name', 'match' => $match, 'texts' => $texts]]];
    $station = ['name' => 'Station électrique EcoFlow Delta 2'];
    check('boost : plusieurs textes en OU', $BR::matches($tm('contains', ['batterie', 'station']), $station) && $BR::matches($tm('contains', ['batterie', 'station']), $batt)
        && !$BR::matches($tm('contains', ['batterie', 'station']), $cable) && $BR::matches($tm('starts', ['câble', 'station']), $station));
    check('boost : ne contient pas plusieurs textes = aucun', $BR::matches($tm('not_contains', ['câble', 'housse']), $batt) && !$BR::matches($tm('not_contains', ['housse', 'cable']), $cable));
    [$okMulti] = $BR::sanitize(['name' => 'x', 'boost' => '3', 'conditions' => [['field' => 'name', 'match' => 'contains', 'texts' => [' batterie ', 'Station', 'BATTERIE', '']]]], 'fr');
    check('boost : textes multiples nettoyés (doublons, vides) et résumé', $okMulti !== null && $okMulti['conditions'][0]['texts'] === ['batterie', 'Station']
        && str_contains($BR::describe($tm('contains', ['batterie', 'station']), 'fr'), 'contient « batterie » ou « station »')
        && str_contains($BR::describe($tm('not_contains', ['câble', 'housse']), 'fr'), 'ne contient pas « câble » ni « housse »'));
    [$bad, $errs] = $BR::sanitize(['name' => 'x', 'boost' => '1.5', 'conditions' => []], 'fr');
    check('boost : règle sans condition refusée', $bad === null && $errs !== []);

    [, $base] = $get("/api/v1/search?key=$key&q=palme&limit=48&posts=0");
    $brands = array_column($base['products'], 'brand');
    $target = end($brands); // marque du dernier produit : la remonter
    [$rule] = $BR::sanitize(['name' => 'Test remontée', 'active' => true, 'boost' => '10', 'terms_enabled' => true,
        'terms' => [['term' => 'palme', 'match' => 'broad']], 'match' => 'all', 'conditions' => [['field' => 'brand', 'values' => [$target]]]], 'fr');
    $BR::save('fr', $rule, null);
    [, $boosted] = $get("/api/v1/search?key=$key&q=palme&limit=48&posts=0");
    // 1re position = épinglage (règle de résultats), la 2e doit être un produit de la marque boostée
    check('boost : marque remontée en tête (après l\'épinglé)', ($boosted['products'][1]['brand'] ?? '') === $target, json_encode(array_slice(array_column($boosted['products'], 'brand'), 0, 4)));
    check('boost : marge et attributs toujours absents de l\'API', !str_contains(json_encode($boosted), 'margin') && !str_contains(json_encode($boosted), '"attr"'));
    $int = $svc->search(DeepFind\Search\SearchRequest::fromArray(['q' => 'palme', 'lang' => 'fr', 'limit' => 48], true), true);
    check('boost : règle affichée dans l\'aperçu interne', ($int['products'][1]['boost_rules'][0]['name'] ?? '') === 'Test remontée');
    DeepFind\Db::exec('UPDATE boost_rules SET active = 0');
    DeepFind\CacheVersion::bump();
    [, $inactive] = $get("/api/v1/search?key=$key&q=palme&limit=48&posts=0");
    check('boost : règle inactive sans effet', array_column($inactive['products'], 'sku') === array_column($base['products'], 'sku'));
    DeepFind\Db::exec('DELETE FROM boost_rules');
    DeepFind\CacheVersion::bump();

    // Correspondance des mots : « barbe à papa » (aucun produit) => approchants signalés, ou rien en mode strict
    [, $bp] = $get("/api/v1/search?key=$key&q=" . rawurlencode('barbe à papa') . "&sid=sidbarbe00001");
    check('recherche sans produit : résultats marqués « approchants » (ou aucun)', ($bp['approximate'] ?? false) === true || $bp['total'] === 0, json_encode(['t' => $bp['total'], 'a' => $bp['approximate'] ?? null]));
    [, $ok] = $get("/api/v1/search?key=$key&q=palme");
    check('recherche normale : pas « approchant »', ($ok['approximate'] ?? true) === false && $ok['total'] > 0);
    DeepFind\Settings::set('matching_mode', 'strict');
    [, $bp2] = $get("/api/v1/search?key=$key&q=" . rawurlencode('barbe à papa'));
    check('mode strict : aucun résultat', $bp2['total'] === 0 && ($bp2['approximate'] ?? true) === false);
    DeepFind\Settings::set('matching_mode', 'exact_then_approx');
    usleep(300000);
    $logged = DeepFind\Db::one("SELECT results, approx FROM search_logs WHERE query_norm = 'barbe a papa' ORDER BY id LIMIT 1");
    check('journal : recherche sans produit exact enregistrée avec 0 résultat', $logged !== null && (int) $logged['results'] === 0);

    // Anciens « boosts produits » convertis en règles de boost ; boost rapide d'un produit ; période des règles
    $meiliT = DeepFind\Meili\MeiliClient::admin();
    DeepFind\Db::exec("INSERT INTO product_boosts (project_id, lang, sku, boost, starts_at, ends_at, note, created_at) VALUES
        (1, 'fr', 'seac-x-vision', 10, NULL, '2099-12-31', 'salon', NOW()), (1, 'fr', 'C4-GHOST', 5, NULL, '2000-01-01', '', NOW()),
        (1, 'fr', 'C4-PREDATOR', -10, '2099-01-01', NULL, '', NOW())");
    $nMig = DeepFind\Rules\BoostRules::migrateProductBoosts();
    $mig = DeepFind\Rules\BoostRules::productRule('fr', 'SEAC-X-VISION');
    $fut = DeepFind\Rules\BoostRules::productRule('fr', 'C4-PREDATOR');
    check('migration : boost produit +10 converti en règle ×2, date de fin rappelée dans le nom', $mig !== null && abs($mig['boost'] - 2.0) < 0.001 && str_contains($mig['name'], '31/12/2099') && $mig['active']);
    check('migration : boost terminé non repris, boost à venir en règle inactive ×0,5', $nMig === 2 && DeepFind\Rules\BoostRules::productRule('fr', 'C4-GHOST') === null
        && $fut !== null && !$fut['active'] && abs($fut['boost'] - 0.5) < 0.001 && (int) DeepFind\Db::value('SELECT COUNT(*) FROM product_boosts') === 0);
    DeepFind\Db::exec('DELETE FROM boost_rules');
    DeepFind\Rules\BoostRules::setProductBoost('fr', 'SEAC-X-VISION', 1.0);
    check('boost rapide : coefficient 1 = règle supprimée', DeepFind\Rules\BoostRules::productRule('fr', 'SEAC-X-VISION') === null);
    DeepFind\Rules\BoostRules::setProductBoost('fr', 'SEAC-X-VISION', 3);
    DeepFind\Rules\BoostRules::setProductBoost('fr', 'SEAC-X-VISION', 5);
    check('boost rapide : une seule règle par produit, modifiée', (int) DeepFind\Db::value("SELECT COUNT(*) FROM boost_rules WHERE name = 'Produit SEAC-X-VISION'") === 1
        && abs(DeepFind\Rules\BoostRules::productBoosts('fr')['SEAC-X-VISION'] - 5.0) < 0.001);
    DeepFind\Db::exec('DELETE FROM boost_rules');
    DeepFind\CacheVersion::bump();

    // Règle de boost limitée à des pages du site (adresse de la page du visiteur)
    $BR = DeepFind\Rules\BoostRules::class;
    [, $pgErr] = $BR::sanitize(['name' => 'x', 'boost' => 2, 'pages_enabled' => true, 'pages' => [['match' => 'contains', 'text' => ' ']],
        'conditions' => [['field' => 'brand', 'values' => ['C4']]]], 'fr');
    [$pgRule] = $BR::sanitize(['name' => 'C4 sur chasse', 'boost' => 3, 'active' => true, 'pages_enabled' => true,
        'pages' => [['match' => 'contains', 'text' => 'https://www.exemple.fr/Chasse-Sous-Marine']], 'conditions' => [['field' => 'brand', 'values' => ['C4']]]], 'fr');
    $BR::save('fr', $pgRule, null);
    DeepFind\CacheVersion::bump();
    $pgId = (int) DeepFind\Db::value("SELECT id FROM boost_rules WHERE name = 'C4 sur chasse'");
    $pgOn = $BR::forQuery('fr', 'palme', '/fr/chasse-sous-marine/palmes.html?x=1');
    $pgOff = $BR::forQuery('fr', 'palme', '/fr/plongee/');
    $pgNone = $BR::forQuery('fr', 'palme');
    $rqA = DeepFind\Search\SearchRequest::fromArray(['q' => 'palme', 'lang' => 'fr', 'page' => '/fr/chasse-sous-marine/']);
    $rqB = DeepFind\Search\SearchRequest::fromArray(['q' => 'palme', 'lang' => 'fr', 'page' => '/fr/plongee/']);
    $rqC = DeepFind\Search\SearchRequest::fromArray(['q' => 'palme', 'lang' => 'fr', 'page' => '/fr/apnee/']);
    check('règles de boost : pages du site (adresse obligatoire si activé, domaine retiré, majuscules ignorées, sans page = pas appliquée)',
        count($pgErr) === 1 && str_contains($pgErr[0], 'adresse') && $pgRule['pages'] === [['match' => 'contains', 'text' => '/Chasse-Sous-Marine']]
        && array_column($pgOn, 'id') === [$pgId] && $pgOff === [] && $pgNone === [] && array_column($BR::all('fr'), 'pages', 'id')[$pgId] !== []
        && $rqA->cacheKey(false) !== $rqB->cacheKey(false) && $rqB->cacheKey(false) === $rqC->cacheKey(false), json_encode([$pgErr, $pgRule['pages'] ?? null, array_column($pgOn, 'id')]));
    DeepFind\Db::exec('DELETE FROM boost_rules');
    DeepFind\CacheVersion::bump();

    // Recalcul des scores (sans flux) : les clics font monter le produit
    $target = $meiliT->fetchDocuments('deepfind_products_fr', 'sku = "C4-GHOST"', 1)[0] ?? null;
    for ($i = 0; $i < 40; $i++) {
        DeepFind\Db::insert('click_logs', ['created_at' => date('Y-m-d H:i:s'), 'lang' => 'fr', 'query_norm' => 'palme', 'doc_type' => 'product', 'doc_id' => $target['id'], 'position' => 3, 'ip_hash' => 'testtesttesttest']);
    }
    $srcFr = DeepFind\Db::one("SELECT * FROM sources WHERE code = 'produits_fr'");
    $runS = (new DeepFind\Import\Importer($meiliT))->run($srcFr, 'scores', 'cli');
    $after = $meiliT->fetchDocuments('deepfind_products_fr', 'sku = "C4-GHOST"', 1)[0] ?? null;
    check('recalcul des scores : terminé sans relire le flux', $runS['status'] === 'success' && (int) $runS['items_read'] === 50);
    check('recalcul des scores : clics pris en compte', (int) ($after['clicks_30d'] ?? 0) === 40 && $after['biz_score'] > $target['biz_score']);
    DeepFind\Db::exec("DELETE FROM click_logs WHERE ip_hash = 'testtesttesttest'");

    // Flux complet : produit absent = désactivé auto (gardé dans l'index, jamais proposé), réactivé s'il revient ;
    // un produit désactivé à la main le reste quoi qu'il arrive. Écart avec l'import précédent dans le rapport.
    $feed = (string) file_get_contents(APP_ROOT . '/samples/products_fr.xml');
    $gone = 'C4-PREDATOR';
    $minus = preg_replace('#<product>(?:(?!</product>).)*<sku>' . $gone . '</sku>.*?</product>\s*#s', '', $feed, 1);
    @mkdir(APP_ROOT . '/var/feeds-local', 0775, true);
    file_put_contents(APP_ROOT . '/var/feeds-local/test_moins_un.xml', $minus);
    $srcFr = DeepFind\Db::one("SELECT * FROM sources WHERE code = 'produits_fr'");
    $manual = 'SEAC-X-VISION';
    DeepFind\Rules\RulesRepository::addRule('fr', '*', $manual, 'hide', null, '', '');
    DeepFind\Db::exec("UPDATE sources SET url = 'var/feeds-local/test_moins_un.xml', feed_structure = ? WHERE id = ?",
        [DeepFind\Text::json(DeepFind\Import\FeedStructure::fromInspection(DeepFind\Import\FeedInspector::inspect(APP_ROOT . '/samples/products_fr.xml'))), $srcFr['id']]);
    $r1 = (new DeepFind\Import\Importer($meiliT))->run(DeepFind\Db::one('SELECT * FROM sources WHERE id = ?', [$srcFr['id']]), 'full', 'cli');
    $rep1 = json_decode((string) $r1['report'], true) ?: [];
    check('flux complet : produit absent compté « désactivé auto » dans l\'écart', $r1['status'] === 'success' && ($rep1['auto_disabled'] ?? -1) === 1 && ($rep1['reactivated'] ?? -1) === 0, json_encode($rep1));
    check('import : même structure de fichier = pas d\'alerte', !isset($rep1['structure']), json_encode($rep1['structure'] ?? null));
    $kept = $meiliT->fetchDocuments('deepfind_products_fr', 'sku = "' . $gone . '"', 1)[0] ?? null;
    check('flux complet : produit absent gardé dans l\'index, non vendable', $kept !== null && (int) $kept['available'] === 0 && (int) ($kept['absent_since'] ?? 0) > 0);
    DeepFind\CacheVersion::bump();
    [, $pubGone] = $get("/api/v1/search?key=$key&q=predator&limit=48");
    check('flux complet : produit absent retiré de la recherche publique', !in_array($gone, array_column($pubGone['products'] ?? [], 'sku'), true));
    $intGone = $svc->search(DeepFind\Search\SearchRequest::fromArray(['q' => 'predator', 'lang' => 'fr', 'limit' => 48], true), true, true);
    $g = array_values(array_filter($intGone['products'], static fn ($x) => $x['sku'] === $gone))[0] ?? [];
    check('aperçu : « désactivé auto » distinct de « désactivé manu »', !empty($g['disabled_auto']) && empty($g['disabled_manual']) && !empty($g['disabled']));
    // fichier dont une balise mappée a été renommée : signalé dans le rapport et le journal, import mené à terme
    file_put_contents(APP_ROOT . '/var/feeds-local/test_renomme.xml', str_replace(['<brand>', '</brand>'], ['<marque>', '</marque>'], $minus));
    DeepFind\Db::exec("UPDATE sources SET url = 'var/feeds-local/test_renomme.xml' WHERE id = ?", [$srcFr['id']]);
    $rB = (new DeepFind\Import\Importer($meiliT))->run(DeepFind\Db::one('SELECT * FROM sources WHERE id = ?', [$srcFr['id']]), 'full', 'cli');
    $repB = json_decode((string) $rB['report'], true) ?: [];
    check('import : balise mappée renommée signalée (champ disparu, nouvelle balise)', $rB['status'] === 'success'
        && array_column($repB['structure']['missing'] ?? [], 'path') === ['brand'] && in_array('marque', $repB['structure']['added'] ?? [], true)
        , json_encode($repB['structure'] ?? null));
    @unlink(APP_ROOT . '/var/feeds-local/test_renomme.xml');
    // retour dans le flux : réactivé ; le produit désactivé à la main reste désactivé
    DeepFind\Db::exec("UPDATE sources SET url = ? WHERE id = ?", [$srcFr['url'], $srcFr['id']]);
    $r2 = (new DeepFind\Import\Importer($meiliT))->run(DeepFind\Db::one('SELECT * FROM sources WHERE id = ?', [$srcFr['id']]), 'full', 'cli');
    $rep2 = json_decode((string) $r2['report'], true) ?: [];
    DeepFind\CacheVersion::bump();
    [, $pubBack] = $get("/api/v1/search?key=$key&q=predator&limit=48");
    [, $pubMan] = $get("/api/v1/search?key=$key&q=" . rawurlencode('seac x-vision') . "&limit=48");
    check('flux complet : produit revenu réactivé automatiquement (écart +1)', ($rep2['reactivated'] ?? 0) === 1 && ($rep2['auto_disabled'] ?? -1) === 0
        && in_array($gone, array_column($pubBack['products'] ?? [], 'sku'), true), json_encode($rep2));
    // historique : flux et liste des produits gardés, comparaison de deux imports
    $IA = DeepFind\Import\ImportArchive::class;
    $iaF1 = $IA::files((int) $r1['id']);
    $iaRows = iterator_to_array($IA::rows((int) $r2['id']), false);
    $iaCmp = $IA::compare((int) $r2['id'], (int) $r1['id']);
    $iaBack = $IA::compare((int) $r1['id'], (int) $r2['id']);
    check('historique des imports : flux compressé et liste des produits gardés, disparus / nouveaux entre deux fichiers',
        $iaF1['feed'] > 0 && $iaF1['list'] > 0 && str_contains((string) gzdecode((string) file_get_contents($IA::feedPath((int) $r1['id']))), '<product>')
        && count($iaRows) === (int) $r2['items_read'] && in_array($gone, array_column($iaRows, 'sku'), true)
        && array_column($iaCmp['gone'], 'sku') === [$gone] && $iaCmp['new'] === [] && in_array($gone, array_column($iaBack['new'], 'sku'), true) && $iaBack['gone'] === [],
        json_encode([$iaF1, count($iaRows), $r2['items_read'], array_column($iaCmp['gone'], 'sku'), count($iaCmp['new'])]));
    $iaFirst = (int) DeepFind\Db::value("SELECT MIN(id) FROM import_runs WHERE source_id = ? AND type = 'full' AND status = 'success'", [$srcFr['id']]);
    check('historique des imports : empreinte du fichier (même fichier = identique) et décompte des produits',
        $IA::hash((int) $r1['id']) !== null && $IA::hash((int) $r1['id']) !== $IA::hash((int) $r2['id'])
        && $IA::hash($iaFirst) === $IA::hash((int) $r2['id']) && $IA::counts((int) $r2['id'])['ok'] === (int) $r2['items_indexed'],
        json_encode([$iaFirst, $IA::hash($iaFirst), $IA::hash((int) $r2['id']), $IA::counts((int) $r2['id']), $r2['items_indexed']]));
    DeepFind\Settings::set('import_archive_days', '0');
    $IA::purge();
    $iaF0 = $IA::files((int) $r1['id']);
    DeepFind\Settings::set('import_archive_days', '5');
    check('historique des imports : conservation à 0 = fichiers supprimés', $iaF0 === ['feed' => null, 'list' => null]);
    check('flux complet : produit désactivé à la main non réactivé par le flux', !in_array($manual, array_column($pubMan['products'] ?? [], 'sku'), true));
    DeepFind\Db::exec("DELETE FROM query_rules WHERE query = '*' AND sku = ?", [$manual]);
    DeepFind\Rules\RulesRepository::bumpVersion();
    @unlink(APP_ROOT . '/var/feeds-local/test_moins_un.xml');

    // Règle d'exclusion du mapping : produits non importés, retirés de l'index (pas « désactivés auto »), sans déclencher le seuil de baisse
    $mapEx = json_decode((string) DeepFind\Db::one('SELECT mapping FROM sources WHERE id = ?', [$srcFr['id']])['mapping'], true);
    $exErr = [];
    $exConds = DeepFind\Rules\BoostRules::sanitizeConditions([['field' => 'attr.usage', 'values' => ['chasse']]], 'fr', $exErr);
    DeepFind\Db::exec('UPDATE sources SET mapping = ? WHERE id = ?', [DeepFind\Text::json(['exclude' => ['match_all' => true, 'conditions' => $exConds]] + $mapEx), $srcFr['id']]);
    $rEx = (new DeepFind\Import\Importer($meiliT))->run(DeepFind\Db::one('SELECT * FROM sources WHERE id = ?', [$srcFr['id']]), 'full', 'cli');
    $repEx = json_decode((string) $rEx['report'], true) ?: [];
    $chasseLeft = $meiliT->fetchDocuments('deepfind_products_fr', 'attr.usage = "Chasse"', 100);
    check('mapping : règle d\'exclusion (produits retirés de l\'index, ni « désactivés auto » ni seuil de baisse)', $exConds !== [] && $rEx['status'] === 'success'
        && ($repEx['excluded'] ?? 0) > 10 && ($repEx['auto_disabled'] ?? -1) === 0 && $chasseLeft === [] && str_contains((string) $rEx['message'], 'exclus')
        && count($repEx['excluded_samples'] ?? []) > 0, json_encode([$rEx['status'], $rEx['message'], $repEx['excluded'] ?? null, $repEx['auto_disabled'] ?? null, count($chasseLeft)]));
    $mEx = new DeepFind\Import\Mapper(['exclude' => ['match_all' => true, 'conditions' => $exConds]]);
    check('mapping : exclusion testée sur le produit construit (sans condition : rien n\'est exclu)', $mEx->excludes(['attr' => ['usage' => ['Chasse', 'Plongée']]])
        && !$mEx->excludes(['attr' => ['usage' => ['Plongée']]]) && !(new DeepFind\Import\Mapper(['exclude' => ['conditions' => []]]))->excludes(['attr' => ['usage' => ['Chasse']]]));
    DeepFind\Db::exec('UPDATE sources SET mapping = ? WHERE id = ?', [DeepFind\Text::json($mapEx), $srcFr['id']]);
    $rEx2 = (new DeepFind\Import\Importer($meiliT))->run(DeepFind\Db::one('SELECT * FROM sources WHERE id = ?', [$srcFr['id']]), 'full', 'cli');
    $repEx2 = json_decode((string) $rEx2['report'], true) ?: [];
    check('mapping : exclusion retirée = produits de retour au prochain import complet', $rEx2['status'] === 'success' && ($repEx2['added'] ?? 0) === ($repEx['excluded'] ?? -1)
        && $meiliT->fetchDocuments('deepfind_products_fr', 'attr.usage = "Chasse"', 100) !== [], json_encode([$repEx2['added'] ?? null]));
    DeepFind\Rules\RulesRepository::bumpVersion();

    // Conditions « est vide » / « n'est pas vide » : attribut absent du flux = vide (règles évaluées ici et filtres du moteur)
    $emErr = [];
    $emConds = DeepFind\Rules\BoostRules::sanitizeConditions([['field' => 'attr.usage', 'match' => 'empty'], ['field' => 'name', 'match' => 'not_empty'],
        ['field' => 'in_stock', 'match' => 'empty'], ['field' => 'brand', 'match' => 'not_empty', 'texts' => ['x']]], 'fr', $emErr);
    check('conditions vide / non vide : enregistrées sans texte (pas sur oui/non)', $emErr === [] && $emConds === [['field' => 'attr.usage', 'match' => 'empty'],
        ['field' => 'name', 'match' => 'not_empty'], ['field' => 'brand', 'match' => 'not_empty']], json_encode([$emConds, $emErr]));
    $emRule = static fn (string $f, string $m) => ['match_all' => true, 'conditions' => [['field' => $f, 'match' => $m]]];
    check('conditions vide / non vide : attribut absent du flux, sans valeur ou blanc = vide', DeepFind\Rules\BoostRules::matches($emRule('attr.usage', 'empty'), ['attr' => []])
        && DeepFind\Rules\BoostRules::matches($emRule('attr.usage', 'empty'), ['attr' => ['usage' => ['', ' ']]])
        && !DeepFind\Rules\BoostRules::matches($emRule('attr.usage', 'empty'), ['attr' => ['usage' => ['Chasse']]])
        && DeepFind\Rules\BoostRules::matches($emRule('attr.usage', 'not_empty'), ['attr' => ['usage' => ['Chasse']]])
        && !DeepFind\Rules\BoostRules::matches($emRule('attr.usage', 'not_empty'), [])
        && DeepFind\Rules\BoostRules::matches($emRule('brand', 'empty'), ['brand' => ''])
        && (new DeepFind\Import\Mapper(['exclude' => $emRule('attr.usage', 'empty')]))->excludes(['attr' => ['couleur' => ['Noir']]]));
    check('conditions vide / non vide : résumé lisible', str_contains(DeepFind\Rules\BoostRules::describe(['match_all' => true, 'conditions' => $emConds], 'fr'), 'est vide')
        && str_contains(DeepFind\Rules\BoostRules::describe(['match_all' => true, 'conditions' => $emConds], 'fr'), 'n\'est pas vide'));
    [$emRules, $emErr2] = DeepFind\Rules\CustomResults::sanitizeRules([['match' => 'all', 'conditions' => [['field' => 'attr.taille', 'op' => 'empty'], ['field' => 'on_sale', 'op' => 'empty']]]], 'fr');
    $emEmpty = DeepFind\Rules\CustomResults::ruleFilter($emRules[0] ?? []);
    $emFull = DeepFind\Rules\CustomResults::ruleFilter(['match_all' => true, 'conditions' => [['field' => 'attr.taille', 'op' => 'not_empty']]]);
    $emTotal = count($meiliT->fetchDocuments('deepfind_products_fr', '', 1000));
    $emA = count($meiliT->fetchDocuments('deepfind_products_fr', (string) $emEmpty, 1000));
    $emB = count($meiliT->fetchDocuments('deepfind_products_fr', (string) $emFull, 1000));
    check('conditions vide / non vide : filtre du moteur (vides + non vides = tous les produits)', $emErr2 === [] && count($emRules[0]['conditions'] ?? []) >= 1 && !in_array('on_sale', array_column($emRules[0]['conditions'] ?? [], 'field'), true)
        && str_contains((string) $emEmpty, 'NOT EXISTS') && $emA > 0 && $emB > 0 && $emA + $emB === $emTotal
        && str_contains(DeepFind\Rules\CustomResults::describeRule($emRules[0], 'fr'), 'est vide'), json_encode([$emEmpty, $emA, $emB, $emTotal, $emRules, $emErr2]));

    // Conditions des règles : recherche dans toutes les valeurs d'un champ (au-delà des 100 renvoyées par une recherche)
    $fs = array_column($meiliT->facetSearch('deepfind_products_fr', 'brand', 'cre'), 'count', 'value');
    check('valeurs des conditions : recherche dans toutes les marques', isset($fs['CRESSI']) && $fs['CRESSI'] > 0 && !isset($fs['SEAC']), json_encode($fs));

    // Progression : comptage et étapes enregistrées
    $run = DeepFind\Db::one("SELECT * FROM import_runs WHERE type = 'full' AND status = 'success' ORDER BY id LIMIT 1");
    check('progression : total compté et étape finale', (int) $run['items_total'] === (int) $run['items_read'] && $run['phase'] === 'done');
    $pg = DeepFind\Import\Progress::of(['id' => 1, 'status' => 'running', 'phase' => 'read', 'items_total' => 200, 'items_read' => 100, 'items_indexed' => 90, 'items_rejected' => 0,
        'bytes_done' => 0, 'bytes_total' => 0, 'tasks_done' => 0, 'tasks_total' => 0, 'started_at' => date('Y-m-d H:i:s', time() - 30), 'finished_at' => null, 'message' => '']);
    check('progression : pourcentage et temps restant', $pg['percent'] === 43 && $pg['eta'] !== null && $pg['detail'] === '100 / 200 éléments');
    check('comptage rapide des éléments', DeepFind\Import\XmlItemReader::count(APP_ROOT . '/samples/products_fr_flat.xml', ['item']) === 231);

    // Planificateur : une seule mise en file par minute, même si lancé deux fois
    DeepFind\Db::exec("UPDATE import_runs SET status = 'success' WHERE status IN ('queued','running')");
    DeepFind\Db::exec("UPDATE sources SET cron_full = '* * * * *', scheduled_full_at = NULL WHERE code = 'produits_fr'");
    $q1 = DeepFind\Import\Scheduler::tick();
    $q2 = DeepFind\Import\Scheduler::tick();
    check('planificateur : import mis en file', count($q1) === 1 && str_contains($q1[0], 'produits_fr full'));
    check('planificateur : pas de doublon dans la même minute', $q2 === []);
    DeepFind\Db::exec("UPDATE sources SET cron_full = NULL WHERE code = 'produits_fr'");
    DeepFind\Db::exec("DELETE FROM import_runs WHERE status = 'queued'");
    // ================================================================ Projets : isolation complète, copie, sauvegarde
    $prodId = DeepFind\Project::defaultId();
    $testId = DeepFind\Project::create('test', 'Projet Test');
    check('projet : préfixe d\'index propre', DeepFind\Project::find($testId)['index_prefix'] === 'deepfind_test_');
    DeepFind\ConfigTransfer::apply($testId, DeepFind\ConfigTransfer::export($prodId), array_keys(DeepFind\ConfigTransfer::SECTIONS), true);
    $tSources = DeepFind\Db::all('SELECT * FROM sources WHERE project_id = ?', [$testId]);
    check('projet : configuration copiée (flux créés inactifs)', count($tSources) >= 2 && (int) $tSources[0]['active'] === 0);
    $tProd = DeepFind\Db::one("SELECT * FROM sources WHERE project_id = ? AND code = 'produits_fr'", [$testId]);
    $runT = (new DeepFind\Import\Importer($meiliT))->run($tProd, 'full', 'cli');
    DeepFind\Project::use($prodId);
    check('projet : import dans son propre index', $runT['status'] === 'success' && $meiliT->getIndex('deepfind_test_products_fr') !== null);
    $prodCount = (int) ($meiliT->stats('deepfind_products_fr')['numberOfDocuments'] ?? 0);
    $testKey = DeepFind\Project::with($testId, static fn () => DeepFind\Security\ApiKeys::create('Test', 'localhost', 'fr'));
    // Une redirection et un réglage uniquement dans Test
    DeepFind\Project::with($testId, static function (): void {
        [$red] = DeepFind\Rules\Redirections::sanitize(['name' => 'Bonjour', 'active' => true, 'auto' => true, 'url' => 'https://www.example.com/test',
            'terms' => [['term' => 'bonjour test', 'match' => 'exact']]]);
        DeepFind\Rules\Redirections::save('fr', $red, null);
        DeepFind\Settings::set('matching_mode', 'strict');
    });
    [, $rt] = $get("/api/v1/search?key=$testKey&q=" . rawurlencode('bonjour test'));
    [, $rp] = $get("/api/v1/search?key=$key&q=" . rawurlencode('bonjour test'));
    check('projet : règle du projet Test sans effet sur Prod', ($rt['redirect'] ?? '') === 'https://www.example.com/test' && ($rp['redirect'] ?? null) === null);
    [, $bt] = $get("/api/v1/search?key=$testKey&q=" . rawurlencode('barbe à papa'));
    [, $bpP] = $get("/api/v1/search?key=$key&q=" . rawurlencode('barbe à papa'));
    check('projet : paramètre du projet Test sans effet sur Prod', ($bt['approximate'] ?? true) === false && $bt['total'] === 0 && DeepFind\Settings::get('matching_mode') === 'exact_then_approx');
    usleep(300000);
    check('projet : journaux séparés', (int) DeepFind\Db::value("SELECT COUNT(*) FROM search_logs WHERE project_id = ? AND query_norm = 'bonjour test'", [$testId]) >= 1
        && (int) DeepFind\Db::value("SELECT COUNT(*) FROM search_logs WHERE project_id = ? AND query_norm = 'bonjour test'", [$prodId]) >= 1);
    check('projet : index de Prod intact', (int) ($meiliT->stats('deepfind_products_fr')['numberOfDocuments'] ?? 0) === $prodCount);

    // Durée de connexion à l'extranet : 10 jours et 2 h par défaut, valeurs hors liste ignorées, réglage commun à tous les projets
    $AuthC = DeepFind\Admin\Auth::class;
    $sessDef = [$AuthC::rememberDays(), $AuthC::idleHours()];
    DeepFind\Settings::set('admin_remember_days', '0');
    DeepFind\Settings::set('admin_idle_hours', '99');
    $sessSet = [$AuthC::rememberDays(), $AuthC::idleHours(), DeepFind\Settings::isGlobal('admin_remember_days')];
    DeepFind\Settings::set('admin_remember_days', '10');
    DeepFind\Settings::set('admin_idle_hours', '2');
    check('extranet : durée de connexion (10 j et 2 h par défaut, « Non » accepté, valeur inconnue ignorée, tous les projets)',
        $sessDef === [10, 2] && $sessSet === [0, 2, true], json_encode([$sessDef, $sessSet]));

    // Copie Test → Prod du réglage, avec sauvegarde puis restauration
    $snap = DeepFind\ConfigTransfer::snapshot($prodId, 'test');
    DeepFind\ConfigTransfer::apply($prodId, DeepFind\ConfigTransfer::export($testId), ['relevance', 'redirects'], false);
    DeepFind\Project::use($testId);
    DeepFind\Project::use($prodId);
    check('copie : réglage de Test appliqué à Prod', DeepFind\Settings::get('matching_mode') === 'strict');
    [, $rp2] = $get("/api/v1/search?key=$key&q=" . rawurlencode('bonjour test'));
    check('copie : redirection copiée, visible immédiatement côté Prod', ($rp2['redirect'] ?? '') === 'https://www.example.com/test');
    $resume = DeepFind\ConfigTransfer::summary(DeepFind\ConfigTransfer::export($testId), $prodId, ['relevance']);
    check('copie : résumé sans changement une fois copié', ($resume['relevance']['detail'] ?? ['x']) === []);
    DeepFind\ConfigTransfer::restore($snap, $prodId);
    DeepFind\Project::use($testId);
    DeepFind\Project::use($prodId);
    check('sauvegarde : restauration', DeepFind\Settings::get('matching_mode') === 'exact_then_approx'
        && DeepFind\Db::value("SELECT COUNT(*) FROM redirections WHERE project_id = ? AND terms LIKE '%bonjour test%'", [$prodId]) == 0);
    DeepFind\Rules\Labels::setInset('fr', 0);
    $snapLb = DeepFind\ConfigTransfer::snapshot($prodId, 'marge libellés');
    DeepFind\Rules\Labels::setInset('fr', 12);
    $lbRestoreErr = '';
    try {
        DeepFind\ConfigTransfer::restore($snapLb, $prodId);
    } catch (\Throwable $e) {
        $lbRestoreErr = $e->getMessage();
    }
    DeepFind\Project::use($testId);
    DeepFind\Project::use($prodId);
    check('sauvegarde : marge des libellés sauvegardée et restaurée', $lbRestoreErr === '' && DeepFind\Rules\Labels::inset('fr') === 0, $lbRestoreErr);
    DeepFind\Rules\Labels::setInset('fr', 6);
    file_put_contents(APP_ROOT . '/tests/_tmp/test_project', $testId . ' ' . $testKey);

    // ================================================================ Importer une configuration (fichier JSON, en tout ou en partie)
    $CI = DeepFind\ConfigImport::class;
    $ciBefore = DeepFind\ConfigTransfer::snapshot($testId, 'avant tests import');
    DeepFind\Db::exec('DELETE FROM boost_rules WHERE project_id = ?', [$testId]);
    DeepFind\Db::exec('DELETE FROM banners WHERE project_id = ?', [$testId]);
    $ciNow = date('Y-m-d H:i:s');
    foreach ([['Import B', '5', '["ancien"]'], ['Ancienne règle', '3', '[]']] as [$n, $b, $t]) {
        DeepFind\Db::insert('boost_rules', ['project_id' => $testId, 'lang' => 'fr', 'name' => $n, 'active' => 1, 'boost' => $b, 'terms' => $t, 'pages' => 'all',
            'match_all' => 1, 'conditions' => '[]', 'created_at' => $ciNow, 'updated_at' => $ciNow]);
    }
    $ciSrcBefore = DeepFind\Db::one("SELECT * FROM sources WHERE project_id = ? AND code = 'produits_fr'", [$testId]);
    $ciFile = DeepFind\Admin\ProjectsController::withoutSecrets(DeepFind\ConfigTransfer::export($testId));
    $ciFile['relevance']['matching_mode'] = 'approx';
    $ciFile['boost_rules'] = [
        ['lang' => 'fr', 'name' => 'Import A', 'active' => 1, 'boost' => '2', 'terms' => '["palme"]', 'pages' => 'all', 'match_all' => 1, 'conditions' => '[]'],
        ['lang' => 'fr', 'name' => 'Import B', 'active' => 0, 'boost' => '9', 'terms' => '["nouveau"]', 'pages' => 'all', 'match_all' => 1, 'conditions' => '[]'],
    ];
    $ciFile['banners'] = [['lang' => 'fr', 'name' => 'Bannière importée', 'active' => 1, 'is_default' => 0, 'terms' => '[]', 'mode' => 'code',
        'html' => '<p>Promo</p><script>alert(1)</script>', 'link_url' => 'javascript:alert(1)', 'image_desktop' => 'https://cdn.example.com/a.jpg']];
    foreach ($ciFile['sources'] as $i => $s) {
        if ($s['code'] === 'produits_fr') {
            $ciFile['sources'][$i]['url'] = 'https://pirate.example/flux.xml';
            $ciFile['sources'][$i]['auth_password'] = 'volé';
            $ciFile['sources'][$i]['mapping'] = '{"importe":1}';
            $ciSrcIdx = $i;
        }
    }
    $ciFile['sources'][] = ['code' => 'nouveau_flux', 'kind' => 'products', 'lang' => 'fr', 'url' => 'https://ailleurs.example/x.xml', 'mapping' => '{}', 'active' => 1];
    $ciSnaps = static fn (): int => (int) DeepFind\Db::value('SELECT COUNT(*) FROM config_snapshots WHERE project_id = ?', [$testId]);
    $ciRule = static fn (string $n): ?array => DeepFind\Db::one('SELECT * FROM boost_rules WHERE project_id = ? AND name = ?', [$testId, $n]);

    try {
        $CI::apply($testId, ['version' => 2], [['*']], true);
        $ciErr = '';
    } catch (InvalidArgumentException $e) {
        $ciErr = $e->getMessage();
    }
    check('import : fichier non reconnu refusé', str_contains($ciErr, 'non reconnu'));
    try {
        $CI::apply($testId, $ciFile, [], true);
        $ciErr = '';
    } catch (InvalidArgumentException $e) {
        $ciErr = $e->getMessage();
    }
    check('import : rien de sélectionné refusé', str_contains($ciErr, 'Rien à importer'));

    // niveau valeur : élément absent du projet → refusé ; élément existant → seule la valeur change
    $n0 = $ciSnaps();
    $m = $CI::apply($testId, $ciFile, [['boost_rules', 0, 'boost'], ['boost_rules', 1, 'boost']], true, 'test.json');
    $b = $ciRule('Import B');
    check('import valeur : seule la valeur choisie change', $b['boost'] == 9 && $b['terms'] === '["ancien"]' && (int) $b['active'] === 1 && $ciRule('Import A') === null, json_encode($b));
    check('import valeur : élément absent signalé', str_contains(implode(' ', $m), '« Import A » n\'existe pas dans le projet'), implode(' | ', $m));
    check('import : sauvegarde du projet avant chaque import', $ciSnaps() === $n0 + 1
        && str_contains((string) DeepFind\Db::value('SELECT label FROM config_snapshots WHERE project_id = ? ORDER BY id DESC LIMIT 1', [$testId]), 'test.json'));

    // niveau élément : ajouté
    $CI::apply($testId, $ciFile, [['boost_rules', 0]], true);
    check('import élément : ajouté au projet', ($ciRule('Import A')['terms'] ?? '') === '["palme"]' && $ciRule('Ancienne règle') !== null);

    // niveau rubrique, éléments absents du fichier gardés : remplacement par le nom (sans tenir compte des majuscules)
    $ciFile2 = $ciFile;
    $ciFile2['boost_rules'][1]['name'] = 'import b';
    $m = $CI::apply($testId, $ciFile2, [['boost_rules']], true);
    $b = DeepFind\Db::all('SELECT * FROM boost_rules WHERE project_id = ? AND name LIKE ?', [$testId, 'import b']);
    check('import rubrique : élément du même nom remplacé', count($b) === 1 && $b[0]['terms'] === '["nouveau"]' && (int) $b[0]['active'] === 0, json_encode($b));
    check('import rubrique : éléments absents du fichier gardés', $ciRule('Ancienne règle') !== null && str_contains($m[0], '2 remplacé(s)'), implode(' | ', $m));

    // copie exacte : éléments absents du fichier supprimés
    $m = $CI::apply($testId, $ciFile, [['boost_rules']], false);
    check('import copie exacte : éléments absents supprimés', $ciRule('Ancienne règle') === null
        && (int) DeepFind\Db::value('SELECT COUNT(*) FROM boost_rules WHERE project_id = ?', [$testId]) === 2 && str_contains($m[0], '1 supprimé(s)'), implode(' | ', $m));

    // HTML nettoyé, adresses dangereuses retirées
    $CI::apply($testId, $ciFile, [['banners', 0]], true);
    $bn = DeepFind\Db::one('SELECT * FROM banners WHERE project_id = ? AND name = ?', [$testId, 'Bannière importée']);
    check('import : HTML nettoyé et lien « javascript: » retiré', $bn !== null && !str_contains((string) $bn['html'], 'script') && str_contains((string) $bn['html'], 'Promo')
        && $bn['link_url'] === '' && $bn['image_desktop'] === 'https://cdn.example.com/a.jpg', json_encode($bn));

    // flux : adresse et identifiants jamais importés, nouveau flux créé inactif, aucun flux supprimé
    $m = $CI::apply($testId, $ciFile, [['sources', $ciSrcIdx, 'url'], ['sources', $ciSrcIdx, 'mapping']], true);
    $src = DeepFind\Db::one("SELECT * FROM sources WHERE project_id = ? AND code = 'produits_fr'", [$testId]);
    check('import flux : adresse jamais importée (valeur seule)', $src['url'] === $ciSrcBefore['url'] && $src['mapping'] === '{"importe":1}'
        && str_contains(implode(' ', $m), 'jamais importé'), implode(' | ', $m));
    $nSrc = (int) DeepFind\Db::value('SELECT COUNT(*) FROM sources WHERE project_id = ?', [$testId]);
    $ciFile3 = $ciFile;
    $ciFile3['sources'] = [$ciFile['sources'][$ciSrcIdx], end($ciFile['sources'])];
    $m = $CI::apply($testId, $ciFile3, [['sources']], false);
    $src = DeepFind\Db::one("SELECT * FROM sources WHERE project_id = ? AND code = 'produits_fr'", [$testId]);
    $nf = DeepFind\Db::one("SELECT * FROM sources WHERE project_id = ? AND code = 'nouveau_flux'", [$testId]);
    check('import flux : adresse et identifiants du projet gardés', $src['url'] === $ciSrcBefore['url'] && $src['auth_password'] === $ciSrcBefore['auth_password']);
    check('import flux : nouveau flux créé inactif, sans adresse', $nf !== null && (int) $nf['active'] === 0 && $nf['url'] === '');
    check('import flux : aucun flux supprimé', (int) DeepFind\Db::value('SELECT COUNT(*) FROM sources WHERE project_id = ?', [$testId]) === $nSrc + 1,
        implode(' | ', $m));

    // réglage seul, puis tout le fichier
    $CI::apply($testId, $ciFile, [['relevance', 'matching_mode']], true);
    check('import réglage : valeur appliquée', DeepFind\Project::with($testId, static fn () => DeepFind\Settings::get('matching_mode')) === 'approx');
    DeepFind\Db::exec('UPDATE boost_rules SET boost = 1 WHERE project_id = ?', [$testId]);
    $m = $CI::apply($testId, $ciFile, [['*'], ['boost_rules', 0, 'boost']], true);
    check('import tout le fichier : toutes les rubriques', (int) $ciRule('Import A')['boost'] === 2 && (int) $ciRule('Import B')['boost'] === 9
        && str_contains(implode(' ', $m), 'Synonymes'), implode(' | ', $m));

    // filtres par page : exportés, copiés, sauvegardés et importés comme les autres rubriques
    $ciFile4 = $ciFile;
    $ciFile4['page_rules'] = [['lang' => 'fr', 'name' => 'Filtre importé', 'active' => 1, 'position' => 1, 'urls' => '[{"op":"contains","value":"/nautisme/"}]',
        'action' => 'only', 'label' => '', 'match_all' => 1, 'conditions' => '[]']];
    $m = $CI::apply($testId, $ciFile4, [['page_rules']], true);
    check('import : filtres par page (export, import)', array_key_exists('page_rules', DeepFind\ConfigTransfer::export($testId))
        && (int) DeepFind\Db::value("SELECT COUNT(*) FROM page_rules WHERE project_id = ? AND name = 'Filtre importé'", [$testId]) === 1
        && isset(DeepFind\ConfigTransfer::SECTIONS['page_rules']), implode(' | ', $m));
    DeepFind\ConfigTransfer::restore($ciBefore, $testId);
    DeepFind\Db::exec("DELETE FROM sources WHERE project_id = ? AND code = 'nouveau_flux'", [$testId]);
    DeepFind\Project::use($prodId);

    // Projet désactivé : l'API le signale au widget, qui ne prend pas la main ; recherche refusée
    [$c, $cf] = $get("/api/v1/config?key=$key&lang=fr");
    check('config widget : projet actif', $c === 200 && ($cf['enabled'] ?? null) === true && array_key_exists('enter_submit', $cf));
    check('config widget : autocomplétion d\'origine bloquée par défaut', ($cf['block_native'] ?? null) === true);
    DeepFind\Settings::set('widget_block_native', '0');
    [$c, $cf] = $get("/api/v1/config?key=$key&lang=fr");
    check('config widget : réglage « bloquer l\'autocomplétion » désactivable', ($cf['block_native'] ?? null) === false);
    // Touche Entrée : 3 choix ; « autre layer » envoyé au widget avec ses réglages et l'emplacement ; layer supprimé = fenêtre DeepFind
    check('touche Entrée : par défaut, page de résultats du site', DeepFind\Settings::enterAction() === 'results' && ($cf['enter']['action'] ?? '') === 'results'
        && ($cf['enter_submit'] ?? null) === true);
    DeepFind\Settings::set('widget_enter_submit', '0');
    check('touche Entrée : ancien réglage « non » = rester dans la fenêtre DeepFind', DeepFind\Settings::enterAction() === 'stay');
    $enLayer = DeepFind\Widget\WidgetConfig::createLayer('Entrée test', 'embedded');
    DeepFind\Widget\WidgetConfig::saveLayer($enLayer, 'Entrée test', 'embedded', ['container' => 'main#maincontent']);
    DeepFind\Settings::set('widget_enter_action', 'layer');
    DeepFind\Settings::set('widget_enter_layer', (string) $enLayer);
    DeepFind\Settings::set('widget_enter_where', 'results');
    $enCfg = DeepFind\Widget\WidgetConfig::enterForWidget();
    check('touche Entrée : autre layer envoyé au widget (type, bloc, emplacement)', $enCfg['action'] === 'layer' && $enCfg['where'] === 'results'
        && ($enCfg['layer']['type'] ?? '') === 'embedded' && ($enCfg['layer']['container'] ?? '') === 'main#maincontent', json_encode($enCfg));
    DeepFind\Db::exec('DELETE FROM layers WHERE id = ?', [$enLayer]);
    $enCfg = DeepFind\Widget\WidgetConfig::enterForWidget();
    check('touche Entrée : layer supprimé = fenêtre DeepFind', $enCfg['action'] === 'stay' && $enCfg['layer'] === null);
    $SC = DeepFind\Admin\SettingsController::class;
    check('page de résultats : adresses acceptées / refusées', $SC::validResultsUrl('https://www.example.com/catalogsearch/result/?q=')
        && $SC::validResultsUrl('/recherche?q=') && !$SC::validResultsUrl('javascript:alert(1)') && !$SC::validResultsUrl('//evil.example/?q=')
        && !$SC::validResultsUrl('/a b?q=') && !$SC::validResultsUrl('/x"onmouseover=1'));
    DeepFind\Settings::set('widget_results_url', '/recherche?q=');
    [, $cfU] = $get("/api/v1/config?key=$key&lang=fr");
    check('page de résultats : adresse envoyée au widget', ($cfU['results_url'] ?? '') === '/recherche?q=', json_encode($cfU['results_url'] ?? null));
    check('« Tout voir » : page de résultats par défaut', ($cfU['see_all'] ?? '') === 'results');
    DeepFind\Settings::set('widget_results_url', '');
    foreach (['widget_enter_action' => '', 'widget_enter_layer' => '', 'widget_enter_where' => 'here', 'widget_enter_submit' => '1'] as $enK => $enV) {
        DeepFind\Settings::set($enK, $enV);
    }
    DeepFind\Settings::set('widget_block_native', '1');
    [$c, $cf] = $get("/api/v1/config?key=$key&lang=fr");
    DeepFind\Project::setActive($prodId, false);
    [$c, $cf] = $get("/api/v1/config?key=$key&lang=fr");
    [$cs] = $get("/api/v1/search?key=$key&q=palme");
    check('projet désactivé : widget prévenu, recherche refusée', $c === 200 && ($cf['enabled'] ?? null) === false && $cs === 403);
    [$c, $cf] = $get("/api/v1/config?key=$testKey&lang=fr");
    check('projet désactivé : sans effet sur les autres projets', ($cf['enabled'] ?? null) === true);
    DeepFind\Project::setActive($prodId, true);
    [$c, $cf] = $get("/api/v1/config?key=$key&lang=fr");
    [$cs] = $get("/api/v1/search?key=$key&q=palme");
    check('projet réactivé', ($cf['enabled'] ?? null) === true && $cs === 200);

    // Intégration : layers (un seul actif), filtres et tris renvoyés au widget
    $WC = DeepFind\Widget\WidgetConfig::class;
    DeepFind\Project::use($prodId);
    [$c, $cf] = $get("/api/v1/config?key=$key&lang=fr");
    check('intégration : sans layer, affichage par défaut + filtres et tris par défaut', (array_key_exists('layer', $cf) && $cf['layer'] === null)
        && ($cf['sorts']['relevance'] ?? '') === 'Pertinence' && array_column($cf['sorts']['items'] ?? [], 'key') === ['price:asc', 'price:desc', 'created:desc']
        && in_array('price', array_column($cf['filters'] ?? [], 'code'), true), json_encode([$c, $cf['layer'] ?? 'x', $cf['sorts'] ?? null, array_column($cf['filters'] ?? [], 'code')]));
    $l1 = $WC::createLayer('Boutique', 'fullscreen');
    $l2 = $WC::createLayer('Essai', 'embedded');
    check('intégration : premier layer actif d\'office, le suivant non', $WC::activeLayer()['id'] === $l1 && !$WC::layer($l2)['active']);
    $WC::saveLayer($l2, 'Essai intégré', 'embedded', ['container' => 'main#maincontent<script>', 'input' => '#search', 'url_state' => '1', 'gap' => 500]);
    $WC::activateLayer($l2, true);
    $al = $WC::activeLayer();
    $WC::saveLayer($l1, 'Boutique', 'below', ['min_chars' => 0, 'logo' => 'javascript:alert(1)', 'color_primary' => '#1069F9', 'color_text' => 'red',
        'css' => '.df-title { color: red; }', 'card_template' => '<div onclick="x()">{{ name }}<script>alert(1)</script><img src="{{image}}"></div>',
        'css_mobile' => '.df-name { font-size: 12px; }', 'card_template_mobile' => '<p>{{price}}<iframe src="x"></iframe></p>', 'max_width' => 100]);
    check('intégration : largeur maximale bornée (320 px minimum, vide = par défaut)', $WC::layer($l1)['settings']['max_width'] === 320
        && $WC::cleanSettings(['max_width' => ''])['max_width'] === 0 && $WC::cleanSettings(['max_width' => '980'])['max_width'] === 980
        && $WC::cleanSettings([])['max_width_unit'] === 'pct' && $WC::cleanSettings(['max_width' => '85', 'max_width_unit' => 'pct']) ['max_width'] === 85
        && $WC::cleanSettings(['max_width' => '900', 'max_width_unit' => 'pct'])['max_width'] === 100);
    // carte par défaut : même modèle côté extranet et widget, jamais stocké s'il n'est pas modifié
    preg_match("/var DEFAULT_CARD = (.*?);\n/s", (string) file_get_contents(APP_ROOT . '/public/widget/deepfind.js'), $jm);
    preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $jm[1] ?? '', $jp);
    check('carte par défaut : modèle identique dans le widget', implode('', array_map('stripcslashes', $jp[1])) === $WC::DEFAULT_CARD_TEMPLATE);
    $dc = $WC::cleanSettings(['card_template' => $WC::DEFAULT_CARD_TEMPLATE, 'card_template_mobile' => $WC::DEFAULT_CARD_TEMPLATE]);
    check('carte par défaut : nettoyage sans perte, non stockée si inchangée', $WC::sameTemplate($WC::cleanCardTemplate($WC::DEFAULT_CARD_TEMPLATE), $WC::DEFAULT_CARD_TEMPLATE)
        && $dc['card_template'] === '' && $dc['card_template_mobile'] === '');
    $pc = $WC::cleanSettings([]);
    $pc2 = $WC::cleanSettings(['cols_desktop' => 12, 'cols_mobile' => 0, 'per_page_desktop' => 100, 'per_page_mobile' => 2]);
    check('intégration : nombre de produits (défauts et bornes)', [$pc['cols_desktop'], $pc['cols_mobile'], $pc['per_page_desktop'], $pc['per_page_mobile']] === [0, 2, 20, 20]
        && [$pc2['cols_desktop'], $pc2['cols_mobile'], $pc2['per_page_desktop'], $pc2['per_page_mobile']] === [8, 1, 48, 4]);
    $ls = $WC::layer($l1);
    check('intégration : mise en page modifiable, identité et personnalisation nettoyées', $ls['type'] === 'below' && $ls['settings']['min_chars'] === 1
        && $ls['settings']['logo'] === '' && $ls['settings']['color_primary'] === '#1069f9' && $ls['settings']['color_text'] === ''
        && $ls['settings']['css'] === '.df-title { color: red; }' && $ls['settings']['card_template'] === '<div>{{name}}<img src="{{image}}"></div>'
        && $ls['settings']['css_mobile'] === '.df-name { font-size: 12px; }' && $ls['settings']['card_template_mobile'] === '<p>{{price}}</p>');
    check('intégration : activation exclusive, réglages nettoyés', $al['id'] === $l2 && !$WC::layer($l1)['active'] && $al['settings']['container'] === 'main#maincontentscript'
        && $al['settings']['url_state'] === true && $al['settings']['gap'] === 80);
    // Favori « Tester DeepFind » : jeton d'aperçu d'un layer inactif, refusé s'il est modifié
    $tok = $WC::previewToken($l1);
    [, $pv] = $get("/api/v1/config?key=$key&lang=fr&preview=" . rawurlencode($tok));
    [, $pvBad] = $get("/api/v1/config?key=$key&lang=fr&preview=" . rawurlencode(substr($tok, 0, -1) . (str_ends_with($tok, 'a') ? 'b' : 'a')));
    check('aperçu : layer inactif servi avec un jeton valide, refusé sinon', ($pv['preview']['layer'] ?? '') === 'Boutique' && ($pv['layer']['type'] ?? '') === 'below'
        && ($pvBad['preview']['error'] ?? '') === 'expired' && ($pvBad['layer']['type'] ?? '') === 'embedded');
    $WC::saveFilters('fr', [['code' => 'price', 'label' => 'Budget', 'visible' => true], ['code' => 'brand', 'label' => '', 'visible' => false], ['code' => 'inconnu', 'visible' => true]]);
    $WC::saveSorts('fr', 'Les plus pertinents', [['field' => 'name', 'dir' => 'asc', 'label' => 'Nom A-Z'], ['field' => 'price', 'dir' => 'desc', 'label' => ''],
        ['field' => 'margin_rate', 'dir' => 'desc', 'label' => 'interdit'], ['field' => 'name', 'dir' => 'asc', 'label' => 'doublon']]);
    [$c, $cf] = $get("/api/v1/config?key=$key&lang=fr");
    $codes = array_column($cf['filters'] ?? [], 'code');
    check('intégration : config widget (layer actif, ordre des filtres, tris sans tri interne)', ($cf['layer']['type'] ?? '') === 'embedded'
        && ($cf['layer']['container'] ?? '') === 'main#maincontentscript' && array_slice($codes, 0, 2) === ['price', 'brand'] && !in_array('inconnu', $codes, true)
        && ($cf['filters'][0]['label'] ?? '') === 'Budget' && ($cf['filters'][1]['visible'] ?? true) === false
        && ($cf['sorts']['relevance'] ?? '') === 'Les plus pertinents' && ($cf['sorts']['items'] ?? []) === [['key' => 'name:asc', 'label' => 'Nom A-Z'], ['key' => 'price:desc', 'label' => 'Prix décroissant']]
        && !str_contains(json_encode($cf), 'margin'));
    check('intégration : seuls les filtres ajoutés restent, les autres sont proposés à l\'ajout', count($codes) === 2
        && isset($WC::addableFilters('fr')['category']) && !isset($WC::addableFilters('fr')['price']));
    $WC::saveFilters('fr', [['code' => 'price', 'label' => 'Budget', 'visible' => true], ['code' => 'brand', 'visible' => false], ['code' => 'category', 'visible' => true, 'limit' => 3, 'open' => false]]);
    check('intégration : bloc replié par défaut enregistré (déplié sinon)', $WC::filters('fr')[2]['open'] === false && $WC::filters('fr')[0]['open'] === true);
    [, $d] = $get("/api/v1/search?key=$key&q=palme&limit=3");
    $cat = array_values(array_filter($d['facets'] ?? [], static fn ($f) => $f['code'] === 'category'))[0] ?? null;
    check('intégration : nombre de valeurs affichées transmis au widget', ($WC::filters('fr')[2]['limit'] ?? 0) === 3 && $cat !== null);
    check('intégration : filtre masqué (marques) absent des résultats', !in_array('brand', array_column($d['facets'] ?? [], 'code'), true));
    // Ordre des valeurs : par nombre de produits ou alphabétique ; la coupe garde toujours les valeurs les plus fréquentes
    $SS = DeepFind\Search\SearchService::class;
    $vals = [];
    foreach (range(1, 40) as $i) {
        $vals[] = ['value' => 'Marque ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'count' => $i, 'selected' => $i === 2];
    }
    check('filtres : marques triées A à Z par défaut, les catégories par nombre', $WC::defaultOrder('brand') === 'alpha' && $WC::defaultOrder('category') === 'count');
    $WC::saveFilters('fr', [['code' => 'brand', 'visible' => true, 'limit' => 5, 'order' => 'alpha']]);
    $fa = $SS::arrangeFacets([['code' => 'brand', 'label' => 'Marques', 'values' => $vals]], 'fr')[0]['values'];
    $names = array_column($fa, 'value');
    check('filtres : alphabétique parmi les plus fréquentes (fin d\'alphabet gardée), valeur choisie conservée', $names === array_merge(['Marque 02'], array_map(static fn ($i) => 'Marque ' . $i, range(11, 40)))
        && count($names) === 31, json_encode($names));
    $WC::saveFilters('fr', [['code' => 'brand', 'visible' => true, 'limit' => 5, 'order' => 'count']]);
    $fc = array_column($SS::arrangeFacets([['code' => 'brand', 'label' => 'Marques', 'values' => $vals]], 'fr')[0]['values'], 'value');
    check('filtres : ordre par nombre de produits (du plus grand au plus petit)', ($fc[0] ?? '') === 'Marque 40' && ($fc[29] ?? '') === 'Marque 11' && end($fc) === 'Marque 02');
    // valeurs masquées (ex. catégories « Destockage », « Soldes ») : retirées du filtre, sauf si déjà cochées ; produits non concernés
    $WC::saveFilters('fr', [['code' => 'category', 'visible' => true, 'limit' => 10, 'order' => 'count', 'hidden' => "Déstockage,  soldes ;\nSOLDES"]]);
    $catVals = [['value' => 'Plongée', 'count' => 9, 'selected' => false], ['value' => 'Destockage', 'count' => 50, 'selected' => false],
        ['value' => 'Soldes', 'count' => 40, 'selected' => true], ['value' => 'Pêche', 'count' => 5, 'selected' => false]];
    $fh = array_column($SS::arrangeFacets([['code' => 'category', 'label' => 'Catégories', 'values' => $catVals]], 'fr')[0]['values'], 'value');
    $hiddenSaved = $WC::filters('fr')[0]['hidden'] ?? null;
    $onlyHidden = $SS::arrangeFacets([['code' => 'category', 'label' => 'Catégories', 'values' => [['value' => 'DESTOCKAGE', 'count' => 3, 'selected' => false]]]], 'fr');
    check('filtres : valeurs masquées avec joker « * » (contient, commence par, finit par)', $SS::isHiddenValue('Grandes Soldes d\'été', ['*soldes*'])
        && $SS::isHiddenValue('Soldes hiver', ['soldes*']) && !$SS::isHiddenValue('Grandes soldes', ['soldes*']) && $SS::isHiddenValue('Fin de soldes', ['*SOLDÉS'])
        && !$SS::isHiddenValue('Plongée', ['*soldes*', '*', '']) && $SS::isHiddenValue('Déstockage', ['destockage']) && !$SS::isHiddenValue('Déstockage été', ['destockage']));
    check('filtres : valeurs masquées (accents et majuscules ignorés, sans doublon ; valeur cochée gardée ; filtre vide retiré par l\'appelant)',
        $hiddenSaved === ['Déstockage', 'soldes'] && $fh === ['Soldes', 'Plongée', 'Pêche'] && $onlyHidden[0]['values'] === [], json_encode([$hiddenSaved, $fh]));
    $WC::activateLayer($l2, false);
    $WC::deleteLayer($l1);
    $WC::deleteLayer($l2);
    DeepFind\Settings::set('widget_filters_fr', '');
    DeepFind\Settings::set('widget_sorts_fr', '');
    [$c, $cf] = $get("/api/v1/config?key=$key&lang=fr");
    check('intégration : layer désactivé = affichage par défaut', (array_key_exists('layer', $cf) && $cf['layer'] === null) && $WC::layers() === [], json_encode([$cf['layer'] ?? 'x', count($WC::layers())]));
    $SR = DeepFind\Search\SearchRequest::class;
    check('tris : champ:ordre accepté, marge refusée, ancienne clé conservée', $SR::fromArray(['q' => 'x', 'sort' => 'brand:desc'])->sort === 'brand:desc'
        && $SR::fromArray(['q' => 'x', 'sort' => 'margin_rate:desc'])->sort === 'relevance' && $SR::fromArray(['q' => 'x', 'sort' => 'price_asc'])->sort === 'price_asc');
    [$c, $dSort] = $get("/api/v1/search?key=$key&q=tuba&sort=" . rawurlencode('price:desc')); // autre mot : limite « même recherche » de l'anti-robots
    check('tris : nouveau format accepté par l\'API', $c === 200, json_encode([$c, $dSort]));

    // ------------------------------------------------ Mesure d'audience (anonyme, statistiques quotidiennes)
    $AU = DeepFind\Logging\Audience::class;
    $todayM = $AU::measureDay(); // journée de mesure en cours (change à 4 h, heure de Paris)
    check('audience : type d\'appareil (user-agent, indication du widget prioritaire)',
        $AU::device('Mozilla/5.0 (iPhone; CPU iPhone OS 17_0 like Mac OS X) Mobile/15E148') === 'mobile'
        && $AU::device('Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X)') === 'tablet'
        && $AU::device('Mozilla/5.0 (Linux; Android 14; SM-X710) AppleWebKit/537.36 Safari/537.36') === 'tablet'
        && $AU::device('Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Mobile Safari/537.36') === 'mobile'
        && $AU::device('Mozilla/5.0 (Windows NT 10.0; Win64; x64)') === 'desktop'
        && $AU::device('Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)', 't') === 'tablet');
    check('audience : pages choisies (chemins, adresses complètes, doublons, racine ignorée)',
        $AU::paths("/fr/plongee\nhttps://www.example.com/fr/apnee.html?x=1\n  fr/plongee \n/\n\n") === ['/fr/plongee', '/fr/apnee.html']);
    $kvA = DeepFind\Store\Store::get();
    check('audience : « pal », « palm », « palme » = une seule recherche',
        $AU::isNewSearch($kvA, 'sidaud0000000001', 'pal', '') && !$AU::isNewSearch($kvA, 'sidaud0000000001', 'palm', '')
        && !$AU::isNewSearch($kvA, 'sidaud0000000001', 'palme', '') && $AU::isNewSearch($kvA, 'sidaud0000000001', 'masque', '')
        && $AU::isNewSearch($kvA, 'sidaud0000000001', 'masque', 'brand=C4'));
    check('audience : empreinte différente chaque jour (aucun suivi d\'un jour à l\'autre)',
        $AU::visitorHash('203.0.113.7', 'UA', '2026-01-01') !== $AU::visitorHash('203.0.113.7', 'UA', '2026-01-02')
        && $AU::visitorHash('203.0.113.7', 'UA', '2026-01-01') === $AU::visitorHash('203.0.113.7', 'UA', '2026-01-01')
        && strlen($AU::visitorHash('203.0.113.7', 'UA', '2026-01-01')) === 32);

    DeepFind\Db::exec('DELETE FROM audience_visitors');
    DeepFind\Db::exec('DELETE FROM audience_daily');
    $post = static function (string $path, array $fields, string $ua = 'Mozilla/5.0 Tests'): int {
        $ch = curl_init(getenv('TEST_BASE_URL') . $path); // ($base est réutilisé plus haut par d'autres tests)
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOPROXY => '*', CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => ['Origin: http://localhost:8080', 'User-Agent: ' . $ua], CURLOPT_POSTFIELDS => http_build_query($fields)]);
        curl_exec($ch);
        return (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    };
    [, $cfA] = $get("/api/v1/config?key=$key&lang=fr");
    check('audience : réglage envoyé au widget (toutes les pages)', ($cfA['audience']['pages'] ?? '') === 'all', json_encode($cfA['audience'] ?? null));
    $phone = 'Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Mobile Safari/537.36';
    $codes = [$post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'd']), $post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'd']),
        $post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'm'], $phone)];
    $get("/api/v1/search?key=$key&q=tub&sid=sidaud0000000002&d=d");
    $get("/api/v1/search?key=$key&q=tuba&sid=sidaud0000000002&d=d");       // frappe : même recherche
    $get("/api/v1/search?key=$key&q=bouee&sid=sidaud0000000002&d=d");      // nouvelle recherche
    $get("/api/v1/search?key=$key&q=tuba&sid=sidaud0000000002&d=d&offset=20"); // défilement : pas une recherche
    $get("/api/v1/search?key=$key&q=lampe&sid=sidaud0000000003&na=1");      // page Démo / aperçu : non compté
    $post('/api/v1/click', ['key' => $key, 'lang' => 'fr', 'q' => 'bouee', 'doc_type' => 'product', 'doc_id' => 'x', 'position' => 1, 'sid' => 'sidaud0000000002', 'd' => 'd']);
    usleep(400000);
    $sumA = $AU::summary($todayM, $todayM);
    $tA = $sumA['total'];
    check('audience : pages vues, visiteurs, appareils', $codes === [204, 204, 204] && $tA['visitors'] === 2 && $tA['pageviews'] === 3
        && $sumA['devices']['mobile']['visitors'] === 1 && $sumA['devices']['desktop']['visitors'] === 1, json_encode([$codes, $tA]));
    check('audience : recherches et clics par visiteur', $tA['searchers'] === 1 && $tA['searches'] === 2 && $tA['clickers'] === 1 && $tA['clicks'] === 1
        && $tA['searchers_2_3'] === 1, json_encode($tA));
    check('audience : aucune IP ni user-agent stocké', !str_contains(json_encode(DeepFind\Db::all('SELECT * FROM audience_visitors')), '127.0.0.1')
        && !str_contains(json_encode(DeepFind\Db::all('SELECT * FROM audience_visitors')), 'Mozilla'));

    // interrupteurs par type : pages vues coupées → plus de signal accepté, ni annoncé au widget
    DeepFind\Settings::set('audience_pageviews', '0');
    $post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'd'], 'Mozilla/5.0 Autre navigateur');
    [, $cfB] = $get("/api/v1/config?key=$key&lang=fr");
    usleep(300000);
    check('audience : pages vues désactivées', ($cfB['audience'] ?? null) === false && $AU::summary($todayM, $todayM)['total']['visitors'] === 2);
    DeepFind\Settings::set('audience_pageviews', '1');
    DeepFind\Settings::set('audience_pages', 'paths');
    DeepFind\Settings::set('audience_paths', "/fr/plongee");
    [, $cfC] = $get("/api/v1/config?key=$key&lang=fr");
    check('audience : pages choisies envoyées au widget', ($cfC['audience']['pages'] ?? '') === 'paths' && ($cfC['audience']['paths'] ?? []) === ['/fr/plongee'], json_encode($cfC['audience'] ?? null));
    DeepFind\Settings::set('audience_pages', 'all');
    DeepFind\Settings::set('audience_paths', '');

    // agrégation : la veille passe en totaux quotidiens ; empreintes et sel de la veille supprimés
    $yesterday = date('Y-m-d', strtotime($todayM . ' -1 day'));
    $AU::record('pageview', '198.51.100.1', 'Mozilla/5.0 (iPhone) Mobile', '', $yesterday);
    $AU::record('search', '198.51.100.1', 'Mozilla/5.0 (iPhone) Mobile', '', $yesterday);
    $AU::record('pageview', '198.51.100.2', 'Mozilla/5.0 (Windows NT 10.0)', '', $yesterday);
    $before = $AU::summary($yesterday, $yesterday)['total'];
    $nAgg = $AU::aggregate();
    $after = $AU::summary($yesterday, $todayM);
    check('audience : agrégation quotidienne puis suppression des empreintes et du sel', $nAgg === 1 && $before['visitors'] === 2
        && $after['days'][$yesterday]['visitors'] === 2 && $after['days'][$yesterday]['searchers'] === 1 && $after['devices']['mobile']['visitors'] === 2
        && (int) DeepFind\Db::value('SELECT COUNT(*) FROM audience_visitors WHERE day < ?', [$todayM]) === 0
        && (int) DeepFind\Db::value('SELECT COUNT(*) FROM audience_salts WHERE day < ?', [$todayM]) === 0
        && (int) DeepFind\Db::value('SELECT COUNT(*) FROM audience_visitors WHERE day = ?', [$todayM]) === 2, json_encode([$nAgg, $before, $after['total']]));
    check('audience : nouvelle agrégation sans jour passé = rien à faire', $AU::aggregate() === 0);
    $AC = DeepFind\Admin\AudienceController::class;
    $todayA = $todayM;
    $pA = $AC::period(['from' => '2026-03-10', 'to' => '2026-03-01']);
    $pB = $AC::period(['from' => '2000-01-01', 'to' => '2999-01-01']);
    $pC = $AC::period(['from' => '2026-02-30', 'to' => '2026-03-01', 'days' => '90']);
    check('audience : période personnalisée (ordre, pas après aujourd\'hui, 2 ans au plus, date invalide → bouton)',
        $pA['custom'] && $pA['from'] === '2026-03-01' && $pA['to'] === min('2026-03-10', $todayA) && $pA['query'] === ['from' => $pA['from'], 'to' => $pA['to']]
        && $pB['to'] === $todayA && (strtotime($pB['to']) - strtotime($pB['from'])) / 86400 <= $AC::MAX_CUSTOM_DAYS
        && !$pC['custom'] && $pC['days'] === 90 && $pC['to'] === $todayA, json_encode([$pA, $pB, $pC]));
    $pD = $AC::period(['days' => '1']);
    check('audience : période « Aujourd\'hui » = journée de mesure en cours seulement',
        !$pD['custom'] && $pD['days'] === 1 && $pD['from'] === $todayA && $pD['to'] === $todayA && $pD['query'] === ['days' => 1], json_encode($pD));
    $CI = DeepFind\Security\ClientIp::class;
    $pxStore = new class () implements DeepFind\Store\KvStore {
        public array $d = [];
        public function get(string $key): mixed { return $this->d[$key] ?? null; }
        public function set(string $key, mixed $value, int $ttl): void { $this->d[$key] = $value; }
        public function incr(string $key, int $ttl): int { return $this->d[$key] = ($this->d[$key] ?? 0) + 1; }
        public function incrBy(string $key, int $by, int $ttl): int { return $this->d[$key] = ($this->d[$key] ?? 0) + $by; }
        public function delete(string $key): void { unset($this->d[$key]); }
        public function name(): string { return 'test'; }
        public function stats(): array { return []; }
        public function purge(array $prefixes): int { return 0; }
    };
    for ($i = 0; $i < 20; $i++) { $CI::noteProxy($pxStore, ['REMOTE_ADDR' => '203.0.113.' . $i]); }
    $pxNone = $CI::proxyWarning($pxStore);
    for ($i = 0; $i < 40; $i++) { $CI::noteProxy($pxStore, ['REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => '198.51.100.' . $i]); }
    $pxWarn = $CI::proxyWarning($pxStore);
    check('audience : proxy non déclaré (X-Forwarded-For hors TRUSTED_PROXIES) détecté sur la majorité des visites',
        $pxNone === null && $pxWarn !== null && $pxWarn['ip'] === '10.1.2.x' && $pxWarn['n'] === 60
        && $CI::untrustedProxy(['REMOTE_ADDR' => '10.1.2.3']) === null, json_encode([$pxNone, $pxWarn]));

    // ------------------------------------------------ Journée de mesure réglable (heure de changement de la clé du jour)
    $tzP = new DateTimeZone('Europe/Paris');
    $tsAt = static fn (string $local) => (new DateTimeImmutable($local, $tzP))->getTimestamp();
    DeepFind\Settings::set('audience_day_hour', '4');
    DeepFind\Settings::set('audience_day_hour_next', '');
    DeepFind\Settings::set('audience_day_hour_at', '0');
    check('journée de mesure : 4 h par défaut (1 h du matin = veille), heure d\'été et d\'hiver',
        $AU::measureDay($tsAt('2026-11-25 02:00')) === '2026-11-24' && $AU::measureDay($tsAt('2026-11-25 04:00')) === '2026-11-25'
        && $AU::measureDay($tsAt('2026-07-14 03:59')) === '2026-07-13' && $AU::measureDay($tsAt('2026-07-14 04:00')) === '2026-07-14'
        && $AU::dayBounds($tsAt('2026-11-25 10:00')) === [$tsAt('2026-11-25 04:00'), $tsAt('2026-11-26 04:00')]);
    $atSw = $AU::scheduleDayHour(0, $tsAt('2026-11-25 10:00'));
    check('journée de mesure : nouvelle heure appliquée à la bascule suivante (jamais en cours de journée), puis en vigueur',
        $atSw === $tsAt('2026-11-26 04:00') && $AU::dayHour($tsAt('2026-11-26 03:00')) === 4 && $AU::measureDay($tsAt('2026-11-26 03:00')) === '2026-11-25'
        && $AU::dayHour($tsAt('2026-11-26 04:00')) === 0 && $AU::measureDay($tsAt('2026-11-26 04:00')) === '2026-11-26'
        && $AU::measureDay($tsAt('2026-11-26 23:59')) === '2026-11-26' && $AU::measureDay($tsAt('2026-11-27 00:00')) === '2026-11-27', json_encode($atSw));
    $AU::promoteDayHour($tsAt('2026-11-26 05:00'));
    check('journée de mesure : changement échu enregistré comme heure en vigueur', DeepFind\Settings::get('audience_day_hour') === '0'
        && DeepFind\Settings::get('audience_day_hour_next') === '' && $AU::scheduleDayHour(0) === null);
    DeepFind\Settings::set('audience_day_hour', '4');

    // ------------------------------------------------ Parcours d'achat et parcours (Analyse › Parcours), sans cookie
    $JR = DeepFind\Logging\Journeys::class;
    check('parcours : masquage des données personnelles (e-mail, téléphone, carte, IBAN), références produit gardées',
        $JR::mask('jean.dupont@mail.fr 06 12 34 56 78 +33 6 12 34 56 78 4970 1234 5678 9012 FR76 3000 6000 0112 3456 7890 189') === '[e-mail] [téléphone] [téléphone] [carte] [iban]'
        && $JR::mask('C4-PREDATOR 3760123456789 palme 45') === 'C4-PREDATOR 3760123456789 palme 45');
    check('parcours d\'achat : montants du site en centimes', $AU::cents('54,90') === 5490 && $AU::cents('1 234.50 €') === 123450 && $AU::cents('1.234,5') === 123450
        && $AU::cents(19.99) === 1999 && $AU::cents('abc') === 0);
    foreach (['audience_visitors', 'audience_terms', 'audience_products', 'journeys', 'journey_events'] as $tJ) {
        DeepFind\Db::exec("DELETE FROM `$tJ`");
    }
    DeepFind\Settings::set('journeys_enabled', '0');
    [, $cfJ0] = $get("/api/v1/config?key=$key&lang=fr");
    DeepFind\Settings::set('journeys_enabled', '1');
    [, $cfJ1] = $get("/api/v1/config?key=$key&lang=fr");
    check('parcours : réglages envoyés au widget (parcours désactivés par défaut, panier et commandes, dataLayer)',
        ($cfJ0['journey'] ?? null) === false && ($cfJ1['journey'] ?? null) === true && ($cfJ1['events'] ?? null) === true
        && ($cfJ1['commerce']['datalayer'] ?? null) === true, json_encode([$cfJ0['journey'] ?? null, $cfJ1['journey'] ?? null, $cfJ1['commerce'] ?? null]));
    $uaJ = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Parcours/1';
    $uaN = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) SansRecherche/1';
    $jDoc = DeepFind\Meili\MeiliClient::admin()->fetchDocuments(DeepFind\Config::productIndex('fr'), 'in_stock = 1', 1, 0, ['id', 'sku'])[0] ?? null;
    $post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'p' => '/fr/plongee/', 't' => 'Plongée', 'a' => '1'], $uaN); // ne cherche pas
    $post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'p' => '/fr/plongee/?x=1', 't' => 'Plongée sous-marine', 'a' => '0'], $uaJ);
    $post('/api/v1/event', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'e' => 'bar'], $uaJ);
    usleep(200000);
    $noJourneyYet = (int) DeepFind\Db::value('SELECT COUNT(*) FROM journeys');
    $sumJ = static fn () => $AU::summary($todayM, $todayM)['total'];
    $pvBefore = $sumJ()['pageviews'];
    $getUa = static function (string $path, string $ua): array {
        $ch = curl_init(getenv('TEST_BASE_URL') . $path);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_NOPROXY => '*', CURLOPT_HTTPHEADER => ['Origin: http://localhost:8080', 'User-Agent: ' . $ua]]);
        $body = (string) curl_exec($ch);
        return [(int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE), json_decode($body, true)];
    };
    foreach (['ma', 'mas', 'masque'] as $qJ) {
        $getUa("/api/v1/search?key=$key&lang=fr&q=$qJ&sid=sidjour000000001&d=d", $uaJ);
    }
    $getUa("/api/v1/search?key=$key&lang=fr&q=" . rawurlencode('zzqx jean@exemple.fr') . "&sid=sidjour000000002&d=d", $uaJ);
    $post('/api/v1/click', ['key' => $key, 'lang' => 'fr', 'q' => 'masque', 'doc_type' => 'product', 'doc_id' => (string) $jDoc['id'], 'position' => 2,
        'sid' => 'sidjour000000001', 'd' => 'd', 'n' => 'Masque test'], $uaJ);
    $post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'p' => '/fr/masque.html', 't' => 'Masque', 'a' => '1'], $uaJ);
    $post('/api/v1/event', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'e' => 'cart', 'sku' => (string) $jDoc['sku'], 'qty' => 2], $uaJ);
    $post('/api/v1/event', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'e' => 'order', 'tid' => '100045', 'value' => '89,90',
        'items' => json_encode([['sku' => (string) $jDoc['sku'], 'qty' => 2, 'price' => 44.95]])], $uaJ);
    $post('/api/v1/event', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'e' => 'order', 'tid' => '100045', 'value' => '89,90'], $uaJ); // page rechargée
    $post('/api/v1/event', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'e' => 'order', 'value' => '10', 'na' => '1'], $uaJ);     // aperçu : ignoré
    usleep(400000);
    $jRows = DeepFind\Db::all('SELECT * FROM journeys');
    $jEv = $jRows ? $JR::find((int) $jRows[0]['id']) : null;
    $jTypes = array_column($jEv['events'] ?? [], 'type');
    $jSearch = array_values(array_filter($jEv['events'] ?? [], static fn ($e) => $e['type'] === 'search'));
    check('parcours : rien avant la première recherche ; visiteur qui ne cherche pas jamais enregistré ; pages vues d\'avant gardées',
        $noJourneyYet === 0 && count($jRows) === 1 && $jTypes[0] === 'page' && $jTypes[1] === 'bar'
        && ($jEv['events'][0]['data']['path'] ?? '') === '/fr/plongee/' && $jRows[0]['entry_path'] === '/fr/plongee/', json_encode([$noJourneyYet, $jTypes]));
    check('parcours : frappe fusionnée (dernière saisie), recherche masquée, clic, panier, commande comptée une fois',
        array_column(array_column($jSearch, 'data'), 'q') === ['masque', 'zzqx [e-mail]'] && $jSearch[1]['data']['n'] === 0
        && in_array('click', $jTypes, true) && in_array('cart', $jTypes, true) && count(array_keys($jTypes, 'order', true)) === 1
        && (int) $jRows[0]['searches'] === 2 && (int) $jRows[0]['zero_searches'] === 1 && (int) $jRows[0]['orders'] === 1 && (int) $jRows[0]['revenue'] === 8990
        && (int) $jRows[0]['carts'] === 1 && !str_contains(json_encode($jEv), 'jean@'), json_encode([$jTypes, $jSearch, $jRows[0] ?? null]));
    $tJ = $sumJ();
    $termsJ = $AU::topTerms($todayM, $todayM);
    check('parcours d\'achat : compteurs du visiteur (barre, sans résultat, panier, commande) ; page hors audience non comptée',
        $tJ['bar_openers'] === 1 && $tJ['zero_searchers'] === 1 && $tJ['carters'] === 1 && $tJ['buyers'] === 1 && $tJ['revenue'] === 8990
        && $tJ['searcher_buyers'] === 1 && $tJ['abandoners'] === 0 && $tJ['pageviews'] === $pvBefore + 1, json_encode($tJ));
    check('parcours d\'achat : recherches qui rapportent (panier et commande attribués à la dernière recherche, masquée)',
        count($termsJ) === 1 && $termsJ[0]['term'] === 'zzqx [e-mail]' && $termsJ[0]['carts'] === 1 && $termsJ[0]['orders'] === 1 && $termsJ[0]['revenue'] === 8990, json_encode($termsJ));
    check('parcours d\'achat : pas de « ma » ni « mas » dans les recherches comptées',
        DeepFind\Db::value("SELECT COUNT(*) FROM audience_terms WHERE term IN ('ma', 'mas')") == 0
        && (int) DeepFind\Db::value("SELECT searches FROM audience_terms WHERE term = 'masque'") === 1
        && (int) DeepFind\Db::value('SELECT orders FROM audience_products WHERE product_id = ?', [(string) $jDoc['id']]) === 1);
    check('parcours : aucune IP ni navigateur enregistré', !str_contains(json_encode(DeepFind\Db::all('SELECT * FROM journeys')) . json_encode(DeepFind\Db::all('SELECT * FROM journey_events')), 'Mozilla')
        && !str_contains(json_encode(DeepFind\Db::all('SELECT * FROM journeys')), '127.0.0.1'));
    check('parcours : liste filtrée (avec commande, recherche, sans résultat)', $JR::list('order')['total'] === 1 && $JR::list('abandon')['total'] === 0
        && $JR::list('all', 'masque')['total'] === 1 && $JR::list('zero')['total'] === 1 && $JR::list('all', 'introuvable')['total'] === 0);
    $purgedJ = $JR::purge(time() + ($JR::RETENTION_HOURS + 1) * 3600);
    check('parcours : supprimés ' . $JR::RETENTION_HOURS . ' h après leur dernier événement (événements compris)', $purgedJ === 1
        && (int) DeepFind\Db::value('SELECT COUNT(*) FROM journey_events') === 0 && $JR::purge() === 0);
    DeepFind\Settings::set('journeys_enabled', '0');

    // ------------------------------------------------ Ciblage selon la provenance (popins, carrousels)
    $SG = DeepFind\Rules\Segments::class;
    $CA = DeepFind\Rules\Carousels::class;
    $chan = static fn (array $src) => $SG::channel($src);
    check('provenance : canal d\'arrivée (direct, moteurs, publicité, réseaux, e-mail, affiliation, autres sites, campagne)',
        $chan([]) === 'direct' && $chan(['r' => 'www.google.fr']) === 'organic' && $chan(['s' => 'google']) === 'organic' && $chan(['s' => 'google', 'm' => 'cpc']) === 'paid'
        && $chan(['r' => 'www.google.fr', 'ad' => '1']) === 'paid' && $chan(['r' => 'l.facebook.com']) === 'social' && $chan(['s' => 'instagram', 'm' => 'story']) === 'social'
        && $chan(['s' => 'brevo', 'm' => 'email']) === 'email' && $chan(['r' => 'mail.google.com']) === 'email' && $chan(['s' => 'awin', 'm' => 'affiliate']) === 'affiliate'
        && $chan(['r' => 'forum-plongee.fr']) === 'referral' && $chan(['s' => 'salon-nautique']) === 'campaign');
    $segRule = $SG::sanitize(['channels' => ['email', 'inconnu'], 'utm' => [['field' => 'c', 'op' => 'contains', 'text' => ' Soldes '], ['field' => 'x', 'op' => '??', 'text' => 'été'], ['text' => '']]]);
    check('provenance : règle nettoyée (canaux connus, UTM en minuscules), visiteur dans la cible ou non ; règle vide = tout le monde',
        $segRule === ['channels' => ['email'], 'utm' => [['field' => 'c', 'op' => 'contains', 'text' => 'soldes'], ['field' => 's', 'op' => 'contains', 'text' => 'été']]]
        && !$SG::matches($segRule, ['s' => 'newsletter-été', 'm' => 'email', 'c' => 'noel']) && $SG::matches($segRule, ['s' => 'newsletter-été', 'm' => 'email', 'c' => 'soldes-hiver'])
        && $SG::matches($SG::sanitize([]), []) && $SG::sanitize(['channels' => array_keys($SG::CHANNELS)])['channels'] === [], json_encode($segRule, JSON_UNESCAPED_UNICODE));

    // ------------------------------------------------ Recommandations : achetés / regardés ensemble, tendances ; CA par emplacement
    $RC = DeepFind\Rules\Recos::class;
    foreach (['reco_pairs', 'audience_attrib', 'audience_products'] as $tR) {
        DeepFind\Db::exec("DELETE FROM `$tR`");
    }
    $rDocs = DeepFind\Meili\MeiliClient::admin()->fetchDocuments(DeepFind\Config::productIndex('fr'), 'in_stock = 1', 8, 0, ['id', 'sku', 'final_price']);
    $rId = array_column($rDocs, 'id');
    $rSku = array_column($rDocs, 'sku');
    $uaR = 'Mozilla/5.0 (Windows NT 10.0) Recos/1';
    $post('/api/v1/click', ['key' => $key, 'lang' => 'fr', 'q' => 'palme', 'doc_type' => 'product', 'doc_id' => $rId[0], 'position' => 4, 'sid' => 'sidreco000000001', 'd' => 'd', 'n' => 'P0'], $uaR);
    $post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'p' => '/fr/p1.html', 's' => $rSku[1], 'a' => '1'], $uaR); // fiche produit (meta deepfind:sku)
    $post('/api/v1/event', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'e' => 'cart', 'sku' => $rSku[0], 'qty' => 1], $uaR);
    $post('/api/v1/event', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'e' => 'cart', 'sku' => $rSku[2], 'qty' => 1], $uaR);
    $post('/api/v1/event', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'e' => 'order', 'tid' => 'R-1', 'value' => '300',
        'items' => json_encode([['sku' => $rSku[0], 'qty' => 1, 'price' => 100], ['sku' => $rSku[2], 'qty' => 2, 'price' => 100]])], $uaR);
    usleep(400000);
    $attrib = [];
    foreach (DeepFind\Db::all('SELECT placement, product_id, clicks, carts, orders, revenue FROM audience_attrib') as $r) {
        $attrib[$r['placement'] . '|' . $r['product_id']] = [(int) $r['clicks'], (int) $r['carts'], (int) $r['orders'], (int) $r['revenue']];
    }
    check('CA par emplacement : clic dans la recherche puis panier et commande attribués à la recherche ; produit acheté sans clic = navigation du site',
        ($attrib['search|' . $rId[0]] ?? null) === [1, 1, 1, 10000] && ($attrib['direct|' . $rId[2]] ?? null) === [0, 1, 1, 20000], json_encode($attrib));
    $topC = array_map(static fn ($r) => [$r['product_id'], $r['carts'], $r['carts_df'], $r['clicks'], $r['orders'], $r['revenue']], DeepFind\Logging\Audience::topCarted('2000-01-01', '2100-01-01'));
    check('produits les plus mis au panier : ajouts (toutes origines), dont après un clic DeepFind, clics, commandes, CA ; triés par ajouts puis commandes et CA',
        $topC === [[$rId[2], 1, 0, 0, 1, 20000], [$rId[0], 1, 1, 1, 1, 10000]], json_encode($topC));
    check('recommandations : achetés ensemble (même commande) et regardés ensemble (clic, fiche produit, panier du même visiteur)',
        $RC::related('b', [$rId[0]]) === [$rId[2]] && $RC::related('b', [$rId[2]]) === [$rId[0]]
        && in_array($rId[1], $RC::related('v', [$rId[0]]), true) && in_array($rId[2], $RC::related('v', [$rId[1]]), true)
        && $RC::related('v', [$rId[0]], 10, [$rId[1]]) === array_values(array_diff($RC::related('v', [$rId[0]]), [$rId[1]])),
        json_encode([$RC::related('b', [$rId[0]]), $RC::related('v', [$rId[0]])]));
    // carrousels « page panier », ciblés
    [$caCart] = $CA::sanitize(['name' => 'Panier', 'selector' => '#panier', 'source' => 'cart', 'max_items' => 6, 'in_stock_only' => true, 'active' => true], 'fr');
    $cartCtx = $CA::cartContext('fr', ['ci' => $rSku[0], 'ct' => '20,00', 'fs' => '100']); // tous les compléments suffisent : ordre de pertinence
    $pCart = $CA::products('fr', $caCart + ['id' => 0], null, null, false, $cartCtx);
    check('page panier : compléments du panier (achetés ensemble d\'abord), sans les produits du panier ; seuil du site prioritaire',
        $cartCtx['ids'] === [$rId[0]] && $cartCtx['total'] === 2000 && $cartCtx['threshold'] === 10000 && $CA::freeShippingLeft($cartCtx) === 8000
        && ($pCart[0]['id'] ?? '') === $rId[2] && !in_array($rId[0], array_column($pCart, 'id'), true), json_encode([$cartCtx, array_column($pCart, 'id')]));
    $fsHits = [['id' => 'a', 'final_price' => 10], ['id' => 'b', 'final_price' => 40], ['id' => 'c', 'final_price' => 25], ['id' => 'd', 'final_price' => 90]];
    DeepFind\Settings::set('free_shipping_threshold', '49');
    check('livraison offerte : produits qui suffisent d\'abord (ordre de pertinence gardé), seuil de l\'extranet sinon',
        array_column($CA::freeShippingOrder($fsHits, 3000), 'id') === ['b', 'd', 'a', 'c'] && array_column($CA::freeShippingOrder($fsHits, 0), 'id') === ['a', 'b', 'c', 'd']
        && $CA::cartContext('fr', ['ci' => '', 'ct' => '10'])['threshold'] === 4900);
    $idCart = $CA::save('fr', $caCart, null);
    [$caSeg] = $CA::sanitize(['name' => 'E-mail', 'selector' => '#news', 'source' => 'auto', 'max_items' => 4, 'active' => true, 'segments' => ['channels' => ['email']]], 'fr');
    $idSeg = $CA::save('fr', $caSeg, null);
    DeepFind\CacheVersion::bump();
    $fpCart = $CA::forPage('fr', ['page' => '/checkout/cart/', 'history' => null, 'cart' => $CA::cartContext('fr', ['ci' => $rSku[0], 'ct' => '20'])]);
    $fpMail = $CA::forPage('fr', ['page' => '/', 'history' => null, 'segment' => ['s' => 'brevo', 'm' => 'email']]);
    $ids0 = array_column($fpCart['carousels'], 'id');
    $cartIdx = array_search($idCart, $ids0, true);
    check('carrousels : message de livraison offerte (seuil, total, reste) ; carrousel ciblé « e-mail » seulement pour ces visiteurs',
        $cartIdx !== false && ($fpCart['carousels'][$cartIdx]['free_shipping'] ?? null) === ['threshold' => 4900, 'total' => 2000, 'left' => 2900]
        && !in_array($idSeg, $ids0, true) && in_array($idSeg, array_column($fpMail['carousels'], 'id'), true), json_encode([$ids0, $idCart, $idSeg]));
    [, $cfS0] = $getUa("/api/v1/config?key=$key&lang=fr", $uaR);
    [, $cfS1] = $getUa("/api/v1/config?key=$key&lang=fr&src_s=brevo&src_m=email", 'Mozilla/5.0 (Windows NT 10.0) Recos/2');
    [, $cfS2] = $getUa("/api/v1/config?key=$key&lang=fr", 'Mozilla/5.0 (Windows NT 10.0) Recos/2'); // page suivante : provenance retenue
    check('provenance : annoncée au widget (ciblage utilisé, panier demandé), retenue pour la journée sans cookie',
        ($cfS0['segments'] ?? null) === true && ($cfS0['segment']['channel'] ?? '') === 'direct' && ($cfS1['segment']['channel'] ?? '') === 'email'
        && ($cfS2['segment']['channel'] ?? '') === 'email' && ($cfS2['segment']['s'] ?? '') === 'brevo' && ($cfS0['cart_context'] ?? null) === true,
        json_encode([$cfS0['segment'] ?? null, $cfS1['segment'] ?? null, $cfS2['segment'] ?? null]));
    $CA::delete($idCart, 'fr');
    $CA::delete($idSeg, 'fr');
    DeepFind\Settings::set('free_shipping_threshold', '0');

    // ------------------------------------------------ Campagnes de produits à pousser
    $CP = DeepFind\Rules\Campaigns::class;
    DeepFind\Db::exec('DELETE FROM campaigns');
    [$cpBad, $cpErr] = $CP::sanitize(['name' => '', 'items' => [], 'starts_at' => '2026-05-10', 'ends_at' => '2026-05-01']);
    [$cp] = $CP::sanitize(['name' => 'Été', 'active' => '1', 'items' => [$rSku[0], strtolower($rSku[0]), $rSku[2], 'INCONNU-9'], 'objective' => 'Écouler']);
    $idCp = $CP::save('fr', $cp, null);
    $cpStats = $CP::stats($CP::find($idCp, 'fr'), 'fr');
    $plSearch = array_values(array_filter($cpStats['placements'], static fn ($pl) => $pl['placement'] === 'search'))[0] ?? null;
    check('campagnes : nom, produits et dates contrôlés ; SKU en double ignoré', $cpBad === null && count($cpErr) === 3 && $cp['items'] === [$rSku[0], $rSku[2], 'INCONNU-9'], json_encode($cpErr));
    check('campagnes : résultats (CA, commandes, produit introuvable signalé, CA par emplacement)',
        $cpStats['total']['orders'] === 2 && $cpStats['rows'][2]['found'] === false && $cpStats['rows'][0]['found']
        && $plSearch !== null && $plSearch['revenue'] === 10000 && $plSearch['label'] === 'Recherche'
        && $CP::status($CP::find($idCp, 'fr')) === 'current', json_encode([$cpStats['total'], $cpStats['placements']]));
    $CP::delete($idCp, 'fr');
    // campagne par règles (comme les boosts) : produits du catalogue qui remplissent les conditions, en plus de la liste
    $cpDoc = DeepFind\Meili\MeiliClient::admin()->fetchDocuments(DeepFind\Config::productIndex('fr'), 'id = ' . json_encode((string) $rId[0]), 1, 0, ['id', 'sku', 'brand'])[0] ?? [];
    [$cpR, $cpRErr] = $CP::sanitize(['name' => 'Par marque', 'active' => '1', 'items' => [], 'match' => 'all',
        'conditions' => [['field' => 'brand', 'op' => 'in', 'values' => [(string) ($cpDoc['brand'] ?? '')]], ['field' => 'nope', 'op' => 'in', 'values' => ['x']]]], 'fr');
    [$cpNone, $cpNoneErr] = $CP::sanitize(['name' => 'Vide', 'items' => [], 'conditions' => []], 'fr');
    $idCpR = $CP::save('fr', $cpR, null);
    $cpRFound = $CP::find($idCpR, 'fr');
    $cpRStats = $CP::stats($cpRFound, 'fr');
    $cpRSkus = array_column($cpRStats['rows'], 'sku');
    $brandCount = count(DeepFind\Meili\MeiliClient::admin()->fetchDocuments(DeepFind\Config::productIndex('fr'), 'brand = ' . json_encode((string) ($cpDoc['brand'] ?? '')), 1000, 0, ['id']));
    check('campagnes : produits par règles (marque ; champ inconnu ignoré ; ni produit ni règle refusé ; totaux sur tous les produits)',
        $cpR !== null && $cpRErr === [] && $cpRFound['conditions'] === [['field' => 'brand', 'op' => 'in', 'values' => [(string) $cpDoc['brand']]]] && $cpRFound['match_all'] === true
        && $cpNone === null && str_contains(implode(' ', $cpNoneErr), 'ou une règle') && $cpRStats['rule']['count'] === $brandCount && $brandCount > 0
        && in_array((string) $cpDoc['sku'], $cpRSkus, true) && array_filter($cpRStats['rows'], static fn ($r) => !$r['rule']) === [] && $cpRStats['total']['orders'] >= 1,
        json_encode([$cpRErr, $cpRStats['rule'], $cpRStats['total'], $brandCount, $cpDoc]));
    $CP::delete($idCpR, 'fr');
    // tendances (après les campagnes : les totaux par produit sont remplacés par des données de test)
    $mDay = $AU::measureDay();
    DeepFind\Db::exec('DELETE FROM audience_products');
    foreach ([[$rId[3], 0, 20], [$rId[4], 30, 20], [$rId[5], 0, 2]] as [$tid, $old, $new]) { // produit, intérêt d'avant (4 semaines), intérêt récent
        if ($old > 0) {
            $AU::product($tid, '', ['clicks' => $old], date('Y-m-d', strtotime($mDay . ' -14 days')));
        }
        $AU::product($tid, '', ['clicks' => $new], $mDay);
    }
    DeepFind\Store\Store::get()->delete('reco:trend:' . DeepFind\Project::id() . ':' . $mDay . ':48');
    check('recommandations : tendances (intérêt qui monte, pas seulement élevé ; trop peu d\'activité ignorée)', $RC::trending() === [$rId[3], $rId[4]], json_encode($RC::trending()));


    // ------------------------------------------------ Notifications (Web Push) : chiffrement, abonnement, envoi, statistiques
    $WP = DeepFind\Push\WebPush::class;
    $PU = DeepFind\Push\Push::class;
    // vecteur officiel de la RFC 8291 (chiffrement aes128gcm) : le message produit doit être identique, octet pour octet
    $asV = $WP::privateFromRaw($WP::b64uDecode('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw'), $WP::b64uDecode('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8'));
    $uaV = 'BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4';
    $vecBody = $WP::encrypt('When I grow up, I want to be a watermelon', $uaV, 'BTBZMqHH6r4Tts7J_aSIgg', $WP::b64uDecode('DGv6ra1nlYgDCS1FRnbzlw'), $asV);
    check('notifications : chiffrement conforme au vecteur officiel (RFC 8291) et déchiffrable par le navigateur',
        $WP::b64u($vecBody) === 'DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN'
        && $WP::decrypt($vecBody, $WP::privateFromRaw($WP::b64uDecode('q1dXpw3UpT5VOmu_cf_v6ih07Aems3njxI-JWgLcM94'), $WP::b64uDecode($uaV)), 'BTBZMqHH6r4Tts7J_aSIgg') === 'When I grow up, I want to be a watermelon');
    $vapidOk = static function (string $header, string $aud) use ($WP): bool {
        if (!preg_match('/^vapid t=([^.]+)\.([^.]+)\.([^,]+), k=(.+)$/', $header, $m)) {
            return false;
        }
        $raw = $WP::b64uDecode($m[3]);
        $int = static function (string $x): string { $x = ltrim($x, "\0"); return (ord($x[0]) & 0x80) ? "\0" . $x : $x; };
        [$r, $s] = [$int(substr($raw, 0, 32)), $int(substr($raw, 32))];
        $der = "\x30" . chr(4 + strlen($r) + strlen($s)) . "\x02" . chr(strlen($r)) . $r . "\x02" . chr(strlen($s)) . $s;
        $claims = json_decode($WP::b64uDecode($m[2]), true);
        return openssl_verify($m[1] . '.' . $m[2], $der, $WP::publicFromRaw($WP::b64uDecode($m[4])), OPENSSL_ALGO_SHA256) === 1
            && ($claims['aud'] ?? '') === $aud && ($claims['exp'] ?? 0) > time() && $m[4] === $WP::vapid()['public'];
    };
    check('notifications : clés VAPID de l\'installation (privée chiffrée en base), signature ES256 valide',
        strlen($WP::b64uDecode($WP::vapid()['public'])) === 65 && $WP::vapid() === $WP::vapid() && !str_contains(DeepFind\Settings::get('push_vapid_private'), 'BEGIN')
        && $vapidOk($WP::vapidHeader('https://fcm.googleapis.com/fcm/send/x', 'mailto:test@example.com'), 'https://fcm.googleapis.com'));
    foreach (['push_subscriptions', 'push_campaigns', 'push_stats'] as $tP) {
        DeepFind\Db::exec("DELETE FROM `$tP`");
    }
    DeepFind\Settings::set('push_enabled', '0');
    [, $cfP0] = $getUa("/api/v1/config?key=$key&lang=fr", 'Mozilla/5.0 (Linux; Android 14) Push/1');
    DeepFind\Settings::set('push_enabled', '1');
    DeepFind\Settings::set('push_devices', 'phone');
    DeepFind\Settings::set('push_form', 'bell');
    [, $cfP1] = $getUa("/api/v1/config?key=$key&lang=fr", 'Mozilla/5.0 (Linux; Android 14) Push/1');
    check('notifications : invitation annoncée au widget seulement si activée (forme, appareils, iPhone exclus par défaut, clé publique)',
        ($cfP0['push'] ?? null) === false && ($cfP1['push']['form'] ?? '') === 'bell' && ($cfP1['push']['devices'] ?? '') === 'phone'
        && ($cfP1['push']['exclude_ios'] ?? null) === true && ($cfP1['push']['bell_hide'] ?? null) === true && ($cfP1['push']['key'] ?? '') === $WP::vapid()['public'] && ($cfP1['push']['sw'] ?? '') === '/sw.js',
        json_encode($cfP1['push'] ?? null));
    check('notifications : réglages contrôlés (chemin du sw.js, couleurs, CSS sans balises)', $PU::swPath('../../etc/passwd') === '/sw.js' && $PU::swPath('static/js/sw.js') === '/static/js/sw.js'
        && $PU::swPath('/sw.php') === '/sw.js' && $PU::color('red', '#000000') === '#000000' && $PU::css('<script>x</script>.a{color:red}@import url(x)') === 'x.a{color:red} url(x)');
    // deux « navigateurs » abonnés au faux service d'envoi, puis un message
    $pushLog = __DIR__ . '/_tmp/push.log';
    @unlink($pushLog);
    $pushSrv = proc_open(['php', '-S', '127.0.0.1:7796', __DIR__ . '/fake-push.php'], [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pushPipes, null,
        ['FAKE_PUSH_LOG' => $pushLog, 'PATH' => getenv('PATH')]);
    usleep(400000);
    $browsers = [];
    foreach (['ok', 'gone'] as $kind) {
        $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $browsers[$kind] = ['key' => $k, 'p256dh' => $WP::b64u($WP::rawPublic($k)), 'auth' => $WP::b64u(random_bytes(16)), 'endpoint' => 'http://127.0.0.1:7796/' . $kind . '/' . bin2hex(random_bytes(4))];
    }
    $subCodes = [];
    // deuxième clé du projet (ex. site de recette) : l'abonné « ok » s'inscrit avec elle, ses messages doivent la reprendre
    $key2 = DeepFind\Security\ApiKeys::create('Recette notifications', 'localhost', 'fr');
    foreach ($browsers as $kind => $br) {
        $subCodes[] = $post('/api/v1/push/subscribe', ['key' => $kind === 'ok' ? $key2 : $key, 'lang' => 'fr', 'endpoint' => $br['endpoint'], 'p256dh' => $br['p256dh'], 'auth' => $br['auth'],
            'd' => 'm', 'src_s' => 'brevo', 'src_m' => 'email'], 'Mozilla/5.0 (Linux; Android 14) Push/' . $kind);
    }
    $subCodes[] = $post('/api/v1/push/subscribe', ['key' => $key, 'lang' => 'fr', 'endpoint' => 'javascript:alert(1)', 'p256dh' => 'x', 'auth' => 'y', 'd' => 'm'], 'Mozilla/5.0 Push/bad');
    $post('/api/v1/push/event', ['key' => $key, 'lang' => 'fr', 'e' => 'iv'], 'Mozilla/5.0 Push/ev');
    $post('/api/v1/push/event', ['key' => $key, 'lang' => 'fr', 'e' => 'ig'], 'Mozilla/5.0 Push/ev');
    usleep(300000);
    $pStats = $PU::stats(1);
    check('notifications : abonnements (téléphone, provenance e-mail) ; adresse invalide refusée ; statistiques de l\'invitation',
        $subCodes === [200, 200, 422] && $PU::counts('fr')['phone'] === 2 && (int) DeepFind\Db::value("SELECT COUNT(*) FROM push_subscriptions WHERE channel = 'email'") === 2
        && $pStats['sub'] === 2 && $pStats['iv'] === 1 && $pStats['ig'] === 1, json_encode([$subCodes, $pStats]));
    [$pcBad, $pcErr] = $PU::sanitize(['title' => '', 'url' => 'javascript:x', 'when' => 'at', 'scheduled_at' => '']);
    [$pc] = $PU::sanitize(['title' => 'Soldes -20 %', 'body' => 'Jusqu\'à dimanche', 'url' => '/promotions.html', 'devices' => 'phone', 'channels' => ['email', 'nope'], 'when' => 'now']);
    $idPc = $PU::save('fr', $pc, null);
    check('notifications : message contrôlé (titre, lien, date), envoi « maintenant » programmé', $pcBad === null && count($pcErr) === 3 && $pc['status'] === 'scheduled'
        && $pc['channels'] === ['email'] && $PU::audience($pc, 'fr') === 2, json_encode($pcErr));
    $nSent = $PU::runDue();
    usleep(200000);
    $reqs = array_map(static fn ($l) => json_decode($l, true), array_filter(explode("\n", (string) @file_get_contents($pushLog))));
    $okReq = array_values(array_filter($reqs, static fn ($r) => str_starts_with($r['path'], '/ok/')))[0] ?? null;
    $payloadP = $okReq ? json_decode($WP::decrypt(base64_decode($okReq['body']), $browsers['ok']['key'], $browsers['ok']['auth']), true) : null;
    $pcAfter = $PU::find($idPc, 'fr');
    check('notifications : envoi chiffré reçu et lu par le navigateur abonné (titre, texte, lien, clé de son abonnement) ; signature VAPID valide',
        $nSent === 1 && count($reqs) === 2 && $okReq['encoding'] === 'aes128gcm' && $vapidOk($okReq['auth'], 'http://127.0.0.1:7796')
        && ($payloadP['t'] ?? '') === 'Soldes -20 %' && ($payloadP['b'] ?? '') === 'Jusqu\'à dimanche' && ($payloadP['u'] ?? '') === '/promotions.html'
        && ($payloadP['c'] ?? 0) === $idPc && ($payloadP['k'] ?? '') === $key2, json_encode([$nSent, count($reqs), $payloadP]));
    check('notifications : abonnement expiré (410) supprimé, message marqué envoyé ; nouvel essai sans effet',
        $pcAfter['status'] === 'sent' && $pcAfter['sent'] === 1 && $pcAfter['failed'] === 1 && $PU::counts('fr')['total'] === 1 && $PU::runDue() === 0, json_encode($pcAfter));
    $post('/api/v1/push/event', ['key' => $key, 'lang' => 'fr', 'c' => $idPc, 'e' => 's', 's' => $payloadP['s'] ?? 0, 'g' => $payloadP['g'] ?? ''], 'Mozilla/5.0 Push/sw');
    $post('/api/v1/push/event', ['key' => $key, 'lang' => 'fr', 'c' => $idPc, 'e' => 'c', 's' => $payloadP['s'] ?? 0, 'g' => $payloadP['g'] ?? ''], 'Mozilla/5.0 Push/sw');
    $post('/api/v1/push/event', ['key' => $key, 'lang' => 'fr', 'c' => $idPc, 'e' => 'c', 's' => $payloadP['s'] ?? 0, 'g' => 'falsifiee0000000'], 'Mozilla/5.0 Push/sw');
    usleep(300000);
    $subOk = DeepFind\Db::one('SELECT id, sent, shown, clicks, last_click_at, browser, os FROM push_subscriptions WHERE endpoint_hash = ?', [hash('sha256', $browsers['ok']['endpoint'])]);
    $psbList = $PU::subscribers('fr', ['device' => 'phone', 'status' => 'active']);
    check('notifications : compteurs par appareil (reçu, affiché, cliqué ; signature falsifiée ignorée), liste des abonnés masquée',
        $subOk !== null && (int) $subOk['sent'] === 1 && (int) $subOk['shown'] === 1 && (int) $subOk['clicks'] === 1 && $subOk['last_click_at'] !== null
        && $psbList['total'] === 1 && str_contains($psbList['rows'][0]['endpoint_masked'], '****') && str_contains($psbList['rows'][0]['key_masked'], '****')
        && !isset($psbList['rows'][0]['endpoint']) && !str_contains(json_encode($psbList), $browsers['ok']['p256dh']), json_encode([$subOk, $psbList['rows'][0] ?? null]));
    check('notifications : navigateur et système reconnus (famille seulement)', $PU::browserOf('Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36') === 'Chrome'
        && $PU::osOf('Mozilla/5.0 (Linux; Android 14; Pixel 8) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36') === 'Android'
        && $PU::browserOf('Mozilla/5.0 (iPhone; CPU iPhone OS 17_4 like Mac OS X) AppleWebKit/605.1.15 Version/17.4 Mobile/15E148 Safari/604.1') === 'Safari'
        && $PU::browserOf('Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0 Safari/537.36 Edg/131.0') === 'Edge'
        && $PU::browserOf('Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0') === 'Firefox' && $PU::mask('abc') === '********');
    @unlink($pushLog);
    $dupId = $PU::duplicate($idPc, 'fr');
    $dup = $dupId ? $PU::find($dupId, 'fr') : null;
    check('notifications : message envoyé dupliqué en brouillon (texte, image, lien, destinataires ; compteurs à zéro)', $dup !== null && $dupId !== $idPc
        && $dup['status'] === 'draft' && $dup['title'] === 'Soldes -20 % (copie)' && $dup['body'] === $PU::find($idPc, 'fr')['body'] && $dup['url'] === '/promotions.html'
        && $dup['sent'] === 0 && $dup['clicks'] === 0 && $dup['sent_at'] === null && $PU::duplicate(999999, 'fr') === null, json_encode($dup));
    $PU::delete((int) $dupId, 'fr');
    $testCode = $PU::sendTest((int) $subOk['id'], 'fr');
    usleep(200000);
    $testReq = json_decode((string) strtok((string) @file_get_contents($pushLog), "\n"), true);
    $testPayload = $testReq ? json_decode($WP::decrypt(base64_decode($testReq['body']), $browsers['ok']['key'], $browsers['ok']['auth']), true) : null;
    $PU::setActive((int) $subOk['id'], 'fr', false);
    $audPaused = $PU::audience(['devices' => 'all', 'channels' => []], 'fr');
    $PU::setActive((int) $subOk['id'], 'fr', true);
    check('notifications : envoi de test à un abonné (reçu et lisible) ; abonné en pause exclu des envois, puis réactivé',
        $testCode === 201 && ($testPayload['t'] ?? '') === 'Test DeepFind' && $audPaused === 0 && $PU::audience(['devices' => 'all', 'channels' => []], 'fr') === 1,
        json_encode([$testCode, $testPayload, $audPaused]));
    // groupe de test : appareil nommé, reçoit les essais même en pause, sans toucher au message ni aux compteurs
    $grpEmpty = $PU::sendToTesters('fr');
    $grpErr = $PU::setTester((int) $subOk['id'], 'fr', true, "  iPhone   de <b>Paul</b>  ");
    $PU::setActive((int) $subOk['id'], 'fr', false);
    $pcBefore = $PU::find($idPc, 'fr');
    $subBefore = DeepFind\Db::one('SELECT sent, shown, clicks FROM push_subscriptions WHERE id = ?', [(int) $subOk['id']]);
    @unlink($pushLog);
    $grp = $PU::sendToTesters('fr', ['title' => 'Essai promo', 'body' => 'Texte essai', 'url' => '/essai.html', 'image' => '']);
    usleep(200000);
    $grpReq = json_decode((string) strtok((string) @file_get_contents($pushLog), "\n"), true);
    $grpPayload = $grpReq ? json_decode($WP::decrypt(base64_decode($grpReq['body']), $browsers['ok']['key'], $browsers['ok']['auth']), true) : null;
    $grpList = $PU::subscribers('fr', ['group' => 'test']);
    $subAfterGrp = DeepFind\Db::one('SELECT sent, shown, clicks FROM push_subscriptions WHERE id = ?', [(int) $subOk['id']]);
    check('notifications : groupe de test (vide → rien ; appareil nommé ; essai reçu même en pause ; message et compteurs inchangés ; filtre)',
        $grpEmpty['targeted'] === 0 && $grpErr === null && $grp === ['targeted' => 1, 'sent' => 1, 'failed' => 0, 'gone' => 0]
        && ($grpPayload['t'] ?? '') === 'Essai promo' && ($grpPayload['u'] ?? '') === '/essai.html' && !isset($grpPayload['c']) && !isset($grpPayload['s'])
        && $PU::find($idPc, 'fr') == $pcBefore && $subAfterGrp == $subBefore && $PU::testers('fr') === 1
        && $grpList['total'] === 1 && $grpList['rows'][0]['label'] === 'iPhone de <b>Paul</b>' && $PU::subscribers('fr', ['group' => 'test', 'device' => 'desktop'])['total'] === 0
        && $PU::setTester(999999, 'fr', true) === 'Abonné introuvable.', json_encode([$grpEmpty, $grpErr, $grp, $grpPayload, $grpList['rows'][0]['label'] ?? null]));
    $PU::setTester((int) $subOk['id'], 'fr', false);
    $PU::setActive((int) $subOk['id'], 'fr', true);
    check('notifications : retrait du groupe de test (nom effacé)', $PU::testers('fr') === 0
        && DeepFind\Db::value('SELECT label FROM push_subscriptions WHERE id = ?', [(int) $subOk['id']]) === '');
    $unsub = $post('/api/v1/push/unsubscribe', ['key' => $key, 'lang' => 'fr', 'endpoint' => $browsers['ok']['endpoint']], 'Mozilla/5.0 Push/ok');
    usleep(300000);
    $pcAfter = $PU::find($idPc, 'fr');
    check('notifications : affichage et clic signalés par le service worker ; désabonnement', $pcAfter['shown'] === 1 && $pcAfter['clicks'] === 1
        && $unsub === 200 && $PU::counts('fr')['total'] === 0 && $PU::stats(1)['uns'] === 1, json_encode($pcAfter));
    proc_terminate($pushSrv);
    DeepFind\Db::exec('DELETE FROM api_keys WHERE public_key = ?', [$key2]);
    DeepFind\Settings::set('push_enabled', '0');
    DeepFind\Settings::set('push_form', 'banner_bottom');

    // ------------------------------------------------ Flux protégé par mot de passe (.htaccess) et test de connexion
    $SE = DeepFind\Security\Secrets::class;
    $encA = $SE::encrypt('s3cret');
    check('flux : mot de passe chiffré (illisible sans APP_SECRET, valeur abîmée refusée)', $SE::decrypt($encA) === 's3cret' && $encA !== $SE::encrypt('s3cret')
        && !str_contains($encA, 's3cret') && $SE::decrypt($encA, 'autre-secret') === null && $SE::decrypt('v1:' . base64_encode('abîmé')) === null && $SE::decrypt(null) === null);
    $feedSrv = proc_open(['php', '-S', '127.0.0.1:7797', __DIR__ . '/fake-feed.php'], [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $feedPipes);
    usleep(400000);
    $FF = DeepFind\Import\FeedFetcher::class;
    $fb = 'http://127.0.0.1:7797';
    $rOpen = $FF::check([], "$fb/open/feed.xml");
    check('flux : test de connexion, fichier libre (HTTP 200, XML, taille)', $rOpen['ok'] && $rOpen['status'] === 200 && !$rOpen['protected'] && !str_contains(implode(' ', $rOpen['details']), 'Redirigé')
        && in_array('Contenu : XML.', $rOpen['details'], true) && (bool) preg_grep('/^Taille : /', $rOpen['details']), json_encode($rOpen));
    $rNoPw = $FF::check([], "$fb/protected/feed.xml");
    check('flux : protégé sans identifiants → 401 expliqué', !$rNoPw['ok'] && $rNoPw['status'] === 401 && $rNoPw['protected'] && str_contains($rNoPw['message'], 'renseignez'), json_encode($rNoPw));
    $rBad = $FF::check(['auth_user' => 'flux', 'auth_password_plain' => 'faux'], "$fb/protected/feed.xml");
    check('flux : mauvais mot de passe → refusé', !$rBad['ok'] && $rBad['status'] === 401 && str_contains($rBad['message'], 'refusé'), json_encode($rBad));
    $rGood = $FF::check(['auth_user' => 'flux', 'auth_password' => $encA], "$fb/protected/feed.xml");
    check('flux : bons identifiants (mot de passe chiffré en base) → 200, protection acceptée', $rGood['ok'] && $rGood['status'] === 200
        && str_contains($rGood['message'], 'protection par mot de passe acceptée') && (bool) preg_grep('/^Taille : /', $rGood['details']), json_encode($rGood));
    $rUseless = $FF::check(['auth_user' => 'flux', 'auth_password_plain' => 'x'], "$fb/open/feed.xml");
    check('flux : identifiants sur un flux non protégé signalés', $rUseless['ok'] && str_contains($rUseless['message'], 'pas demandé de mot de passe'), json_encode($rUseless));
    $rHtml = $FF::check([], "$fb/open/page.html");
    $rGz = $FF::check([], "$fb/open/feed.xml.gz");
    $r404 = $FF::check([], "$fb/absent.xml");
    $rRedir = $FF::check([], "$fb/redirect");
    $rDown = $FF::check([], 'http://127.0.0.1:7796/feed.xml');
    $rLocal = $FF::check([], 'samples/products_fr.xml');
    check('flux : page HTML, .gz, 404, redirection, serveur injoignable, fichier local',
        !$rHtml['ok'] && (bool) preg_grep('/page HTML/', $rHtml['details']) && $rGz['ok'] && (bool) preg_grep('/compressé/', $rGz['details'])
        && $r404['status'] === 404 && str_contains($r404['message'], 'introuvable') && $rRedir['ok'] && (bool) preg_grep('/Redirigé vers/', $rRedir['details'])
        && !$rDown['ok'] && $rDown['status'] === 0 && str_contains($rDown['message'], 'injoignable') && $rLocal['ok'],
        json_encode([$rHtml['ok'], $rGz['details'], $r404['message'], $rRedir['details'], $rDown['message'], $rLocal['message']]));
    $dl = $FF::fetch(['code' => 'test_auth', 'url' => "$fb/protected/feed.xml", 'auth_user' => 'flux', 'auth_password' => $encA], 'full');
    check('flux : import d\'un flux protégé (téléchargement avec identifiants)', is_file($dl) && str_contains((string) file_get_contents($dl), '<products>'));
    try {
        $FF::fetch(['code' => 'test_auth', 'url' => "$fb/protected/feed.xml"], 'full');
        check('flux : import sans identifiants refusé et expliqué', false);
    } catch (RuntimeException $e) {
        check('flux : import sans identifiants refusé et expliqué', str_contains($e->getMessage(), 'HTTP 401') && str_contains($e->getMessage(), 'mot de passe'), $e->getMessage());
    }
    @unlink($dl);
    proc_terminate($feedSrv);

    // ------------------------------------------------ Filtres par page (Optimisations › Filtres par page)
    $PR = DeepFind\Rules\PageRules::class;
    check('filtres par page : adresse normalisée (domaine, paramètres, majuscules, encodage)',
        $PR::normalizePath('https://www.example.com/FR/Nautisme/Kayak.html?x=1#y') === '/fr/nautisme/kayak.html'
        && $PR::normalizePath('fr/plong%C3%A9e') === '/fr/plongée');
    check('filtres par page : comparaisons d\'adresse', $PR::urlMatches(['match' => 'contains', 'text' => '/nautisme/'], '/fr/nautisme/kayak.html')
        && $PR::urlMatches(['match' => 'starts', 'text' => '/fr/NAUT'], '/fr/nautisme') && $PR::urlMatches(['match' => 'ends', 'text' => '.html'], '/a/b.html')
        && $PR::urlMatches(['match' => 'equals', 'text' => '/fr/nautisme/'], '/fr/nautisme') && !$PR::urlMatches(['match' => 'equals', 'text' => '/fr/nautisme'], '/fr/nautisme/kayak')
        && !$PR::urlMatches(['match' => 'contains', 'text' => ''], '/x'));
    [$prBad, $prErr] = $PR::sanitize(['name' => '', 'urls' => [['match' => 'contains', 'text' => '  ']], 'conditions' => []], 'fr');
    check('filtres par page : nom, adresse et condition obligatoires', $prBad === null && count($prErr) === 3, json_encode($prErr));
    [$prOk] = $PR::sanitize(['name' => 'C4', 'active' => true, 'action' => 'prefilter', 'label' => 'Marque C4', 'match' => 'all',
        'urls' => [['match' => 'contains', 'text' => '/c4/'], ['match' => 'contains', 'text' => 'https://www.example.com/fr/marque-c4.html']],
        'conditions' => [['field' => 'brand', 'op' => 'in', 'values' => ['C4']]]], 'fr');
    check('filtres par page : adresse complète réduite au chemin', $prOk !== null && $prOk['urls'][1]['text'] === '/fr/marque-c4.html', json_encode($prOk));
    DeepFind\Db::exec('DELETE FROM page_rules');
    DeepFind\Settings::set('same_query_per_minute', '500'); // même recherche répétée : pas de refus anti-robots ici
    $idC4 = $PR::save('fr', $prOk, null);
    $idAll = $PR::save('fr', ['name' => 'Tout sauf C4', 'active' => true, 'action' => 'exclude', 'label' => '', 'match_all' => true,
        'urls' => [['match' => 'starts', 'text' => '/']], 'conditions' => [['field' => 'brand', 'op' => 'in', 'values' => ['C4']]]], null);
    check('filtres par page : la 1re règle de la liste qui correspond s\'applique', ($PR::match('fr', '/fr/c4/palmes.html')['id'] ?? 0) === $idC4
        && ($PR::match('fr', '/fr/autre.html')['id'] ?? 0) === $idAll && $PR::match('fr', '') === null);
    [, $dAll] = $get("/api/v1/search?key=$key&q=palme&limit=48&posts=0");
    [, $dPre] = $get("/api/v1/search?key=$key&q=palme&limit=48&posts=0&page=" . rawurlencode('/fr/c4/palmes.html'));
    $brandsPre = array_values(array_unique(array_column($dPre['products'] ?? [], 'brand')));
    check('filtres par page : filtre pré-coché (seule la marque C4, bandeau envoyé au widget)', $brandsPre === ['C4'] && $dPre['total'] < $dAll['total']
        && ($dPre['page_filter']['label'] ?? '') === 'Marque C4' && ($dPre['page_filter']['off'] ?? true) === false
        && !array_key_exists('page_filter', $dAll) || $dAll['page_filter'] === null, json_encode([$brandsPre, $dPre['total'] ?? null, $dAll['total'] ?? null, $dPre['page_filter'] ?? null]));
    $brandFacet = array_values(array_filter($dPre['facets'] ?? [], static fn ($f) => $f['code'] === 'brand'))[0]['values'] ?? [];
    check('filtres par page : filtres du widget limités aux produits de la règle', array_column($brandFacet, 'value') === ['C4'], json_encode(array_column($dPre['facets'] ?? [], 'code')) . json_encode(array_column($dAll['facets'] ?? [], 'code')));
    [, $dOff] = $get("/api/v1/search?key=$key&q=palme&limit=48&posts=0&pr=0&page=" . rawurlencode('/fr/c4/palmes.html'));
    check('filtres par page : filtre pré-coché retiré par le visiteur = tout le catalogue', $dOff['total'] === $dAll['total'] && ($dOff['page_filter']['off'] ?? false) === true);
    [, $dEx] = $get("/api/v1/search?key=$key&q=palme&limit=48&posts=0&page=" . rawurlencode('/fr/autre.html'));
    check('filtres par page : exclusion (aucun produit C4)', !in_array('C4', array_column($dEx['products'] ?? [], 'brand'), true) && $dEx['total'] > 0
        && $dEx['total'] === $dAll['total'] - $dPre['total'] && ($dEx['page_filter'] ?? null) === null, json_encode([$dEx['total'] ?? null]));
    $PR::reorder('fr', [$idAll, $idC4]);
    $PR::setActive($idAll, 'fr', false);
    $onlyRule = $PR::find($idC4, 'fr');
    $onlyRule['action'] = 'only';
    $PR::save('fr', $onlyRule, $idC4);
    [, $dOnly] = $get("/api/v1/search?key=$key&q=palme&limit=48&posts=0&pr=0&page=" . rawurlencode('/fr/c4/palmes.html'));
    check('filtres par page : « uniquement » ne peut pas être retiré ; règle inactive ignorée ; ordre modifiable',
        array_values(array_unique(array_column($dOnly['products'] ?? [], 'brand'))) === ['C4'] && ($dOnly['page_filter'] ?? null) === null
        && $PR::match('fr', '/fr/autre.html') === null && array_column($PR::all('fr'), 'id') === [$idAll, $idC4]);
    // « contient » / « ne contient pas » : valeurs du catalogue qui contiennent le texte (même au milieu d'un mot, sans accents)
    [$prC] = $PR::sanitize(['name' => 'Cressi', 'active' => true, 'action' => 'only', 'match' => 'all', 'urls' => [['match' => 'contains', 'text' => '/contient/']],
        'conditions' => [['field' => 'brand', 'op' => 'contains', 'values' => ['RÉSS']]]], 'fr');
    [$crC] = $CR::sanitizeRules([['match' => 'all', 'conditions' => [['field' => 'brand', 'op' => 'contains', 'values' => ['ress']], ['field' => 'in_stock', 'op' => 'contains', 'values' => ['1']]]]], 'fr', true);
    check('filtres par page : « contient » enregistré (champ oui/non : « est »), refusé hors règles de page',
        $prC !== null && $prC['conditions'] === [['field' => 'brand', 'op' => 'contains', 'values' => ['RÉSS']]]
        && $crC[0]['conditions'][1]['op'] === 'in' && $CR::sanitizeRules([['match' => 'all', 'conditions' => [['field' => 'brand', 'op' => 'contains', 'values' => ['x']]]]], 'fr')[0][0]['conditions'][0]['op'] === 'in');
    $idCont = $PR::save('fr', $prC, null);
    $PR::reorder('fr', [$idCont]);
    [, $dCont] = $get("/api/v1/search?key=$key&q=palme&limit=48&posts=0&page=" . rawurlencode('/fr/contient/x.html'));
    $brandsCont = array_values(array_unique(array_column($dCont['products'] ?? [], 'brand')));
    $notRule = $PR::find($idCont, 'fr');
    $notRule['conditions'][0]['op'] = 'not_contains';
    $PR::save('fr', $notRule, $idCont);
    [, $dNot] = $get("/api/v1/search?key=$key&q=palme&limit=48&posts=0&page=" . rawurlencode('/fr/contient/x.html'));
    $noneRule = $PR::find($idCont, 'fr');
    $noneRule['conditions'][0] = ['field' => 'brand', 'op' => 'contains', 'values' => ['zzzz']];
    $PR::save('fr', $noneRule, $idCont);
    [, $dNone] = $get("/api/v1/search?key=$key&q=palme&limit=48&posts=0&page=" . rawurlencode('/fr/contient/x.html'));
    check('filtres par page : contient / ne contient pas / aucun texte trouvé', $brandsCont === ['CRESSI'] && ($dNot['total'] ?? 0) > 0
        && !in_array('CRESSI', array_column($dNot['products'] ?? [], 'brand'), true) && ($dNone['total'] ?? -1) === 0,
        json_encode([$brandsCont, $dNot['total'] ?? null, $dNone['total'] ?? null]));
    DeepFind\Db::exec('DELETE FROM page_rules');
    DeepFind\Settings::set('same_query_per_minute', '15');
    DeepFind\CacheVersion::bump();

    // ------------------------------------------------ Bannières du site (Recommandations › Bannières du site)
    $SB = DeepFind\Rules\SiteBanners::class;
    DeepFind\Db::exec('DELETE FROM site_banners');
    DeepFind\Db::exec('DELETE FROM site_banner_stats');
    [$sbBad, $sbErr] = $SB::sanitize(['name' => ' ', 'pages' => 'custom', 'selector' => '#a{x}', 'mode' => 'visual', 'image_desktop' => '']);
    check('bannières du site : nom, pages, emplacement valide et image obligatoires', $sbBad === null && count($sbErr) === 4, json_encode($sbErr));
    [$sbA] = $SB::sanitize(['name' => 'Soldes accueil', 'active' => true, 'pages' => 'custom', 'home' => true, 'selector' => ' #maincontent  .top ',
        'insert_mode' => 'n-importe', 'device' => 'mobile', 'css_class' => 'promo  mb-4 <script> promo', 'custom_css' => '<style>.promo{color:red}</style>@import url(x.css); .x{background:url(javascript:alert(1))}',
        'mode' => 'visual', 'image_desktop' => 'https://cdn.example.com/a.jpg', 'link_url' => 'https://www.example.com/soldes', 'link_target' => '_blank',
        'duration' => 'period', 'starts_at' => date('Y-m-d', time() - 86400), 'ends_at' => date('Y-m-d', time() + 86400)]);
    check('bannières du site : valeurs nettoyées (sélecteur, position par défaut, classes, CSS, cible)', $sbA !== null && $sbA['selector'] === '#maincontent .top'
        && $sbA['insert_mode'] === 'prepend' && $sbA['css_class'] === 'promo mb-4' && !str_contains($sbA['custom_css'], 'style') && !str_contains($sbA['custom_css'], '@import')
        && !str_contains($sbA['custom_css'], 'javascript') && str_contains($sbA['custom_css'], '.promo{color:red}') && $sbA['link_target'] === '_blank' && $sbA['device'] === 'mobile', json_encode($sbA));
    [$sbCode] = $SB::sanitize(['name' => 'HTML', 'selector' => '.x', 'mode' => 'code', 'html' => '<a href="https://www.example.com" onclick="x()">Offre</a><script>alert(1)</script>', 'link_target' => 'parent']);
    check('bannières du site : HTML nettoyé, cible inconnue ramenée à _self', $sbCode !== null && !str_contains($sbCode['html'], 'script') && !str_contains($sbCode['html'], 'onclick')
        && $sbCode['link_target'] === '_self');
    $sbIdA = $SB::save('fr', $sbA, null);
    [$sbS] = $SB::sanitize(['name' => 'Noël', 'active' => true, 'selector' => '#x', 'mode' => 'code', 'html' => '<p>Noël</p>', 'duration' => 'period',
        'starts_at' => date('Y-m-d', time() + 5 * 86400), 'ends_at' => date('Y-m-d', time() + 9 * 86400)]);
    $sbIdS = $SB::save('fr', $sbS, null);
    [$sbE] = $SB::sanitize(['name' => 'Ancienne', 'active' => true, 'selector' => '#x', 'mode' => 'code', 'html' => '<p>x</p>', 'duration' => 'period', 'ends_at' => '2020-01-31']);
    $sbIdE = $SB::save('fr', $sbE, null);
    $sbIdO = $SB::save('fr', ['active' => false, 'name' => 'Brouillon'] + $sbCode, null);
    $sbCounts = $SB::counts('fr');
    check('bannières du site : statut selon les dates (en ligne, programmée, terminée, désactivée)', $sbCounts === ['live' => 1, 'scheduled' => 1, 'ended' => 1, 'off' => 1]
        && $SB::status($SB::find($sbIdS, 'fr')) === 'scheduled' && $SB::status($SB::find($sbIdE, 'fr')) === 'ended' && $SB::describePeriod($SB::find($sbIdE, 'fr')) === 'Jusqu\'au 31/01/2020',
        json_encode($sbCounts));
    check('bannières du site : recherche (nom, emplacement, n°) et filtre de statut', array_column($SB::search('fr', 'NOËL'), 'id') === [$sbIdS]
        && array_column($SB::search('fr', 'maincontent'), 'id') === [$sbIdA] && array_column($SB::search('fr', '#' . $sbIdE), 'id') === [$sbIdE]
        && array_column($SB::search('fr', '', 'off'), 'id') === [$sbIdO] && $SB::search('fr', 'zzz') === []);
    $sbCopy = $SB::duplicate($sbIdA, 'fr');
    $sbCopyB = $SB::find((int) $sbCopy, 'fr');
    check('bannières du site : duplication (copie désactivée, juste après, mêmes réglages)', $sbCopyB !== null && $sbCopyB['name'] === 'Soldes accueil (copie)' && !$sbCopyB['active']
        && $sbCopyB['selector'] === '#maincontent .top' && $sbCopyB['custom_css'] === $SB::find($sbIdA, 'fr')['custom_css']
        && array_column($SB::all('fr'), 'id')[1] === $sbCopy && $SB::duplicate(999999, 'fr') === null);
    DeepFind\CacheVersion::bump();
    [, $sbCfg] = $get("/api/v1/config?key=$key&lang=fr");
    $sbW = $sbCfg['site_banners'] ?? [];
    check('bannières du site : seules celles en ligne envoyées au widget (sans nom ni dates)', array_column($sbW, 'id') === [$sbIdA]
        && !isset($sbW[0]['name']) && !isset($sbW[0]['starts_at']) && ($sbW[0]['new_window'] ?? null) === true && ($sbW[0]['class'] ?? '') === 'promo mb-4'
        && ($sbW[0]['selector'] ?? '') === '#maincontent .top' && ($sbW[0]['home'] ?? null) === true, json_encode($sbW));
    $sbCodes = [$post('/api/v1/site-banner', ['key' => $key, 'lang' => 'fr', 'id' => (string) $sbIdA, 'e' => 'v']),
        $post('/api/v1/site-banner', ['key' => $key, 'lang' => 'fr', 'id' => (string) $sbIdA, 'e' => 'v']),
        $post('/api/v1/site-banner', ['key' => $key, 'lang' => 'fr', 'id' => (string) $sbIdA, 'e' => 'c']),
        $post('/api/v1/site-banner', ['key' => $key, 'lang' => 'fr', 'id' => (string) $sbIdS, 'e' => 'v']),
        $post('/api/v1/site-banner', ['key' => $key, 'lang' => 'fr', 'id' => (string) $sbIdA, 'e' => 'x'])];
    $sbSt = $SB::stats([$sbIdA, $sbIdS], 30);
    check('bannières du site : vues et clics comptés (bannières en ligne seulement)', $sbCodes === [204, 204, 204, 204, 204]
        && $sbSt[$sbIdA] === ['views' => 2, 'clicks' => 1, 'ctr' => 50.0] && $sbSt[$sbIdS]['views'] === 0
        && end($SB::daily($sbIdA, 7)) === ['day' => date('Y-m-d'), 'views' => 2, 'clicks' => 1], json_encode([$sbCodes, $sbSt]));
    $sbExport = DeepFind\ConfigTransfer::export(DeepFind\Project::id());
    check('bannières du site : incluses dans l\'export de configuration', count($sbExport['site_banners'] ?? []) === 5 && !isset($sbExport['site_banners'][0]['id']));
    // emplacements nommés (Paramètres › Emplacements des bannières) : bloc + position choisis par leur nom
    $SL = DeepFind\Rules\SiteBannerSlots::class;
    DeepFind\Db::exec('DELETE FROM site_banner_slots');
    [$slBad, $slErr] = $SL::sanitize(['name' => ' ', 'selector' => '#a{']);
    [$slIn] = $SL::sanitize(['name' => ' Haut de  la page d\'accueil ', 'selector' => ' #contentarea ', 'insert_mode' => 'before', 'note' => 'Accueil, sous le menu']);
    $slId = $SL::save($slIn, null);
    [$slDup, $slDupErr] = $SL::sanitize(['name' => 'Haut de la page d\'accueil', 'selector' => '#y']);
    check('emplacements : nom et sélecteur valide obligatoires, nom unique, valeurs nettoyées', $slBad === null && count($slErr) === 2 && $slDup === null
        && str_contains($slDupErr[0], 'déjà') && $SL::find($slId)['name'] === 'Haut de la page d\'accueil' && $SL::find($slId)['selector'] === '#contentarea'
        && $SL::find($slId)['insert_mode'] === 'before', json_encode([$slErr, $slDupErr]));
    [$sbSl] = $SB::sanitize(['name' => 'Par emplacement', 'active' => true, 'slot_id' => $slId, 'selector' => '#ignoré', 'insert_mode' => 'append',
        'mode' => 'code', 'html' => '<p>Promo</p>']);
    [$sbGone, $sbGoneErr] = $SB::sanitize(['name' => 'X', 'slot_id' => 999999, 'mode' => 'code', 'html' => '<p>x</p>']);
    $sbIdSl = $SB::save('fr', $sbSl, null);
    check('emplacements : la bannière prend le bloc et la position de l\'emplacement choisi ; emplacement disparu refusé', $sbSl !== null
        && $SB::find($sbIdSl, 'fr')['slot_id'] === $slId && $SB::find($sbIdSl, 'fr')['selector'] === '#contentarea' && $SB::find($sbIdSl, 'fr')['insert_mode'] === 'before'
        && $sbGone === null && str_contains(implode(' ', $sbGoneErr), 'existe plus') && array_column($SB::search('fr', 'haut de la page'), 'id') === [$sbIdSl]
        && $SL::all()[0]['used'] === 1, json_encode([$sbSl, $sbGoneErr]));
    [$slMove] = $SL::sanitize(['name' => 'Haut de la page d\'accueil', 'selector' => '.home-top', 'insert_mode' => 'after',
        'css_class' => 'container  mb-4 bad{class', 'custom_css' => '<style>.df-slot-x { margin: 8px 0; }</style>'], $slId);
    $SL::save($slMove, $slId);
    $SB::save('fr', ['css_class' => 'own', 'custom_css' => '.own { color: red; }'] + $SB::find($sbIdSl, 'fr'), $sbIdSl);
    DeepFind\CacheVersion::bump();
    [, $slCfg] = $get("/api/v1/config?key=$key&lang=fr");
    $slW = array_values(array_filter($slCfg['site_banners'] ?? [], static fn ($b) => $b['id'] === $sbIdSl));
    check('emplacements : modifier l\'emplacement déplace ses bannières (fiche et widget)', $SB::find($sbIdSl, 'fr')['selector'] === '.home-top'
        && $SB::find($sbIdSl, 'fr')['insert_mode'] === 'after' && ($slW[0]['selector'] ?? '') === '.home-top' && ($slW[0]['insert'] ?? '') === 'after', json_encode($slW));
    check('emplacements : classes et CSS de l\'emplacement ajoutés à ceux de chaque bannière (df-slot-N, CSS nettoyé, celui de la bannière après)',
        ($slW[0]['class'] ?? '') === 'df-slot-' . $slId . ' container mb-4 own' && ($slW[0]['css'] ?? '') === ".df-slot-x { margin: 8px 0; }\n.own { color: red; }"
        && $SL::find($slId)['css_class'] === 'container mb-4', json_encode([$slW[0]['class'] ?? null, $slW[0]['css'] ?? null, $SL::find($slId)['css_class']]));
    $slUsers = $SL::delete($slId);
    check('emplacements : suppression refusée tant qu\'une bannière l\'utilise', $slUsers === ['Par emplacement (FR)'] && $SL::find($slId) !== null);
    // copie / import : numéros propres à chaque projet → rattachement par bloc et position, sinon « Autre »
    DeepFind\Db::exec('UPDATE site_banners SET slot_id = 999999 WHERE id = ?', [$sbIdSl]);
    DeepFind\Db::exec('UPDATE site_banners SET slot_id = ? WHERE id = ?', [$slId, $sbIdS]);
    $SL::relink(DeepFind\Project::id());
    check('emplacements : rattachement après copie ou import (même bloc et position, sinon sélecteur gardé)', $SB::find($sbIdSl, 'fr')['slot_id'] === $slId
        && $SB::find($sbIdS, 'fr')['slot_id'] === null && $SB::find($sbIdS, 'fr')['selector'] === '#x'
        && isset(DeepFind\ConfigTransfer::export(DeepFind\Project::id())['site_banner_slots'][0]['selector']) && isset(DeepFind\ConfigImport::LISTS['site_banner_slots']));
    $SB::delete($sbIdSl, 'fr');
    check('emplacements : supprimé une fois libre', $SL::delete($slId) === [] && $SL::all() === []);
    foreach ([$sbIdA, $sbIdS, $sbIdE, $sbIdO, (int) $sbCopy] as $sbId) {
        $SB::delete($sbId, 'fr');
    }
    check('bannières du site : suppression avec leurs statistiques', $SB::all('fr') === [] && (int) DeepFind\Db::value('SELECT COUNT(*) FROM site_banner_stats') === 0);

    // ------------------------------------------------ Popins (Recommandations › Popins)
    $PP = DeepFind\Rules\Popins::class;
    DeepFind\Db::exec('DELETE FROM popins');
    DeepFind\Db::exec('DELETE FROM popin_stats');
    [$ppBad, $ppErr] = $PP::sanitize(['name' => ' ', 'pages' => 'custom', 'urls' => [['match' => 'contains', 'text' => ' ']], 'mode' => 'visual', 'image_desktop' => '']);
    check('popins : nom, pages et image obligatoires', $ppBad === null && count($ppErr) === 3, json_encode($ppErr));
    [$ppA] = $PP::sanitize(['name' => 'Soldes', 'active' => true, 'pages' => 'custom', 'home' => true,
        'urls' => [['match' => 'contains', 'text' => 'https://www.example.com/fr/nautisme/?x=1'], ['match' => 'bizarre', 'text' => '/kayak']],
        'exclude_urls' => [['match' => 'contains', 'text' => '/checkout'], ['match' => 'contains', 'text' => '']],
        'device' => 'tablette', 'delay_seconds' => '9999', 'repeat_mode' => 'page', 'remember_days' => '-3', 'placement' => 'bottom_left', 'max_width' => '50',
        'mode' => 'visual', 'image_desktop' => 'https://cdn.example.com/a.jpg', 'link_url' => 'https://www.example.com/soldes', 'new_window' => true]);
    check('popins : valeurs nettoyées (adresse réduite au chemin, bornes, choix inconnus)', $ppA !== null && $ppA['urls'] === [['match' => 'contains', 'text' => '/fr/nautisme/'], ['match' => 'contains', 'text' => '/kayak']]
        && $ppA['exclude_urls'] === [['match' => 'contains', 'text' => '/checkout']] && $ppA['device'] === 'all' && $ppA['delay_seconds'] === 600
        && $ppA['remember_days'] === 0 && $ppA['max_width'] === 280 && $ppA['min_height'] === 0 && $ppA['placement'] === 'bottom_left' && $ppA['repeat_mode'] === 'page' && $ppA['home'] === true, json_encode($ppA));
    [$ppCode] = $PP::sanitize(['name' => 'HTML', 'active' => true, 'pages' => 'all', 'home' => true, 'urls' => [['match' => 'contains', 'text' => '/x']], 'mode' => 'code',
        'html' => '<a href="https://www.example.com" onclick="x()">Offre</a><script>alert(1)</script>']);
    check('popins : hauteur minimale bornée (0 à 1200 px)', $PP::sanitize(['name' => 'H', 'mode' => 'code', 'html' => '<p>x</p>', 'min_height' => '5000'])[0]['min_height'] === 1200
        && $PP::sanitize(['name' => 'H', 'mode' => 'code', 'html' => '<p>x</p>', 'min_height' => '250'])[0]['min_height'] === 250);
    check('popins : fréquence « toujours » acceptée, valeur inconnue ramenée à « une fois par visite »',
        $PP::sanitize(['name' => 'T', 'mode' => 'code', 'html' => '<p>x</p>', 'repeat_mode' => 'always'])[0]['repeat_mode'] === 'always'
        && $PP::sanitize(['name' => 'T', 'mode' => 'code', 'html' => '<p>x</p>', 'repeat_mode' => 'n-importe'])[0]['repeat_mode'] === 'visit');
    check('popins : HTML nettoyé ; « toutes les pages » ignore accueil et adresses', $ppCode !== null && !str_contains($ppCode['html'], 'script') && !str_contains($ppCode['html'], 'onclick')
        && str_contains($ppCode['html'], 'Offre') && $ppCode['home'] === false && $ppCode['urls'] === [], json_encode($ppCode));
    $wyIn = '<h2 style="text-align: center;">Titre</h2><p><span style="color: rgb(228, 0, 58);">rouge</span> <b>gras</b></p>'
        . '<p style="text-align: center;"><a href="https://www.example.com" target="_blank" style="display: inline-block; padding: 12px 22px; background: #e4003a;">Bouton</a></p>'
        . '<p style="background: url(javascript:x)">x</p>';
    $wyOut = DeepFind\Security\HtmlSanitizer::clean($wyIn);
    check('éditeur visuel : mise en forme gardée (alignement, couleur, bouton), style dangereux retiré',
        str_contains($wyOut, '<h2 style="text-align: center;">') && str_contains($wyOut, 'color: rgb(228, 0, 58)') && str_contains($wyOut, 'rel="noopener"')
        && str_contains($wyOut, 'background: #e4003a') && !str_contains($wyOut, 'url('), $wyOut);
    $zoomOut = DeepFind\Security\HtmlSanitizer::clean('<div class="df-pf"><div class="df-pf-media df-pf-zoom-160"><img class="df-pf-img" src="/widget/df-product.svg" alt="x"></div></div>');
    check('popin produit : zoom photo (classe df-pf-zoom-160) gardé au nettoyage', str_contains($zoomOut, 'class="df-pf-media df-pf-zoom-160"'), $zoomOut);
    // bouton « Afficher le code promo » : gardé (type forcé à button), code limité ; ailleurs que sur un bouton, l'attribut est retiré
    $codeOut = DeepFind\Security\HtmlSanitizer::clean('<div class="df-pp2"><button data-df-code="ETE-15" onclick="x()" type="submit">Afficher</button>'
        . '<button data-df-code="&quot;><script>">B</button><a href="/" data-df-code="X1">lien</a></div>');
    check('popins : bouton code promo gardé (type button, code court), code invalide ou hors bouton retiré',
        str_contains($codeOut, '<button data-df-code="ETE-15" type="button">Afficher</button>') && !str_contains($codeOut, 'onclick') && !str_contains($codeOut, 'submit')
        && substr_count($codeOut, 'data-df-code') === 1 && !str_contains($codeOut, '<script'), $codeOut);
    $srOut = DeepFind\Security\HtmlSanitizer::clean('<a class="df-btn" href="#" data-df-search="robot piscine">Voir</a><button data-df-search="palmes">B</button>'
        . '<p data-df-search="x">p</p><a href="/" data-df-search="a&lt;b">c</a>');
    check('popins : bouton « lancer une recherche » gardé sur liens et boutons, retiré ailleurs ou si les mots contiennent < > "',
        str_contains($srOut, 'data-df-search="robot piscine"') && str_contains($srOut, 'data-df-search="palmes"') && substr_count($srOut, 'data-df-search') === 2, $srOut);
    check('popins : déclencheur « à la sortie » accepté, valeur inconnue ramenée à « après le délai »',
        $PP::sanitize(['name' => 'S', 'mode' => 'code', 'html' => '<p>x</p>', 'trigger_mode' => 'exit'])[0]['trigger_mode'] === 'exit'
        && $PP::sanitize(['name' => 'S', 'mode' => 'code', 'html' => '<p>x</p>', 'trigger_mode' => 'bof'])[0]['trigger_mode'] === 'delay');
    $ppCode['trigger_mode'] = 'exit';
    $idPA = $PP::save('fr', $ppA, null);
    $idPC = $PP::save('fr', $ppCode, null);
    [$ppOld] = $PP::sanitize(['name' => 'Passée', 'active' => true, 'duration' => 'period', 'starts_at' => '2020-01-01', 'ends_at' => '2020-01-31',
        'mode' => 'visual', 'image_desktop' => 'https://cdn.example.com/b.jpg']);
    $idPO = $PP::save('fr', $ppOld, null);
    [$ppOff] = $PP::sanitize(['name' => 'Inactive', 'active' => false, 'mode' => 'visual', 'image_desktop' => 'https://cdn.example.com/c.jpg']);
    $idPI = $PP::save('fr', $ppOff, null);
    DeepFind\Db::insert('popins', ['project_id' => 999, 'lang' => 'fr', 'name' => 'Autre projet', 'urls' => '[]', 'exclude_urls' => '[]', 'html' => '',
        'image_desktop' => 'https://cdn.example.com/d.jpg', 'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
    DeepFind\CacheVersion::bump();
    [, $cfP] = $get("/api/v1/config?key=$key&lang=fr");
    $wp = $cfP['popins'] ?? [];
    check('popins : envoyées au widget (en cours, actives, du projet, dans l\'ordre), sans champ interne',
        array_column($wp, 'id') === [$idPA, $idPC] && ($wp[0]['exclude'][0]['text'] ?? '') === '/checkout' && ($wp[0]['link'] ?? '') === 'https://www.example.com/soldes'
        && ($wp[0]['mobile'] ?? '') === 'https://cdn.example.com/a.jpg' && ($wp[0]['trigger'] ?? '') === 'delay' && ($wp[1]['trigger'] ?? '') === 'exit' && !isset($wp[0]['name']) && !isset($wp[0]['starts_at']) && ($wp[1]['mode'] ?? '') === 'code'
        && !str_contains(json_encode($wp), 'Soldes'), json_encode($wp));
    $ppEvents = [[$idPA, 'v'], [$idPA, 'v'], [$idPA, 'c'], [$idPA, 'x'], [$idPA, 'r'], [$idPC, 'v'], [$idPO, 'v'], [$idPI, 'v'], [424242, 'v'], [$idPA, 'z']];
    $ppCodes = [];
    foreach ($ppEvents as [$pid0, $ev0]) {
        $ppCodes[] = $post('/api/v1/popin', ['key' => $key, 'lang' => 'fr', 'id' => $pid0, 'e' => $ev0]);
    }
    $ppCodes[] = $post('/api/v1/popin', ['key' => $key, 'lang' => 'fr', 'id' => $idPA, 'e' => 'v', 'na' => '1']); // aperçu : non compté
    $ppCodes[] = $post('/api/v1/popin', ['key' => $key, 'lang' => 'fr', 'id' => $idPA, 'e' => 'v'], ''); // navigateur vide : robot
    usleep(400000);
    $ppSt = $PP::stats([$idPA, $idPC, $idPO, $idPI], 30);
    check('popins : affichages, clics, fermetures, codes affichés et CTR comptés (aperçu, robots, popins hors ligne et inconnues ignorés)',
        array_unique($ppCodes) === [204] && $ppSt[$idPA] === ['views' => 2, 'clicks' => 1, 'closes' => 1, 'reveals' => 1, 'ctr' => 50.0, 'reveal_rate' => 50.0] && $ppSt[$idPC]['views'] === 1
        && $ppSt[$idPO]['views'] === 0 && $ppSt[$idPI]['views'] === 0 && (int) DeepFind\Db::value('SELECT COUNT(*) FROM popin_stats') === 2,
        json_encode([$ppCodes, $ppSt]));
    $PP::reorder('fr', [$idPC]);
    $revBefore = $PP::find($idPA, 'fr')['rev'];
    $PP::save('fr', ['reset_memory' => true] + $ppA, $idPA);
    $PP::save('fr', $ppA, $idPA);
    check('popins : ordre modifiable ; « reproposer aux visiteurs » change la version mémorisée',
        array_column($PP::forWidget('fr'), 'id') === [$idPC, $idPA] && $PP::find($idPA, 'fr')['rev'] === $revBefore + 1);
    $PP::delete($idPA, 'fr');
    check('popins : suppression (statistiques comprises)', $PP::find($idPA, 'fr') === null
        && (int) DeepFind\Db::value('SELECT COUNT(*) FROM popin_stats WHERE popin_id = ?', [$idPA]) === 0);
    DeepFind\Db::exec('DELETE FROM popins');
    DeepFind\Db::exec('DELETE FROM popin_stats');
    DeepFind\CacheVersion::bump();

    // ------------------------------------------------ Gabarits de popin (fournis et enregistrés)
    $PT = DeepFind\Rules\PopinTemplates::class;
    DeepFind\Db::exec('DELETE FROM popin_templates');
    $ptBuiltinOk = true;
    foreach ($PT::BUILTIN as $k0 => $b0) {
        // le HTML fourni passe tel quel le nettoyage (sinon l'éditeur ou l'enregistrement le modifierait)
        if (DeepFind\Security\HtmlSanitizer::clean($b0['html']) !== $b0['html'] || !isset($PT::GROUPS[$b0['group']]) || $b0['group'] === 'saved') {
            $ptBuiltinOk = false;
            echo "  gabarit $k0 : " . DeepFind\Security\HtmlSanitizer::clean($b0['html']) . "\n";
        }
    }
    check('gabarits fournis : HTML inchangé par le nettoyage, groupes 2 colonnes / contenu unique, boutons de recherche et de code présents', $ptBuiltinOk
        && count(array_filter($PT::BUILTIN, static fn ($b) => $b['group'] === 'two')) >= 3 && count(array_filter($PT::BUILTIN, static fn ($b) => $b['group'] === 'one')) >= 3
        && str_contains($PT::BUILTIN['search1']['html'], 'data-df-search=') && str_contains($PT::BUILTIN['promo1']['html'], 'data-df-code=')
        && str_contains($PT::BUILTIN['promo2r']['html'], 'df-pp2-rev'));
    // Gabarits « Produit » : référence saisie dans .df-pf-sku, données du produit (dernier import) jointes pour le widget
    $PPR = DeepFind\Rules\PopinProducts::class;
    $ppHtml = str_replace('VOTRE-REF', 'c4-predator-40-41', $PT::BUILTIN['pcard1']['html']);
    $ppFound = $PPR::lookup('fr', $PPR::skus($ppHtml));
    $ppList = $PPR::attach('fr', [
        ['id' => 1, 'html' => $ppHtml, 'skus' => $PPR::skus($ppHtml)],
        ['id' => 2, 'html' => 'x', 'skus' => ['REF-INCONNUE-ZZ']],
        ['id' => 3, 'html' => '<p>sans produit</p>', 'skus' => []],
    ]);
    check('popin produit : référence lue (variante acceptée), prix et nom du flux joints, popin à produit introuvable retirée',
        $PPR::skus($ppHtml) === ['C4-PREDATOR-40-41'] && ($ppFound['C4-PREDATOR-40-41']['sku'] ?? '') === 'C4-PREDATOR'
        && isset($ppFound['C4-PREDATOR-40-41']['final_price'], $ppFound['C4-PREDATOR-40-41']['name']) && !isset($ppFound['C4-PREDATOR-40-41']['margin_rate'])
        && array_column($ppList, 'id') === [1, 3] && isset($ppList[0]['products']['C4-PREDATOR-40-41']) && !isset($ppList[0]['skus']) && !isset($ppList[1]['products'])
        && $PPR::skus('<div class="df-pf"><span class="df-pf-sku">a</span><span class="df-pf-sku">Réf. : A</span><span class="df-pf-sku"> </span><p class="df-pf-sku">ref b-2</p><b class="df-pf-sku">REF-9</b></div>') === ['A', 'B-2', 'REF-9'],
        json_encode([$PPR::skus($ppHtml), array_column($ppList, 'id')]));
    [$ptBad, $ptErr] = $PT::sanitize(['name' => '  ', 'html' => '<script>x()</script>']);
    [$ptA] = $PT::sanitize(['name' => "  Soldes   hiver ", 'html' => '<p onclick="x()">Texte</p><script>y()</script><button data-df-code="AB12">Code</button>', 'max_width' => '50', 'min_height' => '9000']);
    check('gabarits : nom et contenu obligatoires, HTML nettoyé, dimensions bornées', $ptBad === null && count($ptErr) === 2
        && $ptA['name'] === 'Soldes hiver' && !str_contains($ptA['html'], 'onclick') && !str_contains($ptA['html'], 'script') && str_contains($ptA['html'], 'type="button"')
        && $ptA['max_width'] === 280 && $ptA['min_height'] === 1200, json_encode([$ptErr, $ptA]));
    $ptId = $PT::save($ptA, null);
    $PT::save(['name' => 'Soldes hiver bis'] + $ptA, null);
    DeepFind\Db::insert('popin_templates', ['project_id' => 999, 'name' => 'Autre projet', 'html' => '<p>x</p>', 'max_width' => 600, 'min_height' => 0,
        'created_at' => date('Y-m-d H:i:s'), 'updated_at' => date('Y-m-d H:i:s')]);
    $ptAll = $PT::all();
    check('gabarits : fournis puis enregistrés du projet seulement (par nom), clés « b:… » et numériques',
        count($ptAll) === count($PT::BUILTIN) + 2 && $ptAll[0]['key'] === 'b:promo2' && $ptAll[0]['builtin'] === true
        && array_column(array_slice($ptAll, -2), 'name') === ['Soldes hiver', 'Soldes hiver bis'] && $PT::get((string) $ptId)['html'] === $ptA['html']
        && $PT::get('b:search1')['group'] === 'one' && $PT::get('promo2')['key'] === 'b:promo2' && $PT::get('b:inconnu') === null && $PT::get('999999') === null);
    $PT::save(['name' => 'Soldes hiver', 'html' => '<p>Modifié</p>', 'max_width' => 700, 'min_height' => 0], $ptId);
    check('gabarits : modification, nom retrouvé sans tenir compte des majuscules, nom de copie libre',
        $PT::find($ptId)['html'] === '<p>Modifié</p>' && $PT::find($ptId)['max_width'] === 700 && $PT::idByName('SOLDES HIVER') === $ptId
        && $PT::copyName('Soldes hiver') === 'Soldes hiver (copie)' && $PT::idByName('Autre projet') === null);
    $ptExport = DeepFind\ConfigTransfer::export(DeepFind\Project::id());
    check('gabarits : compris dans la sauvegarde de configuration', count($ptExport['popin_templates'] ?? []) === 2 && !isset($ptExport['popin_templates'][0]['id']));
    unset($ptExport['popin_templates']);
    DeepFind\ConfigTransfer::apply(DeepFind\Project::id(), $ptExport, ['popin_templates'], true);
    check('gabarits : une sauvegarde antérieure (sans gabarits) ne les efface pas', count($PT::saved()) === 2);
    check('gabarits : suppression (projet du gabarit seulement)', $PT::delete($ptId) && $PT::find($ptId) === null
        && !$PT::delete((int) DeepFind\Db::value('SELECT id FROM popin_templates WHERE project_id = 999')));
    DeepFind\Db::exec('DELETE FROM popin_templates');

    // ------------------------------------------------ Menu ⋯ des listes : dupliquer, copier vers un autre projet
    $IC = DeepFind\Rules\ItemCopy::class;
    $icTest = (int) DeepFind\Db::value("SELECT id FROM projects WHERE code = 'test'");
    $icPid = DeepFind\Project::id();
    $icNow = date('Y-m-d H:i:s');
    $icA = DeepFind\Db::insert('popins', ['project_id' => $icPid, 'lang' => 'fr', 'name' => 'Copie e2e', 'active' => 1, 'position' => 5, 'urls' => '[]', 'exclude_urls' => '[]',
        'html' => '<p>Version 1</p>', 'mode' => 'code', 'rev' => 4, 'created_at' => $icNow, 'updated_at' => $icNow]);
    $icDup = $IC::copy('popin', $icA, $icPid);
    $icDupRow = DeepFind\Db::one('SELECT * FROM popins WHERE id = ?', [$icDup['id']]);
    check('menu ⋯ : dupliquer (copie désactivée, « (copie) », en fin de liste, contenu repris)', $icDup['name'] === 'Copie e2e (copie)' && (int) $icDupRow['active'] === 0
        && (int) $icDupRow['position'] === 6 && $icDupRow['html'] === '<p>Version 1</p>' && (int) $icDupRow['rev'] === 1 && $IC::copy('popin', $icA, $icPid)['name'] === 'Copie e2e (copie 2)');
    $icT = $IC::copy('popin', $icA, $icTest);
    DeepFind\Db::exec('UPDATE popins SET active = 1, position = 9 WHERE id = ?', [$icT['id']]);
    DeepFind\Db::exec("UPDATE popins SET html = '<p>Version 2</p>' WHERE id = ?", [$icA]);
    $icR = $IC::copy('popin', $icA, $icTest, true);
    $icTRow = DeepFind\Db::one('SELECT * FROM popins WHERE id = ?', [$icT['id']]);
    $icAdd = $IC::copy('popin', $icA, $icTest, false);
    check('menu ⋯ : copie vers un autre projet (ajoutée désactivée), puis remplacement (contenu mis à jour, statut et ordre gardés)',
        $icT['replaced'] === false && $icT['name'] === 'Copie e2e' && $icR['replaced'] === true && $icR['id'] === $icT['id']
        && $icTRow['html'] === '<p>Version 2</p>' && (int) $icTRow['active'] === 1 && (int) $icTRow['position'] === 9 && (int) $icTRow['project_id'] === $icTest
        && $icAdd['name'] === 'Copie e2e (copie)' && !$icAdd['replaced']);
    $icL = DeepFind\Db::insert('product_labels', ['project_id' => $icPid, 'lang' => 'fr', 'name' => 'Libellé copie', 'text' => 'Promo', 'css' => 'color:red', 'position' => 'br',
        'priority' => 3, 'match_all' => 1, 'conditions' => '[]', 'created_at' => $icNow, 'updated_at' => $icNow]);
    $icLc = $IC::copy('label', $icL, $icTest);
    $icLRow = DeepFind\Db::one('SELECT * FROM product_labels WHERE id = ?', [$icLc['id']]);
    $icB = DeepFind\Db::insert('banners', ['project_id' => $icPid, 'lang' => 'fr', 'name' => 'Bannière copie', 'is_default' => 1, 'terms' => '[]', 'html' => '', 'created_at' => $icNow, 'updated_at' => $icNow]);
    $icBRow = DeepFind\Db::one('SELECT * FROM banners WHERE id = ?', [$IC::copy('banner', $icB, $icTest)['id']]);
    check('menu ⋯ : libellé (emplacement sur l\'image gardé) et bannière de recherche (jamais « par défaut ») copiés ; élément d\'un autre projet ou type inconnu refusés',
        $icLRow['position'] === 'br' && (int) $icLRow['project_id'] === $icTest && $icLRow['css'] === 'color:red' && (int) $icLRow['active'] === 0
        && (int) $icBRow['is_default'] === 0 && (int) $icBRow['project_id'] === $icTest
        && $IC::copy('popin', $icT['id'], $icPid) === null && $IC::copy('inconnu', $icA, $icTest) === null && $IC::copy('popin', $icA, 987654) === null);
    $icBr = DeepFind\Db::insert('boost_rules', ['project_id' => $icPid, 'lang' => 'fr', 'name' => 'Boost copie', 'active' => 1, 'boost' => 1.5, 'terms' => '[]', 'pages' => '[]',
        'match_all' => 1, 'conditions' => '[{"field":"brand","op":"is","values":["C4"]}]', 'created_at' => $icNow, 'updated_at' => $icNow]);
    $icBr1 = $IC::copy('boost_rule', $icBr, $icTest);
    DeepFind\Db::exec('UPDATE boost_rules SET active = 1 WHERE id = ?', [$icBr1['id']]);
    DeepFind\Db::exec('UPDATE boost_rules SET boost = 2.5 WHERE id = ?', [$icBr]);
    $icBr2 = $IC::copy('boost_rule', $icBr, $icTest, true);
    $icBrRow = DeepFind\Db::one('SELECT * FROM boost_rules WHERE id = ?', [$icBr1['id']]);
    check('règles de boost : copie vers un autre projet (désactivée), puis remplacement (coefficient mis à jour, statut gardé)',
        !$icBr1['replaced'] && $icBr2['replaced'] && $icBr2['id'] === $icBr1['id'] && (float) $icBrRow['boost'] === 2.5 && (int) $icBrRow['active'] === 1
        && (int) $icBrRow['project_id'] === $icTest && str_contains((string) $icBrRow['conditions'], '"C4"')
        && (int) DeepFind\Db::value("SELECT COUNT(*) FROM boost_rules WHERE project_id = ? AND name = 'Boost copie'", [$icTest]) === 1);
    foreach (['popins', 'product_labels', 'banners', 'boost_rules'] as $t0) {
        DeepFind\Db::exec("DELETE FROM `$t0` WHERE name LIKE 'Copie e2e%' OR name LIKE 'Libellé copie%' OR name LIKE 'Bannière copie%' OR name LIKE 'Boost copie%'");
    }

    // ------------------------------------------------ Carrousels de produits (Recommandations › Carrousels)
    $CA = DeepFind\Rules\Carousels::class;
    foreach (['carousels', 'carousel_stats', 'carousel_product_stats'] as $t0) {
        DeepFind\Db::exec("DELETE FROM `$t0`");
    }
    DeepFind\Settings::set('carousel_personal', 'consent');
    [$caBad, $caErr] = $CA::sanitize(['name' => '', 'selector' => '', 'source' => 'manual', 'items' => []], 'fr');
    check('carrousels : nom, emplacement et produits (sélection manuelle) obligatoires', $caBad === null && count($caErr) === 3, json_encode($caErr));
    check('carrousels : classes CSS du titre (Tailwind accepté, caractères dangereux retirés)',
        $CA::classes('  titre  text-2xl md:text-3xl w-[200px] titre ') === 'titre text-2xl md:text-3xl w-[200px]'
        && $CA::classes('a"onclick=x b<c d') === 'd' && $CA::classes('') === '');
    check('carrousels : sélecteur CSS contrôlé, CSS personnalisé nettoyé',
        $CA::selector('#home .bloc > div') === '#home .bloc > div' && $CA::selector('div{x}') === null && $CA::selector('a</style>') === null
        && $CA::css("@import url(x.css);\n.df-carousel{color:red}</style><script>") === ".df-carousel{color:red}script");
    $tplDef = DeepFind\Widget\WidgetConfig::DEFAULT_CARD_TEMPLATE;
    $tplA = $CA::cardTemplates(['card_template' => $tplDef . "\n", 'card_template_mobile' => $tplDef]);
    $tplB = $CA::cardTemplates(['card_template' => '<div class="df-name">{{name}}</div><script>x()</script><p onclick="y()">{{price}}</p>', 'card_template_mobile' => '']);
    $WC = DeepFind\Widget\WidgetConfig::class;
    check('lien de la carte : accepté (paramètres, chemin, variables) ou refusé (javascript:, //, espace, variable inconnue)',
        $WC::cleanCardLink('') === '' && $WC::cleanCardLink(' {{url}} ') === '' && $WC::cleanCardLink('{{url}}?utm_source=deepfind&ref={{sku}}') === '{{url}}?utm_source=deepfind&ref={{sku}}'
        && $WC::cleanCardLink('{{ url_path }}') === '{{url_path}}' && $WC::cleanCardLink('https://www.example.com/p/{{id}}') === 'https://www.example.com/p/{{id}}'
        && $WC::cleanCardLink('/produit/{{sku}}') === '/produit/{{sku}}' && $WC::cleanCardLink('javascript:alert(1)') === null && $WC::cleanCardLink('//evil.example/{{sku}}') === null
        && $WC::cleanCardLink('{{url}} x') === null && $WC::cleanCardLink('{{url}}?a={{prix}}') === null && $WC::cleanCardLink('{{url}}"onmouseover=x') === null
        && $WC::cleanSettings(['card_link' => '{{url}}?utm_source=x'])['card_link'] === '{{url}}?utm_source=x' && $WC::cleanSettings(['card_link' => 'data:x'])['card_link'] === '');
    check('modèle de carte : variable {{url}} gardée (texte et attribut)', DeepFind\Widget\WidgetConfig::cleanCardTemplate('<div title="{{url}}">{{url}}</div>') === '<div title="{{url}}">{{url}}</div>');
    check('carrousels : modèle de carte (identique à la recherche = vide, personnalisé nettoyé, variables gardées)',
        $tplA === ['card_template' => '', 'card_template_mobile' => '', 'card_link' => ''] && str_contains($tplB['card_template'], '{{name}}') && str_contains($tplB['card_template'], '{{price}}')
        && !str_contains($tplB['card_template'], 'script') && !str_contains($tplB['card_template'], 'onclick') && $tplB['card_template_mobile'] === '', json_encode([$tplA, $tplB]));
    $caDocs = DeepFind\Meili\MeiliClient::admin()->fetchDocuments(DeepFind\Config::productIndex('fr'), 'in_stock = 1', 200, 0,
        ['id', 'sku', 'brand', 'url', 'url_path', 'category_names', 'category_paths', 'biz_score', 'in_stock']);
    $caRef = array_values(array_filter($caDocs, static fn ($d) => in_array('Palmes réglables', $d['category_names'] ?? [], true)))[0] ?? null;
    check('carrousels : chemin de la page produit indexé (url_path)', $caRef !== null && ($caRef['url_path'] ?? '') === DeepFind\Rules\PageRules::normalizePath($caRef['url']),
        json_encode($caRef));
    $caMk = static fn (array $x) => array_merge(['active' => true, 'selector' => '#reco', 'insert_mode' => 'after', 'title' => 'Nos palmes', 'max_items' => 4, 'in_stock_only' => true, 'sort_by' => 'biz'], $x);
    [$caAuto] = $CA::sanitize($caMk(['name' => 'Auto C4', 'source' => 'auto', 'pages' => 'custom', 'home' => true,
        'urls' => [['match' => 'contains', 'text' => '/plongee/']], 'exclude_urls' => [['match' => 'contains', 'text' => '/checkout']],
        'conditions' => [['field' => 'brand', 'op' => 'in', 'values' => ['C4']]]]), 'fr');
    $idCaAuto = $CA::save('fr', $caAuto, null);
    $caA = $CA::products('fr', $CA::find($idCaAuto, 'fr'));
    $bizA = array_map(static fn ($p) => array_values(array_filter($caDocs, static fn ($d) => $d['id'] === $p['id']))[0]['biz_score'] ?? -1, $caA);
    $sortedBiz = $bizA;
    rsort($sortedBiz);
    check('carrousels : automatique (conditions, en stock, nombre, tri score métier, sans marge)', count($caA) > 0 && count($caA) <= 4
        && array_unique(array_column($caA, 'brand')) === ['C4'] && !in_array(false, array_column($caA, 'in_stock'), true) && $bizA === $sortedBiz
        && !str_contains(json_encode($caA), 'margin') && !str_contains(json_encode($caA), 'biz_score'), json_encode([$caA, $bizA]));
    // Campagne mise en avant : en tête des carrousels là où les produits ont leur place, coefficient dans la recherche, aux dates de la campagne
    $CPH = DeepFind\Rules\Campaigns::class;
    $c4 = array_values(array_filter($caDocs, static fn ($d) => ($d['brand'] ?? '') === 'C4'));
    usort($c4, static fn ($a, $b) => $a['biz_score'] <=> $b['biz_score']);
    $notC4 = array_values(array_filter($caDocs, static fn ($d) => ($d['brand'] ?? '') !== 'C4'))[0];
    $today = $CPH::today();
    [$cph] = $CPH::sanitize(['name' => 'Nautisme', 'active' => '1', 'items' => [$c4[0]['sku'], $notC4['sku']], 'starts_at' => $today, 'ends_at' => $today,
        'highlight_search' => '1', 'search_boost' => '3', 'highlight_carousels' => '1', 'carousel_slots' => '1'], 'fr');
    $idCph = $CPH::save('fr', $cph, null);
    $caH = $CA::products('fr', $CA::find($idCaAuto, 'fr'));
    $hlRules = DeepFind\Rules\BoostRules::forQuery('fr', 'masque');
    $hlRule = array_values(array_filter($hlRules, static fn ($r) => ($r['campaign'] ?? 0) === $idCph))[0] ?? null;
    [$hlF] = $hlRule ? DeepFind\Rules\BoostRules::factor([$hlRule], ['id' => $c4[0]['id'], 'in_stock' => true]) : [0];
    [$hlOut] = $hlRule ? DeepFind\Rules\BoostRules::factor([$hlRule], ['id' => $c4[0]['id'], 'in_stock' => false]) : [0];
    check('campagnes : mise en avant (1 place en tête du carrousel, produit hors conditions jamais ajouté, ×3 dans la recherche, pas en rupture)',
        ($caH[0]['id'] ?? '') === $c4[0]['id'] && count($caH) === count($caA) && !in_array($notC4['id'], array_column($caH, 'id'), true)
        && $hlRule !== null && $hlRule['name'] === 'Campagne « Nautisme »' && $hlF === 3.0 && $hlOut === 1.0, json_encode([array_column($caH, 'id'), $c4[0]['id'], $hlRule]));
    $tomorrow = date('Y-m-d', strtotime($today . ' +1 day'));
    $CPH::save('fr', array_merge($cph, ['starts_at' => $tomorrow, 'ends_at' => $tomorrow]), $idCph);
    $syncFuture = $CPH::syncLive();
    check('campagnes : mise en avant à venir sans effet ; changement de jour détecté (version des données changée une seule fois)',
        $CPH::searchRules('fr') === [] && ($CA::products('fr', $CA::find($idCaAuto, 'fr'))[0]['id'] ?? '') === ($caA[0]['id'] ?? '') && $CPH::syncLive() === 0
        && !$CPH::isLive($CPH::find($idCph, 'fr')) && $CPH::isLive($CPH::find($idCph, 'fr'), $tomorrow), json_encode([$syncFuture]));
    $CPH::delete($idCph, 'fr');
    // base pas encore mise à jour (colonne absente) : la mise en avant est ignorée, la recherche et les carrousels continuent
    DeepFind\Db::exec('ALTER TABLE campaigns DROP COLUMN highlight_search');
    DeepFind\CacheVersion::bump();
    $noCol = null;
    try {
        $noCol = [count(DeepFind\Rules\BoostRules::forQuery('fr', 'masque')) >= 0, count($CA::products('fr', $CA::find($idCaAuto, 'fr'))) > 0];
    } catch (Throwable $e) {
        $noCol = $e->getMessage();
    }
    DeepFind\Db::exec("ALTER TABLE campaigns ADD COLUMN highlight_search TINYINT(1) NOT NULL DEFAULT 0 AFTER conditions");
    check('campagnes : base pas encore mise à jour → recherche et carrousels continuent (mise en avant ignorée)', $noCol === [true, true], json_encode($noCol));
    check('carrousels : pages (accueil, adresse, exclusion)', $CA::pageMatches($CA::find($idCaAuto, 'fr'), '/fr/') && $CA::pageMatches($CA::find($idCaAuto, 'fr'), '/fr/plongee/x.html')
        && !$CA::pageMatches($CA::find($idCaAuto, 'fr'), '/fr/chasse.html') && !$CA::pageMatches($CA::find($idCaAuto, 'fr'), '/plongee/checkout/'));
    // Adapter les produits selon la page : conditions en plus sur les pages dont l'adresse correspond (première ligne qui correspond)
    [$caPf, $pfErr0] = $CA::sanitize($caMk(['name' => 'Selon la page', 'source' => 'auto', 'max_items' => 8, 'page_filters' => [
        ['url' => ['match' => 'contains', 'text' => '/palmes'], 'match' => 'all', 'conditions' => [['field' => 'category_names', 'op' => 'contains', 'values' => ['palmes réglables']]]],
        ['url' => ['match' => 'contains', 'text' => '/'], 'match' => 'all', 'conditions' => [['field' => 'brand', 'op' => 'in', 'values' => ['Marque inexistante']]]],
        ['url' => ['match' => 'contains', 'text' => ''], 'conditions' => []]]]), 'fr');
    $idCaPf = $CA::save('fr', $caPf, null);
    $pfProducts = static function (string $page) use ($CA, $idCaPf) {
        $fp = $CA::forPage('fr', ['page' => $page, 'history' => null]);
        return array_values(array_filter($fp['carousels'], static fn ($c) => $c['id'] === $idCaPf))[0]['products'] ?? null;
    };
    $pfCats = static fn (array $ps) => array_map(static fn ($p) => array_values(array_filter($caDocs, static fn ($d) => $d['id'] === $p['id']))[0]['category_names'] ?? [], $ps);
    $pfPal = $pfProducts('/fr/palmes/');
    $pfOther = $pfProducts('/fr/kayak.html');
    $pfPalCats = $pfCats($pfPal ?? []);
    check('carrousels : adapter selon la page (conditions en plus sur l\'adresse, première ligne qui correspond, ligne vide ignorée, aucun produit = carrousel masqué)',
        $pfErr0 === [] && count($caPf['page_filters']) === 2 && $pfPal !== null && count($pfPal) > 0
        && array_filter($pfPalCats, static fn ($cats) => !in_array('Palmes réglables', $cats, true)) === [] && $pfOther === null,
        json_encode([$pfErr0, $pfPalCats, $pfOther]));
    $caPf2 = $caPf;
    $caPf2['page_filters'] = array_slice($caPf['page_filters'], 0, 1);
    $CA::save('fr', $caPf2, $idCaPf);
    $pfOther2 = $pfProducts('/fr/kayak.html');
    check('carrousels : sans adaptation pour la page, le carrousel reste tel quel', $pfOther2 !== null && count($pfOther2) === 8
        && array_filter($pfCats($pfOther2), static fn ($cats) => !in_array('Palmes réglables', $cats, true)) !== []);
    [$pfBad, $pfErr] = $CA::sanitize($caMk(['name' => 'X', 'source' => 'auto', 'page_filters' => [
        ['url' => ['match' => 'contains', 'text' => '/peche'], 'conditions' => []],
        ['url' => ['match' => 'contains', 'text' => ''], 'conditions' => [['field' => 'brand', 'op' => 'in', 'values' => ['C4']]]]]]), 'fr');
    [$pfMan] = $CA::sanitize($caMk(['name' => 'M', 'source' => 'manual', 'items' => ['A'], 'page_filters' => [
        ['url' => ['match' => 'contains', 'text' => '/peche'], 'conditions' => [['field' => 'brand', 'op' => 'in', 'values' => ['C4']]]]]]), 'fr');
    check('carrousels : adaptation sans condition ou sans adresse refusée ; ignorée en sélection manuelle', $pfBad === null && count($pfErr) === 2
        && str_contains($pfErr[0], '/peche') && ($pfMan['page_filters'] ?? null) === [], json_encode($pfErr));
    $CA::delete($idCaPf, 'fr');
    $caSkus = array_slice(array_column(array_values(array_filter($caDocs, static fn ($d) => ($d['brand'] ?? '') !== 'C4')), 'sku'), 0, 2);
    [$caMan] = $CA::sanitize($caMk(['name' => 'Manuel', 'source' => 'manual', 'items' => [$caSkus[1], $caSkus[0], 'INCONNU-1']]), 'fr');
    $caM = $CA::products('fr', $caMan + ['id' => 0], null, null, false);
    [$caPin] = $CA::sanitize($caMk(['name' => 'Épinglés + auto', 'source' => 'auto', 'items' => [$caSkus[0]],
        'conditions' => [['field' => 'brand', 'op' => 'in', 'values' => ['C4']]]]), 'fr');
    $caP = $CA::products('fr', $caPin + ['id' => 0], null, null, false);
    check('carrousels : sélection manuelle dans l\'ordre (produit inconnu ignoré) ; épinglés en tête puis automatique',
        array_column($caM, 'sku') === [$caSkus[1], $caSkus[0]] && ($caP[0]['sku'] ?? '') === $caSkus[0] && count($caP) === 4
        && array_unique(array_column(array_slice($caP, 1), 'brand')) === ['C4'], json_encode([array_column($caM, 'sku'), array_column($caP, 'sku')]));
    [$caSim] = $CA::sanitize($caMk(['name' => 'Similaires', 'source' => 'similar', 'similar_by' => 'category', 'max_items' => 8]), 'fr');
    $idCaSim = $CA::save('fr', $caSim, null);
    $fp = $CA::forPage('fr', ['page' => $caRef['url_path'], 'history' => null]);
    $simC = array_values(array_filter($fp['carousels'], static fn ($c) => $c['id'] === $idCaSim))[0] ?? null;
    $simCats = array_map(static fn ($p) => array_values(array_filter($caDocs, static fn ($d) => $d['id'] === $p['id']))[0]['category_names'] ?? [], $simC['products'] ?? []);
    check('carrousels : similaires (même catégorie précise, sans le produit de la page)', $fp['page_product'] === $caRef['id'] && $simC !== null
        && count($simC['products']) > 0 && !in_array($caRef['id'], array_column($simC['products'], 'id'), true)
        && array_filter($simCats, static fn ($cats) => !in_array('Palmes réglables', $cats, true)) === [] && ($simC['selector'] ?? '') === '#reco'
        && !isset($simC['name']), json_encode([$fp['page_product'], $simC]));
    $fpHome = $CA::forPage('fr', ['page' => '/', 'history' => null]);
    $simHome = array_values(array_filter($fpHome['carousels'], static fn ($c) => $c['id'] === $idCaSim))[0] ?? null;
    check('carrousels : similaires sans produit dans la page → sélection automatique', $fpHome['page_product'] === null && $simHome !== null && count($simHome['products']) === 8);
    [$caPer] = $CA::sanitize($caMk(['name' => 'Vus récemment', 'source' => 'personal', 'personal_mode' => 'recent', 'max_items' => 6]), 'fr');
    $idCaPer = $CA::save('fr', $caPer, null);
    $hist = array_slice(array_column($caDocs, 'id'), 3, 3);
    $perC = static fn ($fp) => array_values(array_filter($fp['carousels'], static fn ($c) => $c['id'] === $idCaPer))[0]['products'] ?? [];
    $withHist = $perC($CA::forPage('fr', ['page' => '/', 'history' => [...$hist, 'bad id!']]));
    DeepFind\Settings::set('carousel_personal', 'off');
    $off = $perC($CA::forPage('fr', ['page' => '/', 'history' => $hist]));
    DeepFind\Settings::set('carousel_personal', 'consent');
    [$caRec] = $CA::sanitize($caMk(['name' => 'Pour vous', 'source' => 'personal', 'personal_mode' => 'recommended', 'max_items' => 6]), 'fr');
    $recP = $CA::products('fr', $caRec + ['id' => 0], null, [$caRef['id']], false);
    check('carrousels : personnalisé (vus récemment dans l\'ordre ; « jamais » = sélection automatique ; vous aimerez aussi sans les produits vus)',
        array_column($withHist, 'id') === $hist && array_column($off, 'id') !== $hist && count($off) === 6
        && count($recP) > 0 && !in_array($caRef['id'], array_column($recP, 'id'), true), json_encode([array_column($withHist, 'id'), $hist, array_column($recP, 'id')]));
    // API : configuration, carrousels de la page, événements, apprentissage
    DeepFind\CacheVersion::bump();
    [, $cfC] = $get("/api/v1/config?key=$key&lang=fr");
    [$cC, $dC] = $get("/api/v1/carousels?key=$key&lang=fr&page=" . rawurlencode('/fr/plongee/palmes.html'));
    $apiAuto = array_values(array_filter($dC['carousels'] ?? [], static fn ($c) => $c['id'] === $idCaAuto))[0] ?? null;
    check('carrousels : API (configuration, carrousels de la page, produits publics uniquement)', ($cfC['carousels'] ?? null) === true && ($cfC['personal'] ?? '') === 'consent'
        && $cC === 200 && $apiAuto !== null && count($apiAuto['products']) > 0 && !str_contains(json_encode($dC), 'margin') && array_key_exists('page_product', $dC) && $dC['page_product'] === null,
        json_encode([$cfC['carousels'] ?? null, $cC, $dC]));
    $learnIds = array_column($CA::products('fr', $CA::find($idCaAuto, 'fr')), 'id');
    $lastId = end($learnIds);
    $evCodes = [];
    for ($i = 0; $i < 3; $i++) {
        $evCodes[] = $post('/api/v1/carousel', ['key' => $key, 'lang' => 'fr', 'id' => $idCaAuto, 'e' => 'v', 'p' => $learnIds]);
    }
    for ($i = 0; $i < 3; $i++) {
        $evCodes[] = $post('/api/v1/carousel', ['key' => $key, 'lang' => 'fr', 'id' => $idCaAuto, 'e' => 'c', 'p' => [$lastId]]);
    }
    $evCodes[] = $post('/api/v1/carousel', ['key' => $key, 'lang' => 'fr', 'id' => 99999, 'e' => 'v', 'p' => $learnIds]);
    $evCodes[] = $post('/api/v1/carousel', ['key' => $key, 'lang' => 'fr', 'id' => $idCaAuto, 'e' => 'v', 'p' => $learnIds, 'na' => '1']);
    usleep(400000);
    $caSt = $CA::stats([$idCaAuto], 30)[$idCaAuto];
    $ps = $CA::productStats($idCaAuto, [$lastId, $learnIds[0]], 30);
    $learnRow = $CA::find($idCaAuto, 'fr');
    $learnRow['learning'] = true;
    $learned = array_column($CA::products('fr', $learnRow, null, null, false), 'id');
    check('carrousels : vues et clics comptés (par carrousel et par produit), carrousel inconnu et aperçu ignorés',
        array_unique($evCodes) === [204] && $caSt === ['views' => 3, 'clicks' => 3, 'ctr' => 100.0] && ($ps[$lastId] ?? null) === ['views' => 3, 'clicks' => 3]
        && ($ps[$learnIds[0]]['clicks'] ?? -1) === 0, json_encode([$evCodes, $caSt, $ps]));
    check('carrousels : apprentissage (le produit le plus cliqué remonte en tête)', count($learnIds) > 1 && ($learned[0] ?? '') === $lastId, json_encode([$learnIds, $learned]));
    // ------------------------------------------------ Consentement (cookie du bandeau) et carrousel personnalisé « à la journée »
    $CS = DeepFind\Logging\Consent::class;
    [, $csCfg0] = $get("/api/v1/config?key=$key&lang=fr");
    DeepFind\Settings::set('consent_cookie', 'axeptio_cookies');
    DeepFind\Settings::set('consent_type', 'json');
    DeepFind\Settings::set('consent_key', 'DeepFind');
    DeepFind\CacheVersion::bump();
    [, $csCfg1] = $get("/api/v1/config?key=$key&lang=fr");
    check('consentement : rien envoyé au widget sans cookie configuré ; réglage transmis (nom, lecture, service DeepFind, clés ignorées $$)',
        array_key_exists('consent', $csCfg0) && $csCfg0['consent'] === null && ($csCfg1['consent'] ?? null) === ['cookie' => 'axeptio_cookies', 'type' => 'json', 'value' => '', 'key' => 'DeepFind', 'ignore' => '$$']
        && !$CS::validCookieName('a b') && !$CS::validCookieName('x;y') && $CS::validCookieName('axeptio_cookies'), json_encode([$csCfg0['consent'] ?? 'x', $csCfg1['consent'] ?? null]));
    $csDay = DeepFind\Logging\Audience::measureDay();
    $csVis = static fn (string $ua) => DeepFind\Db::value('SELECT consent FROM audience_visitors WHERE project_id = ? AND day = ? AND vhash = ?',
        [DeepFind\Project::id(), $csDay, DeepFind\Logging\Audience::visitorHash('127.0.0.1', $ua, $csDay)]);
    $csCodes = [
        $post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'cs' => 'u'], 'Mozilla/5.0 CS1'),
        $post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'co' => '1', 'cs' => 'a'], 'Mozilla/5.0 CS1'), // accepte ensuite
        $post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'm', 'cs' => 'r'], 'Mozilla/5.0 CS2'),
        $post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'co' => '1', 'cs' => 'p'], 'Mozilla/5.0 CS3'),
        $post('/api/v1/visit', ['key' => $key, 'lang' => 'fr', 'd' => 'd', 'co' => '1', 'cs' => 'z'], 'Mozilla/5.0 CS4'), // statut inconnu
    ];
    usleep(400000);
    $csSum = DeepFind\Logging\Audience::summary($csDay, $csDay)['total'];
    check('consentement : dernière réponse du visiteur gardée pour la journée (sans réponse puis accepté), refus, partiel ; statut inconnu ignoré ; totaux',
        array_unique($csCodes) === [204] && $csVis('Mozilla/5.0 CS1') === 'a' && $csVis('Mozilla/5.0 CS2') === 'r' && $csVis('Mozilla/5.0 CS3') === 'p'
        && in_array($csVis('Mozilla/5.0 CS4'), [null, false, ''], true) && $csSum['consent_a'] >= 1 && $csSum['consent_r'] >= 1 && $csSum['consent_p'] >= 1,
        json_encode([$csCodes, $csVis('Mozilla/5.0 CS1'), $csVis('Mozilla/5.0 CS4'), array_intersect_key($csSum, array_flip(['consent_a', 'consent_p', 'consent_r', 'consent_u']))]));
    $csJ = static fn (string $vh, string $c) => DeepFind\Db::exec('INSERT INTO journeys (project_id, day, vhash, device, started_at, last_at, consent) VALUES (?, ?, ?, ?, NOW(), NOW(), ?)',
        [DeepFind\Project::id(), $csDay, $vh, 'desktop', $c]);
    $csJ(str_repeat('c', 32), 'r');
    $csJ(str_repeat('d', 32), 'a');
    $jr = DeepFind\Logging\Journeys::list('all', '', '', 1, 50, 'r');
    $jrAll = DeepFind\Logging\Journeys::list('all', '', '', 1, 50, '');
    DeepFind\Db::exec('DELETE FROM journeys WHERE vhash IN (?, ?)', [str_repeat('c', 32), str_repeat('d', 32)]);
    check('consentement : parcours filtrés par réponse au bandeau', array_column($jr['rows'], 'vhash') === [str_repeat('c', 32)] && $jrAll['total'] >= 2, json_encode($jr['rows']));
    // carrousel « à la journée » : produits vus aujourd'hui gardés côté serveur (empreinte du jour), sans rien envoyer depuis le navigateur
    $caOther = array_values(array_filter($caDocs, static fn ($d) => $d['id'] !== $caRef['id'] && ($d['url_path'] ?? '') !== ''))[0];
    $dayUa = ['User-Agent: Mozilla/5.0 DayHist'];
    [, $dhOff] = $get("/api/v1/carousels?key=$key&lang=fr&hs=1&page=" . rawurlencode($caRef['url_path']), $dayUa); // réglage « consentement » : ignoré
    DeepFind\Settings::set('carousel_personal', 'day');
    DeepFind\CacheVersion::bump();
    [, $dhCfg] = $get("/api/v1/config?key=$key&lang=fr");
    [$dh1c, $dh1] = $get("/api/v1/carousels?key=$key&lang=fr&hs=1&page=" . rawurlencode($caRef['url_path']), $dayUa);
    [, $dh2] = $get("/api/v1/carousels?key=$key&lang=fr&hs=1&page=" . rawurlencode($caOther['url_path']), $dayUa);
    [, $dhOtherVisitor] = $get("/api/v1/carousels?key=$key&lang=fr&hs=1&page=/", ['User-Agent: Mozilla/5.0 Autre']);
    [, $dhNoHs] = $get("/api/v1/carousels?key=$key&lang=fr&page=/", $dayUa);
    $dhPer = array_column(array_values(array_filter($dh2['carousels'] ?? [], static fn ($c) => $c['id'] === $idCaPer))[0]['products'] ?? [], 'id');
    DeepFind\Settings::set('carousel_history_days', '7');
    DeepFind\CacheVersion::bump();
    [, $hdCfg] = $get("/api/v1/config?key=$key&lang=fr");
    DeepFind\Settings::set('carousel_history_days', '500');
    $hdBad = $CA::historyDays();
    DeepFind\Settings::set('carousel_history_days', '30');
    check('carrousels : durée de l\'historique dans le navigateur réglable (envoyée au widget), valeur hors limites ramenée à 30 jours',
        ($hdCfg['history_days'] ?? null) === 7 && $hdBad === 30, json_encode([$hdCfg['history_days'] ?? null, $hdBad]));
    DeepFind\Settings::set('carousel_personal', 'consent');
    DeepFind\Settings::set('consent_cookie', '');
    DeepFind\CacheVersion::bump();
    check('carrousels « à la journée » : produits vus gardés sous l\'empreinte du jour (le plus récent en tête), utilisés sans consentement ; autre visiteur à part',
        ($dhCfg['personal'] ?? '') === 'day' && !isset($dhOff['day_history']) && $dh1c === 200 && ($dh1['day_history'] ?? null) === [$caRef['id']]
        && ($dh2['day_history'] ?? null) === [$caOther['id'], $caRef['id']] && ($dhPer[0] ?? '') === $caRef['id'] && !in_array($caOther['id'], $dhPer, true)
        && ($dhOtherVisitor['day_history'] ?? null) === [] && !isset($dhNoHs['day_history']),
        json_encode([$dhCfg['personal'] ?? '', $dh1['day_history'] ?? null, $dh2['day_history'] ?? null, $dhPer, $dhOtherVisitor['day_history'] ?? null]));
    // ------------------------------------------------ Clic dans le champ vide : recherches populaires et produits d'un carrousel
    $SG = DeepFind\Widget\Suggest::class;
    check('champ vide : rien par défaut', ($cfC['focus'] ?? null) === false);
    DeepFind\Settings::set('widget_focus_queries', 'list');
    DeepFind\Settings::set('widget_focus_queries_list', "palmes\nmasque\nPalmes\n" . str_repeat('x', 70));
    DeepFind\Settings::set('widget_focus_count', '8');
    DeepFind\CacheVersion::bump();
    [, $cfSg] = $get("/api/v1/config?key=$key&lang=fr");
    [$sgC, $sgD] = $get("/api/v1/suggest?key=$key&lang=fr");
    check('champ vide : configuration du widget, recherches de la liste (sans doublon ni texte trop long)', ($cfSg['focus'] ?? null) === ['queries' => true, 'products' => true, 'side' => false, 'recent' => false, 'recent_top' => 0, 'banner' => false]
        && $sgC === 200 && ($sgD['queries'] ?? null) === ['palmes', 'masque'], json_encode([$cfSg['focus'] ?? null, $sgD['queries'] ?? null]));
    // Dernières recherches gardées côté serveur (empreinte du jour) : rien dans le navigateur, reproposées le jour même
    // Empreinte enrichie (langue + résolution d'écran) : seulement si le réglage est actif, valeur validée
    $AUf = DeepFind\Logging\Audience::class;
    $fpBase = $AUf::visitorHash('198.51.100.9', 'UA-F');
    $AUf::setFingerprint('fr-FR|390x844');
    $fpOff = $AUf::visitorHash('198.51.100.9', 'UA-F');
    DeepFind\Settings::set('audience_fp_extra', '1');
    $fpA = $AUf::visitorHash('198.51.100.9', 'UA-F');
    $AUf::setFingerprint('en-GB|390x844');
    $fpB = $AUf::visitorHash('198.51.100.9', 'UA-F');
    $AUf::setFingerprint('<script>|1x1');
    $fpBad = $AUf::visitorHash('198.51.100.9', 'UA-F');
    [, $fpCfg] = $get("/api/v1/config?key=$key&lang=fr");
    DeepFind\Settings::set('audience_fp_extra', '0');
    $AUf::setFingerprint(null);
    check('empreinte enrichie : langue et écran pris en compte seulement si activée, valeur invalide ignorée, réglage envoyé au widget',
        $fpOff === $fpBase && $fpA !== $fpBase && $fpB !== $fpA && $fpBad === $fpBase && ($fpCfg['fp'] ?? null) === true, json_encode([$fpCfg['fp'] ?? null]));
    $RS = DeepFind\Widget\RecentSearches::class;
    $rsStore = new class () implements DeepFind\Store\KvStore {
        public array $d = [];
        public function get(string $key): mixed { return $this->d[$key] ?? null; }
        public function set(string $key, mixed $value, int $ttl): void { $this->d[$key] = $value; }
        public function incr(string $key, int $ttl): int { return $this->d[$key] = ($this->d[$key] ?? 0) + 1; }
        public function incrBy(string $key, int $by, int $ttl): int { return $this->d[$key] = ($this->d[$key] ?? 0) + $by; }
        public function delete(string $key): void { unset($this->d[$key]); }
        public function name(): string { return 'test'; }
        public function stats(): array { return []; }
        public function purge(array $prefixes): int { return 0; }
    };
    $rsT = 1_800_000_000;
    $RS::add($rsStore, '198.51.100.7', 'UA-A', 'pal', $rsT);
    $RS::add($rsStore, '198.51.100.7', 'UA-A', 'palme', $rsT + 2);
    $RS::add($rsStore, '198.51.100.7', 'UA-A', 'Masque', $rsT + 40);
    $RS::add($rsStore, '198.51.100.7', 'UA-A', 'jean@example.com', $rsT + 60);
    $RS::add($rsStore, '198.51.100.7', 'UA-A', 'commande 1234567', $rsT + 70);
    $RS::add($rsStore, '198.51.100.7', 'UA-A', 'palme', $rsT + 90);
    $rsA = $RS::get($rsStore, '198.51.100.7', 'UA-A');
    $rsB = $RS::get($rsStore, '198.51.100.7', 'UA-B');
    $RS::remove($rsStore, '198.51.100.7', 'UA-A', 'MASQUE');
    $rsA2 = $RS::get($rsStore, '198.51.100.7', 'UA-A');
    $RS::remove($rsStore, '198.51.100.7', 'UA-A', null);
    check('dernières recherches côté serveur : saisie en cours fusionnée, doublon remonté, e-mail et numéro ignorés, par empreinte, retrait',
        $rsA === ['palme', 'Masque'] && $rsB === [] && $rsA2 === ['palme'] && $RS::get($rsStore, '198.51.100.7', 'UA-A') === [], json_encode([$rsA, $rsB, $rsA2]));
    DeepFind\Settings::set('widget_focus_recent_top', '5');
    DeepFind\Settings::set('widget_focus_recent_store', 'server');
    DeepFind\CacheVersion::bump();
    $rsUa = 'User-Agent: Mozilla/5.0 RecentTests';
    [, $rsCfg] = $get("/api/v1/config?key=$key&lang=fr");
    $rsSearch = $get("/api/v1/search?key=$key&q=masque&limit=5&sid=sidrecent0000001", [$rsUa]);
    $get("/api/v1/search?key=$key&q=zzqqxxnothing&limit=5&sid=sidrecent0000001", [$rsUa]);
    usleep(300000);
    [, $rsS1] = $get("/api/v1/suggest?key=$key&lang=fr", [$rsUa]);
    [, $rsOther] = $get("/api/v1/suggest?key=$key&lang=fr");
    $rsDel = $post('/api/v1/recent', ['key' => $key, 'lang' => 'fr', 'q' => 'masque'], 'Mozilla/5.0 RecentTests');
    usleep(200000);
    [, $rsS2] = $get("/api/v1/suggest?key=$key&lang=fr", [$rsUa]);
    DeepFind\Settings::set('widget_focus_recent_store', 'browser');
    DeepFind\CacheVersion::bump();
    [, $rsS3] = $get("/api/v1/suggest?key=$key&lang=fr", [$rsUa]);
    check('dernières recherches côté serveur : réglage envoyé au widget, recherche avec résultats reproposée au même visiteur seulement, croix, mode navigateur = rien',
        ($rsCfg['focus']['recent_srv'] ?? false) === true && ($rsS1['recent'] ?? null) === ['masque'] && ($rsOther['recent'] ?? null) === []
        && $rsDel === 204 && ($rsS2['recent'] ?? null) === [] && !array_key_exists('recent', $rsS3), json_encode([$rsSearch[0], $rsSearch[1]['total'] ?? $rsSearch[1], $rsCfg['focus'] ?? null, $rsS1['recent'] ?? null, $rsOther['recent'] ?? null, $rsDel, $rsS2['recent'] ?? null]));
    DeepFind\Settings::set('widget_focus_recent_top', '0');
    DeepFind\CacheVersion::bump();
    // mêmes règles qu'une recherche sans mot : même ordre que l'API de recherche (score métier, règles de boost), en stock
    $sgIds = array_column($sgD['products'] ?? [], 'id');
    $sgEngine = (new DeepFind\Search\SearchService(DeepFind\Meili\MeiliClient::search()))->search(DeepFind\Search\SearchRequest::fromArray(['q' => '', 'lang' => 'fr', 'limit' => 8, 'in_stock' => '1', 'posts' => '0']));
    check('champ vide : 8 premiers produits du moteur (mêmes règles qu\'une recherche), en stock, sans donnée interne', count($sgIds) === 8
        && $sgIds === array_column($sgEngine['products'], 'id') && array_filter($sgD['products'], static fn ($p) => empty($p['in_stock'])) === []
        && !str_contains(json_encode($sgD), 'margin'), json_encode($sgIds));
    DeepFind\Settings::set('widget_focus_sort', 'price:asc');
    DeepFind\CacheVersion::bump();
    $sgPrices = array_map(static fn ($p) => (float) ($p['final_price'] ?? $p['price'] ?? 0), $SG::products('fr'));
    $sgSorted = $sgPrices;
    sort($sgSorted);
    check('champ vide : tri au choix (prix croissant)', count($sgPrices) === 8 && $sgPrices === $sgSorted, json_encode($sgPrices));
    // suite au défilement (option) : lots de 8, jusqu'au total réglé, sans doublon ; sans l'option, pas de suite
    check('champ vide : pas de suite sans l\'option', ($SG::productsPage('fr', 0)['more'] ?? null) === false && $SG::productsPage('fr', 8)['products'] === []);
    DeepFind\Settings::set('widget_focus_more', '1');
    DeepFind\Settings::set('widget_focus_max', '20');
    $sgP0 = $SG::productsPage('fr', 0);
    [$sgMc, $sgMd] = $get("/api/v1/suggest?key=$key&lang=fr&offset=8");
    $sgP2 = $SG::productsPage('fr', 16);
    $sgAll = array_merge(array_column($sgP0['products'], 'id'), array_column($sgMd['products'] ?? [], 'id'), array_column($sgP2['products'], 'id'));
    check('champ vide : produits suivants au défilement (lots de 8, total limité à 20, sans doublon, ordre conservé)', $sgP0['more'] === true && $sgMc === 200
        && ($sgMd['queries'] ?? null) === [] && count($sgMd['products'] ?? []) === 8 && ($sgMd['more'] ?? null) === true
        && count($sgP2['products']) === 4 && $sgP2['more'] === false && count(array_unique($sgAll)) === 20 && $SG::productsPage('fr', 20)['products'] === [],
        json_encode([$sgP0['more'], $sgMd['more'] ?? null, count($sgP2['products']), count(array_unique($sgAll))]));
    DeepFind\Settings::set('widget_focus_more', '0');
    DeepFind\Settings::set('widget_focus_max', '96');
    // affichage slider transmis au widget ; filtres par page repris selon l'adresse visitée (option)
    DeepFind\Settings::set('widget_focus_display', 'slider');
    DeepFind\Settings::set('widget_focus_sort', 'relevance');
    $sgPrBrand = (string) ($SG::products('fr')[1]['brand'] ?? '');
    [$sgPrRule] = DeepFind\Rules\PageRules::sanitize(['name' => 'Test champ vide', 'active' => 1, 'urls' => [['match' => 'contains', 'text' => '/rayon-zz']],
        'action' => 'only', 'conditions' => [['field' => 'brand', 'op' => 'in', 'values' => [$sgPrBrand]]]], 'fr');
    $sgPrId = $sgPrRule ? DeepFind\Rules\PageRules::save('fr', $sgPrRule, null) : 0;
    $sgOff = $SG::forWidget('fr', 0, '/rayon-zz/conserves');
    DeepFind\Settings::set('widget_focus_page_rule', '1');
    [, $sgOn] = $get("/api/v1/suggest?key=$key&lang=fr&page=" . rawurlencode('/rayon-zz/conserves'));
    $sgOther = $SG::products('fr', '/autre-page');
    check('champ vide : slider transmis au widget, filtre par page appliqué selon l\'adresse (option), autres pages inchangées',
        $sgPrId > 0 && $sgPrBrand !== '' && ($sgOn['display'] ?? '') === 'slider'
        && array_filter($sgOff['products'], static fn ($p) => ($p['brand'] ?? '') !== $sgPrBrand) !== []
        && ($sgOn['products'] ?? []) !== [] && array_filter($sgOn['products'], static fn ($p) => ($p['brand'] ?? '') !== $sgPrBrand) === []
        && array_column($sgOther, 'id') === array_column($SG::products('fr'), 'id'),
        json_encode([$sgPrBrand, array_column($sgOn['products'] ?? [], 'brand')]));
    // « uniquement à l'ouverture » : appliqué au champ vide (même option décochée), pas à la recherche ; « pendant la recherche » : l'inverse
    $sgPrRow = $sgPrId ? DeepFind\Rules\PageRules::find($sgPrId, 'fr') : null;
    $sgScope = static function (string $scope) use ($sgPrRow, $sgPrId) {
        DeepFind\Rules\PageRules::save('fr', ['scope' => $scope] + $sgPrRow, $sgPrId);
        return [DeepFind\Rules\PageRules::match('fr', '/rayon-zz/x', 'search')['id'] ?? 0, DeepFind\Rules\PageRules::match('fr', '/rayon-zz/x', 'initial')['id'] ?? 0];
    };
    DeepFind\Settings::set('widget_focus_page_rule', '0');
    $sgInit = $sgPrRow ? $sgScope('initial') : [];
    $sgInitProducts = $SG::products('fr', '/rayon-zz/conserves');
    $sgSearch = $sgPrRow ? $sgScope('search') : [];
    $sgSearchProducts = $SG::products('fr', '/rayon-zz/conserves');
    [$sgBad] = DeepFind\Rules\PageRules::sanitize(['name' => 'x', 'urls' => [['text' => '/a']], 'scope' => 'zz',
        'conditions' => [['field' => 'brand', 'op' => 'in', 'values' => ['b']]]], 'fr');
    check('filtres par page : « uniquement à l\'ouverture » / « uniquement pendant la recherche »',
        $sgInit === [0, $sgPrId] && $sgSearch === [$sgPrId, 0] && ($sgBad['scope'] ?? '') === 'both'
        && $sgInitProducts !== [] && array_filter($sgInitProducts, static fn ($p) => ($p['brand'] ?? '') !== $sgPrBrand) === []
        && array_column($sgSearchProducts, 'id') === array_column($SG::products('fr'), 'id'),
        json_encode([$sgInit, $sgSearch]));
    if ($sgPrId) {
        DeepFind\Rules\PageRules::delete($sgPrId, 'fr');
    }
    DeepFind\Settings::set('widget_focus_page_rule', '0');
    DeepFind\Settings::set('widget_focus_display', 'grid');
    DeepFind\Settings::set('widget_focus_sort', 'price:asc');
    // colonne de gauche : blocs dans l'ordre choisi ; recherches populaires en liste ; catégorie = parcours filtré, non journalisé
    $sgSide = $SG::sanitizeSide([['type' => 'posts', 'on' => 1, 'count' => 3], ['type' => 'zz'], ['type' => 'category', 'on' => 1, 'count' => 4],
        ['type' => 'posts', 'on' => 0], ['type' => 'popular', 'on' => 1], ['type' => 'recent', 'on' => 1, 'count' => 99]]);
    DeepFind\Settings::set('widget_focus_side', DeepFind\Text::json($sgSide));
    $sgQm = DeepFind\Settings::get('widget_focus_queries');
    $sgQl = DeepFind\Settings::get('widget_focus_queries_list');
    DeepFind\Settings::set('widget_focus_queries', 'list');
    DeepFind\Settings::set('widget_focus_queries_list', "palmes\nmasque");
    [, $sgS] = $get("/api/v1/suggest?key=$key&lang=fr");
    $sgTypes = array_column($sgS['side'] ?? [], 'type');
    $sgCat = null;
    foreach ($sgS['side'] ?? [] as $b) {
        if ($b['type'] === 'facet') {
            $sgCat = $b;
        }
    }
    $sgCfg = $SG::widgetConfig();
    check('champ vide : colonne de gauche (ordre choisi, populaires en liste, catégories, articles, dernières recherches)',
        array_column($sgSide, 'type') === ['posts', 'category', 'popular', 'recent', 'attr'] && $sgSide[3]['count'] === 10 && !$sgSide[4]['on']
        && $sgTypes === ['posts', 'facet', 'popular', 'recent'] && ($sgS['queries'] ?? null) === []
        && ($sgS['side'][2]['items'] ?? []) === ['palmes', 'masque'] && $sgCat !== null && $sgCat['code'] === 'category'
        && count($sgCat['items']) >= 1 && count($sgCat['items']) <= 4
        && count($sgS['side'][0]['items'] ?? []) >= 1 && str_starts_with((string) ($sgS['side'][0]['items'][0]['url'] ?? ''), 'http')
        && is_array($sgCfg) && $sgCfg['recent'] === true && $sgCfg['side'] === true,
        json_encode($sgS['side'] ?? null));
    $sgLogs = (int) DeepFind\Db::value("SELECT COUNT(*) FROM search_logs WHERE query_norm = ''");
    [, $sgAll] = $get("/api/v1/search?key=$key&lang=fr&q=&posts=0");
    [, $sgBr] = $get("/api/v1/search?key=$key&lang=fr&q=&posts=0&category[]=" . rawurlencode((string) ($sgCat['items'][0] ?? '')));
    $sgSel = [];
    foreach ($sgBr['facets'] ?? [] as $f) {
        if ($f['code'] === 'category') {
            $sgSel = array_column(array_filter($f['values'], static fn ($v) => $v['selected']), 'value');
        }
    }
    check('champ vide : clic sur une catégorie = produits filtrés sans mot (filtre coché, pas de recherche journalisée)',
        ($sgBr['total'] ?? 0) > 0 && ($sgBr['total'] ?? 0) < ($sgAll['total'] ?? 0) && $sgSel === [($sgCat['items'][0] ?? '')]
        && (int) DeepFind\Db::value("SELECT COUNT(*) FROM search_logs WHERE query_norm = ''") === $sgLogs,
        json_encode([$sgBr['total'] ?? null, $sgAll['total'] ?? null, $sgSel]));
    DeepFind\Settings::set('widget_focus_side', '');
    DeepFind\Settings::set('widget_focus_queries', $sgQm);
    DeepFind\Settings::set('widget_focus_queries_list', $sgQl);
    check('champ vide : sans bloc coché, pas de colonne', $SG::side('fr') === [] && !isset(($SG::widgetConfig() ?: [])['recent']) || (($SG::widgetConfig() ?: [])['recent'] ?? false) === false);
    // conditions sur les produits (comme les carrousels) : uniquement la marque choisie
    $sgBrand = (string) ($sgD['products'][0]['brand'] ?? '');
    DeepFind\Settings::set('widget_focus_rule', DeepFind\Text::json(['match_all' => true, 'conditions' => [['field' => 'brand', 'op' => 'in', 'values' => [$sgBrand]]]]));
    $sgRuled = $SG::products('fr');
    check('champ vide : conditions sur les produits (marque choisie seulement)', $sgBrand !== '' && $sgRuled !== []
        && array_filter($sgRuled, static fn ($p) => ($p['brand'] ?? '') !== $sgBrand) === [], json_encode([$sgBrand, array_column($sgRuled, 'brand')]));
    DeepFind\Settings::set('widget_focus_rule', '');
    // recherches les plus fréquentes : au moins 3 visiteurs, résultats exacts, jamais une donnée personnelle
    $sgLog = static function (string $q, string $norm, int $visitors, int $results = 5, int $approx = 0): void {
        for ($i = 0; $i < $visitors; $i++) {
            DeepFind\Db::insert('search_logs', ['project_id' => DeepFind\Project::id(), 'created_at' => date('Y-m-d H:i:s'), 'lang' => 'fr', 'query' => $q,
                'query_norm' => $norm, 'results' => $results, 'approx' => $approx, 'ip_hash' => 'sg' . $i, 'ip_masked' => 'x', 'is_final' => 1]);
        }
    };
    $sgLog('Tuba Zz', 'tuba zz', 4);
    $sgLog('jean@exemple.fr', 'jean@exemple.fr', 5);
    $sgLog('rare zz', 'rare zz', 2);
    $sgLog('approche zz', 'approche zz', 4, 0, 1);
    $sgPop = $SG::popular('fr', 12);
    check('champ vide : recherches fréquentes (3 visiteurs au moins, avec résultats exacts, sans e-mail), écrites en minuscules',
        in_array('tuba zz', $sgPop, true) && !in_array('jean@exemple.fr', $sgPop, true) && !in_array('rare zz', $sgPop, true) && !in_array('approche zz', $sgPop, true),
        json_encode($sgPop));
    // critères : 2 visiteurs suffisent, mots exclus (sans accent ni majuscule)
    DeepFind\Settings::set('widget_focus_queries_min', '2');
    DeepFind\Settings::set('widget_focus_queries_exclude', "TUBÂ\nautre");
    $sgPop2 = $SG::popular('fr', 12);
    DeepFind\Settings::set('widget_focus_queries_min', '1');
    check('champ vide : critères des recherches (visiteurs minimum, mots exclus, jamais moins de 2 visiteurs)', in_array('rare zz', $sgPop2, true)
        && !in_array('tuba zz', $sgPop2, true) && $SG::queryMinVisitors() === 2, json_encode($sgPop2));
    DeepFind\Settings::set('widget_focus_queries_min', '3');
    DeepFind\Settings::set('widget_focus_queries_exclude', '');
    DeepFind\Db::exec("DELETE FROM search_logs WHERE ip_hash LIKE 'sg%' AND query_norm IN ('tuba zz', 'jean@exemple.fr', 'rare zz', 'approche zz')");
    DeepFind\Settings::set('widget_focus_queries', 'off');
    DeepFind\Settings::set('widget_focus_queries_list', '');
    DeepFind\Settings::set('widget_focus_count', '0');
    DeepFind\Settings::set('widget_focus_sort', 'relevance');

    // ------------------------------------------------ Libellés produits (Recommandations › Libellés produits)
    $LB = DeepFind\Rules\Labels::class;
    DeepFind\Db::exec('DELETE FROM product_labels');
    [$lbBad, $lbErr] = $LB::sanitize(['text' => '  ', 'conditions' => []], 'fr');
    check('libellés : texte et condition obligatoires', $lbBad === null && count($lbErr) === 2, json_encode($lbErr));
    check('libellés : CSS réduit à des déclarations (accolades, @, balises, url non https, commentaires retirés)',
        $LB::css("color: red;\n}</style><script>body{x}") === "color: red;\nscriptbodyx"
        && $LB::css('@import "x.css"; background: url(javascript:alert(1)); color: blue') === 'background: ); color: blue'
        && $LB::css('background: url(https://cdn.example.com/a.png) /* note */; color: #fff') === 'background: url(https://cdn.example.com/a.png) ; color: #fff'
        && $LB::css('width: expression(alert(1))') === 'width: alert(1))');
    $lbC4 = array_values(array_filter($caDocs, static fn ($d) => ($d['brand'] ?? '') === 'C4'))[0];
    [$lb1] = $LB::sanitize(['text' => 'Exclu web', 'css' => "background:#e30613;color:#fff", 'position' => 'zz', 'active' => true,
        'conditions' => [['field' => 'brand', 'values' => ['C4']]]], 'fr');
    [$lb2] = $LB::sanitize(['text' => 'Stock', 'name' => 'En stock', 'position' => 'br', 'active' => true, 'conditions' => [['field' => 'in_stock', 'values' => ['1']]]], 'fr');
    [$lb3] = $LB::sanitize(['text' => '-{remise}%', 'position' => 'tr', 'active' => true, 'conditions' => [['field' => 'in_stock', 'values' => ['1']]]], 'fr');
    [$lb4] = $LB::sanitize(['text' => 'Inactif', 'position' => 'mc', 'active' => false, 'conditions' => [['field' => 'in_stock', 'values' => ['1']]]], 'fr');
    $idLb1 = $LB::save('fr', $lb1, null);
    $idLb2 = $LB::save('fr', $lb2, null);
    $idLb3 = $LB::save('fr', $lb3, null);
    $idLb4 = $LB::save('fr', $lb4, null);
    [$lb5] = $LB::sanitize(['text' => 'Nouveau', 'position' => 'tl', 'active' => true, 'conditions' => [['field' => 'in_stock', 'values' => ['1']]]], 'fr');
    $idLb5 = $LB::save('fr', $lb5, null);
    check('libellés : emplacement inconnu = en haut à gauche, nom par défaut = texte, nouveau en dernier',
        $lb1['position'] === 'tl' && $lb1['name'] === 'Exclu web' && array_column($LB::all('fr'), 'id') === [$idLb1, $idLb2, $idLb3, $idLb4, $idLb5]);
    $lbAct = $LB::active('fr');
    $docSale = ['brand' => 'C4', 'in_stock' => 1, 'discount_percent' => 20];
    $docNoSale = ['brand' => 'C4', 'in_stock' => 1, 'discount_percent' => 0];
    check('libellés : par priorité, limités par emplacement, inactif ignoré, {remise} sans remise ignoré',
        $LB::forDoc($lbAct, $docSale, 9) === [$idLb1, $idLb2, $idLb3, $idLb5] && $LB::forDoc($lbAct, $docSale, ['tl' => 1]) === [$idLb1, $idLb2, $idLb3]
        && $LB::forDoc($lbAct, $docSale, 1) === [$idLb1, $idLb2, $idLb3]
        && $LB::forDoc($lbAct, $docNoSale, 9) === [$idLb1, $idLb2, $idLb5] && $LB::forDoc($lbAct, ['brand' => 'Cressi', 'in_stock' => 0], 9) === []);
    $lbDocVar = ['brand' => 'cressi', 'name' => 'Palmes', 'discount_percent' => 12.5, 'attr' => ['bon_achat' => ['10 €'], 'usage' => ['chasse', 'Plongée'], 'vide' => ['']]];
    check('libellés : variables du flux dans le texte, casse, plusieurs valeurs, vide ou absent = non affiché',
        $LB::render('{bon_achat} EN BON ACHAT', $lbDocVar) === '10 € EN BON ACHAT' && $LB::render('{marque|majuscules} {usage|capitale}', $lbDocVar) === 'CRESSI Chasse, Plongée'
        && $LB::render('{NOM|minuscules} -{remise}%', $lbDocVar) === 'palmes -12,5%' && $LB::render('{bon_achat}', ['attr' => []]) === null
        && $LB::render('{vide}', $lbDocVar) === null && $LB::render('Exclu web', []) === 'Exclu web' && !$LB::hasVars('Exclu web') && $LB::hasVars('{a|maj}')
        && $LB::textsFor([['id' => 7, 'text' => '{bon_achat}'], ['id' => 8, 'text' => 'Fixe']], [7, 8], $lbDocVar) === [7 => '10 €']
        && $LB::forDoc([['id' => 7, 'text' => '{bon_achat}', 'position' => 'tl', 'match_all' => true, 'conditions' => []]], ['attr' => []], 9) === []);
    check('libellés : aperçu selon les conditions en cours de saisie (route protégée)', str_contains((string) file_get_contents(APP_ROOT . '/src/Admin/App.php'), "'POST /admin/labels/samples'"));
    $lbInset0 = $LB::inset('fr');
    $LB::setInset('fr', 0);
    $lbInsetCfg = $LB::widgetConfig('fr');
    $LB::setInset('fr', 99);
    $lbInset99 = $LB::inset('fr');
    $LB::setInset('fr', 6);
    check('libellés : marge autour des libellés (6 par défaut, 0 = alignés sur le texte, 30 au plus, envoyée au widget)',
        $lbInset0 === 6 && is_array($lbInsetCfg) && $lbInsetCfg['inset'] === 0 && $lbInset99 === 30, json_encode([$lbInset0, $lbInset99]));
    $LB::reorder('fr', [$idLb5, $idLb3, $idLb1, 99999]);
    $LB::setMax('fr', 'tl', 1);
    $LB::setMax('fr', 'zz', 5);
    $lbMaxes = $LB::maxes('fr');
    check('libellés : nouvel ordre (identifiants inconnus ignorés, oubliés à la fin) et maximum par emplacement enregistré',
        array_column($LB::all('fr'), 'id') === [$idLb5, $idLb3, $idLb1, $idLb2, $idLb4] && $lbMaxes['tl'] === 1 && $lbMaxes['tr'] === $LB::MAX_DEFAULT
        && count($lbMaxes) === 9 && $LB::forDoc($LB::active('fr'), $docSale, $lbMaxes) === [$idLb5, $idLb3, $idLb2], json_encode($lbMaxes));
    $svcLb = new DeepFind\Search\SearchService(DeepFind\Meili\MeiliClient::search());
    $resLb = $svcLb->search(DeepFind\Search\SearchRequest::fromArray(['q' => '', 'lang' => 'fr', 'limit' => 48]));
    $lbHits = $resLb['hits'] ?? $resLb['products'] ?? [];
    $lbOfC4 = array_values(array_filter($lbHits, static fn ($p) => ($p['brand'] ?? '') === 'C4' && ($p['in_stock'] ?? false)))[0] ?? null;
    $lbOther = array_values(array_filter($lbHits, static fn ($p) => ($p['brand'] ?? '') !== 'C4' && ($p['in_stock'] ?? false) && empty($p['discount_percent'])))[0] ?? null;
    check('libellés : recherche (identifiants seulement, 1 seul en haut à gauche, champs des conditions non renvoyés)', $lbOfC4 !== null && $lbOther !== null
        && in_array($idLb5, $lbOfC4['labels'] ?? [], true) && !in_array($idLb1, $lbOfC4['labels'] ?? [], true) && in_array($idLb2, $lbOfC4['labels'] ?? [], true)
        && ($lbOther['labels'] ?? null) === [$idLb5, $idLb2]
        && !array_key_exists('category_names', $lbOfC4) && !array_key_exists('attr', $lbOfC4), json_encode([$lbOfC4, $lbOther]));
    $fpLb = $CA::forPage('fr', ['page' => '/fr/plongee/palmes.html', 'history' => null]);
    $lbCar = array_merge(...array_map(static fn ($c) => $c['products'], $fpLb['carousels'] ?: [['products' => []]]));
    check('libellés : carrousels (libellés ajoutés aux produits, maximum par emplacement)', $lbCar !== [] && array_filter($lbCar, static fn ($p) => !empty($p['labels'])) !== []
        && array_filter($lbCar, static fn ($p) => in_array($idLb1, $p['labels'] ?? [], true) && in_array($idLb5, $p['labels'] ?? [], true)) === [], json_encode(array_slice($lbCar, 0, 3)));
    DeepFind\CacheVersion::bump();
    [, $cfLb] = $get("/api/v1/config?key=$key&lang=fr");
    check('libellés : configuration du widget (texte, emplacement, style, maximum ; sans conditions)', ($cfLb['labels']['max']['tl'] ?? 0) === 1 && ($cfLb['labels']['max']['br'] ?? 0) === $LB::MAX_DEFAULT
        && array_column($cfLb['labels']['list'] ?? [], 'id') === [$idLb5, $idLb3, $idLb1, $idLb2] && ($cfLb['labels']['list'][2]['css'] ?? '') === 'background:#e30613;color:#fff'
        && ($cfLb['labels']['list'][2]['pos'] ?? '') === 'tl' && !str_contains(json_encode($cfLb['labels']), 'conditions'), json_encode($cfLb['labels'] ?? null));
    [$lbP1, $lbPErr1] = $LB::sanitize(['text' => 'Noël', 'duration' => 'period', 'starts_at' => '2026-12-01', 'conditions' => [['field' => 'in_stock', 'values' => ['1']]]], 'fr');
    [$lbP2, $lbPErr2] = $LB::sanitize(['text' => 'Noël', 'duration' => 'period', 'starts_at' => '2026-12-24', 'ends_at' => '2026-12-01', 'conditions' => [['field' => 'in_stock', 'values' => ['1']]]], 'fr');
    $lbDay = static fn (int $d) => date('Y-m-d', strtotime("$d days"));
    [$lbFut] = $LB::sanitize(['text' => 'Bientôt', 'active' => true, 'duration' => 'period', 'starts_at' => $lbDay(2), 'ends_at' => $lbDay(5), 'conditions' => [['field' => 'in_stock', 'values' => ['1']]]], 'fr');
    [$lbNow] = $LB::sanitize(['text' => 'Cette semaine', 'active' => true, 'duration' => 'period', 'starts_at' => $lbDay(-1), 'ends_at' => $lbDay(0), 'conditions' => [['field' => 'in_stock', 'values' => ['1']]]], 'fr');
    [$lbOld] = $LB::sanitize(['text' => 'Fini', 'active' => true, 'duration' => 'period', 'starts_at' => $lbDay(-9), 'ends_at' => $lbDay(-1), 'conditions' => [['field' => 'in_stock', 'values' => ['1']]]], 'fr');
    $idFut = $LB::save('fr', $lbFut, null);
    $idNow = $LB::save('fr', $lbNow, null);
    $idOld = $LB::save('fr', $lbOld, null);
    $lbActIds = array_column($LB::active('fr'), 'id');
    check('libellés : période facultative (dates obligatoires et dans l\'ordre ; seuls les libellés du jour sont appliqués)',
        $lbP1 === null && $lbP2 === null && $lbPErr1 !== [] && str_contains(implode(' ', $lbPErr2), 'antérieure') && $lb1['starts_at'] === null
        && in_array($idNow, $lbActIds, true) && !in_array($idFut, $lbActIds, true) && !in_array($idOld, $lbActIds, true)
        && $LB::period($LB::find('fr', $idFut)) === 'scheduled' && $LB::period($LB::find('fr', $idOld)) === 'expired', json_encode([$lbPErr1, $lbPErr2, $lbActIds]));
    DeepFind\Db::exec('DELETE FROM product_labels');
    DeepFind\Settings::set('labels_max_fr', '');
    DeepFind\CacheVersion::bump();
    [, $cfLb0] = $get("/api/v1/config?key=$key&lang=fr");
    check('libellés : aucun libellé = rien dans la configuration ni les produits', ($cfLb0['labels'] ?? null) === false
        && array_values(array_unique($LB::maxes('fr'))) === [$LB::MAX_DEFAULT]);
    DeepFind\Settings::set('labels_max_fr', '3');
    check('libellés : ancien réglage (un seul nombre) appliqué à tous les emplacements', array_values(array_unique($LB::maxes('fr'))) === [3]);
    DeepFind\Settings::set('labels_max_fr', '');

    $CA::delete($idCaAuto, 'fr');
    check('carrousels : suppression (statistiques comprises)', $CA::find($idCaAuto, 'fr') === null
        && (int) DeepFind\Db::value('SELECT COUNT(*) FROM carousel_product_stats WHERE carousel_id = ?', [$idCaAuto]) === 0);
    foreach (['carousels', 'carousel_stats', 'carousel_product_stats'] as $t0) {
        DeepFind\Db::exec("DELETE FROM `$t0`");
    }
    DeepFind\CacheVersion::bump();

    // ------------------------------------------------ Supervision (Analyse › Temps réel & charge)
    $MT = DeepFind\Logging\Metrics::class;
    $mStore = DeepFind\Store\Store::get();
    $mT = intdiv(time() - 3 * 86400, 60) * 60 + 10; // il y a 3 jours : aucune autre mesure à cette minute
    DeepFind\Db::exec('DELETE FROM metrics_minute WHERE minute BETWEEN ? AND ?', [date('Y-m-d H:i:s', $mT - 120), date('Y-m-d H:i:s', $mT + 120)]);
    DeepFind\Db::exec('DELETE FROM live_visitors');
    $MT::$project = 1;
    foreach ([[30, false, false], [80, true, false], [150, false, true], [700, false, false]] as [$ms0, $cached0, $empty0]) {
        $MT::$search = ['cached' => $cached0, 'empty' => $empty0];
        $MT::record('/api/v1/search', 200, $ms0, '203.0.113.5', 'Mozilla/5.0 A', $mT, $mStore);
    }
    $MT::$search = [];
    $MT::record('/api/v1/visit', 204, 5, '203.0.113.6', 'Mozilla/5.0 B', $mT, $mStore);
    $MT::record('/api/v1/click', 204, 4, '203.0.113.5', 'Mozilla/5.0 A', $mT, $mStore);
    $MT::record('/api/v1/search', 429, 2, '198.51.100.9', 'curl/8', $mT, $mStore);
    $MT::record('/api/v1/search', 500, 40, '203.0.113.7', 'Mozilla/5.0 C', $mT, $mStore);
    $MT::record('/api/v1/health', 200, 1, '203.0.113.5', 'Mozilla/5.0 A', $mT, $mStore);
    $MT::$project = null;
    $MT::flush(intdiv($mT, 60) + 1, intdiv($mT, 60) - 1, $mStore);
    $mRow = DeepFind\Db::one('SELECT * FROM metrics_minute WHERE project_id = 1 AND minute = ?', [date('Y-m-d H:i:00', $mT)]);
    check('supervision : compteurs de la minute versés (types, refus, erreurs, visiteurs distincts, santé ignorée)',
        $mRow !== null && (int) $mRow['requests'] === 8 && (int) $mRow['searches'] === 6 && (int) $mRow['pageviews'] === 1 && (int) $mRow['clicks'] === 1
        && (int) $mRow['denied'] === 1 && (int) $mRow['errors'] === 1 && (int) $mRow['visitors'] === 2 && (int) $mRow['searches_cached'] === 1
        && (int) $mRow['searches_empty'] === 1 && (int) $mRow['s_ms_sum'] === 960 && (int) $mRow['h50'] === 1 && (int) $mRow['h100'] === 1
        && (int) $mRow['h200'] === 1 && (int) $mRow['h1000'] === 1 && $MT::current(1, $mT, $mStore)['requests'] === 0, json_encode($mRow));
    $mDash = $MT::dashboard(1, $mT - 600, $mT + 30, $mStore);
    check('supervision : tableau de bord (moyenne, 95e percentile, refus, visiteurs actifs, pas d\'une minute)',
        $mDash['step'] === 60 && $mDash['kpi']['avg_ms'] === 240 && $mDash['kpi']['p95_ms'] >= 500 && $mDash['kpi']['p95_ms'] <= 1000
        && $mDash['kpi']['denied'] === 1 && $mDash['kpi']['active'] === 2 && array_sum($mDash['series']['searches']) === 6
        && $mDash['histogram']['h50'] === 1 && count($mDash['heatmap']) === 5 && !str_contains(json_encode($mDash), '203.0.113'), json_encode($mDash['kpi']));
    check('supervision : pas des courbes selon la durée', $MT::step(3600) === 60 && $MT::step(86400) === 900 && $MT::step(432000) === 3600);
    $srv = $MT::server();
    check('supervision : charge de la machine lue', $srv['cpus'] >= 1 && $srv['load1'] >= 0, json_encode($srv));
    DeepFind\Db::exec('DELETE FROM metrics_minute WHERE minute BETWEEN ? AND ?', [date('Y-m-d H:i:s', $mT - 120), date('Y-m-d H:i:s', $mT + 120)]);
    DeepFind\Db::exec('DELETE FROM live_visitors');

    // ------------------------------------------------ Paramètres › Variables (textes du widget, variables personnalisées)
    $WT = DeepFind\Widget\WidgetTexts::class;
    $wjs = (string) file_get_contents(dirname(__DIR__) . '/public/widget/deepfind.js');
    $blocks = ['fr' => substr($wjs, strpos($wjs, '    fr: { products'), strpos($wjs, '    en: { products') - strpos($wjs, '    fr: { products')),
        'en' => substr($wjs, strpos($wjs, '    en: { products'), 3000)];
    $missing = [];
    foreach ($WT::DEFAULTS as $l0 => $texts0) {
        foreach ($texts0 as $k0 => $v0) {
            if (!str_contains($blocks[$l0], $k0 . ": '" . str_replace("'", "\\'", $v0) . "'")) {
                $missing[] = "$l0.$k0";
            }
        }
    }
    $groupKeys = array_merge(...array_map('array_keys', array_values($WT::GROUPS)));
    check('variables : textes d\'origine identiques à ceux du widget, tous présentés à l\'écran', $missing === [] && count($WT::DEFAULTS['fr']) === 54
        && array_diff(array_keys($WT::DEFAULTS['fr']), $groupKeys) === [] && array_keys($WT::DEFAULTS['fr']) === array_keys($WT::DEFAULTS['en']), json_encode($missing));
    $WT::saveTexts('fr', ['from' => '  À partir de :  ', 'isNew' => 'Nouveau', 'clear' => '<b>Tout effacer</b>', 'inconnu' => 'x', 'filters' => '']);
    $wErr = $WT::saveCustom('fr', [['code' => '{{ livraison }}', 'value' => 'Livraison offerte', 'description' => 'Bandeau'], ['code' => 'name', 'value' => 'x'],
        ['code' => 'Mauvais code', 'value' => 'x'], ['code' => 'livraison', 'value' => 'doublon'], ['code' => 'retour', 'value' => '']]);
    $WT::saveCustom('en', [['code' => 'livraison', 'value' => 'Free delivery'], ['code' => 'retour', 'value' => 'Free returns']]);
    check('variables : textes modifiés gardés (nettoyés), identiques au texte d\'origine ignorés ; codes système et invalides refusés',
        $WT::overrides('fr') === ['from' => 'À partir de :', 'clear' => 'Tout effacer'] && count($wErr) === 2
        && array_column($WT::customVars(), 'code') === ['livraison', 'retour'] && $WT::customValues('fr') === ['livraison' => 'Livraison offerte', 'retour' => '']
        && $WT::customValues('en') === ['livraison' => 'Free delivery', 'retour' => 'Free returns'], json_encode([$WT::overrides('fr'), $wErr, $WT::customValues('fr')]));
    DeepFind\CacheVersion::bump();
    [, $cfV] = $get("/api/v1/config?key=$key&lang=fr");
    check('variables : envoyées au widget (textes modifiés, variables non vides de la langue)', ($cfV['texts']['from'] ?? '') === 'À partir de :'
        && ($cfV['vars'] ?? null) === ['livraison' => 'Livraison offerte'] && !isset($cfV['texts']['isNew']), json_encode([$cfV['texts'] ?? null, $cfV['vars'] ?? null]));
    check('variables : {{code}} personnalisé gardé dans un modèle de carte', str_contains(DeepFind\Widget\WidgetConfig::cleanCardTemplate('<div class="df-if-livraison">{{livraison}}</div>'), '{{livraison}}'));
    DeepFind\Settings::set('widget_texts_fr', '{}');
    DeepFind\Settings::set('custom_vars', '[]');
    DeepFind\Settings::set('custom_vars_fr', '{}');
    DeepFind\Settings::set('custom_vars_en', '{}');

    // Photo au survol d'un produit (Paramètres › Widget sur le site)
    [, $cfH1] = $get("/api/v1/config?key=$key&lang=fr");
    DeepFind\Settings::set('widget_hover_image', '0');
    [, $cfH0] = $get("/api/v1/config?key=$key&lang=fr");
    DeepFind\Settings::set('widget_hover_image', '1');
    check('widget : photo au survol activée par défaut, désactivable', ($cfH1['hover_image'] ?? null) === true && ($cfH0['hover_image'] ?? null) === false);

    // Données enregistrées : volume, taille, purge limitée au projet courant et aux données plus anciennes que N jours
    $DC = DeepFind\Admin\DataController::class;
    // projets fictifs (aucune autre donnée) : le journal des vrais projets reste intact pour les tests du navigateur
    $dcPid = 900001;
    $dcOther = 900002;
    $dcRow = static fn (int $pid, int $daysAgo) => DeepFind\Db::insert('search_logs', ['project_id' => $pid, 'created_at' => date('Y-m-d H:i:s', time() - $daysAgo * 86400),
        'lang' => 'fr', 'query' => 'purge-test', 'query_norm' => 'purge-test', 'ip_hash' => 'x', 'ip_masked' => 'x']);
    $dcRow($dcPid, 200);
    $dcRow($dcPid, 2);
    $dcRow($dcOther, 200);
    $dcN = static fn (int $pid) => (int) DeepFind\Db::value("SELECT COUNT(*) FROM search_logs WHERE query_norm = 'purge-test' AND project_id = ?", [$pid]);
    $dcSizes = $DC::sizes(['search_logs', 'click_logs']);
    check('données : place en base lue pour chaque table', isset($dcSizes['search_logs'], $dcSizes['click_logs']) && $dcSizes['search_logs']['bytes'] > 0);
    $dcDel = $DC::purgeCategory('searches', 90, $dcPid);
    check('données : purge « plus de 90 jours » limitée au projet courant, données récentes gardées', $dcDel >= 1 && $dcN($dcPid) === 1 && $dcN($dcOther) === 1);
    $DC::purgeCategory('searches', 0, $dcPid);
    check('données : purge « tout » du projet courant uniquement', $dcN($dcPid) === 0 && $dcN($dcOther) === 1);
    DeepFind\Db::exec("DELETE FROM search_logs WHERE query_norm = 'purge-test'");
    $dcSrc = (int) DeepFind\Db::value('SELECT id FROM sources WHERE project_id = ? LIMIT 1', [DeepFind\Project::id()]);
    $dcRun = DeepFind\Db::insert('import_runs', ['source_id' => $dcSrc, 'type' => 'delta', 'status' => 'running', 'trigger_by' => 'cli', 'created_at' => '2000-01-01 00:00:00']);
    $DC::purgeCategory('imports', 3650);
    check('données : un import en cours n\'est jamais supprimé', (int) DeepFind\Db::value('SELECT COUNT(*) FROM import_runs WHERE id = ?', [$dcRun]) === 1);
    DeepFind\Db::exec('DELETE FROM import_runs WHERE id = ?', [$dcRun]);

    // Alertes e-mail : destinataires, seuils, envoi par SMTP (faux serveur tests/fake-smtp.php), délai de répit, sécurité
    $AL = DeepFind\Alerts\Alerts::class;
    DeepFind\Db::exec('DELETE FROM alert_recipients');
    DeepFind\Db::exec('DELETE FROM alert_logs');
    $smtpDir = (string) getenv('FAKE_SMTP_DIR');
    array_map('unlink', glob($smtpDir . '/*.json') ?: []);
    $mails = static function () use ($smtpDir): array {
        $out = [];
        foreach (glob($smtpDir . '/*.json') ?: [] as $f) {
            $m = json_decode((string) file_get_contents($f), true);
            [$head, $body] = explode("\r\n\r\n", (string) $m['data'], 2) + ['', ''];
            preg_match('/^Subject: (.*)$/m', $head, $sm);
            $subj = (string) ($sm[1] ?? '');
            $subj = (string) preg_replace_callback('/=\?UTF-8\?B\?([^?]+)\?=/', static fn ($x) => base64_decode($x[1]), $subj);
            $dec = static fn (string $b) => (string) base64_decode(str_replace(["\r\n", '..'], ['', '.'], $b));
            $html = null;
            if (preg_match('/boundary="([^"]+)"/', $head, $bm)) {
                // multipart/alternative : partie texte puis partie HTML
                $parts = [];
                foreach (explode('--' . $bm[1], $body) as $part) {
                    if (preg_match('~Content-Type: text/(plain|html)~', $part, $tm)) {
                        $parts[$tm[1]] = $dec(explode("\r\n\r\n", $part, 2)[1] ?? '');
                    }
                }
                $text = $parts['plain'] ?? '';
                $html = $parts['html'] ?? '';
            } else {
                $text = $dec($body);
            }
            $out[] = ['to' => $m['to'], 'auth' => $m['auth'], 'subject' => trim($subj), 'body' => $text, 'html' => $html];
        }
        return $out;
    };
    [$alBad, $alBadErr] = $AL::sanitize(['email' => 'pas-une-adresse', 'events' => ['zz']]);
    [$alR] = $AL::sanitize(['email' => ' Ecommerce@Example.com ', 'name' => 'Équipe', 'events' => ['import_failed', 'products_disabled', 'products_drop', 'zz'], 'active' => '1']);
    $alId = $alR ? $AL::save($alR, null) : 0;
    [$alDup] = $AL::sanitize(['email' => 'ecommerce@example.com', 'events' => ['security']]);
    check('alertes : adresse et événements contrôlés (invalide, doublon, événement inconnu ignoré)',
        $alBad === null && count($alBadErr) === 2 && $alDup === null && $alId > 0 && ($alR['email'] ?? '') === 'ecommerce@example.com'
        && $alR['events'] === ['import_failed', 'products_disabled', 'products_drop'] && $AL::emailsFor('security') === []);
    $alSrc = ['code' => 'alert_src', 'lang' => 'fr', 'kind' => 'products'];
    $alFired = $AL::afterImport($alSrc, 'full', 'success', '', ['previous_documents' => 100, 'auto_disabled' => 15, 'sellable_documents' => 85]);
    $alMails = $mails();
    check('alertes : import complet — produits désactivés (15 %) et baisse du catalogue (15 %) envoyés par SMTP',
        $alFired === ['products_disabled', 'products_drop'] && count($alMails) === 2
        && $alMails[0]['to'] === ['ecommerce@example.com'] && $alMails[0]['auth'] === 'alertes@example.com:test-smtp-pw'
        && str_contains($alMails[0]['subject'], '15 % des produits désactivés') && str_contains($alMails[0]['body'], '15 produit(s) sur 100')
        && str_contains($alMails[1]['subject'], 'baisse de 15 %'),
        json_encode([$alFired, array_column($alMails, 'subject')]));
    $AL::afterImport($alSrc, 'full', 'success', '', ['previous_documents' => 100, 'auto_disabled' => 15, 'sellable_documents' => 85]);
    $alSkipped = (int) DeepFind\Db::value("SELECT COUNT(*) FROM alert_logs WHERE status = 'skipped'");
    check('alertes : même alerte non renvoyée pendant le délai de répit', count($mails()) === 2 && $alSkipped === 2);
    $alSmall = $AL::afterImport(['code' => 'alert_src2'] + $alSrc, 'full', 'success', '', ['previous_documents' => 100, 'auto_disabled' => 3, 'sellable_documents' => 97]);
    $alDelta = $AL::afterImport(['code' => 'alert_src3'] + $alSrc, 'delta', 'success', '', ['live_documents' => 200, 'deleted' => 5, 'went_unavailable' => 20]);
    $alFail = $AL::afterImport(['code' => 'alert_src4'] + $alSrc, 'full', 'aborted', 'Import bloqué : 10 documents contre 100 en ligne', []);
    $alPosts = $AL::afterImport(['code' => 'alert_blog', 'kind' => 'posts'] + $alSrc, 'full', 'success', '', ['previous_documents' => 100, 'auto_disabled' => 90]);
    $alMails = $mails();
    $alLast = end($alMails) ?: [];
    check('alertes : sous le seuil rien, delta (12,5 % hors stock ou supprimés), import bloqué avec son motif, articles de blog ignorés',
        $alSmall === [] && $alDelta === ['products_disabled'] && $alFail === ['import_failed'] && $alPosts === [] && count($alMails) === 4
        && str_contains($alMails[2]['subject'], '12,5 %') && str_contains($alLast['subject'] ?? '', 'Import bloqué')
        && str_contains($alLast['body'] ?? '', 'Motif : Import bloqué : 10 documents'),
        json_encode(array_column($alMails, 'subject')));
    DeepFind\Settings::set('alert_disabled_percent', '0');
    check('alertes : seuil à 0 = jamais', $AL::afterImport(['code' => 'alert_src5'] + $alSrc, 'delta', 'success', '', ['live_documents' => 10, 'deleted' => 9]) === []);
    DeepFind\Settings::set('alert_disabled_percent', '10');
    // sécurité : rien sans abonné, puis connexions refusées au-delà du seuil (10 / h)
    for ($i = 0; $i < 12; $i++) {
        DeepFind\Db::insert('bot_events', ['created_at' => date('Y-m-d H:i:s'), 'ip_hash' => 'alerttest' . $i, 'ip_masked' => '203.0.113.x', 'reason' => 'admin_login']);
    }
    $alSec0 = $AL::checkSecurity(true);
    $AL::save(['events' => ['security', 'import_failed']] + $alR, $alId);
    $alSec1 = $AL::checkSecurity(true);
    $alMails = $mails();
    check('alertes : sécurité — connexions refusées à l\'extranet au-delà du seuil, seulement aux abonnés',
        $alSec0 === [] && $alSec1 === ['security'] && count($alMails) === 5 && str_contains(end($alMails)['subject'], 'connexion(s) refusée(s)')
        && str_contains(end($alMails)['body'], 'Connexion à l\'extranet refusée'), json_encode([$alSec0, $alSec1]));
    DeepFind\Db::exec("DELETE FROM bot_events WHERE ip_hash LIKE 'alerttest%'");
    // SMTP injoignable : échec noté, jamais d'exception
    putenv('SMTP_PORT=1');
    $alFailed = $AL::notify('import_failed', 'test:smtp-down', 'Test', ['lead' => 'Corps']);
    putenv('SMTP_PORT');
    $alErr = (string) DeepFind\Db::value("SELECT error FROM alert_logs WHERE alert_key = 'test:smtp-down' AND status = 'failed'");
    check('alertes : serveur SMTP injoignable → échec noté dans le journal, sans erreur', $alFailed === 'failed' && str_contains($alErr, 'Connexion au serveur SMTP impossible'), $alErr);
    // format HTML (défaut, avec version texte) ou texte brut selon le destinataire
    array_map('unlink', glob($smtpDir . '/*.json') ?: []);
    $alTxtId = $AL::save(['email' => 'texte@example.com', 'name' => '', 'events' => ['import_failed'], 'active' => true, 'format' => 'text'], null);
    $AL::afterImport(['code' => 'alert_fmt'] + $alSrc, 'full', 'failed', 'Flux <b>introuvable</b>', []);
    $alFmt = [];
    foreach ($mails() as $m) {
        $alFmt[implode(',', $m['to'])] = $m;
    }
    $alH = $alFmt['ecommerce@example.com']['html'] ?? '';
    check('alertes : e-mail HTML mis en forme (avec version texte) ou texte brut selon le destinataire',
        count($alFmt) === 2 && array_key_exists('html', $alFmt['texte@example.com'] ?? []) && $alFmt['texte@example.com']['html'] === null && str_contains($alFmt['texte@example.com']['body'] ?? '', 'Motif : Flux <b>introuvable</b>')
        && str_contains($alH, '<table') && str_contains($alH, '>Find</span>') && str_contains($alH, 'Flux &lt;b&gt;introuvable&lt;/b&gt;') && !str_contains($alH, '<b>introuvable')
        && str_contains($alFmt['ecommerce@example.com']['body'] ?? '', 'Motif : Flux <b>introuvable</b>'), json_encode(array_keys($alFmt)));
    $AL::delete($alTxtId);
    check('alertes : bouton « Envoyer un e-mail de test » à une adresse saisie', str_contains((string) file_get_contents(dirname(__DIR__) . '/templates/admin/security_alerts.php'), 'name="email" required') && str_contains((string) file_get_contents(dirname(__DIR__) . '/src/Admin/AlertsController.php'), '$_POST[\'email\']'));
    check('alertes : page de l\'extranet et menu', str_contains((string) file_get_contents(dirname(__DIR__) . '/templates/admin/_layout.php'), "'/admin/security/alerts'"));
    $AL::delete($alId);
    DeepFind\Db::exec('DELETE FROM alert_logs');

    // CSS saisi sans sélecteur (propriétés seules) : appliqué au bloc lui-même
    $scSlot = DeepFind\Rules\SiteBanners::payload(['id' => 7, 'css_class' => '', 'custom_css' => 'color: red;', 'pages' => [], 'home' => 0, 'urls' => '', 'exclude_urls' => '', 'segments' => null,
        'device' => 'all', 'selector' => '', 'insert_mode' => 'prepend', 'mode' => 'image', 'image_desktop' => '', 'image_mobile' => '', 'alt' => '', 'link_url' => '', 'link_target' => '_self'],
        ['id' => 3, 'css_class' => '', 'custom_css' => "margin-left: auto;\nmax-width: 1536px;"]);
    check('emplacements : CSS sans sélecteur appliqué à l\'emplacement et à la bannière, règles complètes inchangées',
        str_contains($scSlot['css'], ".df-slot-3 {\nmargin-left: auto;") && str_contains($scSlot['css'], ".df-site-banner-7 {\ncolor: red;")
        && DeepFind\Rules\Carousels::scope('.x { color: red; }', '.y') === '.x { color: red; }' && DeepFind\Rules\Carousels::scope('  ', '.y') === '', $scSlot['css']);

    // Journal de sécurité : quel robot, quel mot refusé, quel site d'origine
    $UA = DeepFind\Security\UserAgents::class;
    $uaMeta = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36 (compatible; meta-externalagent/1.1; +https://developers.facebook.com/docs/sharing/webmasters/crawler)';
    $uaHuman = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36';
    $_SERVER['HTTP_REFERER'] = 'https://recette.example.com/produits?x=1';
    $uaOrigin = $UA::origin();
    unset($_SERVER['HTTP_REFERER']);
    check('journal de sécurité : robot reconnu (Meta), mot refusé trouvé, navigateur ordinaire non signalé, site d\'origine',
        str_starts_with($UA::name($uaMeta), 'Meta') && $UA::matched($uaMeta) === 'crawl' && $UA::name($uaHuman) === 'Navigateur' && $UA::matched($uaHuman) === ''
        && $UA::name('') === 'User-agent vide' && $uaOrigin === 'recette.example.com' && $UA::origin() === '', $UA::matched($uaMeta) . ' ' . $uaOrigin);

    [$c, $d] = $get('/api/v1/health');
    check('API : santé', $c === 200 && $d['status'] === 'ok');
}

echo "\n" . $passed . ' réussi(s), ' . count($failed) . " échec(s)\n";
exit($failed === [] ? 0 : 1);
