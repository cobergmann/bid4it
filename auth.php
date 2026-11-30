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
        return ['userId' => $_SESSION['userId'], 'username' => $_SESSION['username'], 'isSeller' => $_SESSION['isSeller'], 'isBuyer' => $_SESSION['isBuyer'], 'isAdmin' => $_SESSION['isAdmin']];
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

function is_admin()
{
    return is_logged_in() && !empty($_SESSION['isAdmin']);
}

function require_login()
{
    if (!is_logged_in()) {
        $_SESSION['flash'] = 'You need to be logged in.';
        header('Location: index.php');
        exit;
    }
}

function require_seller()
{
    require_login();
    if (!is_seller()) {
        $_SESSION['flash'] = 'A seller account is required for this.';
        header('Location: browse.php');
        exit;
    }
}

function require_buyer()
{
    require_login();
    if (!is_buyer()) {
        $_SESSION['flash'] = 'A buyer account is required for this.';
        header('Location: browse.php');
        exit;
    }
}

function require_admin()
{
    require_login();
    if (!is_admin()) {
        $_SESSION['flash'] = 'An admin account is required for this.';
        header('Location: browse.php');
        exit;
    }
}
