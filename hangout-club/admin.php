<?php
/**
 * admin.php — organiser dashboard.
 * Reads the local ledger (the same source of truth used for capacity
 * checks), so it's accurate even if a Google Sheets sync failed.
 * This is the only place the registration IDs are shown.
 */

define('FRIENDS_APP', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/google-sheets.php';

friends_start_session();

$loginError = '';

$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
$syncNotice = '';

if (isset($_POST['admin_password'])) {
    $lockedFor = admin_locked_minutes($ip);
    if ($lockedFor > 0) {
        $loginError = 'Too many wrong passwords. Try again in ' . $lockedFor . ' minute' . ($lockedFor === 1 ? '' : 's') . '.';
    } elseif (!csrf_validate($_POST['csrf_token'] ?? '')) {
        $loginError = 'That session expired. Try again.';
    } elseif (ADMIN_PASSWORD_HASH !== '' && password_verify($_POST['admin_password'], ADMIN_PASSWORD_HASH)) {
        admin_record_attempt($ip, true);
        session_regenerate_id(true);
        $_SESSION[ADMIN_SESSION_NAME] = true;
    } else {
        admin_record_attempt($ip, false);
        $loginError = 'That password is incorrect.';
    }
}

// Resend registrations that never reached the Google Sheet.
if (SHEET_RESEND_ENABLED && !empty($_SESSION[ADMIN_SESSION_NAME]) && isset($_POST['resend_missing'])) {
    if (!csrf_validate($_POST['csrf_token'] ?? '')) {
        $syncNotice = 'That session expired. Try again.';
    } else {
        $ledger = read_registrations();
        $missing = array_flip(unsynced_registration_ids($ledger));
        $sent = []; $failed = [];
        foreach ($ledger['entries'] as $e) {
            if (!isset($missing[$e['registration_id']])) { continue; }
            if (push_to_google_sheets(rows_for_entry($e))) { $sent[] = $e['registration_id']; } else { $failed[] = $e['registration_id']; }
        }
        if ($sent) { mark_synced($sent, true); }
        if ($failed) { mark_synced($failed, false); }
        $syncNotice = ($sent ? 'Sent to the sheet: ' . implode(', ', $sent) . '. ' : '')
                    . ($failed ? 'Still failing: ' . implode(', ', $failed) . ' (details in data/error.log).' : '')
                    ?: 'Nothing to send.';
    }
}

if (isset($_GET['logout'])) {
    unset($_SESSION[ADMIN_SESSION_NAME]);
    header('Location: admin.php');
    exit;
}

$isLoggedIn = !empty($_SESSION[ADMIN_SESSION_NAME]);
$token = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Registrations | The Hangout Club</title>
<meta name="robots" content="noindex, nofollow">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
<link rel="stylesheet" href="/site/theme.css">
</head>
<body class="admin-body">

<?php if (!$isLoggedIn): ?>

  <div class="login-shell glass">
    <img src="assets/images/thc-logo.png" alt="The Hangout Club">
    <h2>Organiser login</h2>
    <?php if ($loginError): ?><div class="alert error"><?php echo h($loginError); ?></div><?php endif; ?>
    <form method="POST">
      <input type="hidden" name="csrf_token" value="<?php echo h($token); ?>">
      <input type="password" name="admin_password" placeholder="Password" required autofocus>
      <button type="submit" class="btn btn-primary btn-block">Log in</button>
    </form>
  </div>

<?php else:
    $ledger = read_registrations();
    $unsynced = unsynced_registration_ids($ledger);
    $stats = get_capacity_stats($ledger);
    $entries = $ledger['entries'] ?? [];

    $rows = [];
    foreach ($entries as $entry) {
        foreach ($entry['participants'] as $p) {
            $rows[] = [
                'registration_id' => $entry['registration_id'],
                'type' => $entry['type'],
                'team_name' => $entry['team_name'] ?: '—',
                'name' => $p['name'],
                'phone' => $p['phone'],
                'email' => $p['email'],
                'character' => $p['character'],
                'status' => $entry['status'] ?? 'Pending',
            ];
        }
    }

    $totalParticipants = count($rows);
    $teamRegistrations = count(array_filter($entries, function ($e) { return $e['type'] === 'TEAM'; }));
?>

  <div class="admin-wrap">
    <div class="admin-top">
      <img src="assets/images/thc-logo.png" alt="The Hangout Club">
      <a href="admin.php?logout=1" class="btn btn-outline" style="padding:9px 18px; min-height:auto; font-size:.85rem;">Log out</a>
    </div>

    <h1><?php echo h(EVENT_NAME); ?> — registrations</h1>

    <div class="admin-stats">
      <div class="admin-stat"><div class="value"><?php echo h($stats['total_teams_reserved']); ?>/<?php echo h(MAX_TEAMS); ?></div><div class="label">Team slots used</div></div>
      <div class="admin-stat"><div class="value"><?php echo h($totalParticipants); ?></div><div class="label">Participants</div></div>
      <div class="admin-stat"><div class="value"><?php echo h($stats['solo_participants']); ?></div><div class="label">To be allotted (solo + duo)</div></div>
      <div class="admin-stat"><div class="value"><?php echo h($teamRegistrations); ?></div><div class="label">Full-team registrations</div></div>
      <div class="admin-stat"><div class="value"><?php echo h($stats['slots_remaining']); ?></div><div class="label">Slots remaining</div></div>
    </div>

    <?php if ($syncNotice): ?><div class="alert"><?php echo h($syncNotice); ?></div><?php endif; ?>
    <?php if ($unsynced): ?>
      <form method="POST" class="alert error" style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;">
        <span><?php echo count($unsynced); ?> registration<?php echo count($unsynced) === 1 ? ' is' : 's are'; ?> missing from the Google Sheet: <?php echo h(implode(', ', $unsynced)); ?></span>
        <input type="hidden" name="csrf_token" value="<?php echo h($token); ?>">
        <?php if (SHEET_RESEND_ENABLED): ?>
        <button type="submit" name="resend_missing" value="1" class="btn btn-primary" style="padding:9px 18px;min-height:auto;font-size:.85rem;">Send them to the sheet</button>
        <?php endif; ?>
      </form>
    <?php endif; ?>

    <div class="admin-filters">
      <input type="text" id="filterName" placeholder="Search name…">
      <input type="text" id="filterTeam" placeholder="Search team…">
      <select id="filterType">
        <option value="">All types</option>
        <option value="SOLO">Solo</option>
        <option value="DUO">Duo</option>
        <option value="TEAM">Team</option>
      </select>
      <select id="filterCharacter">
        <option value="">All characters</option>
        <?php foreach (character_options() as $c): ?>
          <option value="<?php echo h($c); ?>"><?php echo h($c); ?></option>
        <?php endforeach; ?>
      </select>
      <select id="filterStatus">
        <option value="">All statuses</option>
        <option value="Pending">Pending</option>
        <option value="Confirmed">Confirmed</option>
      </select>
    </div>

    <div class="admin-table-wrap">
      <table class="admin-table" id="regTable">
        <thead>
          <tr><th>Reg ID</th><th>Type</th><th>Team</th><th>Name</th><th>Phone</th><th>Email</th><th>Character</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $r): ?>
          <tr data-name="<?php echo h(strtolower($r['name'])); ?>"
              data-team="<?php echo h(strtolower($r['team_name'])); ?>"
              data-type="<?php echo h($r['type']); ?>"
              data-character="<?php echo h($r['character']); ?>"
              data-status="<?php echo h($r['status']); ?>">
            <td class="admin-id"><?php echo h($r['registration_id']); ?></td>
            <td><?php echo h($r['type']); ?></td>
            <td><?php echo h($r['team_name']); ?></td>
            <td><?php echo h($r['name']); ?></td>
            <td><?php echo h($r['phone']); ?></td>
            <td><?php echo h($r['email']); ?></td>
            <td><?php echo h($r['character']); ?></td>
            <td><?php echo h($r['status']); ?></td>
          </tr>
          <?php endforeach; ?>
          <?php if (empty($rows)): ?>
          <tr><td colspan="8" style="text-align:center; color:var(--navy-40); padding:26px;">No registrations yet. They'll appear here as they come in.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <script>
    (function () {
      var f = {
        name: document.getElementById('filterName'),
        team: document.getElementById('filterTeam'),
        type: document.getElementById('filterType'),
        character: document.getElementById('filterCharacter'),
        status: document.getElementById('filterStatus')
      };
      var rows = [].slice.call(document.querySelectorAll('#regTable tbody tr[data-name]'));

      function apply() {
        var n = f.name.value.toLowerCase(), t = f.team.value.toLowerCase();
        rows.forEach(function (row) {
          var show = row.dataset.name.indexOf(n) !== -1 &&
                     row.dataset.team.indexOf(t) !== -1 &&
                     (!f.type.value || row.dataset.type === f.type.value) &&
                     (!f.character.value || row.dataset.character === f.character.value) &&
                     (!f.status.value || row.dataset.status === f.status.value);
          row.style.display = show ? '' : 'none';
        });
      }
      Object.keys(f).forEach(function (k) {
        f[k].addEventListener('input', apply);
        f[k].addEventListener('change', apply);
      });
    })();
  </script>

<?php endif; ?>

</body>
</html>
