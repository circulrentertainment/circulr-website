/* =========================================================================
   The Hangout Club — interaction
   Vanilla JS. Client-side validation is a convenience only; submit.php
   re-validates everything independently on the server.
   ========================================================================= */

/* ---------------------------------------------------------------- cursor */
(function () {
  'use strict';
  var glow = document.getElementById('cursorGlow');
  if (!glow) return;

  // Skip on touch devices and for anyone who asked for reduced motion —
  // matches the CSS media query that hides #cursorGlow in those cases.
  var fine = window.matchMedia('(hover: hover) and (pointer: fine)').matches;
  var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (!fine || still) { glow.remove(); return; }

  var on = false;
  document.addEventListener('mousemove', function (e) {
    // The 0.2s lag is the CSS `transition: transform .2s linear` on
    // #cursorGlow — setting the target position directly here and letting
    // the browser animate to it is simpler and more precise than a manual
    // easing loop.
    glow.style.transform = 'translate3d(' + e.clientX + 'px,' + e.clientY + 'px,0)';
    if (!on) { on = true; document.body.classList.add('cursor-on'); }
  }, { passive: true });

  document.addEventListener('mouseleave', function () {
    on = false;
    document.body.classList.remove('cursor-on');
  });
})();

/* ------------------------------------------------------------------ form */
(function () {
  'use strict';

  var cfg = window.FRIENDS_CONFIG || { minTeamSize: 3, maxTeamSize: 8 };
  var form = document.getElementById('registrationForm');
  if (!form) return; // event full — form not rendered

  var steps = [].slice.call(form.querySelectorAll('.form-step'));
  var pills = [].slice.call(document.querySelectorAll('.step-pill'));
  var currentStep = 1;
  var memberCount = 1;
  var duoBuilt = false;

  var CHARACTERS = ['Ross', 'Rachel', 'Monica', 'Chandler', 'Joey', 'Phoebe', 'Other'];

  var soloFields = document.getElementById('soloFields');
  var duoStep = document.getElementById('duoStep');
  var duoPartnerSlot = document.getElementById('duoPartnerSlot');
  var teamOnlyStep = document.getElementById('teamOnlyStep');
  var soloChar = document.getElementById('member1_character');
  var soloCharOther = document.getElementById('member1_character_other_wrap');
  var teamChar = document.getElementById('member1_character_team');
  var duoChar = document.getElementById('member1_character_duo');
  var membersContainer = document.getElementById('membersContainer');
  var addMemberBtn = document.getElementById('addMemberBtn');
  var teamSizeLabel = document.getElementById('teamSizeIndicator');
  var alertBox = document.getElementById('formAlert');

  function regType() {
    var c = form.querySelector('input[name="reg_type"]:checked');
    return c ? c.value : '';
  }

  function charOptions() {
    return '<option value="">Choose one</option>' +
      CHARACTERS.map(function (c) { return '<option value="' + c + '">' + c + '</option>'; }).join('');
  }

  /* ------------------------------------------------ step navigation */
  function showStep(n) {
    steps.forEach(function (el) { el.classList.toggle('active', parseInt(el.dataset.step, 10) === n); });
    pills.forEach(function (el, i) {
      el.classList.toggle('active', i + 1 === n);
      el.classList.toggle('done', i + 1 < n);
    });
    currentStep = n;
    var card = document.querySelector('.form-card');
    if (card) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }

  form.querySelectorAll('.next-step').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (!validateStep(currentStep)) return;
      clearAlert();

      if (currentStep === 2) {
        // Solo has nothing more to collect — jump straight to review.
        if (regType() === 'SOLO') { buildReview(); showStep(4); return; }
        syncMirrors();
        showStep(3);
        return;
      }
      if (currentStep === 3) { buildReview(); showStep(4); return; }
      showStep(currentStep + 1);
    });
  });

  form.querySelectorAll('.prev-step').forEach(function (btn) {
    btn.addEventListener('click', function () {
      clearAlert();
      if (currentStep === 4 && regType() === 'SOLO') { showStep(2); return; }
      showStep(Math.max(1, currentStep - 1));
    });
  });

  /* ------------------------------------------------ registration type */
  form.querySelectorAll('input[name="reg_type"]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      document.querySelectorAll('[data-radio-card]').forEach(function (card) {
        card.classList.toggle('selected', card.querySelector('input').checked);
      });
      var t = regType();
      soloFields.hidden = t !== 'SOLO';
      duoStep.hidden = t !== 'DUO';
      teamOnlyStep.hidden = t !== 'TEAM';
      if (t === 'DUO') buildDuoPartner();
    });
  });

  if (soloChar) {
    soloChar.addEventListener('change', function () {
      soloCharOther.hidden = soloChar.value !== 'Other';
    });
  }

  /* ------------------------------------------------ mirrors */
  function syncMirrors() {
    ['name', 'phone', 'email'].forEach(function (f) {
      var src = document.getElementById('member1_' + f);
      form.querySelectorAll('[data-mirror="member1_' + f + '"]').forEach(function (dst) {
        if (src) dst.value = src.value;
      });
    });
  }

  /* ------------------------------------------------ duo partner (member 2) */
  function buildDuoPartner() {
    if (duoBuilt) return;
    duoBuilt = true;
    var card = document.createElement('div');
    card.className = 'member-card';
    card.innerHTML =
      '<div class="member-head"><h4>Your partner</h4></div>' +
      '<div class="member-grid">' +
        '<div class="field" data-field="member2_name"><label for="member2_name">Full name</label>' +
          '<input type="text" id="member2_name" name="member2_name" maxlength="100">' +
          '<div class="field-error">Enter their name.</div></div>' +
        '<div class="field" data-field="member2_phone"><label for="member2_phone">WhatsApp number</label>' +
          '<input type="tel" id="member2_phone" name="member2_phone" inputmode="numeric" maxlength="10">' +
          '<div class="field-error">Enter a valid 10-digit number.</div></div>' +
        '<div class="field" data-field="member2_email"><label for="member2_email">Email</label>' +
          '<input type="email" id="member2_email" name="member2_email">' +
          '<div class="field-error">Check this email.</div></div>' +
        '<div class="field" data-field="member2_character"><label for="member2_character">Favourite character</label>' +
          '<select id="member2_character" name="member2_character">' + charOptions() + '</select></div>' +
      '</div>' +
      '<div class="field" data-field="member2_character_other" hidden style="margin-top:14px;">' +
        '<label for="member2_character_other">Which character?</label>' +
        '<input type="text" id="member2_character_other" name="member2_character_other" maxlength="40"></div>';
    duoPartnerSlot.appendChild(card);

    var sel = card.querySelector('#member2_character');
    var otherWrap = card.querySelector('[data-field="member2_character_other"]');
    sel.addEventListener('change', function () { otherWrap.hidden = sel.value !== 'Other'; });
  }

  /* ------------------------------------------------ team members */
  function addMember() {
    if (memberCount >= cfg.maxTeamSize) return;
    memberCount += 1;
    var n = memberCount;

    var card = document.createElement('div');
    card.className = 'member-card';
    card.setAttribute('data-member', n);
    card.innerHTML =
      '<div class="member-head"><h4>Team member ' + n + '</h4>' +
      '<button type="button" class="remove-member">Remove</button></div>' +
      '<div class="member-grid">' +
        '<div class="field" data-field="member' + n + '_name"><label for="member' + n + '_name">Full name</label>' +
          '<input type="text" id="member' + n + '_name" name="member' + n + '_name" maxlength="100">' +
          '<div class="field-error">Enter a name.</div></div>' +
        '<div class="field" data-field="member' + n + '_phone"><label for="member' + n + '_phone">WhatsApp number</label>' +
          '<input type="tel" id="member' + n + '_phone" name="member' + n + '_phone" inputmode="numeric" maxlength="10">' +
          '<div class="field-error">Enter a valid 10-digit number.</div></div>' +
        '<div class="field" data-field="member' + n + '_email"><label for="member' + n + '_email">Email</label>' +
          '<input type="email" id="member' + n + '_email" name="member' + n + '_email">' +
          '<div class="field-error">Check this email.</div></div>' +
        '<div class="field" data-field="member' + n + '_character"><label for="member' + n + '_character">Favourite character</label>' +
          '<select id="member' + n + '_character" name="member' + n + '_character">' + charOptions() + '</select></div>' +
      '</div>' +
      '<div class="field" data-field="member' + n + '_character_other" hidden style="margin-top:14px;">' +
        '<label>Which character?</label><input type="text" name="member' + n + '_character_other" maxlength="40"></div>';

    membersContainer.appendChild(card);

    var sel = card.querySelector('select');
    var otherWrap = card.querySelector('[data-field$="_character_other"]');
    sel.addEventListener('change', function () { otherWrap.hidden = sel.value !== 'Other'; });
    card.querySelector('.remove-member').addEventListener('click', function () {
      card.remove();
      memberCount -= 1;
      renumber();
      updateTeamUi();
      clearAlert();
    });

    updateTeamUi();
  }

  // Keep numbering contiguous after a removal — the server reads member1..memberN.
  function renumber() {
    [].slice.call(membersContainer.querySelectorAll('.member-card')).forEach(function (card, idx) {
      var n = idx + 1;
      if (n === 1) return;
      card.setAttribute('data-member', n);
      card.querySelector('.member-head h4').textContent = 'Team member ' + n;
      card.querySelectorAll('[name]').forEach(function (input) {
        var suffix = input.name.replace(/^member\d+_/, '');
        input.name = 'member' + n + '_' + suffix;
        if (input.id) input.id = 'member' + n + '_' + suffix;
      });
      card.querySelectorAll('[data-field]').forEach(function (w) {
        w.setAttribute('data-field', 'member' + n + '_' + w.getAttribute('data-field').replace(/^member\d+_/, ''));
      });
    });
  }

  function updateTeamUi() {
    if (!teamSizeLabel) return;
    teamSizeLabel.textContent = 'Team size: ' + memberCount + '/' + cfg.maxTeamSize;
    addMemberBtn.disabled = memberCount >= cfg.maxTeamSize;
    addMemberBtn.textContent = memberCount >= cfg.maxTeamSize
      ? 'Maximum of ' + cfg.maxTeamSize + ' players reached'
      : '+ Add team member';
  }

  if (addMemberBtn) addMemberBtn.addEventListener('click', addMember);
  updateTeamUi();

  /* ------------------------------------------------ validation */
  function mark(wrap, bad) { if (wrap) wrap.classList.toggle('has-error', !!bad); }
  function validPhone(v) { return /^[6-9][0-9]{9}$/.test((v || '').trim()); }
  function validEmail(v) { return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test((v || '').trim()); }

  function checkField(id, test) {
    var el = document.getElementById(id);
    var wrap = form.querySelector('[data-field="' + id + '"]');
    var ok = el && test(el.value);
    mark(wrap, !ok);
    return !!ok;
  }

  function checkPerson(i) {
    var nm = document.querySelector('[name="member' + i + '_name"]');
    var ph = document.querySelector('[name="member' + i + '_phone"]');
    var em = document.querySelector('[name="member' + i + '_email"]');
    var nOk = nm && nm.value.trim().length > 0;
    var pOk = ph && validPhone(ph.value);
    var eOk = em && validEmail(em.value);
    mark(form.querySelector('[data-field="member' + i + '_name"]'), !nOk);
    mark(form.querySelector('[data-field="member' + i + '_phone"]'), !pOk);
    mark(form.querySelector('[data-field="member' + i + '_email"]'), !eOk);
    return nOk && pOk && eOk;
  }

  // Everyone in a group needs their own number and email.
  function uniqueContacts(count) {
    var phones = [], emails = [];
    for (var i = 1; i <= count; i++) {
      phones.push((val(i, 'phone') || '').trim());
      emails.push((val(i, 'email') || '').trim().toLowerCase());
    }
    var dupPhone = phones.some(function (p, i) { return p && phones.indexOf(p) !== i; });
    var dupEmail = emails.some(function (e, i) { return e && emails.indexOf(e) !== i; });
    return !dupPhone && !dupEmail;
  }

  function validateStep(n) {
    var ok = true;

    if (n === 1) {
      ok = checkField('member1_name', function (v) { return v.trim().length > 0; }) && ok;
      ok = checkField('member1_phone', validPhone) && ok;
      ok = checkField('member1_email', validEmail) && ok;
      if (!ok) showAlert('Some details need a look — check the highlighted fields.');
    }

    if (n === 2) {
      var t = regType();
      mark(form.querySelector('[data-field="reg_type"]'), !t);
      if (!t) { showAlert('Choose solo, duo or team to continue.'); return false; }
      if (t === 'SOLO') {
        var okChar = soloChar && soloChar.value !== '';
        mark(form.querySelector('[data-field="member1_character"]'), !okChar);
        if (!okChar) { showAlert('Pick your favourite character to continue.'); return false; }
      }
    }

    if (n === 3) {
      var type = regType();

      if (type === 'DUO') {
        ok = checkPerson(2);
        if (!ok) { showAlert("Your partner's details need a look — check the highlighted fields."); return false; }
        if (!uniqueContacts(2)) {
          showAlert('Both of you need your own WhatsApp number and email ID — they currently match.');
          return false;
        }
      }

      if (type === 'TEAM') {
        var nameEl = document.getElementById('team_name');
        var nameOk = nameEl.value.trim().length > 0;
        mark(form.querySelector('[data-field="team_name"]'), !nameOk);
        ok = nameOk;

        for (var i = 2; i <= memberCount; i++) { ok = checkPerson(i) && ok; }

        if (memberCount < cfg.minTeamSize) {
          showAlert('Teams need at least ' + cfg.minTeamSize + ' players. Add ' + (cfg.minTeamSize - memberCount) + ' more.');
          return false;
        }
        if (!ok) { showAlert('Some team details need a look — check the highlighted fields.'); return false; }
        if (!uniqueContacts(memberCount)) {
          showAlert('Every team member needs their own WhatsApp number and email ID — a couple are repeated.');
          return false;
        }
      }
    }

    return ok;
  }

  function showAlert(msg) {
    alertBox.innerHTML = '<div class="alert error"></div>';
    alertBox.firstChild.textContent = msg;
    alertBox.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  function clearAlert() { alertBox.innerHTML = ''; }

  /* ------------------------------------------------ review */
  function esc(s) { var d = document.createElement('div'); d.textContent = String(s == null ? '' : s); return d.innerHTML; }
  function row(label, value) {
    return '<div class="review-block"><dt>' + esc(label) + '</dt><dd>' + esc(value || '—') + '</dd></div>';
  }
  function val(i, f) {
    var el = i === 1 ? document.getElementById('member1_' + f) : document.querySelector('[name="member' + i + '_' + f + '"]');
    return el ? el.value : '';
  }
  function charFor(i) {
    var sel;
    if (i === 1) {
      var t = regType();
      sel = t === 'SOLO' ? soloChar : (t === 'DUO' ? duoChar : teamChar);
    } else {
      sel = document.querySelector('[name="member' + i + '_character"]');
    }
    if (!sel) return '';
    if (sel.value === 'Other') {
      var other = document.querySelector('[name="member' + i + '_character_other"]');
      return other && other.value ? other.value : 'Other';
    }
    return sel.value;
  }
  function personLine(i) {
    return val(i, 'name') + ' · ' + val(i, 'phone') + ' · ' + val(i, 'email') + ' · ' + (charFor(i) || '—');
  }

  function buildReview() {
    var t = regType();
    var html = '';

    if (t === 'SOLO') {
      html += row('Registering as', 'Solo — will be allotted to a team on the night');
      html += row('Name', val(1, 'name'));
      html += row('WhatsApp', val(1, 'phone'));
      html += row('Email', val(1, 'email'));
      html += row('Favourite character', charFor(1));
    } else if (t === 'DUO') {
      html += row('Registering as', 'Duo — will be allotted to a team on the night');
      html += row('You', personLine(1));
      html += row('Your partner', personLine(2));
    } else {
      html += row('Registering as', 'Team');
      html += row('Team name', document.getElementById('team_name').value);
      html += row('Players', String(memberCount));
      for (var i = 1; i <= memberCount; i++) html += row('Player ' + i, personLine(i));
    }

    document.getElementById('reviewSummary').innerHTML = html;
  }

  /* ------------------------------------------------ submit */
  form.addEventListener('submit', function (e) {
    var t = regType();
    if ((t === 'TEAM' || t === 'DUO') && !validateStep(3)) {
      e.preventDefault();
      showStep(3);
      return;
    }
    var btn = document.getElementById('submitBtn');
    btn.disabled = true;
    btn.textContent = 'Sending…';
  });
})();

/* ------------------------------------------------------- scroll reveal */
(function () {
  'use strict';
  var targets = [].slice.call(document.querySelectorAll('.reveal, .reveal-zoom, .reveal-left, .reveal-right'));
  if (!targets.length) return;

  var still = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (still || !('IntersectionObserver' in window)) {
    targets.forEach(function (el) { el.classList.add('reveal-in'); });
    return;
  }

  var io = new IntersectionObserver(function (entries) {
    entries.forEach(function (entry) {
      if (entry.isIntersecting) {
        entry.target.classList.add('reveal-in');
        io.unobserve(entry.target);
      }
    });
  }, { threshold: 0.1, rootMargin: '0px 0px -4% 0px' });

  targets.forEach(function (el) { io.observe(el); });

  // Elements already in view at load (e.g. a short page, or the footer on a
  // tall viewport) may never fire another intersection event — sweep once
  // after layout settles so nothing is left permanently hidden.
  window.addEventListener('load', function () {
    setTimeout(function () {
      targets.forEach(function (el) {
        if (el.classList.contains('reveal-in')) return;
        var r = el.getBoundingClientRect();
        if (r.top < window.innerHeight && r.bottom > 0) {
          el.classList.add('reveal-in');
          io.unobserve(el);
        }
      });
    }, 50);
  });
})();
