<?php
define('FRIENDS_APP', true);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/functions.php';

friends_start_session();

// The session flag proves a real submission happened (so /success.php can't
// just be typed into the address bar). The ID itself is deliberately not
// shown to the registrant — the organiser sees it in admin.php.
if (empty($_SESSION['last_registration_id'])) {
    header('Location: index.php');
    exit;
}
unset($_SESSION['last_registration_id']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>You're on the list | The Hangout Club</title>
<meta name="robots" content="noindex">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Montserrat:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/style.css">
<link rel="stylesheet" href="/site/theme.css">
</head>
<body>

<header class="topbar">
  <div class="topbar-inner">
    <a href="index.php" aria-label="The Hangout Club"><img class="mark" src="assets/images/thc-logo.png" alt="The Hangout Club"></a>
  </div>
</header>

<main class="success"><div class="inner glass">
  <span class="dots" aria-hidden="true"><i></i><i></i><i></i></span>
  <h1>The one where you registered</h1>
  <p class="lead">You're on our list.</p>
  <p>Keep an eye on your phone and email — we'll message you to confirm your spot and sort out the details. A spot isn't locked in until we've spoken to you.</p>
  <p class="limit">Only <?php echo (int) MAX_TEAMS; ?> teams are playing.</p>

  <div class="actions">
    <a href="<?php echo h(COMMUNITY_LINK); ?>" class="btn btn-accent" target="_blank" rel="noopener">Join the WhatsApp community</a>
    <a href="index.php" class="btn btn-outline">Back to the event</a>
  </div>
</div></main>

<footer>
  <div class="container footer-inner">
    <div class="footer-logos">
      <img class="thc" src="assets/images/thc-logo.png" alt="The Hangout Club">
      <img class="circulr" src="assets/images/circulr-logo.png" alt="Circulr Entertainment">
    </div>
    <div>&copy; <?php echo date('Y'); ?> Circulr Entertainment</div>
  </div>
</footer>

</body>
</html>
