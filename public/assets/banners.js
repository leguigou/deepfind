/* Bannières : page d'édition (images ordinateur / mobile avec téléversement, ou code HTML ; termes ; période). */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('[data-banner-form]');
    if (!form) { return; }
    var b = JSON.parse(form.getAttribute('data-banner') || '{}');
    var ui = window.DeepFindUI;
    var f = function (name) { return form.querySelector('[data-f="' + name + '"]'); };
    var editor = window.DFEditor(form, { terms: b.terms, starts_at: b.starts_at, ends_at: b.ends_at });

    f('name').value = b.name || '';
    f('active').checked = b.active !== false;
    f('is_default').checked = !!b.is_default;
    f('on_focus').checked = !!b.on_focus;
    f('mode').value = b.mode === 'code' ? 'code' : 'visual';
    f('image_desktop').value = b.image_desktop || '';
    f('image_mobile').value = b.image_mobile || '';
    f('alt').value = b.alt || '';
    f('link_url').value = b.link_url || '';
    f('new_window').checked = !!b.new_window;
    f('html').value = b.html || '';

    function showMode() {
      form.querySelectorAll('[data-mode-panel]').forEach(function (p) { p.hidden = p.getAttribute('data-mode-panel') !== f('mode').value; });
    }
    f('mode').addEventListener('change', showMode);
    showMode();

    // Images ordinateur / mobile (editor-tools.js)
    window.DFImageSlots(form);
    window.DFWysiwyg(form); // contenu HTML : éditeur visuel

    form.querySelector('[data-copy]').addEventListener('click', function () {
      var t = f('html');
      if (navigator.clipboard) { navigator.clipboard.writeText(t.value); } else { t.select(); document.execCommand('copy'); }
    });

    // ---------------------------------------------------------------- Enregistrement
    form.addEventListener('submit', function (ev) {
      editor.addPending();
      var period = editor.period();
      var problem = '';
      if (!editor.terms.length && !f('is_default').checked && !f('on_focus').checked) { problem = 'Ajoutez au moins un terme de recherche, faites-en la bannière par défaut, ou affichez-la au clic dans le champ vide.'; }
      else if (period.on && (!period.start || !period.end)) { problem = 'Choisissez la date de début et la date de fin de la période.'; }
      else if (f('mode').value === 'visual' && !/^https?:\/\//i.test(f('image_desktop').value.trim())) { problem = 'Ajoutez au moins l\'image « Ordinateur ».'; }
      else if (f('mode').value === 'code' && !f('html').value.trim()) { problem = 'Saisissez le code HTML de la bannière.'; }
      if (problem) { ev.preventDefault(); ui.alert(problem); return; }
      form.querySelector('input[name=payload]').value = JSON.stringify({
        id: b.id || 0, name: f('name').value, active: f('active').checked, is_default: f('is_default').checked, on_focus: f('on_focus').checked,
        duration: period.on ? 'period' : 'always', starts_at: period.start, ends_at: period.end, terms: editor.terms,
        mode: f('mode').value, image_desktop: f('image_desktop').value, image_mobile: f('image_mobile').value,
        alt: f('alt').value, link_url: f('link_url').value, new_window: f('new_window').checked, html: f('html').value
      });
    });
  });
})();
