<?php
// Add someone, change their sign-in or access, switch them off, or delete them. Owner only.
$id = get_int('id');
$u = $id ? (q('SELECT * FROM erp_users WHERE id = ?', [$id])->fetch() ?: null) : null;
if ($id && !$u) { flash('That user isn’t in the ERP.', 'warn'); redirect('users'); }
$v = $u ?: ['name' => '', 'username' => '', 'active' => 1];
$can = $u ? access_load($u['perms']) : [];
$err = '';
$typed = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($u && post('act') === 'delete') {
        $pdo = db();
        $pdo->beginTransaction();
        bin_put('user', $u['username'], $u['name'], ['user' => $u]);
        q('DELETE FROM erp_users WHERE id = ?', [$id]);
        $pdo->commit();
        erp_log('user_deleted', $u['username']);
        flash($u['username'] . ' can no longer sign in, and is in the Bin. You can restore them for ' . BIN_DAYS . ' days.');
        redirect('users');
    }
    $v = ['name' => post('name', 120), 'username' => mb_strtolower(post('username', 60)), 'active' => isset($_POST['active']) ? 1 : 0];
    $in = [];
    foreach (is_array($_POST['perm'] ?? null) ? $_POST['perm'] : [] as $a => $ops) if (is_array($ops)) $in[$a] = array_map('strval', array_keys($ops));
    $can = access_clean($in);
    $typed = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $err = user_name_error($v['username'], $id);
    if (!$err && (!$u || $typed !== '')) $err = user_password_error($typed, $v['username']);
    if (!$err && $v['active'] && !$can) $err = 'Tick at least one section they can view.';
    if (!$err) {
        $vals = [$v['username'], $v['name'], access_json($can), $v['active']];
        if ($u) {
            q('UPDATE erp_users SET username = ?, name = ?, perms = ?, active = ? WHERE id = ?', array_merge($vals, [$id]));
            if ($typed !== '') q('UPDATE erp_users SET pass_hash = ?, pass_changed_at = NOW() WHERE id = ?', [password_hash($typed, PASSWORD_DEFAULT), $id]);
        } else {
            q('INSERT INTO erp_users (username, name, perms, active, pass_hash, created_at, pass_changed_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())', array_merge($vals, [password_hash($typed, PASSWORD_DEFAULT)]));
        }
        erp_log($u ? 'user_changed' : 'user_added', $v['username']);
        flash($u ? 'Saved ' . $v['username'] . '.' . ($typed !== '' ? ' The new password works now, and they have been signed out.' : ' Changes apply straight away.')
            : $v['username'] . ' can now sign in. Give them the password you typed: it isn’t shown again.');
        redirect('users');
    }
}
page_start($u ? 'Edit user' : 'Add user', 'users');
echo head_row('WHO CAN SIGN IN', $u ? ($u['name'] !== '' ? $u['name'] : $u['username']) : 'Add user', btn(url('users'), 'Back to users'));
if ($err) echo '<div class="flash err" role="alert">' . h($err) . '</div>';
?>
<form method="post" class="stack" autocomplete="off">
  <?= csrf_field() ?>
  <section class="card stack"><h2>Sign-in</h2>
    <div class="fields">
      <label>Name<input name="name" value="<?= h($v['name']) ?>" maxlength="120" required autocomplete="off"></label>
      <label>Username<input name="username" value="<?= h($v['username']) ?>" maxlength="60" required autocomplete="off" autocapitalize="none" spellcheck="false" class="mono"></label>
      <label><?= $u ? 'New password (leave empty to keep the current one)' : 'Password' ?><input name="password" value="<?= h($typed) ?>" maxlength="72" minlength="<?= USER_PASS_MIN ?>"<?= $u ? '' : ' required' ?> autocomplete="off" autocapitalize="none" spellcheck="false" class="mono" data-newpass>
        <span class="hint">At least <?= USER_PASS_MIN ?> characters. They can change it after signing in.</span></label>
      <div class="acc-make"><button type="button" class="btn sm" data-makepass>Suggest a password</button></div>
      <label class="check span2"><input type="checkbox" name="active" value="1"<?= $v['active'] ? ' checked' : '' ?>> Can sign in <span class="hint">Untick to switch off their access without deleting them.</span></label>
    </div>
  </section>
  <section class="card flush" data-perms>
    <div class="card-h acc-head"><h2>What they can do</h2><div class="row-actions"><button type="button" class="btn sm" data-preset="view">View everything</button><button type="button" class="btn sm" data-preset="all">Allow everything</button><button type="button" class="btn sm" data-preset="">Clear</button></div></div>
    <div class="tw"><table class="t acc"><thead><tr><th scope="col">Section</th><?php foreach (ACCESS_OPS as $l) echo '<th scope="col" class="c">' . $l . '</th>'; ?><th scope="col" class="c">All</th></tr></thead><tbody>
    <?php // the same pages, names and order as the menu. Clients and vendors are one list, so they share a row
    foreach (['' => ['dashboard']] + ERP_NAV_GROUPS as $group => $pages):
      $pages = array_filter(array_map(function ($a) { return $a === 'clients' ? 'parties' : $a; }, $pages), function ($a) { return $a !== 'vendors'; });
      if ($group !== '') echo '<tr class="acc-g"><th scope="colgroup" colspan="6">' . h($group) . '</th></tr>';
      foreach ($pages as $a):
        if (!isset(ACCESS_AREAS[$a])) { echo '<tr><th scope="row">' . h(ERP_NAV[$a]) . '</th><td class="c muted small" colspan="5">Only you</td></tr>'; continue; }
        [, $what, $ops] = ACCESS_AREAS[$a]; $label = ERP_NAV[$a]; ?>
      <tr><th scope="row"><?= h($label) ?><?= $what !== '' ? '<br><span class="muted small">' . h($what) . '</span>' : '' ?></th>
      <?php foreach (ACCESS_OPS as $o => $l) echo '<td class="c">' . (in_array($o, $ops, true) ? '<input type="checkbox" name="perm[' . $a . '][' . $o . ']" value="1" data-op="' . $o . '" aria-label="' . h($label . ': ' . strtolower($l)) . '"' . (in_array($o, $can[$a] ?? [], true) ? ' checked' : '') . '>' : '<span class="muted" aria-label="Not needed">–</span>') . '</td>'; ?>
      <td class="c"><?php if (count($ops) > 1): ?><input type="checkbox" data-rowall aria-label="<?= h($label) ?>: all"><?php endif; ?></td></tr>
    <?php endforeach; endforeach; ?></tbody></table></div>
    <div class="card-f"><p class="hint">View alone means view only. Anything they delete goes to the Bin, which only you can open. To add new clients, vendors or artists while making invoices and bills, they also need Add for those sections.</p></div>
  </section>
  <div class="actions"><button class="btn pri" type="submit" name="act" value="save"><?= $u ? 'Save user' : 'Add user' ?></button></div>
</form>
<?php if ($u): ?><form method="post" data-confirm="<?= h('Delete ' . $u['username'] . '? They are signed out at once. You can restore them from the Bin for ' . BIN_DAYS . ' days.') ?>"><?= csrf_field() ?><input type="hidden" name="act" value="delete"><button class="btn danger" type="submit">Delete user</button></form><?php endif;
page_end();
