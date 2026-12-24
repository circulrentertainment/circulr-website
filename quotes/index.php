<?php
// Circulr Quotes: the quote sheet pages as a phone app. All code lives outside public_html in ~/circulr-app/erp.
define('ERP_APP', true);
require dirname(__DIR__, 2) . '/circulr-app/erp/erp.php';
erp_main();
