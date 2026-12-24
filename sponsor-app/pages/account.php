<?php
page('Password & sign-in', 'account');
echo '<section class="card"><h2>Change your password</h2>' . form_open('my_password', [], 'fields one') . '<label>Current password<input type="password" name="old" required autocomplete="current-password"></label><label>New password<input type="password" name="password" required minlength="10" autocomplete="new-password"></label><button class="btn pri">Change it</button></form></section>' . (is_owner() ? '<p class="hint">Your username is <b>owner</b>.</p>' : ''); page_end();
