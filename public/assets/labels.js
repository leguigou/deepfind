/*
 * Recommandations › Libellés produits, fiche d'un libellé : conditions (conditions.js), emplacement sur la grille 3 × 3,
 * style CSS (modèles, réglages rapides, saisie libre) et aperçu en direct sur des produits du catalogue.
 * Aucune donnée insérée en HTML brut (textContent uniquement) ; le CSS saisi est appliqué comme texte d'une feuille de style.
 */
(function () {
  'use strict';
  var POS = { tl: 'En haut à gauche', tc: 'En haut au centre', tr: 'En haut à droite', ml: 'Au milieu à gauche', mc: 'Au centre',
    mr: 'Au milieu à droite', bl: 'En bas à gauche', bc: 'En bas au centre', br: 'En bas à droite' };

  document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('[data-label-form]');
    if (!form) { return; }
    var label = JSON.parse(form.getAttribute('data-label') || '{}');
    var samples = JSON.parse(form.getAttribute('data-samples') || '[]');
    var others = JSON.parse(form.getAttribute('data-others') || '[]');
    var max = parseInt(form.getAttribute('data-max'), 10) || 2;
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
    // même nettoyage que le serveur pour l'essentiel : déclarations seulement
    function cleanCss(css) {
      return String(css || '').replace(/\/\*[\s\S]*?\*\//g, '').replace(/[{}<>@\\]/g, '');
    }
    function labelText(text, p) {
      if (text.indexOf('{remise}') === -1) { return text; }
      var d = p && p.discount > 0 ? p.discount : 20;
      return text.split('{remise}').join(String(d));
    }
    function showProduct() {
      var p = samples[current];
      img.hidden = !p;
      if (p) {
        img.src = p.image;
        q('[data-pv-brand]').textContent = p.brand;
        q('[data-pv-name]').textContent = p.name;
        q('[data-pv-price]').textContent = p.price ? p.price.toFixed(2).replace('.', ',') + ' €' : '';
        info.textContent = 'Produit ' + (current + 1) + ' / ' + samples.length + (label.id ? (p.match ? ' · porte ce libellé' : ' · ne remplit pas les conditions') : '');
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
      var slots = {};
      list.slice(0, showOthers && showOthers.checked ? max : list.length).forEach(function (l) {
        if (!slots[l.pos]) {
          slots[l.pos] = el('div', 'df-lbls df-lbls-' + l.pos);
          media.appendChild(slots[l.pos]);
        }
        slots[l.pos].appendChild(el('span', 'df-lbl df-lbl-' + l.id + (l.id === 'live' ? ' lb-live' : ''), labelText(l.text, samples[current])));
      });
      if (!list.slice(0, showOthers && showOthers.checked ? max : list.length).some(function (l) { return l.id === 'live'; })) {
        info.textContent = 'Ce libellé n\'est pas affiché ici : ' + max + ' libellé(s) plus prioritaire(s) occupent déjà la limite.';
      } else if (samples[current]) {
        var p = samples[current];
        info.textContent = 'Produit ' + (current + 1) + ' / ' + samples.length + (label.id ? (p.match ? ' · porte ce libellé' : ' · ne remplit pas les conditions') : '');
      }
    }
    f('css').addEventListener('input', function () { render(); syncQuick(); });
    f('text').addEventListener('input', render);
    form.querySelectorAll('input[name=lb_position]').forEach(function (r) { r.addEventListener('change', render); });

    syncQuick();
    showProduct();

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
