<?php
// The people the owner lets into the ERP.

const USER_PASS_MIN = 10;

function user_password_error(string $pw, string $username): string
{
    if (mb_strlen($pw) < USER_PASS_MIN) return 'Use a password of at least ' . USER_PASS_MIN . ' characters.';
    if (strlen($pw) > 72) return 'Use a password of up to 72 characters.';
    $l = mb_strtolower($pw);
    if ($username !== '' && strpos($l, $username) !== false) return 'The password can’t contain the username.';
    if (count(array_unique(str_split($l))) < 5 || preg_match('/^(password|qwerty|abcdef|123456|circulr)[\W\d]*$/', $l)) return 'That password is too easy to guess. Try a few random words.';
    return '';
}

function user_name_error(string $n, int $id): string
{
    if (!preg_match('/^[a-z0-9][a-z0-9._@-]{2,59}$/', $n)) return 'The username needs at least 3 characters: letters, numbers, dots, dashes, @ or _.';
    if (q('SELECT COUNT(*) FROM erp_users WHERE username = ? AND id <> ?', [$n, $id])->fetchColumn()) return 'That username is already taken.';
    return '';
}

/** "View only" or "View, add, edit". */
function user_ops_text(array $ops): string
{
    if ($ops === ['view']) return 'View only';
    return ucfirst(implode(', ', array_map('strtolower', array_intersect_key(ACCESS_OPS, array_flip($ops)))));
}
