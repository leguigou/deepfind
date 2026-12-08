/* Popins : page d'édition (pages et pages exclues, affichage, fréquence, contenu image ou HTML, période).
 * L'ordre de la liste se règle par glisser-déposer (page-rules.js, mêmes attributs data-pr-list / data-pr-order). */
(function () {
  'use strict';
  // Page d'un gabarit de popin : éditeur visuel / code, aperçu à la largeur conseillée
  document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('[data-popin-template-form]');
    if (!form) { return; }
    var f = function (name) { return form.querySelector('[data-f="' + name + '"]'); };
    var wy = window.DFWysiwyg(form);
    var syncWidth = function () { if (wy) { wy.setWidth(parseInt(f('max_width').value, 10) || 0); wy.setMinHeight(parseInt(f('min_height').value, 10) || 0); } };
    form.addEventListener('df-template', function (ev) {
      if (ev.detail.max_width) { f('max_width').value = ev.detail.max_width; }
      f('min_height').value = ev.detail.min_height || 0;
      syncWidth();
    });
    f('max_width').addEventListener('input', syncWidth);
    f('min_height').addEventListener('input', syncWidth);
    syncWidth();
    form.addEventListener('submit', function (ev) {
      if (!f('html').value.trim()) { ev.preventDefault(); window.DeepFindUI.alert('Rédigez le contenu du gabarit.'); }
    });
  });

  document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('[data-popin-form]');
    if (!form) { return; }
    var p = JSON.parse(form.getAttribute('data-popin') || '{}');
    var urlOps = JSON.parse(form.getAttribute('data-url-ops') || '{}');
    var ui = window.DeepFindUI;
    var f = function (name) { return form.querySelector('[data-f="' + name + '"]'); };
    function el(tag, cls, text) { var n = document.createElement(tag); if (cls) { n.className = cls; } if (text !== undefined) { n.textContent = text; } return n; }
    var editor = window.DFEditor(form, { starts_at: p.starts_at, ends_at: p.ends_at });

    f('name').value = p.name || '';
    f('active').checked = p.active !== false;
    f('home').checked = !!p.home;
    f('device').value = p.device || 'all';
    f('placement').value = p.placement || 'center';
    f('delay_seconds').value = p.delay_seconds !== undefined ? p.delay_seconds : 3;
    f('trigger_mode').value = p.trigger_mode === 'exit' ? 'exit' : 'delay';
    // déclencheur « à la sortie » : le délai devient le temps minimal passé sur la page
    function syncTrigger() {
      var exit = f('trigger_mode').value === 'exit';
      form.querySelectorAll('[data-trigger-help]').forEach(function (n) { n.hidden = n.getAttribute('data-trigger-help') !== (exit ? 'exit' : 'delay'); });
      form.querySelector('[data-delay-label]').textContent = exit ? 'Temps minimal sur la page (secondes)' : 'Délai avant l\'affichage (secondes)';
    }
    f('trigger_mode').addEventListener('change', syncTrigger);
    syncTrigger();
    f('max_width').value = p.max_width || 600;
    f('min_height').value = p.min_height || 0;
    f('remember_days').value = p.remember_days !== undefined ? p.remember_days : 7;
    f('mode').value = p.mode === 'code' ? 'code' : 'visual';
    f('image_desktop').value = p.image_desktop || '';
    f('image_mobile').value = p.image_mobile || '';
    f('alt').value = p.alt || '';
    f('link_url').value = p.link_url || '';
    f('new_window').checked = !!p.new_window;
    f('html').value = p.html || '';

    // ---------------------------------------------------------------- Pages : toutes / au choix, adresses et pages exclues (editor-tools.js)
    var pagesUi = window.DFPages(form, p, urlOps);
    var urlsOf = pagesUi.urls;

    form.querySelector('input[name=pp_repeat][value=' + (['page', 'always'].indexOf(p.repeat_mode) !== -1 ? p.repeat_mode : 'visit') + ']').checked = true;
    // « toujours » : rien n'est mémorisé, la durée après fermeture ne s'applique pas
    function syncRepeat() {
      var always = form.querySelector('input[name=pp_repeat]:checked').value === 'always';
      form.querySelectorAll('[data-remember]').forEach(function (n) { n.hidden = always; });
    }
    form.querySelectorAll('input[name=pp_repeat]').forEach(function (r) { r.addEventListener('change', syncRepeat); });
    syncRepeat();

    // ---------------------------------------------------------------- Contenu : image(s) + lien, ou HTML
    function showMode() {
      form.querySelectorAll('[data-mode-panel]').forEach(function (panel) { panel.hidden = panel.getAttribute('data-mode-panel') !== f('mode').value; });
    }
    f('mode').addEventListener('change', showMode);
    showMode();
    window.DFImageSlots(form);
    // contenu HTML : éditeur visuel, aperçu à la largeur maximale de la popin
    var wy = window.DFWysiwyg(form);
    var syncWidth = function () { if (wy) { wy.setWidth(parseInt(f('max_width').value, 10) || 0); wy.setMinHeight(parseInt(f('min_height').value, 10) || 0); } };
    // gabarit inséré (bouton « Gabarits » de l'éditeur) : largeur et hauteur conseillées reprises
    form.addEventListener('df-template', function (ev) {
      if (ev.detail.max_width) { f('max_width').value = ev.detail.max_width; }
      f('min_height').value = ev.detail.min_height || 0;
      syncWidth();
    });
    f('max_width').addEventListener('input', syncWidth);
    f('min_height').addEventListener('input', syncWidth);
    syncWidth();
    form.querySelector('[data-copy]').addEventListener('click', function () {
      var t = f('html');
      if (navigator.clipboard) { navigator.clipboard.writeText(t.value); } else { t.select(); document.execCommand('copy'); }
    });

    // ---------------------------------------------------------------- Enregistrement
    form.addEventListener('submit', function (ev) {
      var period = editor.period();
      var pages = pagesUi.mode();
      var urls = urlsOf('urls');
      var problem = '';
      if (period.on && (!period.start || !period.end)) { problem = 'Choisissez la date de début et la date de fin de la période.'; }
      else if (pages === 'custom' && !f('home').checked && !urls.length) { problem = 'Choisissez les pages : la page d\'accueil et/ou au moins une adresse (ex. contient « /nautisme/ »).'; }
      else if (f('mode').value === 'visual' && !/^https?:\/\//i.test(f('image_desktop').value.trim())) { problem = 'Ajoutez au moins l\'image « Ordinateur ».'; }
      else if (f('mode').value === 'code' && !f('html').value.trim()) { problem = 'Saisissez le code HTML de la popin.'; }
      if (problem) { ev.preventDefault(); ui.alert(problem); return; }
      form.querySelector('input[name=payload]').value = JSON.stringify(payload());
    });
    function payload() {
      var period = editor.period();
      var reset = f('reset_memory');
      return {
        id: p.id || 0, name: f('name').value, active: f('active').checked,
        duration: period.on ? 'period' : 'always', starts_at: period.start, ends_at: period.end,
        pages: pagesUi.mode(), home: f('home').checked, urls: urlsOf('urls'), exclude_urls: urlsOf('exclude_urls'), segments: pagesUi.segments(),
        device: f('device').value, placement: f('placement').value, delay_seconds: f('delay_seconds').value, trigger_mode: f('trigger_mode').value, max_width: f('max_width').value, min_height: f('min_height').value,
        repeat_mode: form.querySelector('input[name=pp_repeat]:checked').value, remember_days: f('remember_days').value,
        reset_memory: !!(reset && reset.checked),
        mode: f('mode').value, image_desktop: f('image_desktop').value, image_mobile: f('image_mobile').value,
        alt: f('alt').value, link_url: f('link_url').value, new_window: f('new_window').checked, html: f('html').value
      };
    }

    // ---------------------------------------------------------------- Aperçu direct (ordinateur / mobile), réglages en cours non enregistrés
    window.DFLivePreview({
      button: form.querySelector('[data-live-preview]'), frameUrl: form.getAttribute('data-frame-url'), type: 'popin',
      load: function () {
        var body = new FormData();
        body.append('_csrf', form.getAttribute('data-csrf'));
        body.append('payload', JSON.stringify(payload()));
        return fetch(form.getAttribute('data-preview-url'), { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json(); });
      }
    });
  });
})();
