<?php
require_once __DIR__ . '/auth.php';
require_login();

require_once __DIR__ . '/db_connection.php';

// Send the user back to the auction's comment section with an error message
function reject_comment($message, $auctionId)
{
    $_SESSION['comment_error'] = $message;
    header('Location: listing.php?item_id=' . (int) $auctionId . '#comments');
    exit;
}

// Only accept form submissions
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Please post comments from an auction page.');
}

// Read the form fields
$auctionId = (int) ($_POST['auctionId'] ?? 0);
$parentId = isset($_POST['parentCommentId']) ? (int) $_POST['parentCommentId'] : null;
$body = is_string($_POST['body'] ?? null) ? trim($_POST['body']) : '';

// Check the auction exists and is still active
$query = <<<SQL
    SELECT sellerId, (endDate > NOW() AND sellerId IS NOT NULL) AS isActive
    FROM Auction
    WHERE auctionId = ?
    SQL;
$stmt = $pdo->prepare($query);
$stmt->execute([$auctionId]);
$auction = $stmt->fetch(PDO::FETCH_ASSOC);

if ($auction === false) {
    http_response_code(404);
    exit('That auction does not exist.');
}
if (!$auction['isActive']) {
    reject_comment('This auction has ended, so questions are closed.', $auctionId);
}

// Check the text
if ($body === '') {
    reject_comment('Please write something before posting.', $auctionId);
}
if (mb_strlen($body) > 1000) {
    reject_comment('Comments cannot be more than 1000 characters.', $auctionId);
}

// Check this user is allowed to post a comment
$userId = (int) $_SESSION['userId'];
$isOwner = $auction['sellerId'] !== null && (int) $auction['sellerId'] === $userId;

if ($parentId === null) {
    // A new question can only be posted by a buyer, and users can't ask questions on their own auction if they are also sellers
    if (!is_buyer() || $isOwner) {
        reject_comment('Only buyers can ask questions about an item.', $auctionId);
    }
} else {
    // A reply can only be posted by this auction's seller
    if (!$isOwner) {
        reject_comment('Only the seller can reply to questions.', $auctionId);
    }
    // Replies can only be posted in response to a question (not another reply) on this same auction - keep comments one level deep
    $query = <<<SQL
        SELECT 1
        FROM AuctionComment
        WHERE commentId = ? AND auctionId = ? AND parentCommentId IS NULL
        SQL;
    $stmt = $pdo->prepare($query);
    $stmt->execute([$parentId, $auctionId]);
    if ($stmt->fetchColumn() === false) {
        reject_comment('That question could not be found.', $auctionId);
    }
}

// Save the comment to db
$query = <<<SQL
    INSERT INTO AuctionComment (body, auctionId, authorId, parentCommentId)
    VALUES (?, ?, ?, ?)
    SQL;
$stmt = $pdo->prepare($query);
$stmt->execute([$body, $auctionId, $userId, $parentId]);

// Redirect user back to the comment section of the auction page. Also avoids double posting.
$_SESSION['flash'] = $parentId === null
    ? 'Your question has been posted.'
    : 'Your reply has been posted.';
header('Location: listing.php?item_id=' . $auctionId . '#comments');
exit;
