<?php
require_once __DIR__ . '/auth.php';
require_buyer();

require_once __DIR__ . '/db_connection.php';

// Reject a bid and return to the same auction
function reject_bid($message, $auctionId)
{
    $_SESSION['bid_error'] = $message;
    $_SESSION['bid_old_amount'] = is_string($_POST['amount'] ?? null)
        ? $_POST['amount']
        : '';

    header('Location: listing.php?item_id=' . (int) $auctionId);
    exit;
}

// Convert a monetary amount to pence for exact comparisons
function amount_in_pence($amount)
{
    $parts = explode('.', (string) $amount, 2);
    $pounds = (int) $parts[0];
    $pence = (int) str_pad($parts[1] ?? '0', 2, '0');

    return $pounds * 100 + $pence;
}

// 1. Check that the form was submitted correctly
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Please submit your bid from an auction page.');
}

$auctionId = filter_var(
    $_POST['auctionId'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$auctionId || $auctionId <= 0) {
    http_response_code(400);
    exit('Invalid auction ID.');
}

// 2. Validate the monetary amount
$amount = $_POST['amount'] ?? '';

if (
    !is_string($amount) ||
    !preg_match('/\A(?:0|[1-9][0-9]{0,7})(?:\.[0-9]{1,2})?\z/', $amount)
) {
    reject_bid(
        'Please enter a valid amount with up to two decimal places.',
        $auctionId
    );
}

$bidPence = amount_in_pence($amount);

if ($bidPence <= 0) {
    reject_bid('Your bid must be positive.', $auctionId);
}

// Format the amount consistently before saving
$amount = sprintf(
    '%d.%02d',
    intdiv($bidPence, 100),
    $bidPence % 100
);

// 3. Start a transaction
$notificationIds = [];

try {
    $pdo->beginTransaction();

    // Lock this auction while checking and inserting the bid
    $query = <<<SQL
        SELECT auctionId, sellerId, startingPrice,
               startDate <= NOW() AS hasStarted,
               endDate > NOW() AS isOpen
        FROM Auction
        WHERE auctionId = ?
        FOR UPDATE
        SQL;
    $stmt = $pdo->prepare($query);

    $stmt->execute([$auctionId]);
    $auction = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$auction) {
        $pdo->rollBack();
        http_response_code(404);
        exit('Auction not found.');
    }

    // 4. Check buyer eligibility

    // Reject auctions whose seller no longer exists

    if ($auction['sellerId'] === null || (int) $auction['sellerId'] === 0) {
        $pdo->rollBack();
        reject_bid(
            'This auction is no longer available for bidding.',
            $auctionId
        );
    }

    // Prevent sellers from bidding on their own auctions

    if ((int) $auction['sellerId'] === (int) $_SESSION['userId']) {
        $pdo->rollBack();
        reject_bid('You cannot bid on your own auction.', $auctionId);
    }

    // 5. Check auction dates using database time
    if (!(int) $auction['hasStarted']) {
        $pdo->rollBack();
        reject_bid('This auction has not started yet.', $auctionId);
    }

    if (!(int) $auction['isOpen']) {
        $pdo->rollBack();
        reject_bid('This auction has already ended.', $auctionId);
    }

    // 6. Check the starting price
    if ($bidPence < amount_in_pence($auction['startingPrice'])) {
        $pdo->rollBack();
        reject_bid(
            'Your bid must be at least £'
                . number_format((float) $auction['startingPrice'], 2) . '.',
            $auctionId
        );
    }

    // 7. Find the current highest bid and buyer
    $query = <<<SQL
        SELECT amount, buyerId
        FROM Bid
        WHERE auctionId = ?
        ORDER BY amount DESC, bidId DESC
        LIMIT 1
        SQL;
    $stmt = $pdo->prepare($query);

    $stmt->execute([$auctionId]);
    $previousBid = $stmt->fetch(PDO::FETCH_ASSOC);

    $highestBid = $previousBid['amount'] ?? null;
    $previousBuyerId = $previousBid['buyerId'] ?? null;

    if (
        $highestBid !== null &&
        $bidPence <= amount_in_pence($highestBid)
    ) {
        $pdo->rollBack();
        reject_bid(
            'Your bid must be higher than £'
                . number_format((float) $highestBid, 2) . '.',
            $auctionId
        );
    }

    // 8. Insert the valid bid
    $query = <<<SQL
        INSERT INTO Bid (createdAt, amount, buyerId, auctionId)
        VALUES (NOW(), ?, ?, ?)
        SQL;
    $stmt = $pdo->prepare($query);

    $stmt->execute([
        $amount,
        $_SESSION['userId'],
        $auctionId
    ]);

    $newBidId = (int) $pdo->lastInsertId();

    // 9. Notify the previous highest bidder
    if (
        $previousBuyerId !== null &&
        (int) $previousBuyerId !== (int) $_SESSION['userId']
    ) {

        $title = "You've been outbid!";
        $message = 'Someone placed a higher bid of £'
            . number_format((float) $amount, 2)
            . ' on auction #' . $auctionId . '.';

        $query = <<<SQL
            INSERT INTO Notification
                (notificationType, notificationTitle,
                 notificationMessage, userId, bidId)
            VALUES ('outbid', ?, ?, ?, ?)
            SQL;
        $stmt = $pdo->prepare($query);

        $stmt->execute([
            $title,
            $message,
            $previousBuyerId,
            $newBidId
        ]);

        $notificationIds[] = (int) $pdo->lastInsertId();
    }


    // 10. Notify buyers watching this auction
    $query = <<<SQL
        SELECT userId
        FROM AuctionWatchlist
        WHERE auctionId = ? AND userId <> ?
        SQL;
    $stmt = $pdo->prepare($query);

    $stmt->execute([$auctionId, $_SESSION['userId']]);
    $watchers = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Prepare the INSERT statement only once
    $query = <<<SQL
        INSERT INTO Notification
            (notificationType, notificationTitle,
             notificationMessage, userId, bidId)
        VALUES ('bid_update', ?, ?, ?, ?)
        SQL;
    $stmt = $pdo->prepare($query);

    foreach ($watchers as $watcherId) {

        // Avoid duplicate emails for someone already outbid
        if (
            $previousBuyerId !== null &&
            (int) $watcherId === (int) $previousBuyerId
        ) {
            continue;
        }

        $title = 'New bid on an auction you are watching';
        $message = 'Someone placed a bid of £'
            . number_format((float) $amount, 2)
            . ' on auction #' . $auctionId . '.';

        // Reuse the prepared statement for each watcher
        $stmt->execute([
            $title,
            $message,
            $watcherId,
            $newBidId
        ]);

        $notificationIds[] = (int) $pdo->lastInsertId();
    }



    // Save all changes
    $pdo->commit();
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Record technical details in the server log
    error_log('Bid insertion failed: ' . $e->getMessage());

    // Handle duplicate bids or other database failures
    if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
        reject_bid(
            'This amount has already been bid. Please enter a higher amount.',
            $auctionId
        );
    }

    reject_bid(
        "We couldn't place your bid. Please try again.",
        $auctionId
    );
}

// Send all notification emails after the bid is saved
foreach ($notificationIds as $notificationId) {
    try {
        require_once __DIR__ . '/send_notification_email.php';

        send_notification_email($pdo, $notificationId);
    } catch (Throwable $e) {
        // Email errors should not cancel a successful bid
        error_log('Notification email failed: ' . $e->getMessage());
    }
}

// Show success and return to the auction
unset($_SESSION['bid_error'], $_SESSION['bid_old_amount']);

$_SESSION['flash'] = 'Your bid of £'
    . number_format((float) $amount, 2)
    . ' was placed successfully!';

header('Location: listing.php?item_id=' . $auctionId);
exit;
