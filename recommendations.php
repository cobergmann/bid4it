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

$query = 'SELECT EXISTS (SELECT 1 FROM Bid WHERE buyerId = ?)';  // has the user placed any bids yet?
$stmt = $pdo->prepare($query);
$stmt->execute([$_SESSION['userId']]);
$has_bids = (bool) $stmt->fetchColumn();

$category_recs = [];
$peer_recs = [];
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
            Auction.endDate,
            Auction.category,
            (SELECT ai.imagePath
            FROM AuctionImage ai
            WHERE ai.auctionId = Auction.auctionId
            ORDER BY ai.displayOrder
            LIMIT 1) AS thumbPath -- pick the highest-ordered image (in case order 1 has been deleted)
        FROM Auction
        LEFT JOIN bid_stats AS bs ON bs.auctionId = Auction.auctionId
        WHERE
            Auction.category IN (SELECT category FROM my_categories) -- all auction's within user's past categories
            AND Auction.endDate > NOW() -- exclude expired auctions (endDate passed or auction without seller)
            AND Auction.sellerId IS NOT NULL -- exclude auction from a deleted seller
            AND Auction.sellerId <> ? -- exclude the user's own auctions (buyer can be seller)
            AND Auction.auctionId NOT IN (SELECT auctionId FROM my_bids) -- exclude an auction the user has already bid on
        ORDER BY Auction.endDate ASC, Auction.auctionId
        LIMIT 10
        SQL;
    $stmt = $pdo->prepare($query);
    $stmt->execute([$_SESSION['userId'], $_SESSION['userId']]);
    $category_recs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $query = <<<SQL
        WITH my_bids AS (
            SELECT b.auctionId FROM Bid as b WHERE b.buyerId = ?
        ), my_categories AS (
            SELECT DISTINCT a.category FROM Auction AS a WHERE a.auctionId IN (SELECT b.auctionId FROM my_bids AS b)
        ), bid_stats AS (
            SELECT auctionId, MAX(amount) AS highestBid, COUNT(*) AS numBids FROM Bid GROUP BY auctionId
        ), my_peers AS (
            SELECT DISTINCT b.buyerId
            FROM Bid AS b
            JOIN Auction AS a ON a.auctionId = b.auctionId
            WHERE a.category IN (SELECT category FROM my_categories)
                AND b.buyerId <> ?
        ), peer_stats AS (
            SELECT b.auctionId, COUNT(DISTINCT b.buyerId) AS peerCount
            FROM Bid as b
            WHERE b.buyerId IN (SELECT buyerId FROM my_peers)
            GROUP BY b.auctionId
        )
        SELECT
            Auction.auctionId,
            Auction.title,
            Auction.itemDescription,
            COALESCE(bs.highestBid, Auction.startingPrice) AS currentPrice,
            COALESCE(bs.numBids, 0) AS numBids,
            Auction.endDate,
            Auction.category,
            ps.peerCount,
            (SELECT ai.imagePath
            FROM AuctionImage ai
            WHERE ai.auctionId = Auction.auctionId
            ORDER BY ai.displayOrder
            LIMIT 1) AS thumbPath -- pick the highest-ordered image (in case order 1 has been deleted)
        FROM Auction
        LEFT JOIN bid_stats AS bs ON bs.auctionId = Auction.auctionId
        JOIN peer_stats AS ps ON ps.auctionId = Auction.auctionId -- count the number of peers on an auction to rank (drops 0s)
        WHERE Auction.endDate > NOW() -- exclude expired auctions (endDate passed or auction without seller)
            AND Auction.sellerId IS NOT NULL -- exclude auction from a deleted seller
            AND Auction.sellerId <> ? -- exclude the user's own auctions (buyer can be seller)
            AND Auction.auctionId NOT IN (SELECT auctionId FROM my_bids) -- exclude an auction the user has already bid on
        ORDER BY ps.peerCount DESC, Auction.endDate ASC, Auction.auctionId
        LIMIT 10
        SQL;
    $stmt = $pdo->prepare($query);
    $stmt->execute([$_SESSION['userId'], $_SESSION['userId'], $_SESSION['userId']]);
    $peer_recs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // dedup auctions that would be recommended twice
    $category_rec_ids = array_column($category_recs, 'auctionId');
    $peer_recs = array_filter(
        $peer_recs,
        fn($row) => !in_array($row['auctionId'], $category_rec_ids)
    );
}

if (!$has_bids) {
    ?>
    <p>You haven't bid on anything yet. <a href="browse.php">Browse listings</a> to place your first bid!</p>
    <?php
} elseif (empty($peer_recs) && empty($category_recs)) {
    ?>
    <p>We could not find any open auctions that you might be interested in. <a href="browse.php">Browse all listings</a>.</p>
    <?php
} else {
    if ($category_recs) {
        ?>
        <h3>More in categories you've bid on</h3>
        <?php
        print_listings($category_recs);
    }
    if ($peer_recs) {
        ?>
        <h3>Buyers with similar interests are bidding on</h3>
        <?php
        print_listings($peer_recs);
    }
}
?>

</div>

<?php include_once ('footer.php') ?>
