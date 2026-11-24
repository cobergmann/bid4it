
<?php
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/db_connection.php';

// Get the auction ID from the URL
$auctionId = filter_var(
    $_GET['auctionId'] ?? null,
    FILTER_VALIDATE_INT
);

// Check that the auction ID is valid
if (!$auctionId || $auctionId <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid auction ID']);
    exit;
}

try {
    // Check whether the auction exists
    $stmt = $pdo->prepare(
        "SELECT auctionId FROM Auction WHERE auctionId = ?"
    );
    $stmt->execute([$auctionId]);

    if (!$stmt->fetchColumn()) {
        http_response_code(404);
        echo json_encode(['error' => 'Auction not found']);
        exit;
    }

    // Retrieve the 10 most recent bids
    

    $stmt = $pdo->prepare(
        "SELECT b.bidId, b.amount, b.createdAt,
                COALESCE(u.username, 'Account deleted') AS bidderName
        FROM Bid b
        LEFT JOIN User u ON u.userId = b.buyerId
        WHERE b.auctionId = ?
        ORDER BY b.createdAt DESC, b.bidId DESC
        LIMIT 10"
    );


    $stmt->execute([$auctionId]);
    $bids = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Retrieve the current highest bid
    $stmt = $pdo->prepare(
        "SELECT MAX(amount)
         FROM Bid
         WHERE auctionId = ?"
    );

    $stmt->execute([$auctionId]);
    $highestBid = $stmt->fetchColumn();

    // Send the data back as JSON
    echo json_encode([
    'auctionId' => $auctionId,
    'highestBid' => $highestBid,
    'bids' => $bids
], JSON_PRETTY_PRINT);

} catch (PDOException $e) {
    error_log($e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Could not retrieve bids']);
}
