/* Bannières du site : page d'édition (période, pages et provenance, emplacement, contenu image ou HTML, cible des liens,
 * classe(s) et CSS). L'ordre de la liste se règle par glisser-déposer (page-rules.js). */
(function () {
  'use strict';
  document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('[data-site-banner-form]');
    if (!form) { return; }
    var b = JSON.parse(form.getAttribute('data-banner') || '{}');
    var urlOps = JSON.parse(form.getAttribute('data-url-ops') || '{}');
    var ui = window.DeepFindUI;
    var f = function (name) { return form.querySelector('[data-f="' + name + '"]'); };
    var editor = window.DFEditor(form, { starts_at: b.starts_at, ends_at: b.ends_at });

    f('name').value = b.name || '';
    f('active').checked = b.active !== false;
    f('home').checked = !!b.home;
    f('device').value = b.device || 'all';
    // emplacement : nommé (Paramètres › Emplacements des bannières) ou « Autre » (sélecteur et position saisis)
    var slots = JSON.parse(form.getAttribute('data-slots') || '[]');
    var slotSel = f('slot_id');
    if (b.slot_id && slots.some(function (s) { return s.id === b.slot_id; })) { slotSel.value = String(b.slot_id); }
    else if (b.id && b.selector) { slotSel.value = '0'; } // bannière déjà placée à la main
    else { slotSel.value = slots.length ? String(slots[0].id) : '0'; }
    f('selector').value = b.selector || '';
    f('insert_mode').value = b.insert_mode || 'prepend';
    function showSlot() {
      var id = parseInt(slotSel.value, 10) || 0;
      var s = slots.filter(function (x) { return x.id === id; })[0];
      form.querySelector('[data-sb-custom]').hidden = id > 0;
      var note = form.querySelector('[data-slot-note]');
      note.textContent = s ? (s.note ? s.note + ' · ' : '') + s.where : '';
      note.hidden = !s;
    }
    slotSel.addEventListener('change', showSlot);
    showSlot();
    f('css_class').value = b.css_class || '';
    f('custom_css').value = b.custom_css || '';
    f('mode').value = b.mode === 'code' ? 'code' : 'visual';
    f('image_desktop').value = b.image_desktop || '';
    f('image_mobile').value = b.image_mobile || '';
    f('alt').value = b.alt || '';
    f('link_url').value = b.link_url || '';
    f('link_target').value = b.link_target === '_blank' ? '_blank' : '_self';
    f('html').value = b.html || '';

    var pagesUi = window.DFPages(form, b, urlOps);
    var urlsOf = pagesUi.urls;

    function showMode() {
      form.querySelectorAll('[data-mode-panel]').forEach(function (panel) { panel.hidden = panel.getAttribute('data-mode-panel') !== f('mode').value; });
    }
    f('mode').addEventListener('change', showMode);
    showMode();
    window.DFImageSlots(form);
    window.DFWysiwyg(form);
    form.querySelector('[data-copy]').addEventListener('click', function () {
      var t = f('html');
      if (navigator.clipboard) { navigator.clipboard.writeText(t.value); } else { t.select(); document.execCommand('copy'); }
    });

    form.addEventListener('submit', function (ev) {
      // boutons Supprimer / Dupliquer : autres formulaires (attribut form), rien à préparer ici
      if (ev.submitter && ev.submitter.getAttribute('form')) { return; }
      var period = editor.period();
      var problem = '';
      if (!f('name').value.trim()) { problem = 'Le nom est obligatoire.'; }
      else if (period.on && (!period.start || !period.end)) { problem = 'Choisissez la date de début et la date de fin de la période.'; }
      else if (pagesUi.mode() === 'custom' && !f('home').checked && !urlsOf('urls').length) { problem = 'Choisissez les pages : la page d\'accueil et/ou au moins une adresse (ex. contient « /nautisme/ »).'; }
      else if (slotSel.value === '0' && !f('selector').value.trim()) { problem = 'Indiquez l\'emplacement : le sélecteur CSS du bloc de la page (ex. #maincontent), ou choisissez un emplacement de la liste.'; }
      else if (f('mode').value === 'visual' && !/^https?:\/\//i.test(f('image_desktop').value.trim())) { problem = 'Ajoutez au moins l\'image « Ordinateur ».'; }
      else if (f('mode').value === 'code' && !f('html').value.trim()) { problem = 'Saisissez le code HTML de la bannière.'; }
      if (problem) { ev.preventDefault(); ui.alert(problem); return; }
      form.querySelector('input[name=payload]').value = JSON.stringify({
        id: b.id || 0, name: f('name').value, active: f('active').checked,
        duration: period.on ? 'period' : 'always', starts_at: period.start, ends_at: period.end,
        pages: pagesUi.mode(), home: f('home').checked, urls: urlsOf('urls'), exclude_urls: urlsOf('exclude_urls'), segments: pagesUi.segments(),
        device: f('device').value, slot_id: parseInt(slotSel.value, 10) || 0, selector: f('selector').value, insert_mode: f('insert_mode').value,
        css_class: f('css_class').value, custom_css: f('custom_css').value,
        mode: f('mode').value, image_desktop: f('image_desktop').value, image_mobile: f('image_mobile').value,
        alt: f('alt').value, link_url: f('link_url').value, link_target: f('link_target').value, html: f('html').value
      });
    });
  });
})();
