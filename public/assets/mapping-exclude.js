/*
 * Mapping visuel › règles à conditions (comme les règles de boost), envoyées en JSON avec le mapping :
 * « Exclure des produits de l'import » (exclude) et « Ne pas considérer en rupture » (keep_in_stock).
 */
(function () {
  'use strict';
  if (!window.DFConditions) { return; }
  document.querySelectorAll('[data-map-rule]').forEach(function (box) {
    var form = box.closest('form');
    var name = box.getAttribute('data-map-rule');
    var matchName = box.getAttribute('data-match-name');
    var rule = {};
    try { rule = JSON.parse(box.getAttribute('data-exclude') || '{}') || {}; } catch (e) { rule = {}; }
    var lib = window.DFConditions({ fields: JSON.parse(box.getAttribute('data-fields') || '[]'), valuesUrl: box.getAttribute('data-values-url'), root: box, textOps: true });
    var conds = box.querySelector('[data-ex-conds]');
    function add(c) {
      var row = lib.conditionRow(c || {});
      conds.appendChild(row);
      if (!c || !c.field) { row.focusField(); }
    }
    box.querySelector('[data-ex-add]').addEventListener('click', function () { add(); });
    box.addEventListener('click', function (ev) {
      if (ev.target.isConnected && !ev.target.closest('.ms')) { box.querySelectorAll('.ms-panel').forEach(function (p) { p.hidden = true; }); }
    });
    box.querySelector('input[name=' + matchName + '][value=' + (rule.match_all === false ? 'any' : 'all') + ']').checked = true;
    (rule.conditions || []).forEach(add);
    form.addEventListener('submit', function () {
      var list = [];
      conds.querySelectorAll('.br-cond').forEach(function (r) { var c = r.getCondition && r.getCondition(); if (c) { list.push(c); } });
      box.querySelector('input[name=' + name + ']').value = JSON.stringify({ match: box.querySelector('input[name=' + matchName + ']:checked').value, conditions: list });
    });
  });
})();
