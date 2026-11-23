<?php

require_once __DIR__ . '/auth.php';  // get the session

session_unset();  // clears the whole session array
setcookie(session_name(), '', time() - 360);
session_destroy();

// Redirect to index
header('Location: index.php');
exit;
