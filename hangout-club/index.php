<?php
define('FRIENDS_APP', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

friends_start_session();
$token = csrf_token();

$submitError = $_SESSION['submit_error'] ?? null;
unset($_SESSION['submit_error']);

$capacity = read_registrations();
$stats = get_capacity_stats($capacity);
$eventFull = $stats['is_full'];
$regClosed = !REGISTRATION_OPEN;
?>
<!DOCTYPE html>
<html class="no-js" lang="en">
<head>
<script>document.documentElement.classList.replace('no-js','js');</script>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>The Hangout Club | FRIENDS Trivia Night — Register</title>
<meta name="description" content="The Hangout Club by Circulr Entertainment — trivia nights, karaokes, game nights, sports events and pub quizzes in Guwahati. First up: F.R.I.E.N.D.S. Trivia Night at <?php echo h(VENUE); ?>.">

<meta property="og:title" content="The Hangout Club | FRIENDS Trivia Night">
<meta property="og:description" content="Teams of <?php echo (int) MIN_TEAM_SIZE; ?>–<?php echo (int) MAX_TEAM_SIZE; ?>. Solo and duo registrations welcome. <?php echo h(EVENT_DATE); ?> at <?php echo h(VENUE); ?>.">
<meta property="og:type" content="website">
<meta property="og:image" content="<?php echo h(SITE_URL); ?>assets/images/thc-logo.png">
<meta property="og:url" content="<?php echo h(SITE_URL); ?>">

<link rel="icon" href="assets/images/favicon.png" sizes="any">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<div id="cursorGlow" aria-hidden="true"></div>

<a href="<?php echo h(COMMUNITY_LINK); ?>" class="whatsapp-float" target="_blank" rel="noopener" aria-label="Join our WhatsApp community">
  <svg viewBox="0 0 32 32" aria-hidden="true" focusable="false">
    <path fill="currentColor" d="M16.01 3C9.38 3 4 8.38 4 15.01c0 2.23.61 4.38 1.76 6.27L4 29l7.94-1.71a11.96 11.96 0 0 0 4.07.71h.01c6.63 0 12.01-5.38 12.01-12.01C28.03 8.38 22.65 3 16.01 3Zm0 21.8h-.01a9.8 9.8 0 0 1-4.99-1.37l-.36-.21-4.71 1.01 1.01-4.59-.24-.37a9.79 9.79 0 0 1-1.5-5.26c0-5.4 4.4-9.8 9.81-9.8 2.62 0 5.08 1.02 6.93 2.88a9.73 9.73 0 0 1 2.87 6.93c0 5.41-4.4 9.78-9.81 9.78Zm5.37-7.34c-.29-.15-1.74-.86-2.01-.96-.27-.1-.47-.15-.66.15-.2.29-.76.96-.93 1.16-.17.19-.34.22-.63.07-.29-.15-1.24-.46-2.36-1.46a8.85 8.85 0 0 1-1.64-2.04c-.17-.29-.02-.45.13-.6.13-.13.29-.34.44-.51.15-.17.19-.29.29-.49.1-.19.05-.36-.02-.51-.07-.15-.66-1.59-.9-2.18-.24-.57-.48-.49-.66-.5h-.56c-.19 0-.51.07-.78.36-.27.29-1.02 1-1.02 2.43 0 1.43 1.04 2.81 1.19 3 .15.19 2.05 3.13 4.97 4.39.69.3 1.23.48 1.65.61.69.22 1.32.19 1.82.11.55-.08 1.74-.71 1.99-1.4.24-.68.24-1.27.17-1.4-.07-.12-.27-.19-.56-.34Z"/>
  </svg>
</a>

<header class="topbar">
  <div class="topbar-inner">
    <span class="topbar-spacer" aria-hidden="true"></span>
    <div class="topbar-logos">
      <a href="#top" aria-label="The Hangout Club">
        <img class="mark" src="assets/images/thc-logo.png" alt="The Hangout Club">
      </a>
      <a href="https://www.circulrentertainment.com/" aria-label="Circulr Entertainment">
        <img class="mark mark-circulr" src="assets/images/circulr-logo.png" alt="Circulr Entertainment">
      </a>
    </div>
    <?php if ($regClosed): ?><a href="<?php echo h(COMMUNITY_LINK); ?>" class="topbar-cta" target="_blank" rel="noopener">Join us</a><?php else: ?><a href="#register" class="topbar-cta">Register</a><?php endif; ?>
  </div>
</header>

<!-- ===================== HERO ===================== -->
<section class="hero" id="top">
  <div class="container">
    <div class="hero-logo reveal-zoom">
      <img src="assets/images/big-hero-logo.png" alt="The Hangout Club — by Circulr Entertainment">
    </div>

    <div class="eyebrow reveal" style="--reveal-delay:.1s;">
      <span class="dots" aria-hidden="true"><i></i><i></i><i></i></span>
      A community space by Circulr Entertainment
    </div>

    <p class="activities reveal" style="--reveal-delay:.16s;">
      <b>Trivia Nights</b>, <b>Karaokes</b>, <b>Game Nights</b>, <b>Sports Events</b>,
      <b>Pub Quizzes</b> <span class="amp">and more!</span>
    </p>

    <div class="cta-row reveal" style="--reveal-delay:.22s;">
      <a href="#events" class="btn btn-primary">See upcoming events</a>
      <a href="<?php echo h(COMMUNITY_LINK); ?>" class="btn btn-outline" target="_blank" rel="noopener">Join the community</a>
    </div>
  </div>
</section>

<!-- ===================== UPCOMING EVENTS ===================== -->
<section class="section" id="events" style="padding-top:18px;">
  <div class="container">
    <div class="section-head reveal">
      <div class="kicker"><span class="dots" aria-hidden="true"><i></i><i></i><i></i></span> Upcoming events</div>
      <h2>What's on next</h2>
    </div>

    <!-- Event ticket panel — date / time / venue, pulled straight from config.php -->
    <div class="event-ticket reveal-zoom">
      <div class="et-item">
        <div class="et-label">Date</div>
        <div class="et-value"><?php echo h(EVENT_DATE); ?></div>
      </div>
      <div class="et-sep" aria-hidden="true"></div>
      <div class="et-item">
        <div class="et-label">Time</div>
        <div class="et-value"><?php echo h(EVENT_TIME); ?></div>
      </div>
      <div class="et-sep" aria-hidden="true"></div>
      <div class="et-item">
        <div class="et-label">Venue</div>
        <div class="et-value"><?php echo h(VENUE); ?></div>
      </div>
    </div>

    <article class="event-card glass reveal-zoom" style="--reveal-delay:.08s;">
      <div>
        <span class="tag">Trivia Nights</span>
        <h3>F.R.I.E.N.D.S. Trivia Night</h3>
        <p class="blurb">Think you know everything about Ross, Rachel, Monica, Chandler, Joey and Phoebe? It's time to prove it.</p>
      </div>

      <div class="side">
        <div class="price">
          ₹<?php echo number_format(ENTRY_FEE); ?>
          <small>per person · ₹<?php echo number_format(COVER_AMOUNT); ?> cover included</small>
        </div>
        <?php if ($regClosed): ?>
        <div class="et-label" style="margin-top:16px;">This event has ended</div>
        <a href="<?php echo h(COMMUNITY_LINK); ?>" class="btn btn-accent" style="margin-top:10px;" target="_blank" rel="noopener">Hear about the next one</a>
        <?php else: ?>
        <a href="#register" class="btn btn-accent" style="margin-top:16px;">Register now</a>
        <?php endif; ?>
      </div>
    </article>

    <div class="more-soon reveal">
      <span class="dots" aria-hidden="true"><i></i><i></i><i></i></span>
      Karaokes, game nights, sports events and pub quizzes are lining up next — the community gets the dates first.
    </div>
  </div>
</section>

<!-- ===================== EVENT DETAIL ===================== -->
<section class="section" id="details" style="padding-top:0;">
  <div class="container">
    <div class="section-head reveal">
      <div class="kicker">The one with the trivia night</div>
      <h2>How it works on the night</h2>
    </div>

    <div class="facts">
      <div class="fact-item reveal">
        <div class="k">Team size</div>
        <div class="v"><?php echo (int) MIN_TEAM_SIZE; ?>–<?php echo (int) MAX_TEAM_SIZE; ?> players</div>
        <div class="n">Register as a team, a duo, or on your own.</div>
      </div>
      <div class="fact-item reveal" style="--reveal-delay:.1s;">
        <div class="k">Solo &amp; duos</div>
        <div class="v">Allotted at random</div>
        <div class="n">We'll merge you into a team on the night.</div>
      </div>
      <div class="fact-item reveal" style="--reveal-delay:.2s;">
        <div class="k">Entry</div>
        <div class="v">₹<?php echo number_format(ENTRY_FEE); ?> per person</div>
        <div class="n">Includes ₹<?php echo number_format(COVER_AMOUNT); ?> cover at the venue.</div>
      </div>
    </div>
  </div>
</section>

<!-- ===================== REGISTRATION ===================== -->
<section class="section" id="register" style="padding-top:0;">
  <div class="container">
    <div class="section-head reveal">
      <div class="kicker">Registration</div>
      <h2>Save your spot</h2>
      <p>Sending this form puts you on the list. We'll message you on WhatsApp to confirm your spot and sort out payment.</p>
    </div>

    <?php if ($regClosed): ?>
      <div class="form-card glass reveal-zoom">
        <div class="alert">Registrations for this one are closed. Join the community and we'll tell you the moment the next hangout opens up.</div>
        <a href="<?php echo h(COMMUNITY_LINK); ?>" class="btn btn-primary btn-block" target="_blank" rel="noopener">Join the community</a>
      </div>
    <?php elseif ($eventFull): ?>
      <div class="form-card glass reveal-zoom">
        <div class="alert error">Registrations for this one are closed — every team slot is taken. Join the community and we'll tell you the moment the next hangout opens up.</div>
        <a href="<?php echo h(COMMUNITY_LINK); ?>" class="btn btn-primary btn-block" target="_blank" rel="noopener">Join the community</a>
      </div>
    <?php else: ?>
    <div class="form-card glass reveal-zoom">
      <div id="formAlert"><?php if ($submitError): ?><div class="alert error"><?php echo h($submitError); ?></div><?php endif; ?></div>

      <div class="steps">
        <div class="step-pill active">1. Your details</div>
        <div class="step-pill">2. How you're joining</div>
        <div class="step-pill">3. Your group</div>
        <div class="step-pill">4. Review</div>
      </div>

      <form id="registrationForm" method="POST" action="submit.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?php echo h($token); ?>">
        <div class="honeypot-field" aria-hidden="true">
          <label for="website">Leave this empty</label>
          <input type="text" id="website" name="website" tabindex="-1" autocomplete="off">
        </div>

        <!-- STEP 1 -->
        <div class="form-step active" data-step="1">
          <h3>Your details</h3>
          <div class="field" data-field="member1_name">
            <label for="member1_name">Full name</label>
            <input type="text" id="member1_name" name="member1_name" maxlength="100" autocomplete="name">
            <div class="field-error">Enter your full name.</div>
          </div>
          <div class="field" data-field="member1_phone">
            <label for="member1_phone">WhatsApp number</label>
            <input type="tel" id="member1_phone" name="member1_phone" inputmode="numeric" maxlength="10" autocomplete="tel" placeholder="10-digit mobile number">
            <div class="hint">We'll use this to confirm your registration.</div>
            <div class="field-error">Enter a valid 10-digit Indian mobile number.</div>
          </div>
          <div class="field" data-field="member1_email">
            <label for="member1_email">Email</label>
            <input type="email" id="member1_email" name="member1_email" autocomplete="email">
            <div class="field-error">That email doesn't look right. Check it once.</div>
          </div>
          <div class="step-actions">
            <span></span>
            <button type="button" class="btn btn-primary next-step">Continue</button>
          </div>
        </div>

        <!-- STEP 2 -->
        <div class="form-step" data-step="2">
          <h3>How are you joining?</h3>

          <div class="note-box">
            <strong>You can register as a solo, a duo, or a full team.</strong> If you register solo or as a duo,
            you'll be allotted to a team at random on the night so every team meets the
            <?php echo (int) MIN_TEAM_SIZE; ?>–<?php echo (int) MAX_TEAM_SIZE; ?> player requirement.
          </div>

          <div class="field" data-field="reg_type">
            <div class="radio-group">
              <label class="radio-card" data-radio-card>
                <input type="radio" name="reg_type" value="SOLO">
                Solo
                <span class="small">Just me — put me in a team</span>
              </label>
              <label class="radio-card" data-radio-card>
                <input type="radio" name="reg_type" value="DUO">
                Duo
                <span class="small">Two of us — keep us together</span>
              </label>
              <label class="radio-card" data-radio-card>
                <input type="radio" name="reg_type" value="TEAM">
                Team
                <span class="small">We're a full team already</span>
              </label>
            </div>
            <div class="field-error">Pick one to continue.</div>
          </div>

          <div id="soloFields" hidden>
            <div class="field" data-field="member1_character">
              <label for="member1_character">Favourite character from the show</label>
              <select id="member1_character" name="member1_character">
                <option value="">Choose one</option>
                <?php foreach (character_options() as $c): ?>
                  <option value="<?php echo h($c); ?>"><?php echo h($c); ?></option>
                <?php endforeach; ?>
              </select>
              <div class="field-error">Pick your favourite character.</div>
            </div>
            <div class="field" id="member1_character_other_wrap" hidden data-field="member1_character_other">
              <label for="member1_character_other">Which character?</label>
              <input type="text" id="member1_character_other" name="member1_character_other" maxlength="40">
            </div>
          </div>

          <div class="step-actions">
            <button type="button" class="btn btn-outline prev-step">Back</button>
            <button type="button" class="btn btn-primary next-step">Continue</button>
          </div>
        </div>

        <!-- STEP 3 -->
        <div class="form-step" data-step="3">

          <!-- DUO -->
          <div id="duoStep" hidden>
            <h3>Your duo</h3>
            <div class="note-box">
              You two will be kept together and placed into a team with other players on the night.
              <strong>Each of you needs your own WhatsApp number and email ID.</strong>
            </div>
            <div class="member-card">
              <div class="member-head"><h4>You</h4></div>
              <div class="member-grid">
                <div class="field"><label>Full name</label><input type="text" data-mirror="member1_name" disabled></div>
                <div class="field"><label>WhatsApp number</label><input type="text" data-mirror="member1_phone" disabled></div>
                <div class="field"><label>Email</label><input type="text" data-mirror="member1_email" disabled></div>
                <div class="field">
                  <label for="member1_character_duo">Favourite character</label>
                  <select id="member1_character_duo" name="member1_character">
                    <option value="">Choose one</option>
                    <?php foreach (character_options() as $c): ?>
                      <option value="<?php echo h($c); ?>"><?php echo h($c); ?></option>
                    <?php endforeach; ?>
                  </select>
                </div>
              </div>
            </div>
            <div id="duoPartnerSlot"></div>
          </div>

          <!-- TEAM -->
          <div id="teamOnlyStep" hidden>
            <h3>Your team</h3>
            <div class="field" data-field="team_name">
              <label for="team_name">Team name</label>
              <input type="text" id="team_name" name="team_name" maxlength="60" placeholder="The One With The Quiz">
              <div class="hint">Keep it fun. Something worthy of Central Perk.</div>
              <div class="field-error">Give your team a name.</div>
            </div>

            <div class="note-box">
              You're team member 1. Teams need <?php echo (int) MIN_TEAM_SIZE; ?> to <?php echo (int) MAX_TEAM_SIZE; ?> players.
              <strong>Every team member must have their own WhatsApp number and email ID</strong> — no repeats, we use them to confirm each person.
            </div>
            <div class="team-size" id="teamSizeIndicator">Team size: 1/<?php echo (int) MAX_TEAM_SIZE; ?></div>

            <div id="membersContainer">
              <div class="member-card" data-member="1">
                <div class="member-head"><h4>Team member 1 — you</h4></div>
                <div class="member-grid">
                  <div class="field"><label>Full name</label><input type="text" data-mirror="member1_name" disabled></div>
                  <div class="field"><label>WhatsApp number</label><input type="text" data-mirror="member1_phone" disabled></div>
                  <div class="field"><label>Email</label><input type="text" data-mirror="member1_email" disabled></div>
                  <div class="field">
                    <label for="member1_character_team">Favourite character</label>
                    <select id="member1_character_team" name="member1_character">
                      <option value="">Choose one</option>
                      <?php foreach (character_options() as $c): ?>
                        <option value="<?php echo h($c); ?>"><?php echo h($c); ?></option>
                      <?php endforeach; ?>
                    </select>
                  </div>
                </div>
              </div>
            </div>

            <button type="button" class="add-member" id="addMemberBtn">+ Add team member</button>
          </div>

          <div class="step-actions">
            <button type="button" class="btn btn-outline prev-step">Back</button>
            <button type="button" class="btn btn-primary next-step">Continue</button>
          </div>
        </div>

        <!-- STEP 4 -->
        <div class="form-step" data-step="4">
          <h3>Check this over before you send it</h3>
          <div id="reviewSummary"></div>
          <p class="privacy-note">Sending this form means the organisers can contact you about this event and future Hangout Club nights. Your details are only used for that.</p>
          <div class="step-actions">
            <button type="button" class="btn btn-outline prev-step">Back</button>
            <button type="submit" class="btn btn-accent" id="submitBtn">Send registration</button>
          </div>
        </div>
      </form>
    </div>
    <?php endif; ?>
  </div>
</section>

<!-- ===================== COMMUNITY ===================== -->
<section class="community" id="community">
  <div class="container">
    <div class="inner glass reveal-zoom">
      <h2>Be first to hear about the next one</h2>
      <p>Karaokes, game nights, sports events and pub quizzes are next. The community gets the dates before anyone else.</p>
      <a href="<?php echo h(COMMUNITY_LINK); ?>" class="btn btn-accent" target="_blank" rel="noopener">Join the WhatsApp community</a>
    </div>
  </div>
</section>

<footer>
  <div class="container footer-inner reveal">
    <div class="footer-logos">
      <img class="thc" src="assets/images/thc-logo.png" alt="The Hangout Club">
      <img class="circulr" src="assets/images/circulr-logo.png" alt="Circulr Entertainment">
    </div>
    <div>&copy; <?php echo date('Y'); ?> Circulr Entertainment</div>
  </div>
</footer>

<div class="mobile-cta">
  <?php if ($regClosed): ?>
  <a href="<?php echo h(COMMUNITY_LINK); ?>" class="btn btn-accent btn-block" target="_blank" rel="noopener">Join the community</a>
  <?php else: ?>
  <a href="#register" class="btn btn-accent btn-block">Register now</a>
  <?php endif; ?>
</div>

<script>
  window.FRIENDS_CONFIG = {
    minTeamSize: <?php echo (int) MIN_TEAM_SIZE; ?>,
    maxTeamSize: <?php echo (int) MAX_TEAM_SIZE; ?>
  };
</script>
<script src="assets/js/script.js" defer></script>
</body>
</html>