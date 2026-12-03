<?php
require_once __DIR__ . '/auth.php';
require_login();

require_once __DIR__ . '/db_connection.php';


// Create a token to protect the form
if (!isset($_SESSION['notification_token'])) {
    $_SESSION['notification_token'] = bin2hex(random_bytes(16));
}

// Mark a notification as read
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';

    if (!is_string($token) ||
        !hash_equals($_SESSION['notification_token'], $token)) {
        http_response_code(403);
        exit('Invalid request.');
    }

    $notificationId = filter_var(
        $_POST['notificationId'] ?? null,
        FILTER_VALIDATE_INT
    );

    if ($notificationId && $notificationId > 0) {
        $query = <<<SQL
            UPDATE Notification
            SET seenAt = NOW()
            WHERE notificationId = ?
              AND userId = ?
              AND seenAt IS NULL
            SQL;
        $stmt = $pdo->prepare($query);

        $stmt->execute([
            $notificationId,
            $_SESSION['userId']
        ]);
    }

    header('Location: notifications.php');
    exit;
}

// 1. Get notifications for the logged-in user
$query = <<<SQL
    SELECT n.notificationId,
           COALESCE(n.auctionId, b.auctionId) AS auctionId,
           n.notificationTitle,
           n.notificationMessage,
           n.createdAt,
           n.seenAt
    FROM Notification n
    LEFT JOIN Bid b ON n.bidId = b.bidId
    WHERE n.userId = ?
    ORDER BY n.createdAt DESC, n.notificationId DESC
    SQL;
$stmt = $pdo->prepare($query);

$stmt->execute([$_SESSION['userId']]);
$notifications = $stmt->fetchAll(PDO::FETCH_ASSOC);

include_once __DIR__ . '/header.php';
?>

<div class="container my-5">

    <h2 class="mb-4">My Notifications</h2>

    <?php if (empty($notifications)): ?>

        <p class="text-muted">You have no notifications yet.</p>

    <?php else: ?>

        <?php foreach ($notifications as $notification): ?>

            <div class="card mb-3">
                <div class="card-body">

                    <h5 class="card-title">
                        <?php echo htmlspecialchars(
                            $notification['notificationTitle'],
                            ENT_QUOTES,
                            'UTF-8'
                        ); ?>

                        <?php if ($notification['seenAt'] === null): ?>
                            <span class="badge badge-primary">Unread</span>
                        <?php endif; ?>
                    </h5>

                    <p class="card-text">
                        <?php echo nl2br(htmlspecialchars(
                            $notification['notificationMessage'],
                            ENT_QUOTES,
                            'UTF-8'
                        )); ?>
                    </p>

                    <small class="text-muted">
                        <?php echo date(
                            'j M Y H:i',
                            strtotime($notification['createdAt'])
                        ); ?>
                    </small>

<div class="mt-3 d-flex align-items-center">

    <?php if (!empty($notification['auctionId'])): ?>

        <a class="btn btn-outline-primary btn-sm mr-2"
           href="listing.php?item_id=<?php echo (int) $notification['auctionId']; ?>">
            View auction
        </a>

    <?php endif; ?>

    <?php if ($notification['seenAt'] === null): ?>

        <form method="POST" action="notifications.php">
            <input type="hidden"
                   name="notificationId"
                   value="<?php echo (int) $notification['notificationId']; ?>">

            <input type="hidden"
                   name="token"
                   value="<?php echo htmlspecialchars(
                       $_SESSION['notification_token'],
                       ENT_QUOTES,
                       'UTF-8'
                   ); ?>">

            <button type="submit" class="btn btn-outline-primary btn-sm">
                Mark as read
            </button>
        </form>

    <?php endif; ?>

</div>

                </div>
            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

<?php include_once __DIR__ . '/footer.php'; ?>
