<?php
require_once __DIR__ . '/auth.php';
require_buyer();
include_once 'header.php';
require_once 'utilities.php';
require_once __DIR__ . '/db_connection.php';
?>

<div class="container">

<h2 class="my-3">Recommendations for you</h2>

<?php
// This page is for showing a buyer recommended items based on their bid
// history. It will be pretty similar to browse.php, except there is no
// search bar. This can be started after browse.php is working with a database.
// Feel free to extract out useful functions from browse.php and put them in
// the shared "utilities.php" where they can be shared by multiple files.

// Find all auctions that are within the user's past categories, exclude:
// expired auctions (endDate passed or auction without seller),
// the user's own auctions (if user is a seller)
// an auction the user has already bid on
$query = 'SELECT EXISTS (SELECT 1 FROM Bid WHERE buyerId = ?)';
$stmt = $pdo->prepare($query);
$stmt->execute([$_SESSION['userId']]);
$has_bids = (bool) $stmt->fetchColumn();

$recommended_auctions = [];
if ($has_bids) {
    $query = <<<SQL
        WITH my_bids AS (
            SELECT b.auctionId FROM Bid as b WHERE b.buyerId = ?
        ), my_categories AS (
            SELECT DISTINCT a.category FROM Auction AS a WHERE a.auctionId IN (SELECT b.auctionId FROM my_bids AS b)
        ), bid_stats AS (
            SELECT auctionId, MAX(amount) AS highestBid, COUNT(*) AS numBids FROM Bid GROUP BY auctionId
        )
        SELECT
            Auction.auctionId,
            Auction.title,
            Auction.itemDescription,
            COALESCE(bs.highestBid, Auction.startingPrice) AS currentPrice,
            COALESCE(bs.numBids, 0) AS numBids,
            Auction.endDate
        FROM Auction
        LEFT JOIN bid_stats AS bs ON bs.auctionId = Auction.auctionId
        WHERE
            Auction.category IN (SELECT category FROM my_categories)
            AND Auction.endDate > NOW()
            AND Auction.sellerId IS NOT NULL
            AND Auction.sellerId != ?
            AND Auction.auctionId NOT IN (SELECT auctionId FROM my_bids)
        SQL;
    $stmt = $pdo->prepare($query);
    $stmt->execute([$_SESSION['userId'], $_SESSION['userId']]);
    $recommended_auctions = $stmt->fetchAll(PDO::FETCH_ASSOC);
}

if (!$has_bids) {
    ?>
    <p>You haven't bid on anything yet. <a href="browse.php">Browse listings</a> to place your first bid!</p>
    <?php
} elseif (empty($recommended_auctions)) {
    ?>
    <p>We could not find any open auctions that you might be interested in. <a href="browse.php">Browse all listings</a>.</p>
    <?php
} else {
    ?><ul class="list-group"><?php
    foreach ($recommended_auctions as $row) {
        $end_date = new DateTime($row['endDate']);
        print_listing_li($row['auctionId'], $row['title'], $row['itemDescription'],
            $row['currentPrice'], $row['numBids'], $end_date);
    }
    ?></ul><?php
}
?>

</div>

<?php include_once ('footer.php') ?>
