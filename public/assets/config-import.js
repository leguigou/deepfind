/*
 * Projets › Importer une configuration (JSON).
 * Le fichier est lu dans le navigateur, puis présenté en arborescence : fichier › rubrique › élément › valeur.
 * Chaque ligne : case à cocher (sélection), copier (presse-papiers), importer tout de suite.
 * Comparaison avec le projet actuel : nouveau / différent / identique. L'import est fait par le serveur
 * (ConfigImport::apply), avec une sauvegarde du projet avant chaque import.
 */
(function () {
  'use strict';
  var dlg = document.getElementById('ci-dialog');
  var fileInput = document.querySelector('[data-ci-file]');
  if (!dlg || !fileInput) { return; }

  var schema = JSON.parse(dlg.getAttribute('data-schema') || '{}');
  var treeEl = dlg.querySelector('[data-ci-tree]');
  var resultsEl = dlg.querySelector('[data-ci-results]');
  var countEl = dlg.querySelector('[data-ci-count]');
  var keepEl = dlg.querySelector('[data-ci-keep]');
  var searchEl = dlg.querySelector('[data-ci-search]');
  var btnSel = dlg.querySelector('[data-ci-import-selection]');
  var btnAll = dlg.querySelector('[data-ci-import-all]');
  var errorEl = document.querySelector('[data-ci-error]');
  var icons = {};
  dlg.querySelectorAll('[data-ci-icons]')[0].content.querySelectorAll('[data-i]').forEach(function (s) { icons[s.getAttribute('data-i')] = s.innerHTML; });

  var SKIP = { id: 1, project_id: 1, created_at: 1, updated_at: 1 };
  var FIELD_LABELS = {
    name: 'Nom', active: 'Actif', lang: 'Langue', starts_at: 'Début', ends_at: 'Fin', terms: 'Termes', conditions: 'Conditions',
    match_all: 'Toutes les conditions', boost: 'Coefficient', pages: 'Pages du site', position: 'Position', priority: 'Priorité',
    text: 'Texte', css: 'Style CSS', html: 'Contenu HTML', url: 'Adresse', link_url: 'Lien', title: 'Titre', items: 'Produits',
    mapping: 'Mapping', code: 'Code', kind: 'Type', cron_full: 'Planification (complet)', cron_delta: 'Planification (delta)',
    term: 'Mot', synonyms: 'Synonymes', type: 'Type', query: 'Recherche', sku: 'SKU', action: 'Action', mode: 'Mode',
    urls: 'Pages concernées', label: 'Texte du bandeau',
    delta_url: 'Adresse (delta)', auth_header: 'En-tête d\'accès', auth_user: 'Utilisateur', auth_password: 'Mot de passe'
  };

  var file = null;       // contenu du fichier
  var fileName = '';
  var current = null;    // configuration actuelle du projet
  var root = null;       // arborescence
  var imported = false;

  // ------------------------------------------------------------------ outils
  function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text != null) { n.textContent = text; } return n; }
  function norm(s) { return String(s == null ? '' : s).toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, ''); }
  function str(v) { return v == null ? '' : (typeof v === 'object' ? JSON.stringify(v) : String(v)); }
  function parsedJson(v) {
    if (typeof v !== 'string' || !/^\s*[[{]/.test(v)) { return null; }
    try { return JSON.parse(v); } catch (e) { return null; }
  }
  function pretty(v) {
    var j = typeof v === 'object' && v !== null ? v : parsedJson(v);
    return j !== null ? JSON.stringify(j, null, 2) : str(v);
  }
  function short(v) { var s = str(v).replace(/\s+/g, ' '); return s === '' ? '(vide)' : (s.length > 70 ? s.slice(0, 70) + '…' : s); }
  function keyOf(keys, row) { return keys.map(function (k) { return norm(row[k]); }).join('\u001f'); }
  function itemName(sec, row) {
    if (sec === 'synonyms') { return row.term || '?'; }
    if (sec === 'rules') { return (row.query || '') + ' → ' + (row.sku || ''); }
    if (sec === 'sources') { return row.code || '?'; }
    return row.name || '?';
  }
  function num(v) {
    if (typeof v === 'boolean') { return v ? 1 : 0; }
    if (typeof v === 'number') { return v; }
    return typeof v === 'string' && /^\s*-?\d+(\.\d+)?\s*$/.test(v) ? Number(v) : null;
  }
  // même valeur, à l'écriture près : « 3 » = « 3.00 », true = 1, JSON identique quel que soit l'espacement
  function same(a, b) {
    var na = num(a), nb = num(b);
    if (na !== null && nb !== null) { return na === nb; }
    var ja = parsedJson(a), jb = parsedJson(b);
    if (ja !== null && jb !== null) { return JSON.stringify(ja) === JSON.stringify(jb); }
    return str(a) === str(b);
  }
  function copyText(text, btn) {
    function done() { btn.classList.add('is-copied'); btn.setAttribute('title', 'Copié'); setTimeout(function () { btn.classList.remove('is-copied'); btn.setAttribute('title', 'Copier'); }, 1200); }
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(text).then(done, function () { fallback(); });
    } else { fallback(); }
    function fallback() {
      var ta = el('textarea'); ta.value = text; ta.setAttribute('readonly', ''); ta.style.position = 'fixed'; ta.style.opacity = '0';
      dlg.appendChild(ta); ta.select();
      try { document.execCommand('copy'); done(); } catch (e) { /* copie impossible */ }
      ta.remove();
    }
  }

  // ------------------------------------------------------------------ modèle
  // nœud : { path, label, kind: root|section|item|leaf, value (copie), children, checked (feuilles), disabled, locked, status, cur, parent }
  function build() {
    root = { path: ['*'], label: 'Tout le fichier', kind: 'root', value: file, children: [] };
    Object.keys(schema).forEach(function (sec) {
      if (!Object.prototype.hasOwnProperty.call(file, sec)) { return; }
      var def = schema[sec];
      var data = file[sec];
      var s = { path: [sec], label: def.label, kind: 'section', value: data, children: [], parent: root, sec: sec };
      if (def.type === 'settings') {
        Object.keys(data || {}).sort().forEach(function (name) {
          s.children.push({ path: [sec, name], label: name, kind: 'leaf', value: data[name], parent: s, checked: false, sec: sec, field: name });
        });
      } else {
        (Array.isArray(data) ? data : []).forEach(function (row, i) {
          if (!row || typeof row !== 'object') { return; }
          var it = { path: [sec, i], label: itemName(sec, row), lang: row.lang || '', kind: 'item', value: row, children: [], parent: s, sec: sec, row: row };
          Object.keys(row).forEach(function (f) {
            if (SKIP[f]) { return; }
            var locked = (def.locked || []).indexOf(f) !== -1;
            it.children.push({ path: [sec, i, f], label: FIELD_LABELS[f] ? FIELD_LABELS[f] + ' (' + f + ')' : f, kind: 'leaf', value: row[f], parent: it,
              checked: false, locked: locked, sec: sec, field: f });
          });
          s.children.push(it);
        });
      }
      root.children.push(s);
    });
    compare();
  }

  // comparaison avec le projet : statut de chaque nœud
  function compare() {
    if (!root) { return; }
    root.children.forEach(function (s) {
      var def = schema[s.sec];
      var cur = (current && current[s.sec]) || (def.type === 'settings' ? {} : []);
      var index = {};
      if (def.type === 'list') { cur.forEach(function (r) { index[keyOf(def.keys, r)] = r; }); }
      s.children.forEach(function (it) {
        if (def.type === 'settings') {
          it.cur = Object.prototype.hasOwnProperty.call(cur, it.field) ? cur[it.field] : undefined;
          it.status = it.cur === undefined ? 'new' : (same(it.value, it.cur) ? 'same' : 'diff');
          return;
        }
        var match = index[keyOf(def.keys, it.row)];
        it.exists = !!match;
        var diff = false;
        it.children.forEach(function (f) {
          f.cur = match ? match[f.field] : undefined;
          f.disabled = !match || f.locked; // valeur seule : seulement pour un élément déjà dans le projet
          if (!match) { f.status = 'new'; return; }
          if (f.locked) { f.status = 'locked'; return; }
          f.status = same(f.value, f.cur) ? 'same' : 'diff';
          if (f.status === 'diff') { diff = true; }
        });
        it.status = !match ? 'new' : (diff ? 'diff' : 'same');
      });
      var n = { new: 0, diff: 0, same: 0 };
      s.children.forEach(function (c) { n[c.status] = (n[c.status] || 0) + 1; });
      s.counts = n;
      s.status = n.new || n.diff ? 'diff' : 'same';
    });
  }

  // sélection : feuilles cochées ; un parent est coché si toutes ses feuilles sélectionnables le sont
  function leaves(node, out) {
    out = out || [];
    if (node.kind === 'leaf') { if (!node.locked) { out.push(node); } return out; }
    node.children.forEach(function (c) { leaves(c, out); });
    return out;
  }
  function state(node) {
    var ls = leaves(node);
    var on = ls.filter(function (l) { return l.checked; }).length;
    return on === 0 ? 'off' : (on === ls.length ? 'on' : 'some');
  }
  function setChecked(node, on) { leaves(node).forEach(function (l) { l.checked = on; }); }
  // chemins à envoyer : le plus haut niveau entièrement coché
  function selectedPaths(node, out) {
    out = out || [];
    var st = state(node);
    if (st === 'off') { return out; }
    if (st === 'on' && node.kind !== 'leaf' && leaves(node).length > 0) { out.push(node.path); return out; }
    if (node.kind === 'leaf') { out.push(node.path); return out; }
    node.children.forEach(function (c) { selectedPaths(c, out); });
    return out;
  }

  // ------------------------------------------------------------------ affichage
  function badge(status, counts) {
    if (!status) { return null; }
    if (counts) {
      var txt = [];
      if (counts.new) { txt.push(counts.new + ' nouveau' + (counts.new > 1 ? 'x' : '')); }
      if (counts.diff) { txt.push(counts.diff + ' différent' + (counts.diff > 1 ? 's' : '')); }
      if (!txt.length) { return el('span', 'ci-badge ci-same', 'identique'); }
      return el('span', 'ci-badge ' + (counts.new && !counts.diff ? 'ci-new' : 'ci-diff'), txt.join(', '));
    }
    var labels = { new: 'nouveau', diff: 'différent', same: 'identique', locked: 'jamais importé' };
    return el('span', 'ci-badge ci-' + status, labels[status] || status);
  }

  function iconBtn(kind, title, onClick) {
    var b = el('button', 'icon-btn icon-btn-sm ci-act ci-' + kind);
    b.type = 'button';
    b.setAttribute('title', title);
    b.setAttribute('aria-label', title);
    b.innerHTML = icons[kind === 'copy' ? 'copy' : 'import'];
    b.addEventListener('click', function (ev) { ev.stopPropagation(); onClick(b); });
    return b;
  }

  function renderNode(node) {
    var li = el('li', 'ci-node ci-' + node.kind);
    li.setAttribute('role', 'treeitem');
    var row = el('div', 'ci-row');
    var hasKids = node.children && node.children.length > 0;
    var tog = el('button', 'ci-tog');
    tog.type = 'button';
    tog.innerHTML = icons.chev;
    tog.setAttribute('aria-label', 'Déplier');
    if (!hasKids && node.kind !== 'leaf') { tog.style.visibility = 'hidden'; }
    row.appendChild(tog);

    var cb = el('input');
    cb.type = 'checkbox';
    cb.setAttribute('aria-label', 'Sélectionner « ' + node.label + ' »');
    if (node.locked || node.disabled) {
      cb.disabled = true;
      cb.title = node.locked ? 'Identifiant d\'accès : jamais importé depuis un fichier' : 'Élément absent du projet : importez-le entier';
    }
    cb.addEventListener('change', function () { setChecked(node, cb.checked); refreshChecks(); });
    row.appendChild(cb);

    var lab = el('span', 'ci-label', node.label);
    if (node.lang) { lab.appendChild(el('span', 'ci-lang', node.lang.toUpperCase())); }
    row.appendChild(lab);
    if (node.kind === 'section') { row.appendChild(el('span', 'muted small ci-n', '(' + node.children.length + ')')); }
    if (node.kind === 'leaf') { row.appendChild(el('span', 'ci-preview', short(node.value))); }
    var b = badge(node.status, node.counts);
    if (b) { row.appendChild(b); }
    var acts = el('span', 'ci-acts');
    acts.appendChild(iconBtn('copy', 'Copier', function (btn) { copyText(pretty(node.value), btn); }));
    if (!node.locked && !(node.kind === 'leaf' && node.disabled)) {
      acts.appendChild(iconBtn('import', node.kind === 'root' ? 'Tout importer' : 'Importer ceci', function () { doImport([node.path], node.kind === 'root' ? 'tout le fichier' : '« ' + node.label + ' »'); }));
    }
    row.appendChild(acts);
    li.appendChild(row);
    node.li = li;
    node.cb = cb;
    node.badgeEl = b;

    var open = function () {
      if (!node.kidsEl) {
        if (node.kind === 'leaf') {
          var box = el('div', 'ci-value');
          box.appendChild(el('div', 'muted small', 'Valeur du fichier'));
          box.appendChild(el('pre', 'code', pretty(node.value)));
          if (node.cur !== undefined && node.status === 'diff') {
            box.appendChild(el('div', 'muted small', 'Valeur actuelle du projet'));
            box.appendChild(el('pre', 'code ci-cur', pretty(node.cur)));
          }
          node.kidsEl = box;
        } else {
          var ul = el('ul', 'ci-tree');
          ul.setAttribute('role', 'group');
          node.children.forEach(function (c) { ul.appendChild(renderNode(c)); });
          node.kidsEl = ul;
        }
        li.appendChild(node.kidsEl);
      }
      node.kidsEl.hidden = false;
      li.classList.add('is-open');
      tog.setAttribute('aria-label', 'Replier');
    };
    node.open = open;
    tog.addEventListener('click', function () {
      if (li.classList.contains('is-open')) { li.classList.remove('is-open'); node.kidsEl.hidden = true; tog.setAttribute('aria-label', 'Déplier'); }
      else { open(); node.kidsEl.hidden = false; }
    });
    lab.addEventListener('click', function () { tog.click(); });
    syncCheck(node);
    return li;
  }

  function syncCheck(node) {
    if (!node.cb) { return; }
    var st = state(node);
    node.cb.checked = st === 'on';
    node.cb.indeterminate = st === 'some';
  }
  function walk(node, fn) { fn(node); (node.children || []).forEach(function (c) { walk(c, fn); }); }
  function refreshChecks() {
    walk(root, syncCheck);
    var paths = selectedPaths(root);
    var n = leaves(root).filter(function (l) { return l.checked; }).length;
    countEl.textContent = n ? n + ' valeur' + (n > 1 ? 's' : '') + ' sélectionnée' + (n > 1 ? 's' : '') : 'Aucune sélection';
    btnSel.disabled = paths.length === 0;
  }
  function refreshBadges() {
    walk(root, function (node) {
      if (!node.li) { return; }
      var nb = badge(node.status, node.counts);
      if (node.badgeEl && nb) { node.badgeEl.replaceWith(nb); node.badgeEl = nb; }
      if (node.kind === 'leaf' && node.cb) {
        node.cb.disabled = !!(node.locked || node.disabled);
      }
    });
  }

  function render() {
    treeEl.textContent = '';
    treeEl.appendChild(renderNode(root));
    root.open();
    refreshChecks();
  }

  // recherche : affiche les nœuds dont le nom ou la valeur contient le texte (et leurs parents)
  var searchTimer = null;
  function search() {
    var q = norm(searchEl.value.trim());
    if (!root) { return; }
    if (!q) {
      walk(root, function (n) { if (n.li) { n.li.hidden = false; n.li.classList.remove('is-hit'); } });
      return;
    }
    var shown = 0;
    function visit(n) {
      var self = norm(n.label).indexOf(q) !== -1 || (n.kind === 'leaf' && norm(str(n.value)).indexOf(q) !== -1);
      var kid = false;
      (n.children || []).forEach(function (c) { if (visit(c)) { kid = true; } });
      n.hit = self && shown++ < 300;
      n.visible = n.hit || kid;
      return n.visible;
    }
    visit(root);
    function show(n) {
      if (n.visible && n.kind !== 'leaf' && n.children.some(function (c) { return c.visible; })) {
        if (!n.li) { return; }
        n.open();
        n.kidsEl.hidden = false;
      }
      if (n.li) { n.li.hidden = !n.visible; n.li.classList.toggle('is-hit', !!n.hit); }
      (n.children || []).forEach(show);
    }
    show(root);
  }
  searchEl.addEventListener('input', function () { clearTimeout(searchTimer); searchTimer = setTimeout(search, 200); });
  dlg.querySelector('[data-ci-collapse]').addEventListener('click', function () {
    walk(root, function (n) { if (n.li && n.kind !== 'root' && n.kidsEl) { n.li.classList.remove('is-open'); n.kidsEl.hidden = true; } });
  });

  // ------------------------------------------------------------------ import
  function csrf() { var i = document.querySelector('input[name=_csrf]'); return i ? i.value : ''; }
  function showResults(ok, lines) {
    resultsEl.hidden = false;
    resultsEl.className = 'ci-results flash ' + (ok ? 'flash-ok' : 'flash-error');
    resultsEl.textContent = '';
    lines.forEach(function (l) { resultsEl.appendChild(el('div', null, l)); });
  }
  function askConfirm(msg) {
    if (window.DeepFindUI) { return window.DeepFindUI.confirm(msg, { ok: 'Importer en copie exacte', danger: true }); }
    return Promise.resolve(window.confirm(msg));
  }
  function doImport(paths, what) {
    var keep = keepEl.checked;
    var whole = paths.some(function (p) { return p.length === 1; });
    if (!keep && whole) {
      askConfirm('Copie exacte : les éléments de « ' + dlg.getAttribute('data-project') + ' » absents du fichier seront supprimés pour ' + what
        + ' (les flux ne sont jamais supprimés). Une sauvegarde du projet est faite avant. Continuer ?').then(function (yes) { if (yes) { send(paths, what, keep); } });
      return;
    }
    send(paths, what, keep);
  }
  function send(paths, what, keep) {
    var fd = new FormData();
    fd.append('_csrf', csrf());
    fd.append('payload', JSON.stringify({ data: file, paths: paths, keep_missing: keep, file: fileName }));
    dlg.classList.add('is-busy');
    fetch(dlg.getAttribute('data-import-url'), { method: 'POST', body: fd, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json().catch(function () { return { ok: false, error: 'Réponse inattendue du serveur (HTTP ' + r.status + '). Session expirée ? Rechargez la page.' }; }); })
      .then(function (res) {
        if (!res.ok) { showResults(false, [res.error || 'Import impossible.']); return; }
        imported = true;
        showResults(true, ['Import de ' + what + ' terminé (sauvegarde du projet faite avant, dans Sauvegardes).'].concat(res.messages || []));
        walk(root, function (n) { if (n.kind === 'leaf') { n.checked = false; } });
        return loadCurrent().then(function () { compare(); refreshBadges(); refreshChecks(); });
      })
      .catch(function () { showResults(false, ['Serveur injoignable : rien n\'a été importé.']); })
      .then(function () { dlg.classList.remove('is-busy'); resultsEl.scrollIntoView({ block: 'nearest' }); });
  }
  btnSel.addEventListener('click', function () {
    var paths = selectedPaths(root);
    if (paths.length) { doImport(paths, 'la sélection'); }
  });
  btnAll.addEventListener('click', function () { doImport([['*']], 'tout le fichier'); });
  dlg.addEventListener('close', function () { if (imported) { window.location.reload(); } });

  // ------------------------------------------------------------------ ouverture
  function loadCurrent() {
    return fetch(dlg.getAttribute('data-current-url'), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (c) { current = c; })
      .catch(function () { current = null; });
  }
  function fail(msg) { errorEl.hidden = false; errorEl.textContent = msg; }
  fileInput.addEventListener('change', function () {
    var f = fileInput.files && fileInput.files[0];
    fileInput.value = '';
    errorEl.hidden = true;
    if (!f) { return; }
    if (f.size > 8000000) { fail('Fichier trop volumineux (8 Mo au plus).'); return; }
    var reader = new FileReader();
    reader.onload = function () {
      var data;
      try { data = JSON.parse(String(reader.result)); } catch (e) { fail('« ' + f.name + ' » n\'est pas un fichier JSON lisible.'); return; }
      if (!data || typeof data !== 'object' || data.version !== 1) { fail('« ' + f.name + ' » n\'est pas une configuration DeepFind (fichier créé par « Télécharger la configuration »).'); return; }
      file = data;
      fileName = f.name;
      imported = false;
      resultsEl.hidden = true;
      searchEl.value = '';
      var when = data.exported_at ? new Date(data.exported_at) : null;
      dlg.querySelector('[data-ci-file-info]').textContent = 'Fichier « ' + f.name + ' »' + (when && !isNaN(when) ? ', exporté le ' + when.toLocaleString('fr-FR') : '')
        + '. Rien n\'est importé tant que vous ne cliquez pas sur un bouton d\'import.';
      loadCurrent().then(function () {
        build();
        render();
        if (typeof dlg.showModal === 'function') { dlg.showModal(); } else { dlg.setAttribute('open', ''); }
      });
    };
    reader.onerror = function () { fail('Lecture du fichier impossible.'); };
    reader.readAsText(f);
  });
})();
