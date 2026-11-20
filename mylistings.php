<?php
require_once __DIR__ . '/auth.php';
require_seller();
include_once 'header.php';
require 'utilities.php';
?>

<div class="container">

<h2 class="my-3">My listings</h2>

<?php
// This page is for showing a user the auction listings they've made.
// It will be pretty similar to browse.php, except there is no search bar.
// This can be started after browse.php is working with a database.
// Feel free to extract out useful functions from browse.php and put them in
// the shared "utilities.php" where they can be shared by multiple files.

// TODO: Perform a query to pull up their auctions.

// TODO: Loop through results and print them out as list items.

?>

<?php include_once ('footer.php') ?>
