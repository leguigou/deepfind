/*
 * Recommandations › Libellés produits.
 * Liste : une carte par emplacement ; priorité par glisser-déposer à l'intérieur d'une carte (enregistrée au lâcher).
 * Fiche d'un libellé : conditions (conditions.js), emplacement sur la grille 3 × 3,
 * style CSS (modèles, réglages rapides, saisie libre) et aperçu en direct sur des produits du catalogue.
 * Aucune donnée insérée en HTML brut (textContent uniquement) ; le CSS saisi est appliqué comme texte d'une feuille de style.
 */
(function () {
  'use strict';
  var POS = { tl: 'En haut à gauche', tc: 'En haut au centre', tr: 'En haut à droite', ml: 'Au milieu à gauche', mc: 'Au centre',
    mr: 'Au milieu à droite', bl: 'En bas à gauche', bc: 'En bas au centre', br: 'En bas à droite' };

  document.addEventListener('DOMContentLoaded', function () {
    // ---------------------------------------------------------------- Liste : priorité par emplacement
    var orderForm = document.querySelector('[data-lb-order]');
    document.querySelectorAll('[data-lb-list]').forEach(function (list) {
      var dragged = null;
      var before = '';
      var ids = function () { return Array.prototype.map.call(list.querySelectorAll('[data-row]'), function (r) { return r.getAttribute('data-id'); }).join(','); };
      list.querySelectorAll('[data-row]').forEach(function (tr) {
        tr.addEventListener('dragstart', function (ev) {
          if (ev.target.closest && ev.target.closest('input, select, button, a')) { ev.preventDefault(); return; }
          dragged = tr;
          before = ids();
          tr.classList.add('ly-dragging');
          ev.dataTransfer.effectAllowed = 'move';
          try { ev.dataTransfer.setData('text/plain', ''); } catch (e) { /* Firefox exige une donnée */ }
        });
        tr.addEventListener('dragover', function (ev) {
          if (!dragged || dragged === tr) { return; } // une ligne ne change pas d'emplacement ici (fiche du libellé)
          ev.preventDefault();
          var r = tr.getBoundingClientRect();
          list.insertBefore(dragged, ev.clientY > r.top + r.height / 2 ? tr.nextSibling : tr);
        });
        tr.addEventListener('dragend', function () {
          tr.classList.remove('ly-dragging');
          dragged = null;
          list.querySelectorAll('[data-rank]').forEach(function (td, i) { td.textContent = String(i + 1); });
          if (orderForm && ids() !== before) {
            orderForm.querySelector('input[name=ids]').value = ids();
            orderForm.submit();
          }
        });
      });
    });

    var form = document.querySelector('[data-label-form]');
    if (!form) { return; }
    var label = JSON.parse(form.getAttribute('data-label') || '{}');
    var samples = JSON.parse(form.getAttribute('data-samples') || '[]');
    var others = JSON.parse(form.getAttribute('data-others') || '[]');
    var maxes = JSON.parse(form.getAttribute('data-maxes') || '{}');
    var f = function (name) { return form.querySelector('[data-f="' + name + '"]'); };
    var q = function (sel) { return form.querySelector(sel); };
    var live = document.querySelector('style[data-lb-live]');
    var condsBox = q('[data-conds]');

    // ---------------------------------------------------------------- Conditions
    var lib = window.DFConditions({ fields: JSON.parse(form.getAttribute('data-fields') || '[]'), valuesUrl: form.getAttribute('data-values-url'), root: form, textOps: true });
    var el = lib.el;
    function addCondition(c) {
      var row = lib.conditionRow(c || {});
      condsBox.appendChild(row);
      if (!c || !c.field) { row.focusField(); }
    }
    q('[data-add-cond]').addEventListener('click', function () { addCondition(); });
    form.addEventListener('click', function (ev) {
      if (ev.target.isConnected && !ev.target.closest('.ms')) { form.querySelectorAll('.ms-panel').forEach(function (p) { p.hidden = true; }); }
    });

    // ---------------------------------------------------------------- Valeurs de départ
    f('active').checked = label.active !== false;
    // durée : en continu / période (calendrier commun, editor-tools.js)
    var editor = window.DFEditor(form, { starts_at: label.starts_at, ends_at: label.ends_at });
    var stateText = q('[data-lb-state]');
    function showState() {
      var on = f('active').checked;
      stateText.textContent = on ? 'Actif' : 'Inactif';
      q('[data-lb-status]').classList.toggle('is-on', on);
    }
    f('active').addEventListener('change', showState);
    showState();
    f('text').value = label.text || '';
    f('name').value = label.name || '';
    f('css').value = label.css || '';
    q('input[name=lb_match][value=' + (label.match_all === false ? 'any' : 'all') + ']').checked = true;
    var posInput = q('input[name=lb_position][value="' + (POS[label.position] ? label.position : 'tl') + '"]');
    posInput.checked = true;
    (label.conditions || []).forEach(addCondition);
    if (!label.conditions || !label.conditions.length) { addCondition(); }

    // ---------------------------------------------------------------- Style : modèles et réglages rapides
    // une déclaration « propriété: valeur; » remplacée (ou ajoutée) dans le texte saisi
    function getDecl(prop) {
      var m = new RegExp('(^|[;\\n])\\s*' + prop + '\\s*:\\s*([^;\\n]*)', 'i').exec(f('css').value);
      return m ? m[2].trim() : '';
    }
    function setDecl(prop, value) {
      var css = f('css').value;
      var re = new RegExp('(^|[;\\n])(\\s*)' + prop + '\\s*:[^;\\n]*;?', 'i');
      if (re.test(css)) {
        css = css.replace(re, function (all, sep, sp) { return sep + sp + prop + ': ' + value + ';'; });
      } else {
        css = css.replace(/\s*$/, '');
        css += (css && !/;$/.test(css) ? ';' : '') + (css ? '\n' : '') + prop + ': ' + value + ';';
      }
      f('css').value = css;
      render();
    }
    // couleur CSS → #rrggbb pour <input type=color> (couleurs nommées et rgb() lues par le navigateur)
    function toHex(v) {
      if (!v) { return ''; }
      if (/^#[0-9a-f]{6}$/i.test(v)) { return v.toLowerCase(); }
      if (/^#[0-9a-f]{3}$/i.test(v)) { return ('#' + v[1] + v[1] + v[2] + v[2] + v[3] + v[3]).toLowerCase(); }
      var probe = document.createElement('span');
      probe.style.color = v;
      if (!probe.style.color) { return ''; }
      document.body.appendChild(probe);
      var m = /rgba?\((\d+),\s*(\d+),\s*(\d+)/.exec(getComputedStyle(probe).color);
      probe.remove();
      return m ? '#' + [m[1], m[2], m[3]].map(function (n) { return ('0' + parseInt(n, 10).toString(16)).slice(-2); }).join('') : '';
    }
    function syncQuick() {
      form.querySelectorAll('[data-quick]').forEach(function (inp) {
        var prop = inp.getAttribute('data-quick');
        var v = getDecl(prop) || (prop === 'background' ? getDecl('background-color') : '');
        if (inp.type === 'color') {
          var hex = toHex(v);
          if (hex) { inp.value = hex; }
        } else {
          var opt = Array.prototype.find.call(inp.options, function (o) { return o.value === v; });
          inp.value = opt ? v : '';
        }
      });
    }
    form.querySelectorAll('[data-quick]').forEach(function (inp) {
      inp.addEventListener('input', function () {
        if (!inp.value) { return; }
        var prop = inp.getAttribute('data-quick');
        if (prop === 'background' && getDecl('background-color') && !getDecl('background')) { prop = 'background-color'; }
        setDecl(prop, inp.value);
      });
    });
    form.querySelectorAll('[data-preset]').forEach(function (b) {
      b.addEventListener('click', function () {
        f('css').value = b.getAttribute('data-preset');
        syncQuick();
        render();
      });
    });

    // ---------------------------------------------------------------- Aperçu en direct
    var media = q('[data-pv-media]');
    var img = q('[data-pv-img]');
    var info = q('[data-pv-info]');
    var showOthers = q('[data-pv-others]');
    var current = 0;
    var matched = parseInt(form.getAttribute('data-matched') || '0', 10) || 0;
    var hasConds = !!(label.conditions && label.conditions.length);
    var matchedBox = q('[data-pv-matched]');
    function showMatched() {
      if (!matchedBox) { return; }
      matchedBox.textContent = !hasConds ? 'Ajoutez des conditions : les produits concernés apparaîtront ici en premier.'
        : matched === 0 ? 'Aucun produit (parmi les 1000 plus vendus) ne remplit les conditions.'
        : matched + (matched >= 1000 ? '+' : '') + ' produit(s) concerné(s) parmi les 1000 plus vendus : affichés en premier.';
      matchedBox.classList.toggle('lb-matched-none', hasConds && matched === 0);
    }
    // même nettoyage que le serveur pour l'essentiel : déclarations seulement
    function cleanCss(css) {
      return String(css || '').replace(/\/\*[\s\S]*?\*\//g, '').replace(/[{}<>@\\]/g, '');
    }
    // mêmes variables que le serveur (Labels::render) ; valeur absente pour ce produit : « [code vide] » (sur le site : libellé non affiché)
    var lastMissing = [];
    function labelText(text, p, track) {
      return text.replace(/\{([a-z0-9_]+)(?:\|([a-z]+))?\}/gi, function (all, code, cs) {
        code = code.toLowerCase();
        var v = '';
        if (code === 'remise') { v = p && p.discount > 0 ? String(p.discount) : (p ? '' : '20'); }
        else if (code === 'marque') { v = p ? p.brand || '' : 'Marque'; }
        else if (code === 'nom') { v = p ? p.name || '' : 'Produit'; }
        else {
          var a = p && p.attr ? p.attr[code] : null;
          v = (Array.isArray(a) ? a : (a == null ? [] : [a])).map(function (x) { return String(x).trim(); }).filter(Boolean).join(', ');
        }
        v = String(v).trim();
        if (!v) { if (track) { lastMissing.push(code); } return '[' + code + ' vide]'; }
        cs = (cs || '').toLowerCase();
        if (cs === 'majuscules' || cs === 'maj') { return v.toUpperCase(); }
        if (cs === 'minuscules' || cs === 'min') { return v.toLowerCase(); }
        if (cs === 'capitale' || cs === 'cap') { return v.charAt(0).toUpperCase() + v.slice(1); }
        return v;
      });
    }
    function showProduct() {
      var p = samples[current];
      img.hidden = !p;
      if (p) {
        img.src = p.image;
        q('[data-pv-brand]').textContent = p.brand;
        q('[data-pv-name]').textContent = p.name;
        q('[data-pv-price]').textContent = p.price ? p.price.toFixed(2).replace('.', ',') + ' €' : '';
        info.textContent = 'Produit ' + (current + 1) + ' / ' + samples.length + (hasConds ? (p.match ? ' · porte ce libellé' : ' · ne remplit pas les conditions') : '');
      } else {
        info.textContent = 'Aucun produit avec image dans le catalogue : aperçu sur une image vide.';
      }
      media.classList.toggle('df-noimg', !p);
      q('[data-pv-prev]').disabled = samples.length < 2;
      q('[data-pv-next]').disabled = samples.length < 2;
      render();
    }
    q('[data-pv-prev]').addEventListener('click', function () { current = (current - 1 + samples.length) % samples.length; showProduct(); });
    q('[data-pv-next]').addEventListener('click', function () { current = (current + 1) % samples.length; showProduct(); });
    if (showOthers) { showOthers.addEventListener('change', render); }

    function render() {
      live.textContent = '.lb-preview .df-lbl.df-lbl-live{' + cleanCss(f('css').value) + '}';
      var pos = (q('input[name=lb_position]:checked') || posInput).value;
      q('[data-pos-label]').textContent = POS[pos];
      media.querySelectorAll('.df-lbls').forEach(function (n) { n.remove(); });
      // ce libellé à sa place dans l'ordre de priorité (nouveau : en dernier), puis la limite par produit
      var list = [];
      if (showOthers && showOthers.checked) {
        others.forEach(function (o) { list.push({ id: o.id, text: o.text, pos: o.pos, priority: o.priority }); });
      }
      list.push({ id: 'live', text: f('text').value.trim() || 'Libellé', pos: pos, priority: label.id ? label.priority : 1e9 });
      list.sort(function (a, b) { return a.priority - b.priority; });
      // limite de chaque emplacement (avec les autres libellés seulement)
      var used = {};
      var shown = list.filter(function (l) {
        if (!(showOthers && showOthers.checked)) { return true; }
        used[l.pos] = (used[l.pos] || 0) + 1;
        return used[l.pos] <= (maxes[l.pos] || 2);
      });
      var slots = {};
      lastMissing = [];
      shown.forEach(function (l) {
        if (!slots[l.pos]) {
          slots[l.pos] = el('div', 'df-lbls df-lbls-' + l.pos);
          media.appendChild(slots[l.pos]);
        }
        slots[l.pos].appendChild(el('span', 'df-lbl df-lbl-' + l.id + (l.id === 'live' ? ' lb-live' : ''), labelText(l.text, samples[current], l.id === 'live')));
      });
      if (!shown.some(function (l) { return l.id === 'live'; })) {
        info.textContent = 'Ce libellé n\'est pas affiché ici : ' + (maxes[pos] || 2) + ' libellé(s) plus prioritaire(s) occupent déjà « ' + POS[pos].toLowerCase() + ' ».';
      } else if (samples[current]) {
        var p = samples[current];
        info.textContent = 'Produit ' + (current + 1) + ' / ' + samples.length + (hasConds ? (p.match ? ' · porte ce libellé' : ' · ne remplit pas les conditions') : '')
          + (lastMissing.length ? ' · ' + lastMissing.map(function (c) { return '{' + c + '}'; }).join(', ') + ' vide pour ce produit : libellé non affiché sur le site' : '');
      }
    }
    f('css').addEventListener('input', function () { render(); syncQuick(); });
    f('text').addEventListener('input', render);
    // bouton « Insérer la variable » : {code} ou {code|casse} à l'endroit du curseur
    var varBtn = q('[data-var-insert]');
    if (varBtn) {
      varBtn.addEventListener('click', function () {
        var inp = f('text');
        var cs = q('[data-var-case]').value;
        var token = '{' + q('[data-var-code]').value + (cs ? '|' + cs : '') + '}';
        var start = inp.selectionStart == null ? inp.value.length : inp.selectionStart;
        var end = inp.selectionEnd == null ? start : inp.selectionEnd;
        var v = inp.value.slice(0, start) + token + inp.value.slice(end);
        if (v.length > 60) { inp.setCustomValidity('60 caractères au plus.'); inp.reportValidity(); setTimeout(function () { inp.setCustomValidity(''); }, 2000); return; }
        inp.value = v;
        inp.focus();
        inp.setSelectionRange(start + token.length, start + token.length);
        render();
      });
    }
    form.querySelectorAll('input[name=lb_position]').forEach(function (r) { r.addEventListener('change', render); });

    syncQuick();
    showProduct();
    showMatched();

    // ---------------------------------------------------------------- Aperçu selon les conditions en cours de saisie (sans enregistrer)
    var samplesTimer = null;
    var samplesSeq = 0;
    function currentConds() {
      var conds = [];
      condsBox.querySelectorAll('.br-cond').forEach(function (r) { var c = r.getCondition && r.getCondition(); if (c) { conds.push(c); } });
      return conds;
    }
    function refreshSamples() {
      clearTimeout(samplesTimer);
      samplesTimer = setTimeout(function () {
        var seq = ++samplesSeq;
        var body = new FormData();
        body.append('_csrf', (q('input[name=_csrf]') || {}).value || '');
        body.append('payload', JSON.stringify({ text: f('text').value, match: (q('input[name=lb_match]:checked') || {}).value || 'all', conditions: currentConds() }));
        matchedBox.textContent = 'Recherche des produits concernés…';
        fetch(form.getAttribute('data-samples-url'), { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (seq !== samplesSeq || !d || !Array.isArray(d.samples)) { return; }
            samples = d.samples;
            matched = d.matched || 0;
            hasConds = (d.conditions || 0) > 0;
            current = 0;
            showProduct();
            showMatched();
          })
          .catch(function () { if (seq === samplesSeq) { showMatched(); } });
      }, 500);
    }
    // phase de capture : les listes à cocher arrêtent la propagation des clics ; on ne relance que si les conditions ont changé
    var lastSig = JSON.stringify(currentConds());
    function maybeRefresh() {
      setTimeout(function () {
        var sig = JSON.stringify(currentConds());
        if (sig !== lastSig) { lastSig = sig; refreshSamples(); }
      }, 0);
    }
    ['change', 'input', 'click', 'keyup'].forEach(function (t) { condsBox.addEventListener(t, maybeRefresh, true); });
    q('[data-add-cond]').addEventListener('click', maybeRefresh);
    form.querySelectorAll('input[name=lb_match]').forEach(function (r) { r.addEventListener('change', refreshSamples); });
    f('text').addEventListener('input', function () { if (/\{[a-z0-9_]+/i.test(f('text').value)) { refreshSamples(); } });
    if (varBtn) { varBtn.addEventListener('click', refreshSamples); }

    // ---------------------------------------------------------------- Enregistrement
    form.addEventListener('submit', function (ev) {
      var conds = [];
      condsBox.querySelectorAll('.br-cond').forEach(function (r) { var c = r.getCondition && r.getCondition(); if (c) { conds.push(c); } });
      if (!conds.length) { ev.preventDefault(); window.DeepFindUI.alert('Ajoutez au moins une condition : elle décide quels produits portent ce libellé.'); return; }
      var period = editor.period();
      if (period.on && (!period.start || !period.end)) { ev.preventDefault(); window.DeepFindUI.alert('Choisissez la date de début et la date de fin de la période.'); return; }
      form.querySelector('input[name=payload]').value = JSON.stringify({
        id: label.id || 0, active: f('active').checked, name: f('name').value, text: f('text').value, css: f('css').value,
        position: (q('input[name=lb_position]:checked') || posInput).value,
        duration: period.on ? 'period' : 'always', starts_at: period.start, ends_at: period.end,
        match: q('input[name=lb_match]:checked').value, conditions: conds
      });
    });
  });
})();
