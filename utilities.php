<?php

// display_time_remaining:
// Helper function to figure out what time to display
function display_time_remaining($interval)
{
    if ($interval->days == 0 && $interval->h == 0) {
        // Less than one hour remaining, print mins + seconds
        $time_remaining = $interval->format('%im %Ss');
    } else if ($interval->days == 0) {
        // Less than one day remaining print hrs + mins
        $time_remaining = $interval->format('%hh %im');
    } else {
        // Over one day remaining, print days + hrs
        $time_remaining = $interval->format('%ad %hh');
    }

    return $time_remaining;
}

// html escape helper function
function h($text)
{
    return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}

// get_categories function
// Returns the list of categories read from the database.
// Dropdown will always match the schema, avoids storing copy in PHP code.
function get_categories($pdo)
{
    $query = <<<SQL
        SELECT COLUMN_TYPE
        FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = 'Auction'
          AND COLUMN_NAME = 'category'
        SQL;
    // fetchColumn() returns value of the first column of first row.
    $column_type = $pdo->query($query)->fetchColumn();

    // Pull out category values from single quotes.
    preg_match_all("/'((?:[^']|'')*)'/", $column_type, $matches);
    return str_replace("''", "'", $matches[1]);
}

// listing_summary function
// gets shared pieces of text used by both listing layouts below
// returns short description with number of bids and time remaining.
function listing_summary($desc, $num_bids, $end_time, $max_desc_length)
{
    // cut off long descriptions
    if (mb_strlen($desc) > $max_desc_length) {
        $desc_shortened = mb_substr($desc, 0, $max_desc_length) . '...';
    } else {
        $desc_shortened = $desc;
    }

    // clarify language of bid vs. bids
    $bids_text = $num_bids . ($num_bids == 1 ? ' bid' : ' bids');

    // calculate time to auction end
    $now = new DateTime();
    if ($now > $end_time) {
        $time_remaining = 'This auction has ended';
    } else {
        $time_to_end = date_diff($now, $end_time);
        $time_remaining = display_time_remaining($time_to_end) . ' remaining';
    }

    return [$desc_shortened, $bids_text, $time_remaining];
}

// thumbnail_html:
// Builds the <img> tag for a listing thumbnail, falling back to the shared
// placeholder when the auction has no image of its own. Only the fallback and
// the escaping are common to both layouts, so each caller passes the
// attributes that differ (Bootstrap class, dimensions).
function thumbnail_html($thumb_path, $attributes, $alt = '')
{
    $image_src = $thumb_path ?? 'images/placeholder_image.jpeg';
    return '<img src="' . h($image_src) . '" alt="' . h($alt) . '" ' . $attributes . '>';
}

// closing_soon_badge:
// Returns a red "Closing soon" badge if the auction ends within the next
// 24 hours, or an empty string otherwise (including auctions that have ended).
function closing_soon_badge($end_time)
{
    $now = new DateTime();
    $cutoff = new DateTime('+24 hours');

    if ($end_time > $now && $end_time <= $cutoff) {
        return ' <span class="badge badge-danger align-middle">Closing soon</span>';
    }
    return '';
}

// print_listing_li:
// This function prints an HTML <li> element containing an auction listing
// (used by the "list" view). $category, $peer_bids and $thumb_path are optional.
function print_listing_li($item_id, $title, $desc, $price, $num_bids, $end_time, $category, $peer_bids = null, $thumb_path = null, $status_badge = '')
{
    list($desc_shortened, $bids_text, $time_remaining) =
        listing_summary($desc, $num_bids, $end_time, 250);

    $category_badge = ' <span class="badge badge-secondary align-middle">' . h($category) . '</span>';
    $closing_badge = closing_soon_badge($end_time);
    $peer_badge = '';
    if ($peer_bids !== null) {
        $peer_badge = ' <span class="badge badge-info align-middle">'
            . h($peer_bids)
            . ($peer_bids == 1 ? ' similar buyer' : ' similar buyers')
            . '</span>';
    }

    $thumbnail = thumbnail_html($thumb_path,
        'style="width: 80px; height: 80px; object-fit: cover"');

    // Print HTML
    echo ('
    <li class="list-group-item d-flex justify-content-between">
    <div>' . $thumbnail . '</div>
    <div class="p-2 mr-5 flex-grow-1"><h5><a href="listing.php?item_id=' . (int) $item_id . '">' . h($title) . '</a>' . $category_badge . $closing_badge . $peer_badge . $status_badge . '</h5>' . h($desc_shortened) . '</div>
    <div class="text-center text-nowrap"><span style="font-size: 1.5em">£' . number_format($price, 2) . '</span><br/>' . $bids_text . '<br/>' . $time_remaining . '</div>
  </li>');
}

// print_listing_card:
// Prints the same information as print_listing_li, but as a Bootstrap card
// for the "grid" view of the browse page.
function print_listing_card($item_id, $title, $desc, $price, $num_bids, $end_time, $category, $thumb_path = null)
{
    list($desc_shortened, $bids_text, $time_remaining) =
        listing_summary($desc, $num_bids, $end_time, 100);

    $thumbnail = thumbnail_html($thumb_path,
        'class="card-img-top" style="height: 180px; object-fit: cover"');

    $closing_badge = closing_soon_badge($end_time);

    echo ('
    <div class="col-sm-6 col-lg-4 mb-4">
      <div class="card h-100">' . $thumbnail . '
        <div class="card-body">
          <span class="badge badge-secondary mb-2">' . h($category) . '</span>' . $closing_badge . '
          <h5 class="card-title"><a href="listing.php?item_id=' . (int) $item_id . '">' . h($title) . '</a></h5>
          <p class="card-text">' . h($desc_shortened) . '</p>
        </div>
        <div class="card-footer d-flex justify-content-between">
          <strong>£' . number_format($price, 2) . '</strong>
          <small class="text-muted text-right">' . $bids_text . '<br/>' . $time_remaining . '</small>
        </div>
      </div>
    </div>');
}

// print_listings:
// This function iterates through an array of rows and prints each in an HTML <li> element containing an auction listing
// (used to show the list view on "Recommended"). $peerCount is optional.
function print_listings(array $rows)
{
    ?>
    <ul class="list-group">
    <?php
    foreach ($rows as $row) {
        $end_date = new DateTime($row['endDate']);
        print_listing_li($row['auctionId'], $row['title'], $row['itemDescription'], $row['currentPrice'], $row['numBids'], $end_date, $row['category'], $row['peerCount'] ?? null, $row['thumbPath'] ?? null, $row['statusBadge'] ?? '');
    }
    ?>
    </ul>
    <?php
}

// get_review_summary:
// This function returns an array including the number of reviews and the average score across these reviews for a seller.
function get_review_summary($pdo, $seller_id)
{
    $query = <<<SQL
        SELECT
            COUNT(r.score) AS numReviews,
            AVG(r.score) AS avgScore
        FROM Auction a
        LEFT JOIN Review r ON r.auctionId = a.auctionId
        WHERE a.sellerId = ? -- no GROUP BY needed since the WHERE sets the group
        SQL;
    $stmt = $pdo->prepare($query);
    $stmt->execute([$seller_id]);
    $summary = $stmt->fetch(PDO::FETCH_ASSOC);
    return array((int) $summary['numReviews'], $summary['avgScore']);
}

?>
