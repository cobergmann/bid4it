<?php include_once ('header.php') ?>
<?php require_once __DIR__ . '/utilities.php'; ?>
<?php require_once __DIR__ . '/db_connection.php'; ?>

<?php
// Get item id from the URL, correct for possible non-integer values.
$item_id = (int) ($_GET['item_id'] ?? 0);

// TODO: Use item_id to make a query to the database.
// Fetch the auction and info, seller id and username, current price, number of bids, and end time
// Main SQL query to get listing info:

$sql = 'SELECT a.auctionId, a.title, a.itemDescription, a.category,
                 a.itemCondition, a.startingPrice, a.reservePrice, a.endDate, a.sellerId,
                 u.username AS sellerName,
                 COALESCE(bs.highestBid, a.startingPrice) AS currentPrice,
                 COALESCE(bs.numBids, 0)                  AS numBids,
                 ao.winnerId,
                 ao.auctionStatus,
                 ao.winningAmount,
                 r.score,
                 r.comment,
                 u2.username AS winnerName,
                 a.sellerId
          FROM Auction a
          LEFT JOIN User u ON u.userId = a.sellerId
          LEFT JOIN (
              SELECT auctionId, MAX(amount) AS highestBid, COUNT(*) AS numBids
              FROM Bid
              GROUP BY auctionId
          ) bs ON bs.auctionId = a.auctionId
          LEFT JOIN AuctionOutcome ao ON ao.auctionId = a.auctionId
          LEFT JOIN User u2 ON u2.userId = ao.winnerId
          LEFT JOIN Review r ON r.auctionId = a.auctionId
          WHERE a.auctionId = ?';
$stmt = $pdo->prepare($sql);
$stmt->execute([$item_id]);
$auction = $stmt->fetch(PDO::FETCH_ASSOC);

// If no auction with this ID, show a message and stop the page
if ($auction === false) {
    echo '<div class="container"><div class="alert alert-warning my-4">'
        . 'Sorry, that auction does not exist. <a href="browse.php">Back to browse</a>'
        . '</div></div>';
    include_once ('footer.php');
    exit();
}

// Now auction data is available to use in the page
$seller_id = $auction['sellerId'];
$title = $auction['title'];
$description = $auction['itemDescription'];
$current_price = (float) $auction['currentPrice'];
$num_bids = (int) $auction['numBids'];
$end_time = new DateTime($auction['endDate']);
$winner_id = $auction['winnerId'];
$auction_status = $auction['auctionStatus'];
$review_score = $auction['score'];
$review_comment = $auction['comment'];
// Obtain the seller's rating overview
list($num_reviews, $avg_score) = get_review_summary($pdo, $seller_id);

// Get the bid history for selected auction, with highest bids first
$stmt = $pdo->prepare('SELECT b.amount, b.createdAt, u.username AS bidderName
                         FROM Bid b
                         JOIN User u ON u.userId = b.buyerId
                         WHERE b.auctionId = ?
                         ORDER BY b.amount DESC');
$stmt->execute([$item_id]);
$bids = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Retrieve the listing's images, in the order the seller arranged them
$query = 'SELECT imagePath FROM AuctionImage WHERE auctionId = ? ORDER BY displayOrder ASC';
$stmt = $pdo->prepare($query);
$stmt->execute([$item_id]);
$image_paths = $stmt->fetchAll(PDO::FETCH_COLUMN);

// TODO: Note: Auctions that have ended may pull a different set of data,
//       like whether the auction ended in a sale or was cancelled due
//       to lack of high-enough bids. Or maybe not.

// For auctions that have ended, show result
// (sold/not sold, if not why, if sold; to whom and for how much)
$now = new DateTime();
$outcome = '';
$review_mode = '';
$has_ended = $now > $end_time || $auction_status === 'seller_deleted';
if ($has_ended) {
    if ($auction_status === 'sold') {
        $outcome = 'This auction was won by ' . $auction['winnerName']
            . ' for £' . number_format($auction['winningAmount'], 2) . '.';
    } elseif ($auction_status === 'reserve_not_met') {
        $outcome = 'This auction ended without meeting the reserve price, so the item was not sold.';
    } elseif ($auction_status === 'no_bids') {
        $outcome = 'This auction ended with no bids.';
    } elseif ($auction_status === 'seller_deleted') {
        $outcome = 'The seller for this auction has been removed.';
    }
    // Which review block the template should render for a completed sale.
    if ($auction_status === 'sold') {
        if ($review_score) {
            $review_mode = 'review';
        } elseif (is_logged_in() && $_SESSION['userId'] == $winner_id) {
            $review_mode = 'form';
        } else {
            $review_mode = 'none';
        }
    }
}

// Calculate time to auction end:
$time_remaining = '';
if (!$has_ended) {
    $time_to_end = date_diff($now, $end_time);
    $time_remaining = ' (in ' . display_time_remaining($time_to_end) . ')';
}

// Get comments for selected auction, oldest first.
// Whether the author is the auction's seller is worked out here (bySeller)
$stmt = $pdo->prepare('SELECT c.commentId, c.body, c.createdAt, c.parentCommentId,
                              u.username AS authorName,
                              (c.authorId = a.sellerId) AS bySeller
                       FROM AuctionComment c
                       JOIN User u ON u.userId = c.authorId
                       JOIN Auction a ON a.auctionId = c.auctionId
                       WHERE c.auctionId = ?
                       ORDER BY c.createdAt ASC, c.commentId ASC');
$stmt->execute([$item_id]);
$comments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Split comments into questions and replies and group replies under the question's id
$questions = [];
$replies = [];
foreach ($comments as $comment) {
    if ($comment['parentCommentId'] === null) {
        $questions[] = $comment;
    } else {
        $replies[$comment['parentCommentId']][] = $comment;
    }
}

// Set action privileges based on current user role relative to auction
$user = current_user();
$is_owner = $user !== null &&
    $auction['sellerId'] !== null &&
    (int) $auction['sellerId'] === (int) $user['userId'];
$can_ask = $now < $end_time && is_buyer() && !$is_owner;
$can_reply = $now < $end_time && $is_owner;

// Retrieve and clear errors from post_comment.php (same format as in bid_error)
$comment_error = $_SESSION['comment_error'] ?? null;
unset($_SESSION['comment_error']);

// If the user has a session, use it to make a query to the database
// to determine if the user is already watching this item.
$has_session = is_logged_in();
$watching = false;

// Check whether the buyer is already watching this auction
if (is_buyer()) {
    $stmt = $pdo->prepare(
        'SELECT 1 FROM AuctionWatchlist
         WHERE userId = ? AND auctionId = ?'
    );

    $stmt->execute([$_SESSION['userId'], $item_id]);
    $watching = (bool) $stmt->fetchColumn();
}

?>


<div class="container">

<div class="row"> <!-- Row #1 with auction title + watch button -->
  <div class="col-sm-8"> <!-- Left col -->
    <h2 class="my-3"><?php echo h($title); ?><?php echo closing_soon_badge($end_time); ?></h2>
  </div>
  <div class="col-sm-4 align-self-center"> <!-- Right col -->
<?php
/* The following watchlist functionality uses JavaScript, but could
   just as easily use PHP as in other places in the code */
if (!$has_ended):
    ?>
    <div id="watch_nowatch" <?php if ($has_session && $watching) echo ('style="display: none"'); ?> >
      <button type="button" class="btn btn-outline-secondary btn-sm" onclick="addToWatchlist()">+ Add to watchlist</button>
    </div>
    <div id="watch_watching" <?php if (!$has_session || !$watching) echo ('style="display: none"'); ?> >
      <button type="button" class="btn btn-success btn-sm" disabled>Watching</button>
      <button type="button" class="btn btn-danger btn-sm" onclick="removeFromWatchlist()">Remove watch</button>
    </div>
<?php endif /* Print nothing otherwise */ ?>
  </div>
</div>

<div class="row"> <!-- Row #2 with auction description + bidding info -->
  <div class="col-sm-8"> <!-- Left col with item info -->

  <!-- Main image. A listing with no images falls through. -->
  <div class="itemMainImage">
<?php
echo thumbnail_html(
    $image_paths[0] ?? null,
    'id="main_image" class="img-fluid" style="max-height: 400px; object-fit: contain"',
    $image_paths ? $title : 'No photo provided for this listing'
);
?>
  </div>

  <!-- Only show thumbnail strip if there is more than one image. -->
<?php if (count($image_paths) > 1): ?>
  <div class="d-flex flex-wrap mt-2">
<?php foreach ($image_paths as $i => $path): ?>
    <button type="button" class="btn p-0 mr-2 mb-2" onclick="showImage(this)">
<?php
        echo thumbnail_html(
            $path,
            'class="img-thumbnail" style="width: 72px; height: 72px; object-fit: cover"',
            'Photo ' . ($i + 1) . ' of ' . count($image_paths)
        );
?>
    </button>
<?php endforeach; ?>
  </div>
<?php endif; ?>

  <!-- item description and details -->
    <div class="itemDescription">
    <?php echo nl2br(h($description)); ?>
    </div>
    <ul class="list-unstyled mt-3">
      <li><strong>Category:</strong> <?php echo h($auction['category']); ?></li>
      <li><strong>Condition:</strong> <?php echo h(ucfirst($auction['itemCondition'])); ?></li>
      <li>
        <strong>Seller:</strong>
        <?php if ($auction['sellerName']): ?>
          <a href="reviews.php?seller_id=<?php echo (int) $seller_id; ?>">
            <?php echo h($auction['sellerName']); ?>
          </a>
          <?php if ($num_reviews > 0): ?>
            <span class="badge badge-<?php echo $avg_score >= 4
            ? 'success'
            : ($avg_score >= 3 ? 'warning' : 'danger'); ?> align-middle">
              <?php echo number_format((float) $avg_score, 1); ?>/5
            </span>
            <small class="text-muted">
              from <?php echo $num_reviews; ?>
              review<?php echo $num_reviews === 1 ? '' : 's'; ?>
            </small>
          <?php else: ?>
            <small class="text-muted">No reviews yet</small>
          <?php endif; ?>
        <?php else: ?>
          Account deleted
        <?php endif; ?>
      </li>
      <li><strong>Starting price:</strong> £<?php echo number_format($auction['startingPrice'], 2); ?></li>
    </ul>

    <!-- Live bidding history -->
    <div id="live-bids"
         data-auction-id="<?php echo (int) $item_id; ?>">

      <h4 class="mt-4">Recent bids</h4>

      <table class="table table-sm">
        <thead>
          <tr>
            <th>Bidder</th>
            <th>Amount</th>
            <th>Time</th>
          </tr>
        </thead>

        <tbody id="live-bids-list">
          <?php if (count($bids) === 0): ?>
            <tr>
              <td colspan="3">No bids yet.</td>
            </tr>
          <?php else: ?>
            <?php foreach (array_slice($bids, 0, 10) as $bid): ?>
              <tr>
                <td><?php echo h($bid['bidderName']); ?></td>
                <td>£<?php echo number_format($bid['amount'], 2); ?></td>
                <td>
                  <?php echo date_format(
            new DateTime($bid['createdAt']),
            'j M H:i'
        ); ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>

      <small id="live-bids-status" class="text-muted">
        Loading live updates...
      </small>

    </div> <!-- End of live bidding history -->

    <!-- Questions and answers -->
    <div id="comments" class="mt-4 mb-5">
      <h4>Comments</h4>

      <?php if ($comment_error): ?>
        <div class="alert alert-danger" role="alert"><?php echo h($comment_error); ?></div>
      <?php endif; ?>

      <?php if (count($questions) === 0): ?>
        <p class="text-muted">No comments yet.</p>
      <?php endif; ?>

      <?php foreach ($questions as $question): ?>
        <div class="card mb-3">
          <div class="card-body">
            <p class="mb-1">
              <strong><?php echo h($question['authorName']); ?></strong>
              <small class="text-muted"><?php echo date_format(new DateTime($question['createdAt']), 'j M H:i'); ?></small>
            </p>
            <p class="mb-2"><?php echo nl2br(h($question['body'])); ?></p>

            <?php foreach ($replies[$question['commentId']] ?? [] as $reply): ?>
              <div class="border-left pl-3 ml-2 mb-2">
                <p class="mb-1">
                  <strong><?php echo h($reply['authorName']); ?></strong>
                  <?php if ($reply['bySeller']): ?>
                    <span class="badge badge-primary">Seller</span>
                  <?php endif; ?>
                  <small class="text-muted"><?php echo date_format(new DateTime($reply['createdAt']), 'j M H:i'); ?></small>
                </p>
                <p class="mb-0"><?php echo nl2br(h($reply['body'])); ?></p>
              </div>
            <?php endforeach; ?>

            <?php if ($can_reply): ?>
              <form method="POST" action="post_comment.php" class="mt-2">
                <input type="hidden" name="auctionId" value="<?php echo (int) $item_id; ?>">
                <input type="hidden" name="parentCommentId" value="<?php echo (int) $question['commentId']; ?>">
                <textarea name="body" class="form-control form-control-sm" rows="2"
                          maxlength="1000" placeholder="Write a reply" required></textarea>
                <button type="submit" class="btn btn-outline-primary btn-sm mt-1">Reply</button>
              </form>
            <?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>

      <?php if ($can_ask): ?>
        <form method="POST" action="post_comment.php">
          <input type="hidden" name="auctionId" value="<?php echo (int) $item_id; ?>">
          <label for="question_body">Ask the seller a question about this item</label>
          <textarea id="question_body" name="body" class="form-control" rows="3"
                    maxlength="1000" required></textarea>
          <button type="submit" class="btn btn-primary mt-2">Post</button>
        </form>
      <?php elseif ($now >= $end_time): ?>
        <p class="text-muted">This auction has ended, so comments are closed.</p>
      <?php elseif (!is_logged_in()): ?>
        <p class="text-muted">Log in as a buyer to ask the seller a question.</p>
      <?php endif; ?>
    </div> <!-- End of questions and answers -->

  </div> <!-- End of left col with item info -->

  <div class="col-sm-4"> <!-- Right col with bidding info -->

    <?php
    // Retrieve any error from place_bid.php
    $bidError = $_SESSION['bid_error'] ?? null;
    $oldAmount = $_SESSION['bid_old_amount'] ?? '';

    // Clear the saved message after reading it
    unset($_SESSION['bid_error'], $_SESSION['bid_old_amount']);
    ?>

    <?php if ($bidError): ?>
      <div class="alert alert-danger" role="alert">
        <?php echo htmlspecialchars(
            $bidError,
            ENT_QUOTES,
            'UTF-8'
        ); ?>
      </div>
    <?php endif; ?>

    <p>
<?php if ($has_ended): ?>

    <?php if ($auction_status === 'seller_deleted'): ?>
     <?php // endDate is still in the future here, so printing it would mislead ?>
     <?php echo h($outcome); ?></p>
    <?php else: ?>
     This auction ended <?php echo (date_format($end_time, 'j M H:i')) ?>
     <!-- Result of the auction printed here -->
      <br><?php echo h($outcome); ?></p>
    <?php endif; ?>

    <?php
    // Retrieve any error from add_review.php, then clear it so it shows once
    $review_error = $_SESSION['review_error'] ?? null;
    unset($_SESSION['review_error']);
    ?>

    <?php if ($review_error): ?>
      <div class="alert alert-danger" role="alert">
        <?php echo h($review_error); ?>
      </div>
    <?php endif; ?>

    <?php if ($review_mode === 'review'): ?>
      <div class="card mb-3">
        <div class="card-body">
          <h6 class="card-title">Buyer review</h6>
          <span class="badge badge-<?php echo $review_score >= 4 ? 'success' : ($review_score >= 3 ? 'warning' : 'danger'); ?>">
            <?php echo (int) $review_score; ?> / 5
          </span>
          <?php if ($review_comment): ?>
            <p class="card-text text-muted mt-2 mb-0"><?php echo nl2br(h($review_comment)); ?></p>
          <?php endif; ?>
        </div>
      </div>
    <?php elseif ($review_mode === 'form'): ?>
      <div class="card mb-3">
        <div class="card-body">
          <h6 class="card-title">Review this seller</h6>
          <form method="POST" action="add_review.php">
            <input type="hidden" name="auctionId" value="<?php echo (int) $item_id; ?>">
            <div class="form-group">
              <label for="score">Rating out of 5</label>
              <input type="number" class="form-control" id="score" name="score"
                     min="1" max="5" step="1" required>
            </div>
            <div class="form-group">
              <label for="comment">Comment <small class="text-muted">(optional, up to 1000 characters)</small></label>
              <textarea class="form-control" id="comment" name="comment" rows="3"></textarea>
            </div>
            <button type="submit" class="btn btn-primary form-control">Submit review</button>
          </form>
        </div>
      </div>
    <?php elseif ($review_mode === 'none'): ?>
      <p class="text-muted">The buyer has not reviewed this seller yet.</p>
    <?php endif; ?>
<?php else: ?>
     Auction ends <?php echo (date_format($end_time, 'j M H:i') . $time_remaining) ?></p>


    <p class="lead">
      Current bid:
      <span id="live-current-bid">
        £<?php echo number_format($current_price, 2); ?>
      </span>
    </p>


    <!-- Bidding form -->
    <form method="POST" action="place_bid.php">

     <input type="hidden"
         name="auctionId"
         value="<?php echo ((int) $item_id); ?>">

    <div class="input-group">
      <div class="input-group-prepend">
        <span class="input-group-text">£</span>
      </div>


      <input type="number"
            class="form-control"
            id="bid"
            name="amount"
            step="0.01"
            min="0.01"
            value="<?php echo htmlspecialchars(
        (string) $oldAmount,
        ENT_QUOTES,
        'UTF-8'
    ); ?>"
            required>


    </div>

    <button type="submit" class="btn btn-primary form-control">
      Place bid
    </button>
  </form>

  <?php endif; ?>


  </div> <!-- End of right col with bidding info -->

</div> <!-- End of row #2 -->


<script src="js/live_bids.js" defer></script>
<?php include_once ('footer.php') ?>


<script>
// JavaScript functions: addToWatchlist and removeFromWatchlist.

function addToWatchlist(button) {
  console.log("These print statements are helpful for debugging btw");

  // This performs an asynchronous call to a PHP function using POST method.
  // Sends item ID as an argument to that function.
  $.ajax('watchlist_funcs.php', {
    type: "POST",
    data: {functionname: 'add_to_watchlist', arguments: [<?php echo ($item_id); ?>]},

    success:
      function (obj, textstatus) {
        // Callback function for when call is successful and returns obj
        console.log("Success");
        var objT = obj.trim();

        if (objT == "success") {
          $("#watch_nowatch").hide();
          $("#watch_watching").show();
        }
        else {
          var mydiv = document.getElementById("watch_nowatch");
          mydiv.appendChild(document.createElement("br"));
          mydiv.appendChild(document.createTextNode("Add to watch failed. Try again later."));
        }
      },

    error:
      function (obj, textstatus) {
        console.log("Error");
      }
  }); // End of AJAX call

} // End of addToWatchlist func

function removeFromWatchlist(button) {
  // This performs an asynchronous call to a PHP function using POST method.
  // Sends item ID as an argument to that function.
  $.ajax('watchlist_funcs.php', {
    type: "POST",
    data: {functionname: 'remove_from_watchlist', arguments: [<?php echo ($item_id); ?>]},

    success:
      function (obj, textstatus) {
        // Callback function for when call is successful and returns obj
        console.log("Success");
        var objT = obj.trim();

        if (objT == "success") {
          $("#watch_watching").hide();
          $("#watch_nowatch").show();
        }
        else {
          var mydiv = document.getElementById("watch_watching");
          mydiv.appendChild(document.createElement("br"));
          mydiv.appendChild(document.createTextNode("Watch removal failed. Try again later."));
        }
      },

    error:
      function (obj, textstatus) {
        console.log("Error");
      }
  }); // End of AJAX call

} // End of addToWatchlist func

// Put the clicked image as the main image
function showImage(button) {
  var thumbnail = button.querySelector('img');
  document.getElementById('main_image').src = thumbnail.src;
}
</script>
