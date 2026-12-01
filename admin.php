<?php
require_once __DIR__ . '/auth.php';
require_admin();

require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/utilities.php';

// Create a token to protect the forms (same approach as notifications.php)
if (!isset($_SESSION['admin_token'])) {
    $_SESSION['admin_token'] = bin2hex(random_bytes(16));
}

// Deletions arrive as POSTs so they cannot be triggered by a link or a refresh
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['token'] ?? '';

    if (!is_string($token) ||
            !hash_equals($_SESSION['admin_token'], $token)) {
        http_response_code(403);
        exit('Invalid request.');
    }

    $action = $_POST['action'] ?? '';

    if ($action === 'delete_user') {
        $userId = filter_var($_POST['userId'] ?? null, FILTER_VALIDATE_INT);

        if ($userId && $userId > 0 && $userId !== (int) $_SESSION['userId']) {
            // deleting the user will clear up Bid, Review, Notification and AuctionWatchlist
            // for sellers it will end the auction by setting the sellerId to NULL
            $query = <<<SQL
                DELETE FROM User
                WHERE userId = ? AND isAdmin = FALSE -- admin management is an operator task
                SQL;
            $stmt = $pdo->prepare($query);
            $stmt->execute([$userId]);
            if ($stmt->rowCount() === 1) {
                $_SESSION['flash'] = 'User has been deleted successfully.';
            } else {
                $_SESSION['flash'] = 'User could not be deleted.';
                $_SESSION['flash_type'] = 'danger';
            }
        } else {
            $_SESSION['flash'] = 'Invalid request.';
            $_SESSION['flash_type'] = 'danger';
        }
    }

    if ($action === 'delete_auction') {
        $auctionId = filter_var($_POST['auctionId'] ?? null, FILTER_VALIDATE_INT);

        if ($auctionId && $auctionId > 0) {
            // deleting the auction will also remove AuctionImage, Bid, Review, AuctionWatchlist and Notifications
            $query = <<<SQL
                DELETE FROM Auction
                WHERE auctionId = ?
                SQL;
            $stmt = $pdo->prepare($query);
            $stmt->execute([$auctionId]);
            if ($stmt->rowCount() === 1) {
                $_SESSION['flash'] = 'Auction has been deleted successfully.';
            } else {
                $_SESSION['flash'] = 'Auction could not be deleted.';
                $_SESSION['flash_type'] = 'danger';
            }
        } else {
            $_SESSION['flash'] = 'Invalid request.';
            $_SESSION['flash_type'] = 'danger';
        }
    }

    // Redirect so a refresh does not repeat the deletion
    header('Location: admin.php');
    exit;
}

// 1. Users, with enough context for the admin to know what a deletion destroys
$query = <<<SQL
    SELECT
        u.userId,
        u.username,
        u.email,
        u.isSeller,
        u.isBuyer,
        u.isAdmin,
        COALESCE(asum.numAuctions, 0) AS numAuctions,
        COALESCE(bs.numBids, 0) AS numBids
    FROM User u
    LEFT JOIN (
        SELECT a.sellerId, COUNT(*) AS numAuctions
        FROM Auction a
        GROUP BY a.sellerId
    ) asum ON asum.sellerId = u.userId
    LEFT JOIN (
        SELECT b.buyerId, COUNT(*) AS numBids
        FROM Bid b
        GROUP BY b.buyerId
    ) bs ON bs.buyerId = u.userId
    ORDER BY u.userId
    SQL;
$stmt = $pdo->prepare($query);
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 2. Auctions, newest first
$query = <<<SQL
    SELECT
        a.auctionId,
        a.title,
        a.category,
        a.endDate,
        u.username AS sellerName,
        COALESCE(COUNT(b.bidId),0) AS numBids,
        CASE
            WHEN ao.auctionStatus IS NULL THEN 'Running'
            ELSE 'Closed'
        END AS auctionStatus
    FROM Auction a
    LEFT JOIN Bid b ON b.auctionId = a.auctionId
    LEFT JOIN User u ON u.userId = a.sellerId
    LEFT JOIN AuctionOutcome ao ON ao.auctionId = a.auctionId
    GROUP BY a.auctionId
    ORDER BY a.endDate DESC
    SQL;
$stmt = $pdo->prepare($query);
$stmt->execute();
$auctions = $stmt->fetchAll(PDO::FETCH_ASSOC);

// 3. Site statistics
$query = <<<SQL
    SELECT
        (SELECT COUNT(*) FROM User) AS Users,
        (SELECT COUNT(*) FROM Auction) AS Auctions,
        (SELECT COUNT(*) FROM Bid) AS Bids,
        (SELECT COUNT(*) FROM Review) AS Reviews
    SQL;
$stmt = $pdo->prepare($query);
$stmt->execute();
$stats = $stmt->fetch(PDO::FETCH_ASSOC);

include_once __DIR__ . '/header.php';
?>

<div class="container my-5">

    <h2 class="mb-4">Admin Console</h2>

    <!-- Site statistics -->
    <div class="row mb-5">
        <?php foreach ($stats as $label => $value): ?>
            <div class="col">
                <div class="card text-center">
                    <div class="card-body">
                        <h3 class="card-title"><?php echo (int) $value; ?></h3>
                        <small class="text-muted"><?php echo h($label); ?></small>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <!-- Users -->
    <h4 class="mb-3">Users</h4>

    <table class="table table-sm">
        <thead>
            <tr>
                <th>ID</th>
                <th>Username</th>
                <th>Email</th>
                <th>Roles</th>
                <th>Auctions</th>
                <th>Bids</th>
                <th></th>
            </tr>
        </thead>

        <tbody>
            <?php if (empty($users)): ?>
                <tr>
                    <td colspan="7" class="text-muted">No users found.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($users as $user): ?>
                    <tr>
                        <td><?php echo (int) $user['userId']; ?></td>
                        <td><?php echo h($user['username']); ?></td>
                        <td><?php echo h($user['email']); ?></td>
                        <td>
                            <?php if ($user['isSeller']): ?>
                                <span class="badge badge-primary">Seller</span>
                            <?php endif; ?>
                            <?php if ($user['isBuyer']): ?>
                                <span class="badge badge-primary">Buyer</span>
                            <?php endif; ?>
                            <?php if ($user['isAdmin']): ?>
                                <span class="badge badge-secondary">Admin</span>
                            <?php endif; ?>
                        </td>
                        <td><?php echo (int) $user['numAuctions']; ?></td>
                        <td><?php echo (int) $user['numBids']; ?></td>
                        <td class="text-right">
                            <?php if ((int) $user['userId'] !== (int) $_SESSION['userId']): ?>
                                <form method="POST" action="admin.php"
                                      onsubmit="return confirm('Delete this user? Their bids and reviews go with them.');">
                                    <input type="hidden" name="action" value="delete_user">
                                    <input type="hidden" name="userId"
                                           value="<?php echo (int) $user['userId']; ?>">
                                    <input type="hidden" name="token"
                                           value="<?php echo h($_SESSION['admin_token']); ?>">

                                    <button type="submit" class="btn btn-outline-danger btn-sm">
                                        Delete
                                    </button>
                                </form>
                            <?php else: ?>
                                <small class="text-muted">You</small>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Auctions -->
    <h4 class="mb-3 mt-5">Auctions</h4>

    <table class="table table-sm">
        <thead>
            <tr>
                <th>ID</th>
                <th>Title</th>
                <th>Category</th>
                <th>Seller</th>
                <th>Ends</th>
                <th>Status</th>
                <th>Bids</th>
                <th></th>
            </tr>
        </thead>

        <tbody>
            <?php if (empty($auctions)): ?>
                <tr>
                    <td colspan="8" class="text-muted">No auctions found.</td>
                </tr>
            <?php else: ?>
                <?php foreach ($auctions as $auction): ?>
                    <tr>
                        <td><?php echo (int) $auction['auctionId']; ?></td>
                        <td>
                            <a href="listing.php?item_id=<?php echo (int) $auction['auctionId']; ?>">
                                <?php echo h($auction['title']); ?>
                            </a>
                        </td>
                        <td><?php echo h($auction['category']); ?></td>
                        <td>
                            <?php // sellerId is NULL once a seller has been deleted ?>
                            <?php echo $auction['sellerName'] === null
                                ? '<small class="text-muted">deleted</small>'
                                : h($auction['sellerName']); ?>
                        </td>
                        <td><?php echo date('j M Y H:i', strtotime($auction['endDate'])); ?></td>
                        <td>
                            <?php // 'Running' or 'Closed', decided by the AuctionOutcome view ?>
                            <span class="badge badge-<?php echo $auction['auctionStatus'] === 'Running'
            ? 'success'
            : 'secondary'; ?>">
                                <?php echo h($auction['auctionStatus']); ?>
                            </span>
                        </td>
                        <td><?php echo (int) $auction['numBids']; ?></td>
                        <td class="text-right">
                            <form method="POST" action="admin.php"
                                  onsubmit="return confirm('Delete this auction? Its bids and images go with it.');">
                                <input type="hidden" name="action" value="delete_auction">
                                <input type="hidden" name="auctionId"
                                       value="<?php echo (int) $auction['auctionId']; ?>">
                                <input type="hidden" name="token"
                                       value="<?php echo h($_SESSION['admin_token']); ?>">

                                <button type="submit" class="btn btn-outline-danger btn-sm">
                                    Delete
                                </button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </tbody>
    </table>

</div>

<?php include_once ('footer.php') ?>
