<?php
require_once __DIR__ . '/auth.php';

// Count unread notifications for the logged-in user
$unreadCount = 0;

if (is_logged_in()) {
    require_once __DIR__ . '/db_connection.php';

    $query = <<<SQL
        SELECT COUNT(*)
        FROM Notification
        WHERE userId = ? AND seenAt IS NULL
        SQL;
    $stmt = $pdo->prepare($query);

    $stmt->execute([$_SESSION['userId']]);
    $unreadCount = (int) $stmt->fetchColumn();
}
?>

<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, shrink-to-fit=no">

  <!-- Bootstrap and FontAwesome CSS -->
  <link rel="stylesheet" href="css/bootstrap.min.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/4.7.0/css/font-awesome.min.css">

  <!-- Custom CSS file -->
  <link rel="stylesheet" href="css/custom.css">

  <title>bid4it</title>
</head>


<body>

<!-- Navbars -->
<nav class="navbar navbar-expand-lg navbar-light bg-light mx-2">
  <a class="navbar-brand" href="browse.php">bid4it</a>
  <ul class="navbar-nav ml-auto">

    <?php if (is_logged_in()): ?>
      <li class="nav-item">
        <a class="nav-link" href="notifications.php" aria-label="Notifications">
          Notifications <i class="fa fa-bell" aria-hidden="true"></i>

          <?php if ($unreadCount > 0): ?>
            <span class="badge badge-danger">
              <?php echo $unreadCount; ?>
            </span>
          <?php endif; ?>
        </a>
      </li>
    <?php endif; ?>

    <li class="nav-item">

<?php
// Displays either login or logout on the right, depending on user's
// current status (session).
if (is_logged_in()) {
    echo '<a class="nav-link" href="logout.php">Logout</a>';
} else {
    echo '<button type="button" class="btn nav-link" data-toggle="modal" data-target="#loginModal">Login</button>';
}
?>

    </li>
  </ul>
</nav>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark">
  <ul class="navbar-nav align-middle">
	<li class="nav-item mx-1">
      <a class="nav-link" href="browse.php">Browse</a>
    </li>
<?php
if (is_buyer()) {
    echo ("
\t<li class=\"nav-item mx-1\">
      <a class=\"nav-link\" href=\"mybids.php\">My Bids</a>
    </li>
\t<li class=\"nav-item mx-1\">
      <a class=\"nav-link\" href=\"mywatchlist.php\">My Watchlist</a>
    </li>
\t<li class=\"nav-item mx-1\">
      <a class=\"nav-link\" href=\"recommendations.php\">Recommended</a>
    </li>");
}

if (is_seller()) {
    echo ("
\t<li class=\"nav-item mx-1\">
      <a class=\"nav-link\" href=\"mylistings.php\">My Listings</a>
    </li>
\t<li class=\"nav-item mx-1\">
      <a class=\"nav-link\" href=\"reviews.php\">My Reviews</a>
    </li>
\t<li class=\"nav-item ml-3\">
      <a class=\"nav-link btn border-light\" href=\"create_auction.php\">+ Create auction</a>
    </li>");
}
if (is_admin()) {
    echo ("
\t<li class=\"nav-item mx-1\">
      <a class=\"nav-link\" href=\"admin.php\">Admin Console</a>
    </li>");
}
?>
  </ul>
</nav>

<?php
if (isset($_SESSION['flash'])) {
    $type = $_SESSION['flash_type'] ?? 'success';
    echo '<div class="container my-3">'
        . '<div class="alert alert-' . $type . '" role="alert">'
        . htmlspecialchars($_SESSION['flash'])
        . '</div></div>';
    unset($_SESSION['flash'], $_SESSION['flash_type']);
}
?>

<!-- Login modal -->
<div class="modal fade" id="loginModal">
  <div class="modal-dialog">
    <div class="modal-content">

      <!-- Modal Header -->
      <div class="modal-header">
        <h4 class="modal-title">Login</h4>
      </div>

      <!-- Modal body -->
      <div class="modal-body">
        <form method="POST" action="login_result.php">
          <div class="form-group">
            <label for="email">Email</label>
            <input type="text" class="form-control" id="email" placeholder="Email" name="email">
          </div>
          <div class="form-group">
            <label for="password">Password</label>
            <input type="password" class="form-control" id="password" placeholder="Password" name="password">
          </div>
          <button type="submit" class="btn btn-primary form-control">Sign in</button>
        </form>
        <div class="text-center">or <a href="register.php">create an account</a></div>
      </div>

    </div>
  </div>
</div> <!-- End modal -->
