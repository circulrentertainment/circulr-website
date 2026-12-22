<?php
/**
 * Circulr private settings. TEMPLATE ONLY: holds no real values.
 *
 * The live copy is ~/circulr-private/config.php on the server, outside public_html,
 * so the website can never serve it and it never goes into GitHub.
 * The first deploy creates it from this template; fill it in with cPanel → File Manager.
 */
return [
    // cPanel → MySQL Database Wizard. Leave 'name' empty until the database exists:
    // bookings still reach the Google Sheet and your email meanwhile.
    'db' => [
        'host' => 'localhost',
        'name' => '',   // e.g. cpaneluser_circulr
        'user' => '',   // e.g. cpaneluser_web
        'pass' => '',
    ],

    // Booking emails
    'mail' => [
        'notify' => '',   // where new booking requests are sent
        'from'   => '',   // an address on your domain, e.g. noreply@circulrentertainment.com
    ],

    // Optional copy of each booking in the Google Sheet (Apps Script web-app URL). Empty = off.
    'sheet_url' => '',

    // Random text used to scramble visitor IP addresses before they are stored (for spam limits).
    // The deploy fills this in automatically.
    'salt' => '',

    // Sites allowed to send bookings to the API.
    'allowed_origins' => ['https://circulrentertainment.com', 'https://www.circulrentertainment.com'],
];
