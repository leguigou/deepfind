/* Paramètres › Moteur de recherche › Clic dans le champ vide : conditions sur les produits proposés
 * (même éditeur que les carrousels : conditions.js). Les conditions sont envoyées en JSON dans widget_focus_rule. */
(function () {
  'use strict';
  var box = document.querySelector('[data-st-focus]');
  if (!box || !window.DFConditions) { return; }
  var form = box.closest('form');
  // avertissement « aucun produit » : masqué dès qu'un nombre est saisi
  var countInput = box.querySelector('#st-fp-count');
  var countWarn = box.querySelector('.st-fp-off');
  if (countInput && countWarn) {
    countInput.addEventListener('input', function () { countWarn.hidden = (parseInt(countInput.value, 10) || 0) > 0; });
  }
  // colonne de gauche : ordre des blocs (↑ ↓), options visibles seulement pour les blocs cochés
  var sideBox = box.querySelector('[data-st-side]');
  if (sideBox) {
    var syncSide = function () {
      var blocks = sideBox.querySelectorAll('[data-side-block]');
      blocks.forEach(function (b, i) {
        b.classList.toggle('st-fs-off', !b.querySelector('[data-side-on]').checked);
        b.querySelector('[data-side-up]').disabled = i === 0;
        b.querySelector('[data-side-down]').disabled = i === blocks.length - 1;
      });
    };
    sideBox.addEventListener('change', function (ev) { if (ev.target.matches('[data-side-on]')) { syncSide(); } });
    sideBox.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-side-up], [data-side-down]');
      if (!btn) { return; }
      var b = btn.closest('[data-side-block]');
      if (btn.hasAttribute('data-side-up') && b.previousElementSibling && b.previousElementSibling.matches('[data-side-block]')) {
        b.parentNode.insertBefore(b, b.previousElementSibling);
      } else if (btn.hasAttribute('data-side-down') && b.nextElementSibling && b.nextElementSibling.matches('[data-side-block]')) {
        b.parentNode.insertBefore(b.nextElementSibling, b);
      }
      syncSide();
      btn.focus();
    });
    syncSide();
  }
  var root = box.querySelector('[data-rule-root]');
  var fields = JSON.parse(box.getAttribute('data-fields') || '[]');
  var byCode = {};
  fields.forEach(function (f) { byCode[f.code] = f; });
  var rule = JSON.parse(box.getAttribute('data-rule') || '{}');
  var conds = root.querySelector('[data-conds]');
  root.querySelector('input[name=fp_match][value=' + (rule.match_all === false ? 'any' : 'all') + ']').checked = true;
  var lib = window.DFConditions({ fields: fields, valuesUrl: box.getAttribute('data-values-url'), root: root, listOps: true, listContains: true });
  function addCond(c) {
    var row = lib.conditionRow(c || {});
    conds.appendChild(row);
    if (!c || !c.field) { row.focusField(); }
  }
  (rule.conditions || []).forEach(function (c) { addCond(c); });
  root.querySelector('[data-add-cond]').addEventListener('click', function () { addCond(); });
  document.addEventListener('click', function (ev) {
    if (ev.target.isConnected && !ev.target.closest('.ms')) { root.querySelectorAll('.ms-panel').forEach(function (p) { p.hidden = true; }); }
  });
  form.addEventListener('submit', function (ev) {
    var out = [];
    var problem = '';
    conds.querySelectorAll('.br-cond').forEach(function (r) {
      var cd = r.getCondition && r.getCondition();
      if (!cd || problem) { return; }
      var label = (byCode[cd.field] || {}).label || cd.field;
      if (cd.values && !cd.values.length) {
        problem = 'Produits proposés : ' + (cd.op === 'contains' || cd.op === 'not_contains' ? 'saisissez au moins un texte pour « ' : 'choisissez au moins une valeur pour « ') + label + ' ».';
        return;
      }
      if (cd.value !== undefined && (cd.value === '' || isNaN(Number(cd.value)))) { problem = 'Produits proposés : valeur numérique attendue pour « ' + label + ' ».'; return; }
      if (cd.value !== undefined) { cd.value = Number(cd.value); }
      out.push(cd);
    });
    if (problem) {
      ev.preventDefault();
      ev.stopImmediatePropagation();
      if (window.DeepFindUI && window.DeepFindUI.alert) { window.DeepFindUI.alert(problem); } else { window.alert(problem); }
      return;
    }
    var m = root.querySelector('input[name=fp_match]:checked');
    root.querySelector('[data-rule-field]').value = JSON.stringify({ match: m ? m.value : 'all', conditions: out });
  });
})();
