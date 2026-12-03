<?php
require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/auth.php';

$accountType = is_array($_POST['accountType'] ?? null) ? $_POST['accountType'] : [];
$firstName = trim($_POST['firstName'] ?? '');
$lastName = trim($_POST['lastName'] ?? '');
$username = trim($_POST['username'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));
$password = $_POST['password'] ?? '';
$passwordConfirmation = $_POST['passwordConfirmation'] ?? '';

$oldInput = ['accountType' => $accountType, 'firstName' => $firstName, 'lastName' => $lastName, 'username' => $username, 'email' => $email];
$_SESSION['oldInput'] = $oldInput;
$errors = [];

if ($firstName === '') {
    $errors['firstName'] = 'First name is required.';
} elseif (mb_strlen($firstName) > 50) {
    $errors['firstName'] = 'First name cannot exceed 50 characters.';
}

if ($lastName === '') {
    $errors['lastName'] = 'Last name is required.';
} elseif (mb_strlen($lastName) > 50) {
    $errors['lastName'] = 'Last name cannot exceed 50 characters.';
}

if ($username === '') {
    $errors['username'] = 'Username is required.';
} elseif (mb_strlen($username) > 64) {
    $errors['username'] = 'Username cannot exceed 64 characters.';
}

if ($email === '') {
    $errors['email'] = 'Email is required.';
} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $errors['email'] = 'Email is not valid.';
} elseif (mb_strlen($email) > 255) {
    $errors['email'] = 'Email cannot exceed 255 characters.';
}

if ($password === '') {
    $errors['password'] = 'Password is required.';
} elseif (mb_strlen($password) < 8) {
    $errors['password'] = 'Password must be at least 8 characters.';
}

if ($passwordConfirmation === '') {
    $errors['passwordConfirmation'] = 'Password confirmation is required.';
} elseif ($password !== $passwordConfirmation) {
    $errors['passwordConfirmation'] = 'Passwords do not match.';
}

if (!$accountType) {
    $errors['accountType'] = 'Select at least one account type.';
} else if (array_diff($accountType, ['buyer', 'seller'])) {
    $errors['accountType'] = 'Invalid account type.';
}

if (!isset($errors['email'])) {  // does not call if the input is known to be bad
    $query = <<<SQL
        SELECT 1
        FROM User
        WHERE email = ?
        SQL;
    $stmt = $pdo->prepare($query);
    $stmt->execute([$email]);
    $exists = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($exists) {
        $errors['email'] = 'Email already registered.';
    }
}
if (!isset($errors['username'])) {  // does not call if the input is known to be bad
    $query = <<<SQL
        SELECT 1
        FROM User
        WHERE username = ?
        SQL;
    $stmt = $pdo->prepare($query);
    $stmt->execute([$username]);
    $exists = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($exists) {
        $errors['username'] = 'Username already taken.';
    }
}

if ($errors) {
    $_SESSION['errors'] = $errors;
    header('Location: register.php');
    exit;
}

$passwordHash = password_hash($password, PASSWORD_BCRYPT);

$query = <<<SQL
    INSERT INTO User
        (username, email, firstName, lastName, passwordHash, isSeller, isBuyer)
    VALUES (?, ?, ?, ?, ?, ?, ?)
    SQL;
$stmt = $pdo->prepare($query);
try {
    $stmt->execute([$username, $email, $firstName, $lastName, $passwordHash, (int) in_array('seller', $accountType, true), (int) in_array('buyer', $accountType, true)]);
} catch (PDOException $e) {  // only thrown if username/ email taken since above SELECT checks
    if ($e->errorInfo[1] === 1062) {
        echo 'Error: This username or email was just taken.';
        exit;
    }
    throw $e;
}

$_SESSION['flash'] = 'Account created. You can now log in.';
header('Location: index.php');
exit;

?>
