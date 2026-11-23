
<?php
require_once __DIR__ . '/auth.php';
require_buyer();

require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/utilities.php';

// Get the logged-in buyer's ID
$buyerId = $_SESSION['userId'];

// Find the auctions this buyer has bid on
$stmt = $pdo->prepare(
    "SELECT
        a.auctionId,
        a.title,
        a.endDate,
        (a.startDate <= NOW() AND a.endDate > NOW()) AS isActive,
        mine.myHighestBid,
        overall.highestBid

     FROM Auction a

     JOIN (
         SELECT auctionId, MAX(amount) AS myHighestBid
         FROM Bid
         WHERE buyerId = ?
         GROUP BY auctionId
     ) mine ON a.auctionId = mine.auctionId

     JOIN (
         SELECT auctionId, MAX(amount) AS highestBid
         FROM Bid
         GROUP BY auctionId
     ) overall ON a.auctionId = overall.auctionId

     ORDER BY a.endDate DESC"
);

$stmt->execute([$buyerId]);
$auctions = $stmt->fetchAll(PDO::FETCH_ASSOC);

include_once 'header.php';
?>

<div class="container">

    <h2 class="my-3">My bids</h2>

    <?php if (empty($auctions)): ?>

        <div class="alert alert-info">
            You haven't placed any bids yet.
            <a href="browse.php">Browse auctions</a> to get started.
        </div>

    <?php else: ?>

        <?php foreach ($auctions as $auction): ?>

            <?php
            $isActive = (bool)$auction['isActive'];

            $isLeading =
                $auction['myHighestBid'] == $auction['highestBid'];
            ?>

            <div class="card mb-3">
                <div class="card-body">

                    <h5 class="card-title">
                        <a href="listing.php?item_id=<?php echo (int)$auction['auctionId']; ?>">
                            <?php echo htmlspecialchars($auction['title'], ENT_QUOTES, 'UTF-8'); ?>
                        </a>
                    </h5>

                    <?php if (!$isActive): ?>
                        <span class="badge badge-secondary">Auction ended</span>
                    <?php elseif ($isLeading): ?>
                        <span class="badge badge-success">Highest bidder</span>
                    <?php else: ?>
                        <span class="badge badge-warning">Outbid</span>
                    <?php endif; ?>

                    <div class="mt-3">
                        <p class="mb-1">
                            Your highest bid:
                            <strong>£<?php echo number_format(
                                (float)$auction['myHighestBid'], 2
                            ); ?></strong>
                        </p>

                        <p class="mb-1">
                            Current highest bid:
                            <strong>£<?php echo number_format(
                                (float)$auction['highestBid'], 2
                            ); ?></strong>
                        </p>

                        <p class="text-muted">
                            Auction ends:
                            <?php echo date('j M Y, H:i', strtotime($auction['endDate'])); ?>
                        </p>
                    </div>

                    <a class="btn btn-outline-primary btn-sm"
                       href="listing.php?item_id=<?php echo (int)$auction['auctionId']; ?>">
                        View auction
                    </a>

                </div>
            </div>

        <?php endforeach; ?>

    <?php endif; ?>

</div>

<?php include_once 'footer.php'; ?>

