<?php
require_once __DIR__ . '/auth.php';
require_buyer();
require_once __DIR__ . '/db_connection.php';

// Reject a review and return to the same auction
function reject_review($message, $auctionId)
{
    $_SESSION['review_error'] = $message;
    $_SESSION['review_score'] = is_string($_POST['score'] ?? null)
        ? $_POST['score']
        : '';

    header('Location: listing.php?item_id=' . (int) $auctionId);
    exit;
}

// 1. Check that the form was submitted correctly
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit("Please submit your review from the listing's page.");
}

$auctionId = filter_var(
    $_POST['auctionId'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$auctionId || $auctionId <= 0) {
    http_response_code(400);
    exit('Invalid auction ID.');
}

// 2. Validate the score...
$review_score = filter_var(
    $_POST['score'] ?? '',
    FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]
);

if ($review_score === false) {
    reject_review(
        'Please enter an integer score between 1 and 5.',
        $auctionId
    );
}

// ... and the comment
if (trim($_POST['comment'] ?? '') === '') {
    $review_comment = NULL;
} else {
    $review_comment = trim($_POST['comment']);
    if (mb_strlen($review_comment) > 1000) {
        reject_review(
            'Please keep to 1000 characters per review.',
            $auctionId
        );
    }
}

// 3. Insert the valid review
$pdo->beginTransaction();
$query = <<<SQL
    INSERT INTO Review (comment, score, auctionId, authorId)
    SELECT ?, ?, ao.auctionId, ao.highestBidderId
    FROM AuctionOutcome ao
    WHERE ao.auctionId = ? AND ao.highestBidderId = ? AND ao.auctionStatus = 'sold'
    SQL;
$stmt = $pdo->prepare($query);

try {
    $stmt->execute([
        $review_comment,
        $review_score,
        $auctionId,
        $_SESSION['userId'],
    ]);
} catch (PDOException $e) {
    $pdo->rollBack();
    if ($e->errorInfo[1] === 1062) {
        reject_review(
            'You already submitted a review on this auction.',
            $auctionId
        );
    } else {
        throw $e;
    }
}

if ($stmt->rowCount() === 0) {
    $pdo->rollBack();
    reject_review(
        'You cannot write a review for this auction.',
        $auctionId
    );
}

$pdo->commit();

// 4. Show success and return to the auction
unset($_SESSION['review_error']);

$_SESSION['flash'] = 'Your review has been submitted!';

header('Location: listing.php?item_id=' . $auctionId);
exit;
