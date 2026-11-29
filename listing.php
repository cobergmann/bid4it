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
                 COALESCE(bs.numBids, 0)                  AS numBids
          FROM Auction a
          LEFT JOIN User u ON u.userId = a.sellerId
          LEFT JOIN (
              SELECT auctionId, MAX(amount) AS highestBid, COUNT(*) AS numBids
              FROM Bid
              GROUP BY auctionId
          ) bs ON bs.auctionId = a.auctionId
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
$title = $auction['title'];
$description = $auction['itemDescription'];
$current_price = (float) $auction['currentPrice'];
$num_bids = (int) $auction['numBids'];
$end_time = new DateTime($auction['endDate']);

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
if ($now > $end_time) {
    if (count($bids) == 0) {
        $outcome = 'This auction ended with no bids.';
    } elseif ($auction['reservePrice'] !== null && $current_price < (float) $auction['reservePrice']) {
        $outcome = 'This auction ended without meeting the reserve price, so the item was not sold.';
    } else {
        $outcome = 'This auction was won by ' . $bids[0]['bidderName']
            . ' for £' . number_format($current_price, 2) . '.';
    }
}

// Calculate time to auction end:
$time_remaining = '';
if ($now < $end_time) {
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

// TODO: If the user has a session, use it to make a query to the database
//       to determine if the user is already watching this item.
//       For now, this is hardcoded.
$has_session = true;
$watching = false;
?>


<div class="container">

<div class="row"> <!-- Row #1 with auction title + watch button -->
  <div class="col-sm-8"> <!-- Left col -->
    <h2 class="my-3"><?php echo h($title); ?></h2>
  </div>
  <div class="col-sm-4 align-self-center"> <!-- Right col -->
<?php
/* The following watchlist functionality uses JavaScript, but could
   just as easily use PHP as in other places in the code */
if ($now < $end_time):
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
      <li><strong>Seller:</strong> <?php echo h($auction['sellerName'] ?? 'Account deleted'); ?></li>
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
<?php if ($now > $end_time): ?>


     This auction ended <?php echo (date_format($end_time, 'j M H:i')) ?>
     <!-- Result of the auction printed here -->
      <br><?php echo h($outcome); ?></p>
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
