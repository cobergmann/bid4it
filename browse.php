<?php include_once("header.php")?>
<?php require_once("utilities.php")?>
<?php require_once("db_connection.php")?>

<?php
  // =========================================================================
  // 1. Read and validate search options from URL
  // -------------------------------------------------------------------------
  // Use method="get" so everything the user chose arrives in
  // the URL and every value is checked against list of allowed values (or given a safe
  // default) before it gets near the SQL query.
  // =========================================================================

  // Keyword: free text. No keyword --> "match everything"
  $keyword = isset($_GET['keyword']) ? trim($_GET['keyword']) : '';

  // Category: must be one of the defined categories from database
  $categories = get_categories($pdo);
  $category = $_GET['cat'] ?? 'all';
  if ($category !== 'all' && !in_array($category, $categories, true)) {
    $category = 'all';
  }

  // Status: show running auctions, finished ones, or both
  $statuses = [
    'active' => 'Active auctions',
    'ended'  => 'Ended auctions',
    'all'    => 'Active and ended',
  ];
  $status = $_GET['status'] ?? 'active';
  if (!array_key_exists($status, $statuses)) {
    $status = 'active';
  }

  // Sort order options.
  // auctionId is a final tie-breaker so the order is stable across pages.
  $orderings = [
    'date'      => ['Soonest expiry',          'a.endDate ASC, a.auctionId ASC'],
    'pricelow'  => ['Price (low to high)',     'currentPrice ASC, a.endDate ASC, a.auctionId ASC'],
    'pricehigh' => ['Price (high to low)',     'currentPrice DESC, a.endDate ASC, a.auctionId ASC'],
    'newest'    => ['Newly listed',            'a.startDate DESC, a.auctionId DESC'],
    'bids'      => ['Most bids',               'numBids DESC, a.endDate ASC, a.auctionId ASC'],
    'title'     => ['Title (A to Z)',          'a.title ASC, a.auctionId ASC'],
  ];
  $ordering = $_GET['order_by'] ?? 'date';
  if (!array_key_exists($ordering, $orderings)) {
    $ordering = 'date';
  }

  // Layout: a vertical list or a grid of cards.
  $view = (isset($_GET['view']) && $_GET['view'] === 'grid') ? 'grid' : 'list';

  // Page number: a whole number, at least 1.
  $curr_page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
  if ($curr_page < 1) {
    $curr_page = 1;
  }
  $results_per_page = 10;

  // =========================================================================
  // 2. Building where clause and parameters for SQL query
  // -------------------------------------------------------------------------
  // Conditions are collected in $where, and the user's values go into
  // $params as "?" placeholders so typing SQL into the search box won't change the query
  // The values in $params are in the same order as the "?" in the SQL.
  // =========================================================================
  $where = [];
  $params = [];

  // Split keyword into words. Every word must appear somewhere in the
  // title or the description. The comparison is case-insensitive.
  if ($keyword !== '') {
    $words = preg_split('/\s+/', $keyword);
    foreach ($words as $word) {
      $pattern = '%' . addcslashes($word, '%_\\') . '%';
      $where[] = '(a.title LIKE ? OR a.itemDescription LIKE ?)';
      $params[] = $pattern;
      $params[] = $pattern;
    }
  }

  if ($category !== 'all') {
    $where[] = 'a.category = ?';
    $params[] = $category;
  }

  // An auction is still running if its end date is in the future and its
  // seller exists (could have auction where seller deleted their account 
  // before it ends - don't want that to count as active).
  if ($status === 'active') {
    $where[] = '(a.endDate > NOW() AND a.sellerId IS NOT NULL)';
  }
  elseif ($status === 'ended') {
    $where[] = '(a.endDate <= NOW() OR a.sellerId IS NULL)';
  }

  $where_sql = count($where) > 0 ? 'WHERE ' . implode(' AND ', $where) : '';

  // =========================================================================
  // 3. Count matching options
  // =========================================================================
  $count_sql = "SELECT COUNT(*) AS total FROM Auction a $where_sql";
  $stmt = $pdo->prepare($count_sql);
  $stmt->execute($params);  // fills in each "?" with the matching value
  $num_results = (int)$stmt->fetchColumn();

  $max_page = max(1, (int)ceil($num_results / $results_per_page));
  if ($curr_page > $max_page) {
    $curr_page = $max_page;
  }
  $offset = ($curr_page - 1) * $results_per_page;

  // =========================================================================
  // 4. Fetch first page of results
  // -------------------------------------------------------------------------
  // The subquery works out the highest bid and number of bids for every auction 
  // that has bids and the LEFT JOIN keeps auctions that have none 
  // =========================================================================
  $order_sql = $orderings[$ordering][1];
  $results_sql = "
    SELECT a.auctionId, a.title, a.itemDescription, a.category, a.endDate,
           COALESCE(bs.highestBid, a.startingPrice) AS currentPrice,
           COALESCE(bs.numBids, 0)                  AS numBids
    FROM Auction a
    LEFT JOIN (
        SELECT auctionId, MAX(amount) AS highestBid, COUNT(*) AS numBids
        FROM Bid
        GROUP BY auctionId
    ) bs ON bs.auctionId = a.auctionId
    $where_sql
    ORDER BY $order_sql
    LIMIT ? OFFSET ?";

  // Bind each value one at a time instead of passing $params to
  // execute() which could cause a syntax error 
  // bindValue with PDO::PARAM_INT sends LIMIT and OFFSET as numbers
  $stmt = $pdo->prepare($results_sql);
  foreach ($params as $i => $value) {
    $stmt->bindValue($i + 1, $value, PDO::PARAM_STR);
  }
  $stmt->bindValue(count($params) + 1, $results_per_page, PDO::PARAM_INT);
  $stmt->bindValue(count($params) + 2, $offset, PDO::PARAM_INT);
  $stmt->execute();
  $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);  // array of rows keyed by column name
?>

<div class="container">

<h2 class="my-3">Browse listings</h2>

<div id="searchSpecs">
<!-- When this form is submitted, this PHP page is what processes it.
     Search/sort specs are passed to this page through parameters in the URL
     (GET method of passing data to a page). -->
<form method="get" action="browse.php">
  <!-- Remembers current layout when Search or a dropdown submits the
       form. When a List/Grid button is clicked, the button's own value is
       sent too. it comes later in the form, and PHP keeps the last value. -->
  <input type="hidden" name="view" value="<?php echo $view; ?>">
  <div class="row">
    <div class="col-md-6 pr-md-0">
      <div class="form-group">
        <label for="keyword" class="sr-only">Search keyword:</label>
	    <div class="input-group">
          <div class="input-group-prepend">
            <span class="input-group-text bg-transparent pr-0 text-muted">
              <i class="fa fa-search"></i>
            </span>
          </div>
          <input type="text" class="form-control border-left-0" id="keyword" name="keyword"
                 placeholder="Search for anything" value="<?php echo h($keyword); ?>">
        </div>
      </div>
    </div>
    <div class="col-md-4 pr-md-0">
      <div class="form-group">
        <label for="cat" class="sr-only">Search within:</label>
        <select class="form-control" id="cat" name="cat">
          <option value="all">All categories</option>
<?php
  // Category options come from the database (see get_categories).
  foreach ($categories as $cat_option) {
    $selected = ($cat_option === $category) ? ' selected' : '';
    echo '          <option value="' . h($cat_option) . '"' . $selected . '>' . h($cat_option) . "</option>\n";
  }
?>
        </select>
      </div>
    </div>
    <div class="col-md-2">
      <button type="submit" class="btn btn-primary btn-block">Search</button>
    </div>
  </div>
  <div class="row">
    <div class="col-md-4 pr-md-0">
      <div class="form-group form-inline">
        <label class="mr-2" for="order_by">Sort by:</label>
        <select class="form-control" id="order_by" name="order_by" onchange="this.form.submit()">
<?php
  foreach ($orderings as $key => $info) {
    $selected = ($key === $ordering) ? ' selected' : '';
    echo '          <option value="' . $key . '"' . $selected . '>' . h($info[0]) . "</option>\n";
  }
?>
        </select>
      </div>
    </div>
    <div class="col-md-4 pr-md-0">
      <div class="form-group form-inline">
        <label class="mr-2" for="status">Show:</label>
        <select class="form-control" id="status" name="status" onchange="this.form.submit()">
<?php
  foreach ($statuses as $key => $label) {
    $selected = ($key === $status) ? ' selected' : '';
    echo '          <option value="' . $key . '"' . $selected . '>' . h($label) . "</option>\n";
  }
?>
        </select>
      </div>
    </div>
    <div class="col-md-4 text-md-right">
      <!-- List / grid toggle. Clicking a button submits the form with
           view=list or view=grid, keeping all the other choices. -->
      <div class="btn-group" role="group" aria-label="Layout">
        <button type="submit" name="view" value="list"
                class="btn btn-outline-secondary<?php echo $view === 'list' ? ' active' : ''; ?>">
          <i class="fa fa-list"></i> List
        </button>
        <button type="submit" name="view" value="grid"
                class="btn btn-outline-secondary<?php echo $view === 'grid' ? ' active' : ''; ?>">
          <i class="fa fa-th"></i> Grid
        </button>
      </div>
    </div>
  </div>
</form>
</div> <!-- end search specs bar -->

</div>

<div class="container mt-4">

<?php
  // =========================================================================
  // 5. Print the results
  // =========================================================================
  if ($num_results === 0) {
    echo '<div class="alert alert-info">No auctions match your search. '
       . 'Try different keywords, another category, or <a href="browse.php?status=all">show all auctions</a>.</div>';
  }
  else {
    $first = $offset + 1;
    $last = $offset + count($rows);
    echo '<p class="text-muted">Showing ' . $first . '&ndash;' . $last . ' of ' . $num_results
       . ($num_results == 1 ? ' auction' : ' auctions') . '</p>';

    echo ($view === 'grid') ? '<div class="row">' : '<ul class="list-group">';

    foreach ($rows as $row) {
      $end_date = new DateTime($row['endDate']);
      if ($view === 'grid') {
        print_listing_card($row['auctionId'], $row['title'], $row['itemDescription'],
                           $row['currentPrice'], $row['numBids'], $end_date, $row['category']);
      }
      else {
        print_listing_li($row['auctionId'], $row['title'], $row['itemDescription'],
                         $row['currentPrice'], $row['numBids'], $end_date, $row['category']);
      }
    }

    echo ($view === 'grid') ? '</div>' : '</ul>';
  }
?>

<?php if ($max_page > 1): ?>
<!-- Pagination for results listings -->
<nav aria-label="Search results pages" class="mt-5">
  <ul class="pagination justify-content-center">

<?php
  // Build page links that keep every current search option. http_build_query
  // URL-encodes the values, so keywords with spaces or "&" don't break links.
  $page_link = function ($page) use ($keyword, $category, $status, $ordering, $view) {
    return 'browse.php?' . h(http_build_query([
      'keyword'  => $keyword,
      'cat'      => $category,
      'status'   => $status,
      'order_by' => $ordering,
      'view'     => $view,
      'page'     => $page,
    ]));
  };

  $high_page_boost = max(3 - $curr_page, 0);
  $low_page_boost = max(2 - ($max_page - $curr_page), 0);
  $low_page = max(1, $curr_page - 2 - $low_page_boost);
  $high_page = min($max_page, $curr_page + 2 + $high_page_boost);

  if ($curr_page != 1) {
    echo('
    <li class="page-item">
      <a class="page-link" href="' . $page_link($curr_page - 1) . '" aria-label="Previous">
        <span aria-hidden="true"><i class="fa fa-arrow-left"></i></span>
        <span class="sr-only">Previous</span>
      </a>
    </li>');
  }

  for ($i = $low_page; $i <= $high_page; $i++) {
    $active = ($i == $curr_page) ? ' active' : '';
    echo('
    <li class="page-item' . $active . '">
      <a class="page-link" href="' . $page_link($i) . '">' . $i . '</a>
    </li>');
  }

  if ($curr_page != $max_page) {
    echo('
    <li class="page-item">
      <a class="page-link" href="' . $page_link($curr_page + 1) . '" aria-label="Next">
        <span aria-hidden="true"><i class="fa fa-arrow-right"></i></span>
        <span class="sr-only">Next</span>
      </a>
    </li>');
  }
?>

  </ul>
</nav>
<?php endif; ?>

</div>

<?php include_once("footer.php")?>
