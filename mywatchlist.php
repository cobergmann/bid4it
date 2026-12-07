<?php
require_once __DIR__ . '/auth.php';
require_buyer();

require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/utilities.php';

// Get the logged-in buyer's ID
$buyerId = $_SESSION['userId'];

// Find auctions watched by this buyer
$query = <<<SQL
    SELECT
        a.auctionId,
        a.title,
        a.startingPrice,
        a.endDate,
        b.highestBid,
        CASE
            WHEN a.endDate <= NOW() THEN 'Ended'
            WHEN a.startDate > NOW() THEN 'Upcoming'
            ELSE 'Active'
        END AS auctionStatus

    FROM AuctionWatchlist w

    JOIN Auction a ON a.auctionId = w.auctionId

    LEFT JOIN (
        SELECT auctionId, MAX(amount) AS highestBid
        FROM Bid
        GROUP BY auctionId
    ) b ON a.auctionId = b.auctionId

    WHERE w.userId = ?

    ORDER BY a.endDate DESC
    SQL;

$stmt = $pdo->prepare($query);
$stmt->execute([$buyerId]);
$auctions = $stmt->fetchAll(PDO::FETCH_ASSOC);

include_once 'header.php';
?>

<div class="container">

    <h2 class="my-3">My Watchlist</h2>

    <?php if (empty($auctions)): ?>

        <div class="alert alert-info">
            You haven't added any auctions to your watchlist yet.
            <a href="browse.php">Browse auctions</a> to get started.
        </div>

    <?php else: ?>

        <?php foreach ($auctions as $auction): ?>

            <div class="card mb-3">
                <div class="card-body">

                    <h5 class="card-title">
                        <a href="listing.php?item_id=<?php echo (int) $auction['auctionId']; ?>">
                            <?php echo htmlspecialchars($auction['title'], ENT_QUOTES, 'UTF-8'); ?>
                        </a>
                    </h5>

                    <?php if ($auction['auctionStatus'] === 'Active'): ?>
                        <span class="badge badge-success">Active</span>
                    <?php else: ?>
                        <span class="badge badge-secondary">
                            <?php echo $auction['auctionStatus']; ?>
                        </span>
                    <?php endif; ?>
                    <?php echo closing_soon_badge(new DateTime($auction['endDate'])); ?>

                    <div class="mt-3">

                        <?php if ($auction['highestBid'] !== null): ?>
                            <p class="mb-1">
                                Current highest bid:
                                <strong>£<?php echo number_format((float) $auction['highestBid'], 2); ?></strong>
                            </p>
                        <?php else: ?>
                            <p class="mb-1">
                                Starting price:
                                <strong>£<?php echo number_format((float) $auction['startingPrice'], 2); ?></strong>
                            </p>
                        <?php endif; ?>

                        <p class="text-muted">
                            Auction ends:
                            <?php echo date('j M Y, H:i', strtotime($auction['endDate'])); ?>
                        </p>

                    </div>

                    <a class="btn btn-outline-primary btn-sm"
                       href="listing.php?item_id=<?php echo (int) $auction['auctionId']; ?>">
                        View auction
                    </a>

                </div>
            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

<?php include_once 'footer.php'; ?>
