<?php

// TODO: Extract $_POST variables, check they're OK, and attempt to login.
// Notify user of success/failure and redirect/give navigation options.

// For now, I will just set session variables and redirect.

require_once __DIR__ . '/auth.php';

// echo ('<div class="text-center">You are now logged in! You will be redirected shortly.</div>');
echo ('<div class="text-center">This just sets session variables. no login implemented yet.</div>');
// Redirect to index after 5 seconds
header('refresh:5;url=index.php');

?>
