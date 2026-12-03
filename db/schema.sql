SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci; -- to prevent collation errors in string comparisons

CREATE TABLE
    User (
        userId INT NOT NULL AUTO_INCREMENT,
        username VARCHAR(64) NOT NULL, -- matches eBay's username policy
        email VARCHAR(255) NOT NULL,
        firstName VARCHAR(50) NOT NULL,
        lastName VARCHAR(50) NOT NULL,
        passwordHash VARCHAR(255) NOT NULL, -- 255 recommended in PHP documentation for password_hash function
        isSeller BOOLEAN NOT NULL,
        isBuyer BOOLEAN NOT NULL,
        isAdmin BOOLEAN NOT NULL DEFAULT FALSE, -- Registering admins is an operator task, not an application feature
        PRIMARY KEY (userId),
        UNIQUE KEY uq_user_email (email),
        UNIQUE KEY uq_user_username (username)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE
    Auction (
        auctionId INT NOT NULL AUTO_INCREMENT,
        category ENUM (
            'Electronics',
            'Computing',
            'Photography',
            'Musical Instruments',
            'Books',
            'Collectibles',
            'Furniture',
            'Fashion',
            'Sports Equipment',
            'Home and Garden',
            'Toys and Games',
            'Art'
        ) NOT NULL,
        title VARCHAR(80) NOT NULL, -- a title should be no longer than 80 chars
        itemCondition ENUM ('new', 'excellent', 'good', 'fair', 'bad') NOT NULL,
        itemDescription TEXT NOT NULL,
        startingPrice DECIMAL(10, 2) NOT NULL,
        reservePrice DECIMAL(10, 2), -- can be NULL if auction has no reserve price
        startDate DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        endDate DATETIME NOT NULL,
        sellerId INT,
        PRIMARY KEY (auctionId),
        KEY idx_auction_startdate (startDate), -- for filtering and sorting
        KEY idx_auction_enddate (endDate), -- for filtering and sorting
        CONSTRAINT chk_auction_startingprice CHECK (startingPrice >= 0), -- startingPrice cannot be negative
        CONSTRAINT chk_auction_enddate CHECK (endDate > startDate), -- auction must be available positive time
        -- application logic: a running auction without a sellerId is closed automatically
        CONSTRAINT fk_auction_seller FOREIGN KEY (sellerId) REFERENCES User (userId) ON DELETE SET NULL -- closed auctions can lose their seller
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE
    AuctionImage (
        imageId INT NOT NULL AUTO_INCREMENT,
        imagePath VARCHAR(512) NOT NULL, -- 512 chars should be enough for every path
        displayOrder INT NOT NULL,
        uploadedAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        auctionId INT NOT NULL,
        PRIMARY KEY (imageId),
        UNIQUE KEY uq_auction_displayorder (auctionId, displayOrder), -- only one picture per position in an auction
        CONSTRAINT fk_auctionimage_auction FOREIGN KEY (auctionId) REFERENCES Auction (auctionId) ON DELETE CASCADE -- no image needed for deleted auction
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE
    AuctionWatchlist (
        userId INT NOT NULL,
        auctionId INT NOT NULL,
        PRIMARY KEY (userId, auctionId),
        CONSTRAINT fk_watchlist_user FOREIGN KEY (userId) REFERENCES User (userId) ON DELETE CASCADE, -- deleted user no longer on a watchlist
        CONSTRAINT fk_watchlist_auction FOREIGN KEY (auctionId) REFERENCES Auction (auctionId) ON DELETE CASCADE -- deleted auction no longer on user's watchlist
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE
    Review (
        reviewId INT NOT NULL AUTO_INCREMENT,
        comment TEXT,
        score INT NOT NULL,
        createdAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        auctionId INT NOT NULL,
        authorId INT NOT NULL,
        PRIMARY KEY (reviewId),
        CONSTRAINT chk_score_range CHECK (score BETWEEN 1 AND 5), -- score is given between 1 and 5
        UNIQUE KEY uq_review_auction (auctionId), -- candidate key since each auction can only have one review
        CONSTRAINT fk_review_auction FOREIGN KEY (auctionId) REFERENCES Auction (auctionId) ON DELETE CASCADE, -- a review cannot reference a deleted auction
        CONSTRAINT fk_review_author FOREIGN KEY (authorId) REFERENCES User (userId) ON DELETE CASCADE -- a review without author cannot exist
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE
    Bid (
        bidId INT NOT NULL AUTO_INCREMENT,
        createdAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        amount DECIMAL(10, 2) NOT NULL,
        buyerId INT NOT NULL,
        auctionId INT NOT NULL,
        PRIMARY KEY (bidId),
        KEY idx_bid_amount (amount), -- TODO will this make 'highest bid' faster?
        CONSTRAINT chk_bid_amount CHECK (amount >= 0), -- a bid cannot be negative
        UNIQUE KEY uq_bid_auction (auctionId, amount), -- a bid's amount must be unique per auction
        CONSTRAINT fk_bid_buyer FOREIGN KEY (buyerId) REFERENCES User (userId) ON DELETE CASCADE, -- bids of deleted accounts have to be cleared
        CONSTRAINT fk_bid_auction FOREIGN KEY (auctionId) REFERENCES Auction (auctionId) ON DELETE CASCADE -- a deleted auction deletes all associated bids
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE
    Notification (
        notificationId INT NOT NULL AUTO_INCREMENT,
        notificationType ENUM ('sold', 'bought', 'outbid', 'bid_update', 'unsold') NOT NULL,
        notificationTitle VARCHAR(80) NOT NULL, -- a title should be no longer than 80 chars
        notificationMessage TEXT NOT NULL,
        createdAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        deliveredAt DATETIME,
        seenAt DATETIME,
        userId INT NOT NULL,
        auctionId INT,
        bidId INT,
        PRIMARY KEY (notificationId),
        CONSTRAINT chk_notification_trigger CHECK ( -- notification must be triggered by auction or bid
            (
                auctionId IS NOT NULL
                AND bidId IS NULL
            )
            OR (
                auctionId IS NULL
                AND bidId IS NOT NULL
            )
        ),
        -- TODO think about how this should behave considering that notifications are only recorded once created
        CONSTRAINT fk_notification_user FOREIGN KEY (userId) REFERENCES User (userId) ON DELETE CASCADE, -- no notifications for deleted user
        CONSTRAINT fk_notification_auction FOREIGN KEY (auctionId) REFERENCES Auction (auctionId) ON DELETE CASCADE, -- no notifications for deleted auction
        CONSTRAINT fk_notification_bid FOREIGN KEY (bidId) REFERENCES Bid (bidId) ON DELETE CASCADE -- no notifications for deleted bid
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE
    AuctionComment (
        commentId INT NOT NULL AUTO_INCREMENT,
        body VARCHAR(1000) NOT NULL, -- 1000 chars is plenty for a question or answer
        createdAt DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        auctionId INT NOT NULL,
        authorId INT NOT NULL,
        parentCommentId INT, -- NULL for a question, set to the question's id for a reply
        PRIMARY KEY (commentId),
        KEY idx_comment_auction_created (auctionId, createdAt), -- all comments of one auction, in order
        CONSTRAINT chk_comment_body CHECK (CHAR_LENGTH(TRIM(body)) > 0), -- a comment cannot be empty
        -- application logic: only the auction's seller replies, and replies are one level deep
        CONSTRAINT fk_comment_auction FOREIGN KEY (auctionId) REFERENCES Auction (auctionId) ON DELETE CASCADE, -- a deleted auction deletes its comments
        CONSTRAINT fk_comment_author FOREIGN KEY (authorId) REFERENCES User (userId) ON DELETE CASCADE, -- a comment without author cannot exist
        CONSTRAINT fk_comment_parent FOREIGN KEY (parentCommentId) REFERENCES AuctionComment (commentId) ON DELETE CASCADE -- deleting a question deletes its replies
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE VIEW AuctionOutcome AS
SELECT
    a.auctionId,
    wb.buyerId AS highestBidderId,
    wb.amount AS highestBid,
    CASE
        WHEN a.endDate > NOW() THEN 'seller_deleted' -- see WHERE: deleted seller ends auction
        WHEN wb.bidId IS NULL THEN 'no_bids'
        WHEN a.reservePrice > wb.amount THEN 'reserve_not_met'
        ELSE 'sold'
    END AS auctionStatus
FROM Auction a
LEFT JOIN Bid wb ON wb.bidId = (
    SELECT b2.bidId
    FROM Bid b2
    WHERE b2.auctionId = a.auctionId
    ORDER BY amount DESC, bidId DESC
    LIMIT 1
)
WHERE endDate <= NOW() OR a.sellerId IS NULL;
