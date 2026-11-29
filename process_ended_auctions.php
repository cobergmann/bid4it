
<?php

// This script runs from the terminal, not the website
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Run this script from the terminal.');
}

require_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/send_notification_email.php';

// Convert prices to pence for accurate comparisons
function price_in_pence($amount)
{
    $parts = explode('.', (string) $amount, 2);
    return (int) $parts[0] * 100
        + (int) str_pad($parts[1] ?? '0', 2, '0');
}

// Check one auction and create its end notifications
function process_ended_auction(PDO $pdo, int $auctionId)
{
    $notificationsToSend = [];

    try {
        $pdo->beginTransaction();

        // 1. Check whether the auction has ended
        $stmt = $pdo->prepare(
            'SELECT auctionId, title, sellerId, reservePrice
             FROM Auction
             WHERE auctionId = ?
               AND endDate <= NOW()
             FOR UPDATE'
        );

        $stmt->execute([$auctionId]);
        $auction = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$auction) {
            $pdo->rollBack();
            echo "Auction $auctionId has not ended yet.\n";
            return;
        }

        if ($auction['sellerId'] === null) {
            $pdo->rollBack();
            echo "Auction $auctionId has no seller. Skipping.\n";
            return;
        }

        // 2. Find the winning bid
        $stmt = $pdo->prepare(
            'SELECT bidId, buyerId, amount
             FROM Bid
             WHERE auctionId = ?
             ORDER BY amount DESC, bidId DESC
             LIMIT 1'
        );

        $stmt->execute([$auctionId]);
        $winningBid = $stmt->fetch(PDO::FETCH_ASSOC);


        // 3. Handle auctions with no bids
        $auctionTitle = $auction['title'];

        if (!$winningBid) {
            $notifications = [
                [
                    'unsold',
                    (int) $auction['sellerId'],
                    'Your auction ended without bids',
                    "Your auction \"$auctionTitle\" ended without any bids. The item was not sold."
                ]
            ];
        }


        // 3. Handle unsuccessful auctions
        $auctionTitle = $auction['title'];

        if (!$winningBid) {
            // No bids: notify the seller
            $notifications = [
                [
                    'unsold',
                    (int) $auction['sellerId'],
                    'Your auction ended without bids',
                    "Your auction \"$auctionTitle\" ended without any bids. The item was not sold."
                ]
            ];

        } elseif (
            $auction['reservePrice'] !== null &&
            price_in_pence($winningBid['amount']) <
                price_in_pence($auction['reservePrice'])
        ) {
            // Reserve not met: notify seller and highest bidder
            $price = number_format((float) $winningBid['amount'], 2);

            $notifications = [
                [
                    'unsold',
                    (int) $auction['sellerId'],
                    'Your auction did not sell',
                    "Your auction \"$auctionTitle\" ended with a highest bid of £$price, below your reserve price."
                ],
                [
                    'unsold',
                    (int) $winningBid['buyerId'],
                    'Auction ended without a sale',
                    "Your bid of £$price on \"$auctionTitle\" did not meet the reserve price. The item was not sold."
                ]
            ];
        } else {

        // 4. Prepare emails for buyer and seller
        $price = number_format((float) $winningBid['amount'], 2);
        $auctionTitle = $auction['title'];

        $notifications = [
            [
                'sold',
                (int) $auction['sellerId'],
                'Your item has sold!',
                "Your auction \"$auctionTitle\" sold for £$price."
            ],
            [
                'bought',
                (int) $winningBid['buyerId'],
                'You won an auction!',
                "Congratulations! You won \"$auctionTitle\" for £$price."
            ]
        ];

    }

        // 5. Create notifications only if not already present
        foreach ($notifications as $notification) {
            [$type, $userId, $title, $message] = $notification;

            $stmt = $pdo->prepare(
                'SELECT notificationId, deliveredAt
                 FROM Notification
                 WHERE notificationType = ?
                   AND userId = ?
                   AND auctionId = ?
                   AND bidId IS NULL
                 LIMIT 1'
            );

            $stmt->execute([$type, $userId, $auctionId]);
            $existing = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($existing) {
                // Retry an existing undelivered notification
                if ($existing['deliveredAt'] === null) {
                    $notificationsToSend[] =
                        (int) $existing['notificationId'];
                }
                continue;
            }

            // 6. Insert the new notification
            $stmt = $pdo->prepare(
                'INSERT INTO Notification
                 (notificationType, notificationTitle,
                  notificationMessage, userId, auctionId)
                 VALUES (?, ?, ?, ?, ?)'
            );

            $stmt->execute([
                $type,
                $title,
                $message,
                $userId,
                $auctionId
            ]);

            $notificationsToSend[] =
                (int) $pdo->lastInsertId();
        }

        // 7. Save notifications
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    // 8. Send emails after saving notifications
    foreach ($notificationsToSend as $notificationId) {
        try {
            send_notification_email($pdo, $notificationId);
            echo "Email sent for notification $notificationId.\n";
        } catch (Throwable $e) {
            error_log('Auction-end email failed: ' . $e->getMessage());
            echo "Email failed for notification $notificationId.\n";
        }
    }

    echo "Finished processing auction $auctionId.\n";
}

// 9. Select which auctions to check
$argument = $argv[1] ?? '';

if ($argument === '--all') {
    $stmt = $pdo->query(
        'SELECT auctionId
         FROM Auction
         WHERE endDate <= NOW()
         ORDER BY endDate'
    );

    $auctionIds = $stmt->fetchAll(PDO::FETCH_COLUMN);
} elseif (ctype_digit($argument) && (int) $argument > 0) {
    $auctionIds = [(int) $argument];
} else {
    exit("Usage: php process_ended_auctions.php AUCTION_ID\n"
        . "   or: php process_ended_auctions.php --all\n");
}

// 10. Process the selected auctions
foreach ($auctionIds as $auctionId) {
    try {
        process_ended_auction($pdo, (int) $auctionId);
    } catch (Throwable $e) {
        error_log("Auction $auctionId processing failed: "
            . $e->getMessage());
        echo "Failed to process auction $auctionId.\n";
    }
}
