/* "Cumpăr pe firmă": shows the company's fields and fills them from the CUI.
   No library; the lookup goes to the shop's own server, which holds the key. */
(function () {
  'use strict';

  var cfg = window.apifirmeWc;
  if (!cfg) { return; }

  function field(name) { return document.getElementById(name); }
  function row(name) { var el = field(name); return el ? el.closest('.form-row') : null; }

  var toggle = field('billing_apifirme_company');
  var cui = field('billing_apifirme_cui');
  if (!toggle || !cui) { return; }

  var rows = ['billing_apifirme_cui', 'billing_apifirme_reg', 'billing_company'].map(row).filter(Boolean);
  var note = document.createElement('span');
  note.className = 'apifirme-note';
  note.setAttribute('role', 'status');
  cui.parentNode.appendChild(note);

  function say(text, warning) {
    note.textContent = text || '';
    note.classList.toggle('is-warning', !!warning);
  }

  function show() {
    rows.forEach(function (r) { r.classList.toggle('apifirme-company-hidden', !toggle.checked); });
  }

  function set(name, value) {
    var el = field(name);
    if (!el || value === undefined || value === null || value === '') { return; }
    el.value = value;
    // WooCommerce and select2 listen for these.
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
    if (window.jQuery) { window.jQuery(el).trigger('change'); }
  }

  var last = '';
  var tries = 0;

  function lookup() {
    var typed = cui.value.replace(/\s+/g, '').toUpperCase();
    if (!toggle.checked || typed === '' || typed === last) { return; }
    last = typed;
    tries = 0;
    ask(typed);
  }

  function ask(typed) {
    say(cfg.texts.searching);

    var body = new URLSearchParams();
    body.set('action', cfg.action);
    body.set('nonce', cfg.nonce);
    body.set('cui', typed);

    fetch(cfg.url, { method: 'POST', credentials: 'same-origin', body: body })
      .then(function (response) { return response.json(); })
      .then(function (answer) {
        if (typed !== last) { return; }

        if (answer.status === 'found') {
          var b = answer.billing;
          set('billing_company', b.company);
          set('billing_apifirme_reg', b.nr_reg_com);
          set('billing_country', b.country);
          set('billing_state', b.state);
          set('billing_city', b.city);
          set('billing_address_1', b.address_1);
          set('billing_postcode', b.postcode);
          cui.value = b.cui_display;

          var words = cfg.texts.found + ' (' + (b.vat ? cfg.texts.vat : cfg.texts.no_vat) + ')';
          if (b.struck_off) { say(words + ' ' + cfg.texts.struck_off, true); }
          else if (b.inactive) { say(words + ' ' + cfg.texts.inactive, true); }
          else { say(words); }
        } else if (answer.status === 'pending' && tries < 3) {
          tries += 1;
          window.setTimeout(function () { if (typed === last) { ask(typed); } }, (answer.retry_after || 2) * 1000);
        } else if (cfg.texts[answer.status]) {
          say(cfg.texts[answer.status], true);
          if (answer.status === 'personal') { cui.value = ''; last = ''; }
        } else {
          say(cfg.texts.busy, true);
        }
      })
      .catch(function () { say(cfg.texts.busy, true); });
  }

  toggle.addEventListener('change', function () { show(); lookup(); });
  cui.addEventListener('change', lookup);
  cui.addEventListener('blur', lookup);
  show();
})();
