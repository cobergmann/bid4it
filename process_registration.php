<?php
require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/auth.php';

$accountType = $_POST['accountType'] ?? '';
$firstName = trim($_POST['firstName'] ?? '');
$lastName = trim($_POST['lastName'] ?? '');
$username = trim($_POST['username'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';
$passwordConfirmation = $_POST['passwordConfirmation'] ?? '';

$errors = [];

if ($firstName === '') {
    $errors[] = 'First name is required.';
}
if ($lastName === '') {
    $errors[] = 'Last name is required.';
}
if ($username === '') {
    $errors[] = 'Username is required.';
}
if ($email === '') {
    $errors[] = 'Email is required.';
}

if ($password === '') {
    $errors[] = 'Password is required.';
}
if ($passwordConfirmation === '') {
    $errors[] = 'Password confirmation is required.';
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors[] = 'Email is not valid.';
}

if (mb_strlen($firstName) > 50) {
    $errors[] = 'First name cannot exceed 50 characters.';
}
if (mb_strlen($lastName) > 50) {
    $errors[] = 'Last name cannot exceed 50 characters.';
}
if (mb_strlen($username) > 64) {
    $errors[] = 'Username cannot exceed 64 characters.';
}
if (mb_strlen($email) > 255) {
    $errors[] = 'Email cannot exceed 255 characters.';
}
if (mb_strlen($password) < 8) {
    $errors[] = 'Password must be at least 8 characters.';
}

if ($password !== $passwordConfirmation) {
    $errors[] = 'Passwords do not match.';
}

if (!in_array($accountType, ['buyer', 'seller'], true)) {
    $errors[] = 'Invalid account type.';
}

if (!$errors) {  // does not call if the input is known to be bad
    $query = 'SELECT 1 FROM User WHERE email = ?';
    $stmt = $pdo->prepare($query);
    $stmt->execute([$email]);
    $exists = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($exists) {
        $errors[] = 'Email already registered.';
    }

    $query = 'SELECT 1 FROM User WHERE username = ?';
    $stmt = $pdo->prepare($query);
    $stmt->execute([$username]);
    $exists = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($exists) {
        $errors[] = 'Username already taken.';
    }
}

if ($errors) {
    // TODO show all errors
    exit;
}

$passwordHash = password_hash($password, PASSWORD_BCRYPT);

$query = 'INSERT INTO User (username, email, firstName, lastName, passwordHash, isSeller, isBuyer) VALUES (?, ?, ?, ?, ?, ?, ?)';
$stmt = $pdo->prepare($query);
try {
    $stmt->execute([$username, $email, $firstName, $lastName, $passwordHash, (int) ($accountType === 'seller'), (int) ($accountType === 'buyer')]);
} catch (PDOException $e) {  // only thrown if username/ email taken since above SELECT checks
    if ($e->errorInfo[1] === 1062) {
        echo 'Error: This username or email is already taken.';
        exit;
    }
    throw $e;
}

$_SESSION['flash'] = 'Account created. You can now log in.';
header('Location: index.php');
exit;

?>
