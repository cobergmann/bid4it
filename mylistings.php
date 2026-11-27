<?php
require_once __DIR__ . '/auth.php';
require_seller();
include_once 'header.php';
?>
<?php require_once __DIR__ . '/utilities.php'; ?>
<?php require_once __DIR__ . '/db_connection.php'; ?>

<div class="container">

<h2 class="my-3">My listings</h2>

<?php
// This page is for showing a user the auction listings they've made.
// Get the logged in seller's userid
$sellerId = $_SESSION['userId'];

// Query to find this seller's auctions and whether they are active
// Same pattern as browse.php
$stmt = $pdo->prepare(
    'SELECT a.auctionId, a.title, a.itemDescription, a.category, a.endDate,
        COALESCE(bs.highestBid, a.startingPrice) AS currentPrice,
        COALESCE(bs.numBids, 0) AS numBids,
        (SELECT ai.imagePath
         FROM AuctionImage ai
         WHERE ai.auctionId = a.auctionId
         ORDER BY ai.displayOrder
         LIMIT 1) AS thumbPath,
        (a.endDate > NOW()) AS isActive
    FROM Auction a
    LEFT JOIN (
        SELECT auctionId, MAX(amount) AS highestBid, COUNT(*) AS numBids
        FROM Bid
        GROUP BY auctionId
    ) bs ON bs.auctionId = a.auctionId
    WHERE a.sellerId = ?
    ORDER BY a.endDate ASC'
);
$stmt->execute([$sellerId]);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Sort returned auctions into active and ended
$active = [];
$ended = [];
foreach ($rows as $row) {
    if ((bool) $row['isActive']) {
        $active[] = $row;
    } else {
        $ended[] = $row;
    }
}

$ended = array_reverse($ended);

// Print listings
if (count($rows) === 0) {
    echo '<div class="alert alert-info">You haven\'t created any auctions yet. '
        . '<a href="create_auction.php">Create your first auction</a>.</div>';
} else {
    echo '<h4 class="mt-4">Active auctions (' . count($active) . ')</h4>';
    if (count($active) === 0) {
        echo '<p class="text-muted">You have no running auctions right now.</p>';
    } else {
        print_listings($active);
    }

    echo '<h4 class="mt-5">Ended auctions (' . count($ended) . ')</h4>';
    if (count($ended) === 0) {
        echo '<p class="text-muted">None of your auctions have ended yet.</p>';
    } else {
        print_listings($ended);
    }
}

?>

</div>

<?php include_once ('footer.php') ?>
