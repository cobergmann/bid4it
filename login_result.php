<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db_connection.php';

$email = $_POST['email'] ?? '';
$password = $_POST['password'] ?? '';

$query = <<<SQL
    SELECT userId, username, passwordHash, isSeller, isBuyer, isAdmin
    FROM User
    WHERE email = ?
    SQL;
$stmt = $pdo->prepare($query);
$stmt->execute([$email]);
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($user) {  // user exists
    if (password_verify($password, $user['passwordHash'])) {
        session_regenerate_id(true);
        $_SESSION['userId'] = $user['userId'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['isSeller'] = (bool) $user['isSeller'];  // bool expected by current_user()
        $_SESSION['isBuyer'] = (bool) $user['isBuyer'];  // bool expected by current_user()
        $_SESSION['isAdmin'] = (bool) $user['isAdmin'];  // bool expected by current_user()
        header('Location: index.php');
        exit;
    }
}

?>
<?php include_once 'header.php'; ?>
<div class="container my-5">
    <div class="text-center">Email or password incorrect.</div>
</div>

<?php include_once 'footer.php'; ?>
