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
            // TODO 1: delete the user.
            // One DELETE on User is enough - the foreign keys in schema.sql
            // clear up Bid, Review, Notification and AuctionWatchlist, and set
            // Auction.sellerId to NULL. Say so in the report.
        }
    }

    if ($action === 'delete_auction') {
        $auctionId = filter_var($_POST['auctionId'] ?? null, FILTER_VALIDATE_INT);

        if ($auctionId && $auctionId > 0) {
            // TODO 2: delete the auction.
            // Again one DELETE - AuctionImage, Bid, Review, AuctionWatchlist
            // and Notification all cascade from Auction.
        }
    }

    // Redirect so a refresh does not repeat the deletion
    header('Location: admin.php');
    exit;
}

// 1. Users, with enough context for the admin to know what a deletion destroys
// TODO 3: select userId, username, email, the three role flags, and counts of
// the user's auctions and bids. LEFT JOINs with COUNT(DISTINCT ...), or two
// scalar subqueries, both work - whichever you can explain.
$users = [];

// 2. Auctions, newest first
// TODO 4: select auctionId, title, category, endDate, the seller's username
// (JOIN User, but LEFT JOIN - sellerId is nullable) and the number of bids.
$auctions = [];

// 3. Site statistics
// TODO 5: one row of totals. Something like
//   SELECT (SELECT COUNT(*) FROM User) AS numUsers, ...
// or a handful of small queries if that reads more clearly.
$stats = [
    'numUsers' => 0,
    'numAuctions' => 0,
    'numBids' => 0,
    'numReviews' => 0,
];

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
                            <!-- TODO 6: print the roles this user holds, from
                                 isSeller, isBuyer and isAdmin. A badge each,
                                 like the Unread badge in notifications.php. -->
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
                <th>Bids</th>
                <th></th>
            </tr>
        </thead>

        <tbody>
            <?php if (empty($auctions)): ?>
                <tr>
                    <td colspan="7" class="text-muted">No auctions found.</td>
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
