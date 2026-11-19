<?php

// start the session if not started already
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function is_logged_in()
{
    return isset($_SESSION['userId']);
}

function current_user()
{
    if (is_logged_in()) {
        return ['userId' => $_SESSION['userId'], 'username' => $_SESSION['username'], 'isSeller' => $_SESSION['isSeller'], 'isBuyer' => $_SESSION['isBuyer']];
    } else {
        return null;
    }
}

function is_seller()
{
    return is_logged_in() && !empty($_SESSION['isSeller']);
}

function is_buyer()
{
    return is_logged_in() && !empty($_SESSION['isBuyer']);
}
