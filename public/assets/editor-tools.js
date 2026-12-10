/* Outils des pages d'édition (résultats personnalisés, bannières, redirections, popins) :
 * DFEditor(root, {terms, starts_at, ends_at}) → { terms: [...], period(): {on, start, end} }.
 * root contient les blocs du gabarit _terms_period.php (le bloc des termes est facultatif). Données affichées avec textContent uniquement.
 * DFImageSlots(form) : zones d'image [data-slot] (téléversement, glisser-déposer, aperçu) des bannières et des popins.
 * DFWysiwyg(form) : éditeur visuel du contenu HTML [data-wy], relié au champ [data-f="html"] (onglets éditeur / code).
 * DFPages(form, data, urlOps) : pages concernées (toutes / au choix) et adresses (gabarit _pages_fields.php) des popins et carrousels. */
(function () {
  'use strict';
  window.DFEditor = function (root, init) {
    init = init || {};
    var state = { terms: (init.terms || []).slice(), start: init.starts_at || '', end: init.ends_at || '' };
    var f = function (name) { return root.querySelector('[data-f="' + name + '"]'); };
    function el(tag, cls, text) {
      var n = document.createElement(tag);
      if (cls) { n.className = cls; }
      if (text !== undefined && text !== null) { n.textContent = String(text); }
      return n;
    }
    function btn(cls, text, label, fn) {
      var b = el('button', cls, text);
      b.type = 'button';
      if (label) { b.setAttribute('aria-label', label); b.title = label; }
      b.addEventListener('click', fn);
      return b;
    }
    var dur = root.querySelector('input[data-duration][value=' + (state.start ? 'period' : 'always') + ']');
    if (dur) { dur.checked = true; }

  // ---------------------------------------------------------------- Termes
  var termsList = root.querySelector('[data-terms]');
  function renderTerms() {
    if (!termsList) { return; }
    termsList.textContent = '';
    state.terms.forEach(function (t, i) {
      var chip = el('span', 'chip');
      chip.title = t.match === 'broad' ? 'Correspondance large' : 'Correspondance exacte';
      chip.appendChild(el('span', 'chip-ico', t.match === 'broad' ? '≈' : '='));
      chip.appendChild(document.createTextNode(t.term));
      chip.appendChild(btn('chip-x', '✕', 'Retirer ' + t.term, function () { state.terms.splice(i, 1); renderTerms(); }));
      termsList.appendChild(chip);
    });
  }
  function addTerm() {
    var input = f('term');
    var term = input.value.trim().toLowerCase();
    if (!term) { input.focus(); return; }
    var match = f('term_match').value;
    if (!state.terms.some(function (t) { return t.term === term && t.match === match; })) { state.terms.push({ term: term, match: match }); }
    input.value = '';
    input.focus();
    renderTerms();
  }
  if (termsList) {
    root.querySelector('[data-add-term]').addEventListener('click', addTerm);
    f('term').addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); addTerm(); } });
    renderTerms();
  }

  // ---------------------------------------------------------------- Période : calendrier de 2 mois
  var MONTHS = ['Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
  var rangeBtn = root.querySelector('[data-range]');
  var cal = root.querySelector('[data-cal]');
  var pad = function (n) { return (n < 10 ? '0' : '') + n; };
  var iso = function (d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); };
  var fr = function (s) { var p = s.split('-'); return p[2] + '/' + p[1] + '/' + p[0]; };
  var parse = function (s) { var p = s.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); };
  var view = state.start ? parse(state.start) : new Date();
  view = new Date(view.getFullYear(), view.getMonth(), 1);

  function renderRange() {
    var s = rangeBtn.querySelector('[data-range-start]');
    var e = rangeBtn.querySelector('[data-range-end]');
    s.textContent = state.start ? fr(state.start) : 'Date de début';
    e.textContent = state.end ? fr(state.end) : 'Date de fin';
    s.className = state.start ? '' : 'muted';
    e.className = state.end ? '' : 'muted';
    rangeBtn.classList.toggle('is-disabled', !periodOn());
  }
  function periodOn() { var r = root.querySelector('input[data-duration]:checked'); return !!r && r.value === 'period'; }
  function month(first) {
    var box = el('div', 'cal-month');
    box.appendChild(el('div', 'cal-title', MONTHS[first.getMonth()] + ' ' + first.getFullYear()));
    var grid = el('div', 'cal-grid');
    ['L', 'M', 'M', 'J', 'V', 'S', 'D'].forEach(function (d) { grid.appendChild(el('span', 'cal-wd', d)); });
    var offset = (first.getDay() + 6) % 7;
    for (var i = 0; i < offset; i++) { grid.appendChild(el('span', 'cal-pad')); }
    var days = new Date(first.getFullYear(), first.getMonth() + 1, 0).getDate();
    var today = iso(new Date());
    for (var d = 1; d <= days; d++) {
      (function (day) {
        var key = iso(day);
        var b = btn('cal-day', day.getDate(), null, function () { pick(key); });
        if (key === today) { b.classList.add('is-today'); }
        if (state.start && key === state.start) { b.classList.add('is-start'); }
        if (state.end && key === state.end) { b.classList.add('is-end'); }
        if (state.start && state.end && key > state.start && key < state.end) { b.classList.add('is-in'); }
        b.setAttribute('aria-label', fr(key));
        grid.appendChild(b);
      })(new Date(first.getFullYear(), first.getMonth(), d));
    }
    box.appendChild(grid);
    return box;
  }
  function renderCal() {
    cal.textContent = '';
    var nav = el('div', 'cal-nav');
    nav.appendChild(btn('icon-btn', '‹', 'Mois précédent', function () { view = new Date(view.getFullYear(), view.getMonth() - 1, 1); renderCal(); }));
    nav.appendChild(el('span', 'muted small', state.start && !state.end ? 'Choisissez la date de fin' : 'Choisissez la date de début'));
    nav.appendChild(btn('icon-btn', '›', 'Mois suivant', function () { view = new Date(view.getFullYear(), view.getMonth() + 1, 1); renderCal(); }));
    cal.appendChild(nav);
    var months = el('div', 'cal-months');
    months.appendChild(month(view));
    months.appendChild(month(new Date(view.getFullYear(), view.getMonth() + 1, 1)));
    cal.appendChild(months);
  }
  function pick(key) {
    if (!state.start || state.end || key < state.start) {
      state.start = key;
      state.end = '';
    } else {
      state.end = key;
      cal.hidden = true;
    }
    renderRange();
    if (!cal.hidden) { renderCal(); }
  }
  rangeBtn.addEventListener('click', function () {
    root.querySelector('input[data-duration][value=period]').checked = true;
    renderRange();
    cal.hidden = !cal.hidden;
    if (!cal.hidden) { renderCal(); }
  });
  root.querySelectorAll('input[data-duration]').forEach(function (r) {
    r.addEventListener('change', function () {
      renderRange();
      if (periodOn() && !state.start) { cal.hidden = false; renderCal(); } else if (!periodOn()) { cal.hidden = true; }
    });
  });
  document.addEventListener('click', function (ev) {
    // un jour cliqué est retiré du document (calendrier redessiné) : ce n'est pas un clic « en dehors »
    if (!cal.hidden && ev.target.isConnected && !ev.target.closest('.cr-range-wrap')) { cal.hidden = true; }
  });
  renderRange();

    return {
      terms: state.terms,
      addPending: function () { if (termsList && f('term').value.trim()) { addTerm(); } },
      period: function () { return { on: periodOn(), start: state.start, end: state.end }; }
    };
  };

  // ---------------------------------------------------------------- Images : zone cliquable, glisser-déposer, téléversement, aperçu
  // form : data-max-kb, data-upload-url, data-csrf ; chaque [data-slot="k"] est relié au champ [data-f="image_k"].
  window.DFImageSlots = function (form) {
    var maxKb = parseInt(form.getAttribute('data-max-kb') || '500', 10);
    var TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    form.querySelectorAll('[data-slot]').forEach(function (slot) {
      var key = slot.getAttribute('data-slot');
      var input = form.querySelector('[data-f="image_' + key + '"]');
      var file = slot.querySelector('[data-file]');
      var drop = slot.querySelector('[data-drop]');
      var img = slot.querySelector('[data-preview]');
      var parts = { empty: slot.querySelector('[data-empty]'), busy: slot.querySelector('[data-busy]'), filled: slot.querySelector('[data-filled]') };
      var meta = slot.querySelector('[data-meta]');
      var err = slot.querySelector('[data-error]');
      var lastSize = 0;
      function view(name) { Object.keys(parts).forEach(function (k) { parts[k].hidden = k !== name; }); drop.classList.toggle('is-filled', name === 'filled'); }
      function error(msg) { err.textContent = msg || ''; err.hidden = !msg; }
      function refresh() {
        var u = input.value.trim();
        if (/^https?:\/\//i.test(u)) { meta.textContent = 'Chargement de l\'aperçu…'; img.src = u; view('filled'); } else { img.removeAttribute('src'); view('empty'); }
      }
      img.addEventListener('load', function () {
        meta.textContent = img.naturalWidth + ' × ' + img.naturalHeight + ' px' + (lastSize ? ' · ' + Math.round(lastSize / 1024) + ' Ko' : '');
      });
      img.addEventListener('error', function () { if (input.value.trim()) { meta.textContent = 'Image introuvable à cette adresse'; } });
      function upload(f0) {
        if (!f0) { return; }
        if (TYPES.indexOf(f0.type) === -1) { error('Format non accepté (' + f0.name + ') : JPG, PNG, GIF ou WebP.'); return; }
        if (f0.size > maxKb * 1024) { error('Image trop lourde : ' + Math.ceil(f0.size / 1024) + ' Ko pour ' + maxKb + ' Ko maximum. Compressez-la (ex. squoosh.app) puis réessayez.'); return; }
        error('');
        view('busy');
        var data = new FormData();
        data.append('_csrf', form.getAttribute('data-csrf'));
        data.append('image', f0);
        fetch(form.getAttribute('data-upload-url'), { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json().catch(function () { return { error: 'réponse illisible du serveur' }; }); })
          .then(function (d) {
            if (d.url) { lastSize = f0.size; input.value = d.url; refresh(); } else { refresh(); error('Image non téléversée : ' + (d.error || 'erreur inconnue')); }
          })
          .catch(function () { refresh(); error('Téléversement impossible : vérifiez la connexion.'); });
      }
      function pick() { file.click(); }
      drop.addEventListener('click', function (ev) { if (!ev.target.closest('button') && parts.filled.hidden && parts.busy.hidden) { pick(); } });
      drop.addEventListener('keydown', function (ev) { if ((ev.key === 'Enter' || ev.key === ' ') && ev.target === drop) { ev.preventDefault(); pick(); } });
      slot.querySelector('[data-replace]').addEventListener('click', pick);
      slot.querySelector('[data-remove]').addEventListener('click', function () { input.value = ''; lastSize = 0; error(''); refresh(); drop.focus(); });
      file.addEventListener('change', function () { upload(file.files[0]); file.value = ''; });
      input.addEventListener('input', function () { lastSize = 0; error(''); refresh(); });
      ['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (ev) { ev.preventDefault(); drop.classList.add('is-over'); }); });
      ['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function (ev) { ev.preventDefault(); if (t === 'drop' || !drop.contains(ev.relatedTarget)) { drop.classList.remove('is-over'); } }); });
      drop.addEventListener('drop', function (ev) { upload(ev.dataTransfer && ev.dataTransfer.files[0]); });
      refresh();
    });
  };

  // ---------------------------------------------------------------- Éditeur visuel du contenu HTML (bannières, popins)
  /*
   * Zone modifiable (contenteditable) + barre d'outils ; le champ [data-f="html"] est mis à jour à chaque modification,
   * l'onglet « Code HTML » montre et modifie ce même champ. Le HTML chargé ou collé est refiltré ici (balises et attributs
   * autorisés, comme HtmlSanitizer côté serveur, qui reste la référence à l'enregistrement).
   */
  var WY_TAGS = { A: 1, IMG: 1, PICTURE: 1, SOURCE: 1, DIV: 1, SPAN: 1, P: 1, STRONG: 1, B: 1, EM: 1, I: 1, U: 1, BR: 1, H2: 1, H3: 1, H4: 1, UL: 1, OL: 1, LI: 1, SMALL: 1, BUTTON: 1 };
  var WY_ATTRS = { href: 1, target: 1, rel: 1, src: 1, srcset: 1, sizes: 1, media: 1, alt: 1, title: 1, width: 1, height: 1, class: 1, style: 1, loading: 1, 'data-df-code': 1, 'data-df-search': 1 };
  var CODE_RE = /^[A-Za-z0-9 _-]{1,40}$/; // code promo des boutons « Afficher le code » (comme HtmlSanitizer)
  var SEARCH_RE = /^[^<>"\u0000-\u001f]{1,100}$/; // mots d'un bouton « lancer une recherche »
  var WY_PASTE_ATTRS = { href: 1, target: 1, src: 1, alt: 1 }; // texte collé (Word, page web…) : mise en forme d'origine retirée
  function wyClean(src, attrs) {
    if (src.nodeType === 3) { return document.createTextNode(src.nodeValue); }
    var frag = document.createDocumentFragment();
    if (src.nodeType !== 1 || !WY_TAGS[src.tagName]) {
      if (src.nodeType === 1 && !/^(SCRIPT|STYLE|IFRAME|OBJECT|EMBED|FORM|SVG|MATH|TEMPLATE|NOSCRIPT|LINK|META|BASE|TITLE|HEAD)$/.test(src.tagName)) {
        Array.prototype.forEach.call(src.childNodes, function (c) { frag.appendChild(wyClean(c, attrs)); });
        // titre trop grand (h1) ou bloc inconnu : son texte, puis un retour à la ligne pour garder les paragraphes
        if (/^(H1|H5|H6|TR|BLOCKQUOTE|ARTICLE|SECTION|HEADER|FOOTER|TABLE)$/.test(src.tagName)) { frag.appendChild(document.createElement('br')); }
      }
      return frag;
    }
    var n = document.createElement(src.tagName.toLowerCase());
    Array.prototype.forEach.call(src.attributes, function (a) {
      var name = a.name.toLowerCase();
      var v = a.value.trim();
      if (!attrs[name]) { return; }
      if ((name === 'href' || name === 'src') && v !== '' && !/^(https?:\/\/|\/(?!\/)|#)/i.test(v)) { return; }
      if ((name === 'srcset' || name === 'style') && /javascript:|data:|url\s*\(|expression|@import|behavior/i.test(v)) { return; }
      if (name === 'target' && v !== '_blank' && v !== '_self') { return; }
      if (name === 'data-df-code' && (src.tagName !== 'BUTTON' || !CODE_RE.test(v))) { return; }
      if (name === 'data-df-search' && (!/^(A|BUTTON)$/.test(src.tagName) || !SEARCH_RE.test(v))) { return; }
      n.setAttribute(name, v);
    });
    if (n.tagName === 'BUTTON') { n.setAttribute('type', 'button'); }
    if (n.tagName === 'A' && n.getAttribute('target') === '_blank') { n.setAttribute('rel', 'noopener'); }
    Array.prototype.forEach.call(src.childNodes, function (c) { n.appendChild(wyClean(c, attrs)); });
    return n;
  }
  function wyFragment(html, attrs) {
    var doc = new DOMParser().parseFromString('<body>' + String(html || '') + '</body>', 'text/html');
    var frag = document.createDocumentFragment();
    Array.prototype.forEach.call(doc.body.childNodes, function (c) { frag.appendChild(wyClean(c, attrs || WY_ATTRS)); });
    return frag;
  }

  window.DFWysiwyg = function (form) {
    var host = form.querySelector('[data-wy]');
    var code = form.querySelector('[data-f="html"]');
    if (!host || !code) { return null; }
    var SVG = 'http://www.w3.org/2000/svg';
    function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text !== undefined) { n.textContent = text; } return n; }
    // petites icônes (traits) pour l'alignement et les listes
    function icon(lines) {
      var svg = document.createElementNS(SVG, 'svg');
      svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('width', '18'); svg.setAttribute('height', '18'); svg.setAttribute('aria-hidden', 'true');
      svg.setAttribute('fill', 'none'); svg.setAttribute('stroke', 'currentColor'); svg.setAttribute('stroke-width', '2'); svg.setAttribute('stroke-linecap', 'round');
      lines.forEach(function (d) { var p = document.createElementNS(SVG, 'path'); p.setAttribute('d', d); svg.appendChild(p); });
      return svg;
    }
    var bar = el('div', 'wy-bar');
    bar.setAttribute('role', 'toolbar');
    bar.setAttribute('aria-label', 'Mise en forme du contenu');
    var area = el('div', 'wy-area');
    area.contentEditable = 'true';
    area.setAttribute('role', 'textbox');
    area.setAttribute('aria-multiline', 'true');
    area.setAttribute('aria-label', 'Contenu (éditeur visuel)');
    area.setAttribute('data-placeholder', 'Écrivez le contenu : titre, texte, lien, bouton, image…');
    var pop = el('div', 'wy-pop');
    pop.hidden = true;
    host.appendChild(bar);
    host.appendChild(pop);
    host.appendChild(area);

    var saved = null;
    function saveRange() {
      var sel = window.getSelection();
      if (sel.rangeCount && area.contains(sel.getRangeAt(0).commonAncestorContainer)) { saved = sel.getRangeAt(0).cloneRange(); }
    }
    function restoreRange() {
      area.focus();
      if (saved) { var sel = window.getSelection(); sel.removeAllRanges(); sel.addRange(saved); }
    }
    function isEmpty() { return !area.textContent.trim() && !area.querySelector('img'); }
    function sync() {
      // paragraphes vides laissés en fin de texte (après un bouton, une touche Entrée) : retirés
      code.value = isEmpty() ? '' : area.innerHTML.trim().replace(/(\s*<p>(<br>|&nbsp;|\s)*<\/p>)+$/i, '');
      area.classList.toggle('is-empty', isEmpty());
    }
    function exec(cmd, value, css) {
      restoreRange();
      try { document.execCommand('styleWithCSS', false, !!css); } catch (e) { /* navigateur ancien */ }
      document.execCommand(cmd, false, value === undefined ? null : value);
      saveRange();
      sync();
      refreshState();
    }
    function load() {
      area.textContent = '';
      area.appendChild(wyFragment(code.value));
      area.classList.toggle('is-empty', isEmpty());
    }

    // ------------------------------------------------ Barre d'outils
    var stateButtons = [];
    function button(label, content, fn, stateCmd) {
      var b = el('button', 'wy-btn');
      b.type = 'button';
      b.title = label;
      b.setAttribute('aria-label', label);
      if (typeof content === 'string') { b.textContent = content; } else { b.appendChild(content); }
      // mousedown : garder la sélection dans la zone de texte
      b.addEventListener('mousedown', function (ev) { ev.preventDefault(); });
      b.addEventListener('click', fn);
      if (stateCmd) { b.setAttribute('aria-pressed', 'false'); stateButtons.push([b, stateCmd]); }
      bar.appendChild(b);
      return b;
    }
    function sep() { bar.appendChild(el('span', 'wy-sep')); }
    var block = el('select', 'wy-block');
    block.setAttribute('aria-label', 'Type de texte');
    [['p', 'Paragraphe'], ['h2', 'Titre'], ['h3', 'Sous-titre']].forEach(function (o) { var opt = el('option', '', o[1]); opt.value = o[0]; block.appendChild(opt); });
    block.addEventListener('change', function () { exec('formatBlock', '<' + block.value + '>'); });
    bar.appendChild(block);
    sep();
    var bBold = button('Gras', 'G', function () { exec('bold'); }, 'bold');
    bBold.classList.add('wy-b');
    button('Italique', 'I', function () { exec('italic'); }, 'italic').classList.add('wy-i');
    button('Souligné', 'S', function () { exec('underline'); }, 'underline').classList.add('wy-u');
    var colorWrap = el('label', 'wy-color');
    colorWrap.title = 'Couleur du texte';
    var colorSwatch = el('span', 'wy-color-a', 'A');
    var color = el('input');
    color.type = 'color';
    color.value = '#e4003a';
    color.setAttribute('aria-label', 'Couleur du texte');
    colorSwatch.style.borderBottomColor = color.value;
    colorWrap.addEventListener('mousedown', saveRange);
    color.addEventListener('input', function () { colorSwatch.style.borderBottomColor = color.value; });
    color.addEventListener('change', function () { exec('foreColor', color.value, true); });
    colorWrap.appendChild(colorSwatch);
    colorWrap.appendChild(color);
    bar.appendChild(colorWrap);
    sep();
    button('Aligner à gauche', icon(['M4 6h16', 'M4 12h10', 'M4 18h14']), function () { exec('justifyLeft', undefined, true); });
    button('Centrer', icon(['M4 6h16', 'M7 12h10', 'M5 18h14']), function () { exec('justifyCenter', undefined, true); });
    button('Aligner à droite', icon(['M4 6h16', 'M10 12h10', 'M6 18h14']), function () { exec('justifyRight', undefined, true); });
    sep();
    button('Liste à puces', icon(['M9 6h11', 'M9 12h11', 'M9 18h11', 'M4.5 6h.01', 'M4.5 12h.01', 'M4.5 18h.01']), function () { exec('insertUnorderedList'); }, 'insertUnorderedList');
    button('Liste numérotée', icon(['M10 6h10', 'M10 12h10', 'M10 18h10', 'M4 5l1.5 -1v5', 'M4 15h2.5l-2.5 3h2.5']), function () { exec('insertOrderedList'); }, 'insertOrderedList');
    sep();
    button('Lien', 'Lien', function () { openPop('link'); });
    button('Bouton (lien mis en avant)', 'Bouton', function () { openPop('button'); });
    button('Image', 'Image', function () { openPop('image'); });
    // popins : bouton « Afficher le code promo » (clic compté) et modèle prêt à l'emploi en 2 colonnes
    var forPopin = form.hasAttribute('data-popin-form') || form.hasAttribute('data-popin-template-form');
    var tplBtn = null;
    if (forPopin) {
      button('Bouton « Afficher le code promo » (clic compté dans les statistiques)', 'Code promo', function () { openPop('code'); });
      sep();
      tplBtn = button('Gabarits : contenus prêts à l\'emploi (2 colonnes, contenu unique, mes gabarits) et enregistrement du contenu comme gabarit', 'Gabarits', function () { toggleTpl(); });
      tplBtn.classList.add('wy-btn-tpl');
      tplBtn.setAttribute('aria-expanded', 'false');
    }
    sep();
    button('Effacer la mise en forme', 'Effacer', function () { exec('removeFormat'); exec('formatBlock', '<p>'); });
    button('Annuler', '↶', function () { exec('undo'); });
    button('Rétablir', '↷', function () { exec('redo'); });

    function currentLink() {
      var sel = window.getSelection();
      var n = sel.rangeCount ? sel.getRangeAt(0).commonAncestorContainer : null;
      while (n && n !== area) { if (n.nodeType === 1 && n.tagName === 'A') { return n; } n = n.parentNode; }
      return null;
    }
    function refreshState() {
      stateButtons.forEach(function (s) {
        var on = false;
        try { on = document.queryCommandState(s[1]); } catch (e) { /* ignoré */ }
        s[0].setAttribute('aria-pressed', on ? 'true' : 'false');
      });
      var sel = window.getSelection();
      var n = sel.rangeCount ? sel.getRangeAt(0).startContainer : null;
      while (n && n !== area && !(n.nodeType === 1 && /^(P|H2|H3|DIV|LI)$/.test(n.tagName))) { n = n.parentNode; }
      block.value = n && n !== area && (n.tagName === 'H2' || n.tagName === 'H3') ? n.tagName.toLowerCase() : 'p';
    }

    // ------------------------------------------------ Gabarits (popins) : insérer un gabarit fourni ou enregistré, enregistrer le contenu comme gabarit
    // form : data-templates (liste JSON : key, name, group, html, max_width, min_height), data-templates-url (page des gabarits),
    // data-template-save-url (enregistrement JSON ; absent sur la page d'un gabarit, qui a son propre bouton « Enregistrer »).
    // À l'insertion, l'événement « df-template » (detail : le gabarit) permet à la page de reprendre la largeur et la hauteur conseillées.
    var templates = [];
    try { templates = JSON.parse(form.getAttribute('data-templates') || '[]'); } catch (e) { templates = []; }
    var GROUPS = { two: 'Deux colonnes', one: 'Contenu unique', saved: 'Mes gabarits' };
    var tplBox = el('div', 'wy-tpl');
    tplBox.hidden = true;
    tplBox.setAttribute('role', 'group');
    tplBox.setAttribute('aria-label', 'Gabarits');
    var tplList = el('div', 'wy-tpl-lists');
    var tplMsg = el('p', 'wy-msg');
    tplMsg.setAttribute('role', 'status');
    var tplName = null;
    (function () {
      if (!forPopin) { return; }
      var head = el('div', 'wy-tpl-head');
      head.appendChild(el('strong', '', 'Gabarits'));
      head.appendChild(el('span', 'muted small', 'Cliquez sur un gabarit pour l\'insérer (il remplace le contenu).'));
      if (form.getAttribute('data-templates-url')) {
        var manage = el('a', '', 'Gérer les gabarits ›');
        manage.href = form.getAttribute('data-templates-url');
        manage.target = '_blank';
        manage.rel = 'noopener';
        head.appendChild(manage);
      }
      var x = el('button', 'icon-btn', '✕'); x.type = 'button'; x.setAttribute('aria-label', 'Fermer les gabarits');
      x.addEventListener('click', function () { toggleTpl(false); });
      head.appendChild(x);
      tplBox.appendChild(head);
      tplBox.appendChild(tplList);
      if (form.getAttribute('data-template-save-url')) {
        var save = el('div', 'wy-tpl-save');
        tplName = el('input'); tplName.type = 'text'; tplName.maxLength = 190; tplName.placeholder = 'ex. Code promo soldes (2 colonnes)';
        tplName.setAttribute('data-wy-tpl-name', '');
        save.appendChild(field('Enregistrer le contenu actuel comme gabarit', tplName));
        var saveBtn = el('button', 'btn btn-sm', 'Enregistrer comme gabarit'); saveBtn.type = 'button';
        saveBtn.setAttribute('data-wy-tpl-save', '');
        saveBtn.addEventListener('click', function () { saveTemplate(false); });
        tplName.addEventListener('keydown', function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); saveTemplate(false); } });
        save.appendChild(saveBtn);
        tplBox.appendChild(save);
      }
      tplBox.appendChild(tplMsg);
      host.insertBefore(tplBox, pop);
      renderTpl();
    })();
    function miniPreview(t) {
      var mini = el('span', 'wy-tpl-mini');
      var w = Math.max(280, t.max_width || 600);
      var scale = el('span');
      scale.style.width = w + 'px';
      scale.style.transform = 'scale(' + (140 / w).toFixed(4) + ')';
      var box = el('span', 'df-popin-box');
      var content = el('span', 'df-popin-content df-popin-html');
      content.appendChild(wyFragment(t.html));
      box.appendChild(content);
      scale.appendChild(box);
      mini.appendChild(scale);
      return mini;
    }
    function renderTpl() {
      tplList.textContent = '';
      Object.keys(GROUPS).forEach(function (g) {
        var items = templates.filter(function (t) { return t.group === g; });
        if (!items.length && g !== 'saved') { return; }
        tplList.appendChild(el('p', 'wy-tpl-group', GROUPS[g]));
        if (!items.length) {
          tplList.appendChild(el('p', 'muted small', tplName ? 'Aucun gabarit enregistré : rédigez un contenu, puis enregistrez-le ci-dessous.' : 'Aucun gabarit enregistré.'));
          return;
        }
        var list = el('div', 'wy-tpl-list');
        items.forEach(function (t) {
          var b = el('button', 'wy-tpl-item');
          b.type = 'button';
          b.title = t.description || t.name;
          b.setAttribute('data-wy-tpl', t.key);
          b.appendChild(miniPreview(t));
          b.appendChild(el('span', '', t.name));
          b.addEventListener('click', function () { useTemplate(t); });
          list.appendChild(b);
        });
        tplList.appendChild(list);
      });
    }
    function toggleTpl(on) {
      if (!tplBtn) { return; }
      tplBox.hidden = on === undefined ? !tplBox.hidden : !on;
      tplBtn.setAttribute('aria-expanded', tplBox.hidden ? 'false' : 'true');
      tplMsg.textContent = '';
      if (!tplBox.hidden) { pop.hidden = true; popMode = ''; target = null; }
    }
    function useTemplate(t) {
      var put = function () {
        area.textContent = '';
        area.appendChild(wyFragment(t.html));
        sync();
        toggleTpl(false);
        area.focus();
        pMsg.textContent = '';
        form.dispatchEvent(new CustomEvent('df-template', { detail: t }));
        var pfFirst = area.querySelector('.df-pf');
        if (pfFirst && pfUrl) {
          // gabarit « Produit » : choix du produit tout de suite
          hint('Gabarit « ' + t.name + ' » inséré : choisissez le produit dans le panneau ci-dessous. Photo, nom, prix et stock viendront du flux ; cliquez sur la photo ou la référence pour changer de produit, sur un texte pour le modifier.');
          openPf(pfFirst);
          return;
        }
        hint('Gabarit « ' + t.name + ' » inséré : cliquez sur un texte pour le modifier, sur le fond coloré (2 colonnes) pour choisir l\'image, sur un bouton pour changer son lien ou sa recherche.');
      };
      if (isEmpty() || !window.DeepFindUI) { put(); return; }
      window.DeepFindUI.confirm('Remplacer le contenu actuel par le gabarit « ' + t.name + ' » ?', { ok: 'Remplacer' }).then(function (yes) { if (yes) { put(); } });
    }
    function saveTemplate(replace) {
      var name = tplName.value.trim();
      tplMsg.className = 'wy-msg';
      if (!name) { tplMsg.textContent = 'Donnez un nom au gabarit.'; tplMsg.classList.add('wy-msg-error'); tplName.focus(); return; }
      sync();
      if (!code.value.trim()) { tplMsg.textContent = 'Le contenu est vide : rédigez-le avant de l\'enregistrer comme gabarit.'; tplMsg.classList.add('wy-msg-error'); return; }
      var w = form.querySelector('[data-f="max_width"]'), h = form.querySelector('[data-f="min_height"]');
      var data = new FormData();
      data.append('_csrf', form.getAttribute('data-csrf') || '');
      data.append('name', name);
      data.append('html', code.value);
      data.append('max_width', w ? w.value : '600');
      data.append('min_height', h ? h.value : '0');
      if (replace) { data.append('replace', '1'); }
      tplMsg.textContent = 'Enregistrement…';
      fetch(form.getAttribute('data-template-save-url'), { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json().then(function (j) { return { status: r.status, body: j }; }); })
        .then(function (res) {
          if (res.body.exists && window.DeepFindUI) {
            tplMsg.textContent = '';
            return window.DeepFindUI.confirm(res.body.error + ' Le remplacer par le contenu actuel ?', { ok: 'Remplacer' }).then(function (yes) { if (yes) { saveTemplate(true); } });
          }
          if (!res.body.item) { throw new Error(res.body.error || 'Enregistrement impossible.'); }
          var item = res.body.item;
          templates = templates.filter(function (t) { return t.key !== item.key; }).concat([item]);
          renderTpl();
          tplName.value = '';
          tplMsg.textContent = 'Gabarit « ' + item.name + ' » enregistré : il est dans « Mes gabarits ».';
        })
        .catch(function (e) { tplMsg.textContent = e.message || 'Enregistrement impossible : vérifiez la connexion.'; tplMsg.classList.add('wy-msg-error'); });
    }
    var hintBox = el('p', 'wy-hint');
    hintBox.hidden = true;
    host.insertBefore(hintBox, area);
    function hint(text) { hintBox.textContent = text; hintBox.hidden = !text; }

    // ------------------------------------------------ Lien, bouton, image, code promo : panneau sous la barre
    var popMode = '';
    var target = null; // élément modifié (image cliquée, fond du modèle, bouton de code, bouton-lien)
    function field(label, input, help) {
      var l = el('label', 'wy-field');
      l.appendChild(el('span', 'wy-field-label', label));
      l.appendChild(input);
      if (help) { l.appendChild(el('small', 'muted', help)); }
      return l;
    }
    var popHead = el('div', 'wy-pop-head');
    var popTitle = el('strong', 'wy-pop-title');
    var popClose = el('button', 'icon-btn', '✕'); popClose.type = 'button'; popClose.setAttribute('aria-label', 'Fermer');
    popHead.appendChild(popTitle); popHead.appendChild(popClose);
    var pUrl = el('input'); pUrl.type = 'url'; pUrl.placeholder = 'https://www.example.com/…';
    var pText = el('input'); pText.type = 'text'; pText.maxLength = 80;
    var pBlank = el('input'); pBlank.type = 'checkbox';
    var blankLabel = el('label', 'wy-check'); blankLabel.appendChild(pBlank); blankLabel.appendChild(el('span', '', 'Ouvrir dans un nouvel onglet'));
    var pFile = el('input'); pFile.type = 'file'; pFile.accept = 'image/jpeg,image/png,image/gif,image/webp'; pFile.className = 'vh'; pFile.tabIndex = -1;
    // image : vignette + bouton de téléversement (ou glisser-déposer sur la vignette)
    var pThumb = el('button', 'wy-thumb'); pThumb.type = 'button';
    var thumbImg = el('img'); thumbImg.alt = '';
    var thumbEmpty = el('span', 'wy-thumb-empty');
    thumbEmpty.appendChild(el('span', 'wy-thumb-ico', '⇪'));
    thumbEmpty.appendChild(el('strong', '', 'Téléverser une image'));
    thumbEmpty.appendChild(el('span', 'muted', 'ou glissez-la ici · JPG, PNG, GIF, WebP'));
    pThumb.appendChild(thumbImg); pThumb.appendChild(thumbEmpty);
    var pMsg = el('p', 'wy-msg');
    var pOk = el('button', 'btn btn-sm', 'Insérer'); pOk.type = 'button';
    var pCancel = el('button', 'btn btn-sm btn-light', 'Annuler'); pCancel.type = 'button';
    var pRemove = el('button', 'btn btn-sm btn-light btn-danger-soft', 'Retirer'); pRemove.type = 'button';
    pUrl.setAttribute('data-wy-url', ''); pText.setAttribute('data-wy-text', '');
    var urlField = field('Adresse', pUrl);
    var textField = field('Texte', pText);
    var fields = el('div', 'wy-pop-fields');
    // popins : bouton qui lance la recherche DeepFind avec des mots choisis (lien de secours si le moteur est coupé)
    var pAction = el('select');
    [['page', 'Ouvrir une page'], ['search', 'Lancer une recherche sur le site (fenêtre DeepFind)']].forEach(function (o) { var op = el('option', '', o[1]); op.value = o[0]; pAction.appendChild(op); });
    var pSearch = el('input'); pSearch.setAttribute('data-wy-search', ''); pSearch.type = 'text'; pSearch.maxLength = 100; pSearch.placeholder = 'ex. robot piscine dolphin';
    var actionField = field('Au clic', pAction);
    var searchField = field('Mots recherchés', pSearch, 'La popin se ferme et la fenêtre de recherche s\'ouvre avec ces mots, comme si le visiteur les avait tapés.');
    function isSearch() { return popMode === 'button' && forPopin && pAction.value === 'search'; }
    function syncAction() {
      searchField.hidden = !isSearch();
      urlField.firstChild.textContent = isSearch() ? 'Page si le moteur de recherche DeepFind est coupé (facultatif)' : 'Adresse de la page';
      pUrl.placeholder = isSearch() ? 'ex. /catalogsearch/result/?q=robot+piscine' : 'https://www.example.com/…';
    }
    pAction.addEventListener('change', function () { syncAction(); if (isSearch()) { pSearch.focus(); } });
    [actionField, searchField, urlField, textField, blankLabel].forEach(function (n) { fields.appendChild(n); });
    // image de gauche du modèle : cadrage, taille et position (classes du widget sur la colonne), visibles tout de suite dans l'éditeur
    var mediaOpts = el('div', 'wy-media-opts');
    var pFit = el('select');
    [['', 'Remplir la colonne (image recadrée)'], ['fit', 'Image entière (non recadrée)'], ['free', 'Libre : déplacée et redimensionnée à la souris']].forEach(function (o) { var op = el('option', '', o[1]); op.value = o[0]; pFit.appendChild(op); });
    var pSize = el('select');
    [['s100', 'Très grande'], ['', 'Grande'], ['s70', 'Moyenne'], ['s50', 'Petite']].forEach(function (o) { var op = el('option', '', o[1]); op.value = o[0]; pSize.appendChild(op); });
    var sizeField = field('Taille', pSize);
    // taille sur mobile (écran de 640 px ou moins, colonnes empilées) : hauteur de la colonne et des images
    var pMob = el('select');
    [['ml', 'Grande'], ['', 'Moyenne'], ['ms', 'Petite']].forEach(function (o) { var op = el('option', '', o[1]); op.value = o[0]; pMob.appendChild(op); });
    pMob.setAttribute('data-wy-mobile', '');
    var mobField = field('Taille sur mobile', pMob, 'Colonnes empilées : image au-dessus des textes. Voir « Aperçu ordinateur / mobile ».');
    var posGrid = el('div', 'wy-pos');
    posGrid.setAttribute('role', 'group');
    posGrid.setAttribute('aria-label', 'Position de l\'image');
    var POS_NAMES = { t: 'en haut', m: 'au milieu', b: 'en bas', l: 'à gauche', c: 'au centre', r: 'à droite' };
    ['t', 'm', 'b'].forEach(function (y) {
      ['l', 'c', 'r'].forEach(function (x) {
        var pb = el('button', 'wy-pos-btn');
        pb.type = 'button';
        pb.setAttribute('data-pos', x + y);
        pb.setAttribute('aria-label', 'Image ' + POS_NAMES[y] + ' ' + POS_NAMES[x]);
        pb.title = pb.getAttribute('aria-label');
        pb.setAttribute('aria-pressed', 'false');
        pb.addEventListener('click', function () { setMedia({ pos: x + y }); });
        posGrid.appendChild(pb);
      });
    });
    var posField = el('div', 'wy-field');
    posField.appendChild(el('span', 'wy-field-label', 'Position'));
    posField.appendChild(posGrid);
    mediaOpts.appendChild(field('Cadrage', pFit));
    mediaOpts.appendChild(sizeField);
    mediaOpts.appendChild(posField);
    mediaOpts.appendChild(mobField);
    fields.appendChild(mediaOpts);
    var mediaBefore = null; // état d'origine (Annuler)
    var mediaPick = null; // image cliquée dans la colonne de gauche (null : fond cliqué)
    var mediaEdit = null; // image modifiée par le panneau ouvert (null : ajout)
    function mediaState(m) {
      var cls = m.className;
      var pos = (cls.match(/\bdf-pp2-p-([lcr][tmb])\b/) || [])[1] || '';
      var size = (cls.match(/\bdf-pp2-(s100|s70|s50)\b/) || [])[1] || '';
      var mob = (cls.match(/\bdf-pp2-(ml|ms)\b/) || [])[1] || '';
      return { fit: /\bdf-pp2-free\b/.test(cls) ? 'free' : (/\bdf-pp2-fit\b/.test(cls) ? 'fit' : ''), size: size, pos: pos, mob: mob };
    }
    function setMedia(change) {
      if (popMode !== 'media' || !target) { return; }
      var st = mediaState(target);
      Object.keys(change).forEach(function (k) { st[k] = change[k]; });
      var imgs = Array.prototype.slice.call(target.querySelectorAll('img'));
      if (st.fit === 'free') {
        // placement libre choisi dans la liste : image entière au centre, 70 % de la largeur (à ajuster à la souris)
        imgs.forEach(function (im) { if (!im.style.width) { freeFrom(im, target, null); } });
        target.className = target.className.replace(/\s*\bdf-pp2-(fit|free|s100|s70|s50|p-[lcr][tmb])\b/g, '') + ' df-pp2-free';
      } else {
        imgs.forEach(function (im) { ['left', 'top', 'width'].forEach(function (k) { im.style.removeProperty(k); }); if (!im.getAttribute('style')) { im.removeAttribute('style'); } });
        target.className = target.className.replace(/\s*\bdf-pp2-(fit|free|s100|s70|s50|p-[lcr][tmb])\b/g, '')
          + (st.fit ? ' df-pp2-fit' : '') + (st.fit && st.size ? ' df-pp2-' + st.size : '') + (st.pos ? ' df-pp2-p-' + st.pos : '');
      }
      target.className = target.className.replace(/\s*\bdf-pp2-(ml|ms)\b/g, '') + (st.mob ? ' df-pp2-' + st.mob : '');
      placeFrame();
      showMedia();
      sync();
    }
    function showMedia() {
      var st = mediaState(target);
      pFit.value = st.fit;
      pSize.value = st.size;
      pMob.value = st.mob;
      var several = target.querySelectorAll('img').length > 1;
      Array.prototype.forEach.call(pFit.options, function (o) { o.disabled = several && o.value !== 'free'; });
      sizeField.hidden = st.fit !== 'fit';
      posField.hidden = st.fit === 'free';
      // sans réglage : centrée (recadrée) ou en haut au centre (image entière)
      var cur = st.pos || (st.fit ? 'ct' : 'cm');
      posGrid.querySelectorAll('[data-pos]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-pos') === cur ? 'true' : 'false'); });
    }
    pFit.addEventListener('change', function () { setMedia({ fit: pFit.value }); });
    pSize.addEventListener('change', function () { setMedia({ size: pSize.value }); });
    pMob.addEventListener('change', function () { setMedia({ mob: pMob.value }); });
    var body = el('div', 'wy-pop-body');
    body.appendChild(pThumb); body.appendChild(fields);
    var actions = el('div', 'wy-pop-actions');
    var pAdd = el('button', 'btn btn-sm btn-light', '+ Ajouter une autre image'); pAdd.type = 'button';
    [pFile, pRemove, pAdd, el('span', 'wy-pop-gap'), pCancel, pOk].forEach(function (n) { actions.appendChild(n); });
    [popHead, body, pMsg, actions].forEach(function (n) { pop.appendChild(n); });
    pop.setAttribute('role', 'group');
    pop.setAttribute('aria-labelledby', 'wy-pop-title-' + (window.__wyCount = (window.__wyCount || 0) + 1));
    popTitle.id = pop.getAttribute('aria-labelledby');

    var TITLES = { link: 'Lien', button: 'Bouton (lien mis en avant)', image: 'Image', media: 'Image de la colonne de gauche', code: 'Bouton « Afficher le code promo »' };
    function showThumb() {
      var u = pUrl.value.trim();
      var ok = (popMode === 'image' || popMode === 'media') && validUrl(u);
      thumbImg.hidden = !ok;
      thumbEmpty.hidden = ok;
      if (ok && thumbImg.getAttribute('src') !== u) { thumbImg.src = u; }
      pThumb.classList.toggle('is-filled', ok);
    }
    function openPop(mode, el0) {
      if (tplBtn && !tplBox.hidden) { toggleTpl(false); }
      if (!el0) { saveRange(); }
      popMode = mode;
      target = el0 || null;
      var link = mode === 'link' ? currentLink() : (mode === 'button' && el0 ? el0 : null);
      var selected = !el0 && saved ? saved.toString() : '';
      var isImg = mode === 'image' || mode === 'media';
      // colonne de gauche : image cliquée (modifiée) ou aucune (fond cliqué : ajout d'une image, ou première image)
      var mediaImg = mode === 'media' && el0 && mediaPick && el0.contains(mediaPick) ? mediaPick : null;
      var mediaCount = mode === 'media' && el0 ? el0.querySelectorAll('img').length : 0;
      mediaEdit = mediaImg;
      pAdd.hidden = !(mode === 'media' && mediaImg);
      pUrl.type = mode === 'code' ? 'text' : 'url';
      pUrl.value = link ? link.getAttribute('href') || '' : (mode === 'image' && el0 ? el0.getAttribute('src') || '' : (mediaImg ? mediaImg.getAttribute('src') || '' : (mode === 'code' && el0 ? el0.getAttribute('data-df-code') || '' : '')));
      pUrl.placeholder = isImg ? 'https://… (ou téléversez l\'image)' : (mode === 'code' ? 'ex. ETE15' : 'https://www.example.com/…');
      pUrl.maxLength = mode === 'code' ? 40 : 500;
      urlField.firstChild.textContent = isImg ? 'Adresse de l\'image' : (mode === 'code' ? 'Code promo' : 'Adresse de la page');
      pBlank.checked = !!(link && link.target === '_blank');
      if (mode === 'button') { pText.value = el0 ? el0.textContent.trim() : (selected || 'Je découvre'); }
      else if (mode === 'code') { pText.value = el0 && !el0.classList.contains('df-code-shown') ? el0.textContent.trim() : 'Afficher le code promo'; }
      else if (mode === 'image') { pText.value = el0 ? el0.getAttribute('alt') || '' : ''; }
      else if (mode === 'media') { pText.value = mediaImg ? mediaImg.getAttribute('alt') || '' : ''; }
      else { pText.value = selected; }
      textField.firstChild.textContent = isImg ? 'Texte alternatif (décrit l\'image)' : (mode === 'button' || mode === 'code' ? 'Texte du bouton' : 'Texte (si rien n\'est sélectionné)');
      textField.hidden = mode === 'link' && (!!link || selected !== '');
      blankLabel.hidden = isImg || mode === 'code';
      actionField.hidden = !(mode === 'button' && forPopin);
      pAction.value = mode === 'button' && el0 && el0.hasAttribute('data-df-search') ? 'search' : 'page';
      pSearch.value = mode === 'button' && el0 ? el0.getAttribute('data-df-search') || '' : '';
      if (mode === 'button' && el0 && el0.getAttribute('href') === '#') { pUrl.value = ''; }
      pThumb.hidden = !isImg;
      pRemove.hidden = !(el0 && mode !== 'media') && !mediaImg && !(mode === 'link' && link);
      pOk.textContent = mode === 'media' ? (mediaImg ? 'Appliquer' : (mediaCount ? 'Ajouter' : 'Insérer')) : (el0 || link ? 'Appliquer' : 'Insérer');
      popTitle.textContent = mode === 'media' && !mediaImg && mediaCount ? 'Ajouter une image dans la colonne de gauche' : TITLES[mode];
      pMsg.className = 'wy-msg muted';
      pMsg.textContent = mode === 'code' ? 'Le visiteur clique sur le bouton : le code s\'affiche à sa place et est copié. Chaque clic est compté (« Codes affichés »), la popin reste ouverte.'
        : (mode === 'media' ? 'Remplir la colonne : choisissez la partie de l\'image gardée visible. Image entière (ex. produit détouré) : choisissez sa taille et sa place. Le résultat s\'affiche aussitôt dans l\'éditeur.' : '');
      body.classList.toggle('has-thumb', isImg);
      syncAction();
      mediaOpts.hidden = mode !== 'media';
      mediaBefore = mode === 'media' && el0 ? { cls: el0.className, imgs: Array.prototype.map.call(el0.querySelectorAll('img'), function (im) { return [im, im.getAttribute('style')]; }) } : null;
      if (mode === 'media' && el0) { showMedia(); }
      showThumb();
      pop.hidden = false;
      (isImg && !pUrl.value ? pThumb : pUrl).focus();
    }
    function closePop() {
      // Annuler : cadrage, taille et position remis comme avant
      if (popMode === 'media' && target && mediaBefore !== null) {
        target.className = mediaBefore.cls;
        mediaBefore.imgs.forEach(function (x) { if (x[1] === null) { x[0].removeAttribute('style'); } else { x[0].setAttribute('style', x[1]); } });
        sync();
        setTimeout(placeFrame, 0);
      }
      pop.hidden = true; popMode = ''; target = null; restoreRange();
    }
    function error(msg, focus) { pMsg.className = 'wy-msg wy-msg-error'; pMsg.textContent = msg; if (focus) { focus.focus(); } }
    function esc(v) { return String(v).replace(/[&<>"']/g, function (c) { return '&#' + c.charCodeAt(0) + ';'; }); }
    function validUrl(u) { return /^(https?:\/\/|\/(?!\/)|#)/i.test(u); }
    function done() { pop.hidden = true; popMode = ''; target = null; sync(); }
    function applyPop() {
      var url = pUrl.value.trim();
      var text = pText.value.trim();
      var tgt = pBlank.checked ? ' target="_blank" rel="noopener"' : '';
      if (popMode === 'code') {
        if (!CODE_RE.test(url)) { error('Code promo : 1 à 40 caractères, lettres sans accent, chiffres, espace, tiret ou souligné.', pUrl); return; }
        if (target) { target.setAttribute('data-df-code', url); target.textContent = text || 'Afficher le code promo'; target.classList.remove('df-code-shown'); done(); return; }
        exec('insertHTML', '<div class="df-pp2-code"><span class="df-pp2-code-label">Votre code promo</span><button type="button" class="df-code-btn" data-df-code="' + esc(url) + '">'
          + esc(text || 'Afficher le code promo') + '</button></div><p><br></p>');
        done();
        return;
      }
      if (url && !validUrl(url)) { error('Adresse complète attendue (https://…) ou chemin du site (/…).', pUrl); return; }
      if (popMode === 'link') {
        var link = (function () { restoreRange(); return currentLink(); })();
        if (link) {
          if (!url) { var r = document.createRange(); r.selectNodeContents(link); var s0 = window.getSelection(); s0.removeAllRanges(); s0.addRange(r); exec('unlink'); }
          else { link.setAttribute('href', url); if (pBlank.checked) { link.target = '_blank'; link.rel = 'noopener'; } else { link.removeAttribute('target'); link.removeAttribute('rel'); } sync(); }
        } else if (url) {
          var sel = window.getSelection();
          if (sel.rangeCount && !sel.getRangeAt(0).collapsed) {
            exec('createLink', url);
            var made = currentLink();
            if (made && pBlank.checked) { made.target = '_blank'; made.rel = 'noopener'; sync(); }
          } else {
            exec('insertHTML', '<a href="' + esc(url) + '"' + tgt + '>' + esc(text || url) + '</a>&nbsp;');
          }
        } else { error('Indiquez l\'adresse de la page.', pUrl); return; }
      } else if (popMode === 'button') {
        var words = isSearch() ? pSearch.value.trim().replace(/\s+/g, ' ') : '';
        if (isSearch() && !SEARCH_RE.test(words)) { error('Indiquez les mots à rechercher (100 caractères au plus, sans < > ").', pSearch); return; }
        if (!url && !words) { error('Indiquez l\'adresse de la page.', pUrl); return; }
        var searchAttr = words ? ' data-df-search="' + esc(words) + '"' : '';
        if (!url) { url = '#'; tgt = ''; }
        if (target) {
          if (words) { target.setAttribute('data-df-search', words); } else { target.removeAttribute('data-df-search'); }
          target.setAttribute('href', url);
          target.textContent = text || 'Je découvre';
          if (pBlank.checked && url !== '#') { target.target = '_blank'; target.rel = 'noopener'; } else { target.removeAttribute('target'); target.removeAttribute('rel'); }
          done();
          return;
        }
        var bg = /^#[0-9a-f]{6}$/i.test(color.value) ? color.value : '#e4003a';
        exec('insertHTML', '<p style="text-align: center;"><a class="df-btn" href="' + esc(url) + '"' + tgt + searchAttr + ' style="display: inline-block; padding: 12px 22px; border-radius: 8px; background: ' + bg
          + '; color: #ffffff; font-weight: 700; text-decoration: none;">' + esc(text || 'Je découvre') + '</a></p><p><br></p>');
        // Chrome retire « text-decoration: none » à l'insertion : remis sur les boutons
        area.querySelectorAll('a.df-btn').forEach(function (a) { if (!a.classList.contains('df-pp2-cta')) { a.style.textDecoration = 'none'; } });
        sync();
      } else if (popMode === 'image' || popMode === 'media') {
        if (!url && popMode === 'media') { done(); return; } // fond de couleur seul : réglages gardés
        if (!url) { error('Indiquez l\'adresse de l\'image ou téléversez-la.', pThumb); return; }
        if (popMode === 'media') {
          if (mediaEdit) { mediaEdit.setAttribute('src', url); mediaEdit.setAttribute('alt', text); done(); return; }
          var others = Array.prototype.slice.call(target.querySelectorAll('img'));
          var img = el('img');
          img.setAttribute('src', url);
          img.setAttribute('alt', text);
          // nouvelle image juste avant les textes (les textes restent au-dessus)
          var over = target.querySelector('.df-pp2-over');
          target.insertBefore(img, over && over.parentNode === target ? over : null);
          if (others.length) {
            // plusieurs images : placement libre pour toutes (les existantes gardent leur place actuelle), la nouvelle au centre
            var rects = others.map(function (im) { return im.style.width && target.classList.contains('df-pp2-free') ? null : imgRect(im, target); });
            target.className = target.className.replace(/\s*\bdf-pp2-(fit|free|s100|s70|s50|p-[lcr][tmb])\b/g, '') + ' df-pp2-free';
            others.forEach(function (im, i) { if (rects[i]) { freeFrom(im, target, rects[i]); } });
            var col = target; // le panneau se ferme (target remis à null) avant le chargement de l'image
            var place = function () { if (col.contains(img)) { freeFrom(img, col, null); sync(); selectImg(img); } };
            place();
            img.addEventListener('load', place, { once: true });
          }
          done();
          return;
        }
        if (target) { target.setAttribute('src', url); target.setAttribute('alt', text); done(); return; }
        exec('insertHTML', '<img src="' + esc(url) + '" alt="' + esc(text) + '" style="max-width: 100%; height: auto;">');
      }
      pop.hidden = true;
      popMode = '';
      target = null;
    }
    // colonne de gauche : passer de la modification d'une image à l'ajout d'une nouvelle
    pAdd.addEventListener('click', function () {
      var m = target;
      if (popMode !== 'media' || !m) { return; }
      pop.hidden = true; popMode = ''; target = null;
      mediaPick = null;
      selectImg(null);
      openPop('media', m);
    });
    pOk.addEventListener('click', applyPop);
    pCancel.addEventListener('click', closePop);
    popClose.addEventListener('click', closePop);
    pRemove.addEventListener('click', function () {
      if (popMode === 'media') { if (mediaEdit) { mediaEdit.remove(); } selectImg(null); }
      else if (popMode === 'link' && !target) { pUrl.value = ''; applyPop(); return; }
      else if (target) {
        // bouton de code : son encadré du modèle part avec lui
        var box = popMode === 'code' && target.parentNode && target.parentNode.classList && target.parentNode.classList.contains('df-pp2-code') ? target.parentNode : target;
        box.remove();
      }
      done();
    });
    pUrl.addEventListener('input', showThumb);
    thumbImg.addEventListener('error', function () { if (!thumbImg.hidden) { error('Image introuvable à cette adresse.'); } });
    pop.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter' && ev.target.tagName === 'INPUT' && ev.target.type !== 'checkbox') { ev.preventDefault(); applyPop(); }
      if (ev.key === 'Escape') { ev.preventDefault(); ev.stopPropagation(); closePop(); }
    });
    // téléversement : même adresse et mêmes limites que les zones d'image de la page
    pThumb.addEventListener('click', function () { pFile.click(); });
    ['dragenter', 'dragover'].forEach(function (t) { pThumb.addEventListener(t, function (ev) { ev.preventDefault(); pThumb.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (t) { pThumb.addEventListener(t, function (ev) { ev.preventDefault(); pThumb.classList.remove('is-over'); }); });
    pThumb.addEventListener('drop', function (ev) { upload(ev.dataTransfer && ev.dataTransfer.files[0]); });
    pFile.addEventListener('change', function () { var f0 = pFile.files[0]; pFile.value = ''; upload(f0); });
    function upload(f0) {
      if (!f0) { return; }
      var maxKb = parseInt(form.getAttribute('data-max-kb') || '500', 10);
      if (f0.size > maxKb * 1024) { error('Image trop lourde : ' + Math.ceil(f0.size / 1024) + ' Ko pour ' + maxKb + ' Ko maximum.'); return; }
      pMsg.className = 'wy-msg muted';
      pMsg.textContent = 'Téléversement…';
      pThumb.classList.add('is-busy');
      var data = new FormData();
      data.append('_csrf', form.getAttribute('data-csrf'));
      data.append('image', f0);
      fetch(form.getAttribute('data-upload-url'), { method: 'POST', body: data, credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.json().catch(function () { return { error: 'réponse illisible du serveur' }; }); })
        .then(function (d) {
          pThumb.classList.remove('is-busy');
          if (d.url) { pUrl.value = d.url; showThumb(); pMsg.className = 'wy-msg muted'; pMsg.textContent = 'Image téléversée : cliquez sur « ' + pOk.textContent + ' ».'; pOk.focus(); }
          else { error('Image non téléversée : ' + (d.error || 'erreur inconnue')); }
        })
        .catch(function () { pThumb.classList.remove('is-busy'); error('Téléversement impossible : vérifiez la connexion.'); });
    }

    // ------------------------------------------------ Saisie, collage, onglets
    try { document.execCommand('defaultParagraphSeparator', false, 'p'); } catch (e) { /* ignoré */ }
    area.addEventListener('input', function () { saveRange(); sync(); });
    area.addEventListener('keyup', function () { saveRange(); refreshState(); });
    area.addEventListener('mouseup', function () { saveRange(); refreshState(); });
    area.addEventListener('focus', function () { if (!area.firstChild) { area.appendChild(el('p')).appendChild(el('br')); } });
    area.addEventListener('paste', function (ev) {
      var dt = ev.clipboardData;
      if (!dt) { return; }
      ev.preventDefault();
      var html = dt.getData('text/html');
      if (html) {
        var box = el('div');
        box.appendChild(wyFragment(html.replace(/^[\s\S]*<body[^>]*>|<\/body>[\s\S]*$/gi, ''), WY_PASTE_ATTRS));
        document.execCommand('insertHTML', false, box.innerHTML);
      } else {
        document.execCommand('insertText', false, dt.getData('text/plain'));
      }
      sync();
    });
    // ------------------------------------------------ Gabarits « Produit » : choisir le produit dans le catalogue
    // Bloc <div class="df-pf"> : la référence (.df-pf-sku) est enregistrée ; sur le site, photo, nom, prix… sont remplis avec les données du flux.
    // Ici, le produit choisi remplit aussi l'aperçu de l'éditeur (valeurs du moment, remplacées à chaque affichage sur le site).
    var pfUrl = forPopin ? form.getAttribute('data-product-search-url') : null;
    var pfPop = el('div', 'wy-pop wy-pf-pop');
    pfPop.hidden = true;
    pfPop.setAttribute('role', 'dialog');
    pfPop.setAttribute('aria-label', 'Choisir le produit mis en avant');
    var pfBlock = null;
    var pfTimer = null;
    var pfSeq = 0;
    var pfHead = el('div', 'wy-pop-head');
    pfHead.appendChild(el('strong', 'wy-pop-title', 'Produit mis en avant'));
    var pfClose = el('button', 'icon-btn', '✕'); pfClose.type = 'button'; pfClose.setAttribute('aria-label', 'Fermer');
    pfHead.appendChild(pfClose);
    var pfInput = el('input'); pfInput.type = 'search'; pfInput.maxLength = 100; pfInput.placeholder = 'Nom du produit, référence (SKU, SKU enfant) ou EAN';
    pfInput.setAttribute('data-pf-search', '');
    var pfLabel = el('label', 'wy-field');
    pfLabel.appendChild(el('span', 'wy-field-label', 'Rechercher dans le catalogue'));
    pfLabel.appendChild(pfInput);
    var pfCur = el('p', 'small muted wy-pf-current');
    var pfMsg = el('p', 'wy-msg muted');
    pfMsg.setAttribute('role', 'status');
    var pfList = el('div', 'wy-pf-list');
    // Zoom photo : classe df-pf-zoom-130 / df-pf-zoom-160 sur le cadre de la photo (photos du flux avec beaucoup de marge blanche)
    var pfZoom = el('div', 'wy-pf-zoom');
    pfZoom.setAttribute('role', 'group');
    pfZoom.setAttribute('aria-label', 'Zoom photo');
    pfZoom.appendChild(el('span', 'wy-field-label', 'Zoom photo'));
    var PF_ZOOMS = ['100', '130', '160'];
    PF_ZOOMS.forEach(function (z) {
      var zb = el('button', 'btn btn-sm btn-light', z + ' %'); zb.type = 'button';
      zb.setAttribute('data-pf-zoom', z);
      zb.addEventListener('click', function () { pfSetZoom(z); });
      pfZoom.appendChild(zb);
    });
    pfZoom.appendChild(el('span', 'small muted', 'Agrandit la photo dans son cadre (bords rognés) : utile si le produit paraît petit au milieu d\'un fond blanc.'));
    [pfHead, pfLabel, pfZoom, pfCur, pfMsg, pfList].forEach(function (n) { pfPop.appendChild(n); });
    host.insertBefore(pfPop, area);
    var pfMoney;
    try { pfMoney = new Intl.NumberFormat('fr-FR', { style: 'currency', currency: 'EUR' }); } catch (e) { pfMoney = { format: function (n) { return Number(n).toFixed(2).replace('.', ',') + ' €'; } }; }
    function pfRef(block) {
      var s0 = block.querySelector('.df-pf-sku');
      return s0 ? s0.textContent.replace(/\s+/g, ' ').trim() : '';
    }
    function openPf(block, keepCaret) {
      if (!pfUrl) { return; }
      pop.hidden = true; popMode = ''; target = null;
      if (tplBtn && !tplBox.hidden) { toggleTpl(false); }
      pfBlock = block;
      var ref = pfRef(block);
      pfCur.textContent = ref && ref !== 'VOTRE-REF' ? 'Produit actuel : référence ' + ref + '.' : 'Aucun produit choisi pour le moment.';
      pfInput.value = '';
      pfList.textContent = '';
      pfMsg.textContent = 'Tapez au moins 2 caractères. Les produits hors stock sont montrés, mais la popin ne s\'affichera pas tant qu\'ils sont en rupture.';
      pfZoomShow();
      pfPop.hidden = false;
      // clic dans la référence : le curseur y reste (saisie à la main possible) ; ailleurs : recherche active
      if (!keepCaret) { pfInput.focus(); }
    }
    function pfZoomOf(block) {
      var m = block && block.querySelector('.df-pf-media');
      if (!m) { return ''; }
      return m.classList.contains('df-pf-zoom-160') ? '160' : (m.classList.contains('df-pf-zoom-130') ? '130' : '100');
    }
    function pfZoomShow() {
      var cur = pfZoomOf(pfBlock);
      pfZoom.hidden = !cur;
      pfZoom.querySelectorAll('[data-pf-zoom]').forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-pf-zoom') === cur ? 'true' : 'false'); });
    }
    function pfSetZoom(z) {
      if (!pfBlock) { return; }
      pfBlock.querySelectorAll('.df-pf-media').forEach(function (m) {
        m.classList.remove('df-pf-zoom-130', 'df-pf-zoom-160');
        if (z !== '100') { m.classList.add('df-pf-zoom-' + z); }
      });
      pfZoomShow();
      sync();
    }
    function closePf() { pfPop.hidden = true; pfBlock = null; clearTimeout(pfTimer); }
    function pfSearch() {
      var q = pfInput.value.trim();
      clearTimeout(pfTimer);
      if (q.length < 2) { pfList.textContent = ''; return; }
      pfTimer = setTimeout(function () {
        var seq = ++pfSeq;
        pfMsg.textContent = 'Recherche…';
        fetch(pfUrl + (pfUrl.indexOf('?') < 0 ? '?' : '&') + 'q=' + encodeURIComponent(q), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (seq !== pfSeq) { return; }
            pfList.textContent = '';
            var items = d.items || [];
            pfMsg.textContent = d.error || (items.length ? items.length + ' produit(s) : cliquez pour le choisir.' : 'Aucun produit trouvé pour « ' + q + ' ».');
            items.forEach(function (it) {
              var b = el('button', 'wy-pf-item'); b.type = 'button';
              b.setAttribute('data-pf-ref', it.ref);
              var th = el('span', 'wy-pf-thumb');
              if (/^https?:\/\//i.test(it.image)) { var im = el('img'); im.src = it.image; im.alt = ''; im.loading = 'lazy'; th.appendChild(im); }
              var tx = el('span', 'wy-pf-text');
              tx.appendChild(el('strong', '', it.name || it.sku));
              tx.appendChild(el('span', 'small muted', (it.brand ? it.brand + ' · ' : '') + 'Réf. ' + it.sku + (it.child ? ' › déclinaison ' + it.child : '')));
              var side = el('span', 'wy-pf-side');
              side.appendChild(el('strong', '', (it.has_price_range ? 'dès ' : '') + pfMoney.format(it.final_price)));
              side.appendChild(el('span', 'badge ' + (!it.available ? 'badge-ko' : (it.in_stock ? 'badge-ok' : 'badge-warn')), !it.available ? 'désactivé' : (it.in_stock ? 'en stock' : 'rupture')));
              [th, tx, side].forEach(function (n) { b.appendChild(n); });
              b.addEventListener('click', function () { pfApply(it); });
              pfList.appendChild(b);
            });
          })
          .catch(function () { if (seq === pfSeq) { pfMsg.textContent = 'Recherche impossible (connexion perdue ?). Réessayez.'; } });
      }, 250);
    }
    function pfSet(sel, text) {
      // champ vide pour ce produit (ex. pas de prix barré) : laissé vide ici, retiré sur le site
      pfBlock.querySelectorAll(sel).forEach(function (n) { n.textContent = text; });
    }
    function pfApply(it) {
      if (!pfBlock) { return; }
      var skuEl = pfBlock.querySelector('.df-pf-sku');
      if (!skuEl) {
        skuEl = el('p', 'df-pf-ref df-pf-sku');
        pfBlock.appendChild(skuEl);
      }
      skuEl.textContent = it.ref;
      pfSet('.df-pf-name', it.name || '');
      pfSet('.df-pf-brand', it.brand || '');
      pfSet('.df-pf-price', (it.has_price_range ? 'dès ' : '') + pfMoney.format(it.final_price));
      pfSet('.df-pf-old', it.price > it.final_price + 0.005 ? pfMoney.format(it.price) : '');
      pfSet('.df-pf-discount', it.on_sale && it.discount_percent > 0 ? '-' + it.discount_percent + '%' : '');
      pfSet('.df-pf-new', it.is_new ? 'Nouveau' : '');
      pfSet('.df-pf-stock', it.in_stock ? 'En stock' : 'Rupture');
      pfSet('.df-pf-rating', it.rating > 0 ? '★ ' + (Math.round(it.rating * 10) / 10).toLocaleString('fr-FR') + ' / 5' + (it.reviews_count > 0 ? ' (' + it.reviews_count + ')' : '') : '');
      if (/^https?:\/\//i.test(it.image)) {
        pfBlock.querySelectorAll('img.df-pf-img').forEach(function (n) { n.setAttribute('src', it.image); n.setAttribute('alt', it.name || ''); });
      }
      if (/^https?:\/\//i.test(it.url)) {
        pfBlock.querySelectorAll('a.df-pf-link').forEach(function (n) { n.setAttribute('href', it.url); });
      }
      sync();
      var name = it.name || it.sku;
      closePf();
      hint('Produit choisi : « ' + name + ' » (réf. ' + it.ref + '). Sur le site, photo, nom, prix et stock sont repris du flux à chaque affichage'
        + (it.in_stock && it.available ? '.' : ' — attention : produit ' + (it.available ? 'en rupture' : 'désactivé') + ', la popin ne s\'affichera pas pour le moment.'));
      area.focus();
    }
    pfInput.addEventListener('input', pfSearch);
    pfInput.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter') { ev.preventDefault(); var first = pfList.querySelector('.wy-pf-item'); if (first) { first.click(); } }
    });
    pfClose.addEventListener('click', function () { closePf(); area.focus(); });
    pfPop.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { ev.preventDefault(); closePf(); area.focus(); } });

    // un lien cliqué dans l'éditeur ne quitte pas la page ; clic sur une image, le fond du modèle, un bouton de code ou un bouton-lien :
    // panneau pour le modifier
    area.addEventListener('click', function (ev) {
      var t0 = ev.target;
      if (!t0.closest) { return; }
      var codeBtn = t0.closest('button[data-df-code]');
      if (codeBtn) { ev.preventDefault(); openPop('code', codeBtn); return; }
      // gabarit « Produit » : clic sur la photo, la référence ou un champ repris du flux → choix du produit
      var pfHit = pfUrl && t0.closest('.df-pf') && !t0.closest('a.df-btn')
        ? t0.closest('.df-pf-sku, .df-pf-media, img.df-pf-img, .df-pf-name, .df-pf-brand, .df-pf-prices, .df-pf-price, .df-pf-old, .df-pf-meta') : null;
      if (pfHit) {
        var onRef = !!t0.closest('.df-pf-sku');
        if (!onRef) { ev.preventDefault(); }
        if (!onRef || pfPop.hidden || pfBlock !== t0.closest('.df-pf')) { openPf(t0.closest('.df-pf'), onRef); }
        return;
      }
      var btnLink = t0.closest('a.df-btn');
      if (btnLink) { ev.preventDefault(); openPop('button', btnLink); return; }
      if (t0.closest('a')) { ev.preventDefault(); }
      var media = t0.closest('.df-pp2-media');
      if (media && (t0 === media || t0.tagName === 'IMG' || t0.classList.contains('df-pp2-over'))) {
        if (dragged) { dragged = false; return; } // fin d'un déplacement à la souris : pas de panneau
        mediaPick = t0.tagName === 'IMG' ? t0 : null;
        selectImg(mediaPick);
        openPop('media', media);
        setTimeout(placeFrame, 0);
        return;
      }
      selectImg(null);
      if (t0.tagName === 'IMG') { openPop('image', t0); }
    });

    // ------------------------------------------------ Image de gauche du modèle : déplacement et taille à la souris (ou au doigt)
    /*
     * Clic sur l'image : cadre de sélection avec 4 poignées (hors du contenu enregistré). Glisser l'image (ou la poignée ✥) la déplace,
     * tirer un coin la redimensionne en gardant ses proportions. La colonne passe alors en placement « libre » : classe df-pp2-free,
     * position et largeur en % de la colonne (style left / top / width de l'image), recalculées sur le site à la même taille de popin.
     */
    var selImg = null;
    var dragged = false;
    var frameBox = el('div', 'wy-img-frame');
    frameBox.hidden = true;
    var moveGrip = el('span', 'wy-img-move', '✥');
    moveGrip.title = 'Déplacer l\'image';
    frameBox.appendChild(moveGrip);
    ['nw', 'ne', 'sw', 'se'].forEach(function (c) {
      var h = el('span', 'wy-img-h wy-img-h-' + c);
      h.setAttribute('data-h', c);
      h.title = 'Redimensionner (proportions gardées)';
      frameBox.appendChild(h);
    });
    var delBtn = el('button', 'wy-img-del');
    delBtn.type = 'button';
    delBtn.title = 'Supprimer cette image';
    delBtn.setAttribute('aria-label', 'Supprimer cette image');
    frameBox.appendChild(delBtn);
    host.appendChild(frameBox);
    function selectImg(img) { selImg = forPopin && img && img.closest('.df-pp2-media') ? img : null; placeFrame(); }
    function placeFrame() {
      if (!selImg || !area.contains(selImg) || host.hidden) { frameBox.hidden = true; if (selImg && !area.contains(selImg)) { selImg = null; } return; }
      var h = host.getBoundingClientRect();
      var m = selImg.closest('.df-pp2-media').getBoundingClientRect();
      var r = selImg.getBoundingClientRect();
      // partie visible seulement (la colonne coupe ce qui dépasse)
      var l = Math.max(r.left, m.left), t = Math.max(r.top, m.top), rr = Math.min(r.right, m.right), b = Math.min(r.bottom, m.bottom);
      frameBox.hidden = rr <= l || b <= t;
      frameBox.style.left = (l - h.left) + 'px';
      frameBox.style.top = (t - h.top) + 'px';
      frameBox.style.width = (rr - l) + 'px';
      frameBox.style.height = (b - t) + 'px';
    }
    // rectangle réellement occupé par l'image dans la colonne (px), quel que soit le cadrage actuel
    function imgRect(img, m) {
      var mr = m.getBoundingClientRect();
      var r = img.getBoundingClientRect();
      var nw = img.naturalWidth || r.width, nh = img.naturalHeight || r.height;
      if (!m.classList.contains('df-pp2-fit') && !m.classList.contains('df-pp2-free') && nw && nh) {
        // « remplir » (image recadrée) : passée en image entière, visible en totalité et centrée, pour que ses 4 coins soient à portée
        var sc = Math.min(mr.width / nw, mr.height / nh) * 0.9;
        return { l: (mr.width - nw * sc) / 2, t: (mr.height - nh * sc) / 2, w: nw * sc, mr: mr };
      }
      return { l: r.left - mr.left, t: r.top - mr.top, w: r.width, mr: mr };
    }
    function setFree(img, l, t, w, mr) {
      img.style.left = (l / mr.width * 100).toFixed(2) + '%';
      img.style.top = (t / mr.height * 100).toFixed(2) + '%';
      img.style.width = (w / mr.width * 100).toFixed(2) + '%';
    }
    function freeFrom(img, m, rect) {
      var mr = m.getBoundingClientRect();
      if (rect) { setFree(img, rect.l, rect.t, rect.w, mr); return; }
      var w = mr.width * 0.7, ratio = img.naturalWidth ? img.naturalHeight / img.naturalWidth : 1;
      setFree(img, (mr.width - w) / 2, Math.max(8, (mr.height - w * ratio) / 3), w, mr);
    }
    function makeFree(img) {
      var m = img.closest('.df-pp2-media');
      if (m.classList.contains('df-pp2-free') && img.style.width) { return; }
      var rect = imgRect(img, m);
      m.className = m.className.replace(/\s*\bdf-pp2-(fit|free|s100|s70|s50|p-[lcr][tmb])\b/g, '') + ' df-pp2-free';
      freeFrom(img, m, rect);
    }
    var gesture = null;
    function startGesture(ev, kind) {
      if (!selImg || (ev.button !== undefined && ev.button !== 0)) { return; }
      ev.preventDefault();
      ev.stopPropagation();
      var m = selImg.closest('.df-pp2-media');
      var rect = imgRect(selImg, m);
      var ratio = selImg.naturalWidth ? selImg.naturalHeight / selImg.naturalWidth : selImg.getBoundingClientRect().height / Math.max(1, selImg.getBoundingClientRect().width);
      gesture = { kind: kind, x: ev.clientX, y: ev.clientY, l: rect.l, t: rect.t, w: rect.w, ratio: ratio, img: selImg, moved: false };
      try { ev.target.setPointerCapture(ev.pointerId); } catch (e) { /* ignoré */ }
    }
    function moveGesture(ev) {
      if (!gesture) { return; }
      var dx = ev.clientX - gesture.x, dy = ev.clientY - gesture.y;
      if (!gesture.moved && Math.abs(dx) + Math.abs(dy) < 4) { return; }
      if (!gesture.moved) { gesture.moved = true; makeFree(gesture.img); }
      var mr = gesture.img.closest('.df-pp2-media').getBoundingClientRect();
      var l = gesture.l, t = gesture.t, w = gesture.w, k = gesture.kind;
      if (k === 'move') { l += dx; t += dy; }
      else {
        // coin tiré : nouvelle largeur d'après le déplacement horizontal, hauteur proportionnelle ; le coin opposé reste fixe
        w = Math.max(24, gesture.w + (k === 'se' || k === 'ne' ? dx : -dx));
        var hOld = gesture.w * gesture.ratio, hNew = w * gesture.ratio;
        if (k === 'sw' || k === 'nw') { l = gesture.l + gesture.w - w; }
        if (k === 'ne' || k === 'nw') { t = gesture.t + hOld - hNew; }
      }
      setFree(gesture.img, l, t, w, mr);
      placeFrame();
    }
    function endGesture() {
      if (!gesture) { return; }
      if (gesture.moved) { dragged = true; setTimeout(function () { dragged = false; }, 0); sync(); if (popMode === 'media' && target) { showMedia(); } }
      gesture = null;
    }
    if (forPopin) {
      area.addEventListener('pointerdown', function (ev) {
        var img = ev.target.tagName === 'IMG' && ev.target.closest('.df-pp2-media') ? ev.target : null;
        if (!img) { return; }
        selectImg(img);
        startGesture(ev, 'move');
      });
      // l'image ne se déplace pas dans le texte (glisser-déposer du navigateur)
      area.addEventListener('dragstart', function (ev) { if (ev.target.closest && ev.target.closest('.df-pp2-media')) { ev.preventDefault(); } });
      moveGrip.addEventListener('pointerdown', function (ev) { startGesture(ev, 'move'); });
      delBtn.addEventListener('pointerdown', function (ev) { ev.stopPropagation(); });
      delBtn.addEventListener('click', function (ev) {
        ev.preventDefault();
        if (!selImg) { return; }
        var gone = selImg;
        if (popMode === 'media' && mediaEdit === gone) { pop.hidden = true; popMode = ''; target = null; mediaEdit = null; }
        gone.remove();
        selectImg(null);
        sync();
      });
      frameBox.querySelectorAll('[data-h]').forEach(function (h) { h.addEventListener('pointerdown', function (ev) { startGesture(ev, h.getAttribute('data-h')); }); });
      [area, moveGrip, frameBox].forEach(function (n) { n.addEventListener('pointermove', moveGesture); n.addEventListener('pointerup', endGesture); n.addEventListener('pointercancel', endGesture); });
      document.addEventListener('pointerup', endGesture);
      area.addEventListener('scroll', placeFrame);
      window.addEventListener('resize', placeFrame);
      area.addEventListener('input', function () { setTimeout(placeFrame, 0); });
      document.addEventListener('click', function (ev) { if (selImg && !host.contains(ev.target)) { selectImg(null); } });
      try { document.execCommand('enableObjectResizing', false, false); } catch (e) { /* navigateur sans cette commande */ }
    }

    var tabs = form.querySelectorAll('[data-wy-tab]');
    function showTab(name) {
      tabs.forEach(function (t) { t.setAttribute('aria-selected', t.getAttribute('data-wy-tab') === name ? 'true' : 'false'); });
      form.querySelectorAll('[data-wy-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-wy-panel') !== name; });
      if (name === 'visual') { load(); }
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { showTab(t.getAttribute('data-wy-tab')); }); });
    showTab('visual');
    return {
      // largeur de l'aperçu (popins : largeur maximale choisie)
      setWidth: function (px) { area.style.maxWidth = px > 0 ? px + 'px' : ''; },
      // hauteur minimale de la popin (0 : celle de l'éditeur par défaut)
      setMinHeight: function (px) { area.style.minHeight = px > 0 ? px + 'px' : ''; },
      reload: load
    };
  };

  // ---------------------------------------------------------------- Pages concernées et pages exclues (popins, carrousels)
  window.DFPages = function (form, data, urlOps) {
    function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text !== undefined) { n.textContent = text; } return n; }
    var custom = form.querySelector('[data-pages-custom]');
    var radios = form.querySelectorAll('input[name=pp_pages]');
    function mode() { var r = form.querySelector('input[name=pp_pages]:checked'); return r ? r.value : 'all'; }
    function syncPages() { custom.hidden = mode() !== 'custom'; }
    form.querySelector('input[name=pp_pages][value=' + (data.pages === 'custom' ? 'custom' : 'all') + ']').checked = true;
    radios.forEach(function (r) { r.addEventListener('change', syncPages); });
    syncPages();
    var home = form.querySelector('[data-f="home"]');
    if (home) { home.checked = !!data.home; }
    function addUrl(box, u, keepOne) {
      u = u || { match: 'contains', text: '' };
      var excl = box.getAttribute('data-urls') === 'exclude_urls';
      var row = el('div', 'pr-url');
      var op = el('select', 'pr-url-op');
      op.setAttribute('aria-label', 'Comparaison de l\'adresse');
      Object.keys(urlOps).forEach(function (k) { var o = el('option', '', urlOps[k]); o.value = k; op.appendChild(o); });
      op.value = urlOps[u.match] ? u.match : 'contains';
      var txt = el('input', 'pr-url-text');
      txt.type = 'text';
      txt.maxLength = 300;
      txt.placeholder = excl ? '/checkout' : '/nautisme/';
      txt.value = u.text || '';
      txt.setAttribute('aria-label', excl ? 'Adresse de la page exclue' : 'Adresse de la page');
      var rm = el('button', 'icon-btn', '✕');
      rm.type = 'button';
      rm.setAttribute('aria-label', 'Retirer cette adresse');
      rm.addEventListener('click', function () { row.remove(); if (keepOne && !box.children.length) { addUrl(box, null, keepOne); } });
      row.appendChild(op);
      row.appendChild(txt);
      row.appendChild(rm);
      box.appendChild(row);
      return txt;
    }
    var boxes = {};
    form.querySelectorAll('[data-urls]').forEach(function (box) {
      var key = box.getAttribute('data-urls');
      var keepOne = key === 'urls'; // pages choisies : toujours une ligne à remplir ; pages exclues : liste vide possible
      boxes[key] = box;
      var list = data[key] && data[key].length ? data[key] : (keepOne ? [null] : []);
      list.forEach(function (u) { addUrl(box, u, keepOne); });
      form.querySelector('[data-add-url="' + key + '"]').addEventListener('click', function () { addUrl(box, null, keepOne).focus(); });
    });
    // Provenance du visiteur (ciblage) : canaux cochés et conditions UTM
    var segBox = form.querySelector('[data-segments]');
    var segRows = segBox ? segBox.querySelector('[data-seg-utm]') : null;
    function addSegRow(u) {
      u = u || { field: 's', op: 'contains', text: '' };
      var fields = JSON.parse(segBox.getAttribute('data-utm-fields') || '{}');
      var ops = JSON.parse(segBox.getAttribute('data-utm-ops') || '{}');
      var row = el('div', 'pr-url pp-seg-row');
      var f = el('select', 'pp-seg-field');
      f.setAttribute('aria-label', 'Paramètre UTM');
      Object.keys(fields).forEach(function (k) { var o = el('option', '', fields[k]); o.value = k; f.appendChild(o); });
      f.value = fields[u.field] ? u.field : 's';
      var op = el('select', 'pp-seg-op');
      op.setAttribute('aria-label', 'Comparaison');
      Object.keys(ops).forEach(function (k) { var o = el('option', '', ops[k]); o.value = k; op.appendChild(o); });
      op.value = ops[u.op] ? u.op : 'contains';
      var txt = el('input', 'pr-url-text pp-seg-text');
      txt.type = 'text';
      txt.maxLength = 100;
      txt.placeholder = 'ex. newsletter, facebook, soldes-hiver';
      txt.value = u.text || '';
      txt.setAttribute('aria-label', 'Valeur');
      var rm = el('button', 'icon-btn', '✕');
      rm.type = 'button';
      rm.setAttribute('aria-label', 'Retirer cette condition');
      rm.addEventListener('click', function () { row.remove(); });
      [f, op, txt, rm].forEach(function (n) { row.appendChild(n); });
      segRows.appendChild(row);
      return txt;
    }
    if (segBox) {
      var seg = data.segments || {};
      segBox.querySelectorAll('[data-seg-channel]').forEach(function (cb) { cb.checked = (seg.channels || []).indexOf(cb.value) !== -1; });
      (seg.utm || []).forEach(function (u) { addSegRow(u); });
      segBox.querySelector('[data-seg-add]').addEventListener('click', function () { addSegRow().focus(); });
    }
    return {
      segments: function () {
        if (!segBox) { return { channels: [], utm: [] }; }
        var channels = Array.prototype.filter.call(segBox.querySelectorAll('[data-seg-channel]'), function (cb) { return cb.checked; }).map(function (cb) { return cb.value; });
        var utm = [];
        segRows.querySelectorAll('.pp-seg-row').forEach(function (r) {
          var text = r.querySelector('.pp-seg-text').value.trim();
          if (text) { utm.push({ field: r.querySelector('.pp-seg-field').value, op: r.querySelector('.pp-seg-op').value, text: text }); }
        });
        return { channels: channels, utm: utm };
      },
      mode: mode,
      urls: function (key) {
        var out = [];
        boxes[key].querySelectorAll('.pr-url').forEach(function (r) {
          var text = r.querySelector('.pr-url-text').value.trim();
          if (text) { out.push({ match: r.querySelector('.pr-url-op').value, text: text }); }
        });
        return out;
      }
    };
  };
})();
