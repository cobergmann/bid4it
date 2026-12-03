<?php
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/db_connection.php';

// Only buyers can update their watchlist
if (!is_buyer()) {
    echo 'failure';
    exit;
}

// Get the action and auction ID sent by listing.php
$action = $_POST['functionname'] ?? '';
$arguments = $_POST['arguments'] ?? [];
$item_id = is_array($arguments)
    ? filter_var($arguments[0] ?? null, FILTER_VALIDATE_INT)
    : false;

if (!$item_id || $item_id <= 0) {
    echo 'failure';
    exit;
}

$user_id = (int) $_SESSION['userId'];

try {
    if ($action === 'add_to_watchlist') {
        $query = <<<SQL
            INSERT INTO AuctionWatchlist (userId, auctionId)
            VALUES (?, ?)
            SQL;
        $stmt = $pdo->prepare($query);
        $stmt->execute([$user_id, $item_id]);

    } elseif ($action === 'remove_from_watchlist') {
        $query = <<<SQL
            DELETE FROM AuctionWatchlist
            WHERE userId = ? AND auctionId = ?
            SQL;
        $stmt = $pdo->prepare($query);
        $stmt->execute([$user_id, $item_id]);

    } else {
        echo 'failure';
        exit;
    }

    echo 'success';

} catch (PDOException $e) {
    // Do not expose database errors to the browser
    error_log('Watchlist error: ' . $e->getMessage());
    echo 'failure';
}
