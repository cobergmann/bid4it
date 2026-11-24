<?php
require_once __DIR__ . '/auth.php';
require_seller();
include_once 'header.php';
?>

<div class="container my-5">

<?php

// This function takes the form data and adds the new auction to the database.

require_once __DIR__ . '/db_connection.php';

// Get the currently logged-in seller
$user = current_user();
$sellerId = $user['userId'];




// Only process form submissions
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    exit('Invalid request.');
}

// Retrieve the information submitted by the seller
$title = trim($_POST['auctionTitle'] ?? '');
$description = trim($_POST['auctionDetails'] ?? '');
$category = $_POST['auctionCategory'] ?? '';
$itemCondition = $_POST['itemCondition'] ?? '';
$startingPrice = $_POST['auctionStartPrice'] ?? '';
$reservePrice = $_POST['auctionReservePrice'] ?? '';
$endDate = $_POST['auctionEndDate'] ?? '';


// Check that all required fields have been provided
if (
    $title === '' ||
    $description === '' ||
    $category === '' ||
    $itemCondition === '' ||
    $startingPrice === '' ||
    $endDate === ''
) {
    exit('Error: Please complete all required fields.');
}

// Check the maximum title length
if (mb_strlen($title) > 80) {
    exit('Error: Auction title cannot exceed 80 characters.');
}

// Validate category
$validCategories = [
    'Electronics', 'Computing', 'Photography',
    'Musical Instruments', 'Books', 'Collectibles',
    'Furniture', 'Fashion', 'Sports Equipment',
    'Home and Garden', 'Toys and Games', 'Art'
];

if (!in_array($category, $validCategories, true)) {
    exit('Error: Invalid auction category.');
}

// Validate item condition
$validConditions = ['new', 'excellent', 'good', 'fair', 'bad'];

if (!in_array($itemCondition, $validConditions, true)) {
    exit('Error: Invalid item condition.');
}


 // Validate starting price
if (!is_numeric($startingPrice) || $startingPrice < 0 ||
    !preg_match('/^\d+(\.\d{1,2})?$/', (string) $startingPrice) ||
    $startingPrice > 99999999.99) {
    exit('Error: Invalid starting price.');
}

// Validate optional reserve price
if ($reservePrice === '') {
    $reservePrice = null;
} elseif (!is_numeric($reservePrice) || $reservePrice < 0 ||
          !preg_match('/^\d+(\.\d{1,2})?$/', (string) $reservePrice) ||
          $reservePrice > 99999999.99) {
    exit('Error: Invalid reserve price.');
}



// Validate the end date
$date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $endDate);

if (!$date || $date->format('Y-m-d\TH:i') !== $endDate ||
    $date <= new DateTimeImmutable()) {
    exit('Error: End date must be a valid future date.');
}

// Convert date into MariaDB DATETIME format
$endDate = $date->format('Y-m-d H:i:s');



try {
    $sql = "INSERT INTO Auction
            (title, itemDescription, category, itemCondition,
             startingPrice, reservePrice, endDate, sellerId)
            VALUES
            (:title, :description, :category, :itemCondition,
             :startingPrice, :reservePrice, :endDate, :sellerId)";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        'title' => $title,
        'description' => $description,
        'category' => $category,
        'itemCondition' => $itemCondition,
        'startingPrice' => $startingPrice,
        'reservePrice' => $reservePrice,
        'endDate' => $endDate,
        'sellerId' => $sellerId
    ]);

    $auctionId = $pdo->lastInsertId();

    echo '<div class="text-center">
            Auction successfully created!
            <a href="listing.php?item_id=' . urlencode($auctionId) . '">
                View your new listing.
            </a>
          </div>';


} catch (PDOException $e) {
    error_log($e->getMessage());
    echo '<div class="alert alert-danger">
            Unable to create auction. Please try again.
          </div>';
}

?>

</div>

<?php include_once ('footer.php') ?>

