<?php
// Everyone who can sign in, and what each may do. Owner only.
$rows = q('SELECT * FROM erp_users ORDER BY active DESC, name, username')->fetchAll();
page_start('Users', 'users');
echo head_row('WHO CAN SIGN IN', 'Users', btn(url('user_edit'), '+ Add user', true));
$link = (strncmp(session_name(), '__Host', 6) === 0 ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '') . url('login', ['team' => '1']);
?>
<p class="lead">Add people and choose what each can view, add, edit or delete. They sign in with a username and password, no phone code. Settings, Users and the Bin stay with you.</p>
<section class="card flush">
<?php if (!$rows): ?><p class="empty">No users yet. Only you can sign in.</p><?php else: ?>
<div class="tw"><table class="t"><thead><tr><th scope="col">Name</th><th scope="col">Username</th><th scope="col">Access</th><th scope="col">Last sign-in</th><th scope="col">Status</th><th scope="col"><span class="sr">Actions</span></th></tr></thead><tbody>
<?php foreach ($rows as $r): $can = access_clean(json_decode($r['perms'], true)); ?>
<tr class="<?= $r['active'] ? '' : 'offrow' ?>"><th scope="row"><a href="<?= h(url('user_edit', ['id' => $r['id']])) ?>"><?= h($r['name'] !== '' ? $r['name'] : $r['username']) ?></a></th><td class="mono"><?= h($r['username']) ?></td>
<td class="acc-cell"><?php if (!$can) echo '<span class="muted">Nothing yet</span>'; foreach ($can as $a => $ops) echo '<div class="small">' . h(ACCESS_AREAS[$a][0]) . ': <span class="muted">' . h(user_ops_text($ops)) . '</span></div>'; ?></td>
<td class="nowrap"><?= $r['last_login'] ? h(date('j M Y, H:i', strtotime($r['last_login']))) : 'Never' ?></td>
<td><span class="chip <?= $r['active'] ? 's-paid' : 's-cancelled' ?>"><?= $r['active'] ? 'On' : 'Off' ?></span></td>
<td><a class="small" href="<?= h(url('user_edit', ['id' => $r['id']])) ?>">Edit</a></td></tr>
<?php endforeach; ?></tbody></table></div><?php endif; ?>
</section>
<section class="card stack"><h2>Where they sign in</h2><p>Send them this link with their username and password: <code class="key"><?= h($link) ?></code></p></section>
<?php
page_end();
