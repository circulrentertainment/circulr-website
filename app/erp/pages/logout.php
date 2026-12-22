<?php
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    erp_log('signed_out');
    erp_sign_out();
}
redirect('login');
