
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
if (!is_numeric($startingPrice) ||
        $startingPrice < 0 ||
        !preg_match('/^\d+(\.\d{1,2})?$/', (string) $startingPrice) ||
        $startingPrice > 99999999.99) {
    exit('Error: Invalid starting price.');
}

// Validate optional reserve price
if ($reservePrice === '') {
    $reservePrice = null;
} elseif (!is_numeric($reservePrice) ||
        $reservePrice < 0 ||
        !preg_match('/^\d+(\.\d{1,2})?$/', (string) $reservePrice) ||
        $reservePrice > 99999999.99) {
    exit('Error: Invalid reserve price.');
}

// Validate the end date
$date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $endDate);

if (!$date ||
        $date->format('Y-m-d\TH:i') !== $endDate ||
        $date <= new DateTimeImmutable()) {
    exit('Error: End date must be a valid future date.');
}

// Convert date into MariaDB DATETIME format
$endDate = $date->format('Y-m-d H:i:s');

// Validate optional auction images
$images = [];

$allowedTypes = [
    'image/jpeg' => 'jpeg',
    'image/png' => 'png',
    'image/webp' => 'webp'
];

if (isset($_FILES['auctionImages'])) {
    $files = $_FILES['auctionImages'];

    foreach ($files['error'] as $i => $error) {
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }

        if ($error !== UPLOAD_ERR_OK) {
            exit('Error: Image upload failed.');
        }

        if ($files['size'][$i] > 5 * 1024 * 1024) {
            exit('Error: Images cannot exceed 5 MB.');
        }

        $tmpPath = $files['tmp_name'][$i];
        $mimeType = mime_content_type($tmpPath);

        if (!isset($allowedTypes[$mimeType]) ||
                getimagesize($tmpPath) === false) {
            exit('Error: Invalid image format.');
        }

        $images[] = [
            'tmpPath' => $tmpPath,
            'extension' => $allowedTypes[$mimeType]
        ];
    }
}

// Keep track of saved image files in case the transaction fails
$savedImages = [];

try {
    // Start transaction
    $pdo->beginTransaction();

    // Insert the new auction into the database
    $query = <<<SQL
        INSERT INTO Auction
            (title, itemDescription, category, itemCondition,
             startingPrice, reservePrice, endDate, sellerId)
        VALUES
            (:title, :description, :category, :itemCondition,
             :startingPrice, :reservePrice, :endDate, :sellerId)
        SQL;

    $stmt = $pdo->prepare($query);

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

    // Retrieve the ID of the newly created auction
    $auctionId = $pdo->lastInsertId();

    // Prepare the query to associate images with the auction
    $query = <<<SQL
        INSERT INTO AuctionImage
            (imagePath, displayOrder, uploadedAt, auctionId)
        VALUES (?, ?, NOW(), ?)
        SQL;

    $stmt = $pdo->prepare($query);

    // Save uploaded images and insert their database records
    foreach ($images as $i => $image) {
        // Generate a unique filename
        $filename = $auctionId . '-'
            . bin2hex(random_bytes(8)) . '.'
            . $image['extension'];

        // Use the existing auction images directory
        $imagePath = 'images/auctions/' . $filename;
        $destination = __DIR__ . '/' . $imagePath;

        // Move the uploaded image into the directory
        if (!move_uploaded_file($image['tmpPath'], $destination)) {
            throw new RuntimeException('Unable to save image.');
        }

        // Record the saved file in case cleanup is needed
        $savedImages[] = $destination;

        // Associate the image with the new auction
        $stmt->execute([
            $imagePath,
            $i + 1,
            $auctionId
        ]);
    }

    // Commit the auction and image records together
    $pdo->commit();

    echo '<div class="text-center">
            Auction successfully created!
            <a href="listing.php?item_id=' . urlencode($auctionId) . '">
                View your new listing.
            </a>
          </div>';
} catch (Throwable $e) {
    // Roll back database changes if an error occurs
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    // Remove any image files already saved
    foreach ($savedImages as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }

    error_log($e->getMessage());

    echo '<div class="alert alert-danger">
            Unable to create auction. Please try again.
          </div>';
}

?>

</div>

<?php include_once ('footer.php') ?>
