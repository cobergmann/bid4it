# bid4it
Disclaimer: Part of this README has been written with the support of AI.

An auction platform developed as coursework for UCL's COMP0178.

## Stack

- PHP (served by PHP's built-in development server)
- MariaDB 11.4, running in Docker
- phpMyAdmin, running in Docker
- Bootstrap and jQuery on the front end

## First-time setup

You need Docker Desktop, PHP and Composer installed. Run make db for database setup, then make dev to start the website and install PHP dependencies automatically.

1. Install and start [Docker Desktop](https://www.docker.com/products/docker-desktop/).
2. Open a terminal at the project root.
3. Run `make db`.

That creates `config.ini` from `config.example.ini`, starts MariaDB and
phpMyAdmin, loads `schema.sql`, and loads the illustrative data in `seed.sql`.

Then run `make dev` to serve the site.

## Running it day to day

| Command | What it does |
| --- | --- |
| `make dev` | Starts the database if needed, then serves the site at http://localhost:8080 |
| `make db` | First-time setup: start, load schema, load seed data |
| `make db-up` | Start MariaDB and phpMyAdmin, wait until the database accepts connections |
| `make db-down` | Stop the containers. Data is kept |
| `make db-schema` | Load `db/schema.sql` |
| `make db-seed` | Load `db/seed.sql` |
| `make db-reset` | Destroy the data volume and rebuild from `schema.sql` + `seed.sql` |
| `make db-shell` | Open a SQL prompt against the database |
| `make help` | List the above |

**Run `make db-reset` whenever you change `schema.sql`.** The schema is only
applied to an empty database, so a reset is what picks up your changes.

To stop the web server, press `ctrl-c` in the terminal running it. To stop the
database too, run `make db-down`.


### Testing emails

PHPMailer is installed automatically when running `make dev`.

Mailpit is started through Docker Compose and captures test emails locally.

- Website: http://localhost:8080
- Mailpit inbox: http://localhost:8025

Emails are not delivered to real inboxes. Mailpit is used for local testing.


## Sessions and authentication

`auth.php` starts the session and provides five predicates — `is_logged_in()`,
`current_user()`, `is_seller()`, `is_buyer()` and `is_admin()` — and four
guards: `require_login()`, `require_seller()`, `require_buyer()` and
`require_admin()`. `header.php` includes it, so any page with the header can
call the predicates.

The session holds `userId`, `username`, `isSeller`, `isBuyer` and `isAdmin`. A
user can be both a seller and a buyer, so roles are separate flags rather than
one account type. An administrator is neither: the account carries `isAdmin`
alone, which is what keeps `require_seller()` and `require_buyer()` rejecting
it everywhere without any extra checks. It also carries `flash`, a one-shot
notice that `header.php` prints as an alert and then clears, so a message
survives a redirect but is gone on the page after.

Access control lives in the guards, not in the navigation. `header.php` only
hides links a user has no use for; the guards are what make a page
unreachable. Each one redirects and then calls `exit`, and **the `exit` is the
part that matters** — `header('Location: ...')` alone does not stop the
script, so the page body still renders and is still sent. `require_login()`
sets a flash and redirects to `index.php`, where the login modal lives; the
three role guards redirect to `browse.php`. All three call `require_login()`
first, so a logged-out visitor is asked to log in rather than told they hold
the wrong kind of account.

A guard must run **before** `include_once 'header.php'`, because that file
prints the doctype and no redirect is possible once any output has been sent.
Guarded pages therefore require `auth.php` themselves instead of picking it up
from the header. `create_auction.php`, `create_auction_result.php` and
`mylistings.php` take `require_seller()`; `mybids.php`, `recommendations.php`,
`place_bid.php` and `add_review.php` take `require_buyer()`. The POST targets
are guarded as well as the pages that link to them, since
`create_auction_result.php`, `place_bid.php` and `add_review.php` can be
reached by a hand-written form whatever the navigation shows.

`watchlist_funcs.php` is the one deliberate exception: it checks `is_buyer()`
inline and echoes `failure` rather than calling `require_buyer()`. It is an
AJAX endpoint, and a browser follows a redirect transparently, so a guard
there would hand the whole of `index.php` to a callback expecting one word —
and would strand a flash message in the session to surface later, unprompted,
on an unrelated page. Because `is_buyer()` already implies `is_logged_in()`,
the single check covers both refusals. An HTTP 403 would be more correct and
less useful: jQuery routes it to the `error` callback in `listing.php`, which
only logs to the console, whereas a plain `failure` reaches the branch that
tells the user the click did not work.

`login_result.php` looks the user up by email, checks the password with
`password_verify()` and fills the session. `logout.php` clears it.

`register.php` posts to `process_registration.php`, which validates
server-side rather than trusting the form: required fields, email shape,
lengths against the column widths, a password of at least 8 characters, a
matching confirmation and at least one role. Text fields are trimmed and the
email is lowercased before validation, so `Alice@example.com` and
`alice@example.com` cannot both get in past a case-sensitive unique index.
Passwords are hashed with `password_hash()` and never stored or logged in
plaintext.

Email and username are looked up before the insert so the user gets a precise
message, and the insert is wrapped in a `try`/`catch` for MySQL error 1062 —
the `UNIQUE` keys on `User` are the real guarantee, the lookup only buys a
better message. On success the new account is **not** logged in
automatically; a flash message is set and the user is redirected to log in.

A rejected registration keeps the form. `process_registration.php` collects
at most one message per field in an array keyed by the input's `name`, stores
it as `$_SESSION['errors']` together with `$_SESSION['oldInput']` — every
submitted value except the two passwords — and redirects back to
`register.php`. That page reads both keys once and clears them, marks each
offending input `is-invalid` and prints its message in Bootstrap's
`invalid-feedback`; the checkbox group gets a plain `text-danger` line
instead, because the feedback element only un-hides for a sibling of the
invalid control. Anything echoed back into the form goes through
`htmlspecialchars()`.

The duplicate-key `catch` is the one failure that still ends on a bare page
rather than the form. It fires only when two registrations race past the
`SELECT` checks.


## Bidding

Buyers can place bids on active auctions and track their bidding activity.

### Placing bids

`place_bid.php` checks that:
- The user is logged in as a buyer.
- The auction is active and has a valid seller.
- Buyers cannot bid on their own auctions.
- The bid meets the starting price and exceeds the current highest bid.

Valid bids are saved in the database. Invalid bids show an error message on the listing page.

Database transactions help prevent conflicting bids.

### Live bidding

`get_bids.php` and `js/live_bids.js` update the current price and ten most recent bids every 5 seconds, without refreshing the page.

### My Bids

`mybids.php` displays auctions a buyer has bid on, including:
- Their highest bid and the current highest bid
- Whether they are the highest bidder or have been outbid
- Whether the auction has ended, which includes an auction closed early
  because its seller's account was deleted

---

## Reviews

A buyer who wins an auction can review the seller. One review per auction,
enforced by `uq_review_auction`; the score is required and must be 1-5, the
comment is optional and capped at 1000 characters.

`add_review.php` is the POST target. It validates the score with `filter_var`,
then writes with an `INSERT ... SELECT` against the `AuctionOutcome` view, so a
row appears only if the poster really is the winning bidder of a sold auction —
the check is in the statement rather than in a preceding `if`. A second review
on the same auction raises error 1062, which is caught and shown as a message.
Rejections travel back in `$_SESSION['review_error']`, which `listing.php`
displays once.

On an ended auction `listing.php` shows the review if one exists, the form if
the viewer is the winner and has not reviewed yet, and otherwise a note that no
review has been written.

Every listing also shows the seller's standing next to their name: the average
score and how many reviews it is drawn from, or "No reviews yet". Both that
line and the overview on the seller page come from `get_review_summary()` in
`utilities.php`, so the figures cannot drift apart. Browse pages carry no
seller information, so the summary does not appear there.

Buyers are prompted in two places. The won-auction email links straight to the
listing, and on **My Bids** an auction you won but have not reviewed shows an
"Auction won" badge and a "Give feedback" button in place of "View auction".
Both read `AuctionOutcome`, so the prompt does not depend on whether the
auction-end worker has run.

`reviews.php` is the seller's review page. It takes `?seller_id=N`, which the
seller's name on a listing links to, and falls back to the logged-in seller's
own id so the **My Reviews** nav item needs no parameter. Three queries back
it: the seller lookup, a `COUNT`/`AVG` overview, and the review list joined to
`Auction` for the item and to `User` for the author, newest first. The lookup
requires `isSeller`, and a seller with no reviews gets an empty state instead
of an average over nothing.

## Auction Creation

`create_auction.php` provides the form through which sellers can create new auctions. Both the form and its POST handler, `create_auction_result.php`, use `require_seller()` to ensure that only authenticated users with seller privileges can create auctions.

### Input validation

`create_auction_result.php` validates all submitted data server-side before performing any database operations. Validation includes:

- Completion of all required fields.
- Auction title length of no more than 80 characters.
- Valid category and item condition.
- Non-negative starting and reserve prices, with a maximum of two decimal places.
- A valid future auction end date.
- Valid image formats and file sizes, where images are uploaded.

The reserve price and image uploads are optional. If no reserve price is provided, it is stored as `NULL`. The seller ID is retrieved from the authenticated user's session rather than from the submitted form.

### Auction insertion

The first query inserts a new record into the `Auction` table, storing the title, description, category, item condition, starting price, reserve price, end date and seller ID.

The query uses a prepared statement with named parameters to prevent SQL injection. Once the auction has been inserted, `lastInsertId()` retrieves the automatically generated `auctionId`, which is subsequently used to associate uploaded images with the auction.

### Image insertion

The second query inserts records into `AuctionImage`, storing the relative image path, display order, upload timestamp and auction ID.

The query uses a prepared statement with positional parameters and is executed once for each uploaded image. Images are stored in `images/auctions/` with uniquely generated filenames to prevent existing files from being overwritten.

The form supports multiple image uploads in JPEG, PNG and WebP formats, with a maximum size of 5 MB per image. File types are validated server-side rather than relying solely on the browser's file selection restrictions.

### Transaction management

Both insertion queries are executed within a single database transaction. The transaction is committed only after the auction and all associated images have been successfully inserted.

If an operation fails, the database transaction is rolled back and any image files already saved during the request are removed. This prevents partially created auctions and orphaned image files.

On successful creation, the seller is provided with a direct link to the new auction's listing page.

## The AuctionOutcome view

`db/schema.sql` defines `AuctionOutcome`: one row per closed auction, carrying
`highestBidderId`, `highestBid` and `auctionStatus`. An auction is closed when
its `endDate` has passed **or** its `sellerId` is `NULL`, which is what the
`ON DELETE SET NULL` on `Auction.sellerId` leaves behind when an administrator
deletes a seller. The status is `sold`, `reserve_not_met`, `no_bids`, or
`seller_deleted` for an auction cut short that way.

`highestBidderId` and `highestBid` describe the top bid, not a sale. They are
filled in whenever an auction attracted a bid, including one that fell short
of the reserve, and are `NULL` only when nobody bid at all, so a win is the
pair: that bidder **and** an `auctionStatus` of `sold`. The columns are named
for the bid because the unsold-auction emails need the losing top bid and the
bidder who placed it, and a column that went `NULL` unless the item sold could
supply neither.

The `endDate > NOW()` test comes first in the `CASE` on purpose. Only an
auction that had not yet reached its end time can be `seller_deleted`, so
deleting a seller never rewrites the outcome of a sale they already completed
— their past winners keep their result and their right to review.

Membership in the view is therefore the single definition of "closed", and
four pages consume it rather than restating the rule: `listing.php` for the
outcome line, `add_review.php` for review eligibility, `mybids.php` for the
"Auction ended" badge, and `admin.php` for the Status column.
`process_ended_auctions.php` reads it as well, for the figures and the
recipients of the auction-end emails.

Whether an auction *sold*, though, is tested where it is used rather than
inferred from a `NULL`: `add_review.php` carries `auctionStatus = 'sold'` in
its `INSERT ... SELECT`, `mybids.php` folds it into `$isWinner`, and
`listing.php` sets its outcome line and review block inside the `sold` branch.

## Email notifications

bid4it supports two types of email notifications.

### 1. Outbid notifications

When another buyer places a higher bid:
- `place_bid.php` identifies the previous highest bidder.
- An `outbid` notification is saved in the database.
- `send_notification_email.php` sends an email to that buyer.

If sending the email fails, the new bid is still saved.

### 2. Auction-end notifications

`process_ended_auctions.php` checks auctions that have ended.

If the highest bid meets the reserve price, two notifications are created:
- **Winning buyer (`bought`):** Congratulations! You won the auction, plus a
  link to the listing so the buyer can review the seller. The link is absolute
  because the email is plain text, and is built from `BASE_URL`.
- **Seller (`sold`):** Your item has been sold.

Auctions without bids or with an unmet reserve price are handled too — see
[Unsuccessful auction notifications](#unsuccessful-auction-notifications).

The script checks for existing notifications to avoid creating duplicates on repeated runs.

### Automatic auction-end checking

`scripts/auction_end_worker.sh` checks for ended auctions every 60 seconds.

Start it in a separate terminal:

```bash
PHP_BIN=/Applications/XAMPP/xamppfiles/bin/php \
./scripts/auction_end_worker.sh --all
```

**Important:** Keep this terminal running. The worker does not start automatically with the website.

### Unsuccessful auction notifications

The auction-end processor also handles auctions that do not sell:

- **No bids:** The seller receives an email explaining that the auction ended without bids.
- **Reserve not met:** The seller and highest bidder receive emails explaining that the reserve price was not reached.
- Notifications use the `unsold` type in the `Notification` table.
- Existing notifications are checked to prevent duplicate emails.

To process an ended auction manually:

`php process_ended_auctions.php AUCTION_ID`

Emails can be tested locally using Mailpit at http://localhost:8025.

### Testing emails with Mailpit

We use **Mailpit**, a local test inbox, instead of Gmail for now. Emails can be tested without sending messages to real addresses.

**First-time setup:**

1. Run `composer install` to install PHPMailer.
2. Start Mailpit using Docker:

```bash
docker run -d --name bid4it-mailpit \
  -p 127.0.0.1:8025:8025 \
  -p 127.0.0.1:1025:1025 \
  axllent/mailpit
```

If Mailpit is already installed but stopped, run:

```bash
docker start bid4it-mailpit
```

**Open the test inbox:** http://localhost:8025

**Test outbid emails:**

1. Log in as Buyer A and place a bid on an active auction.
2. Log in as Buyer B and place a higher bid.
3. Check Mailpit for Buyer A's notification.

**Test auction-end emails:**

1. Choose an ended auction with a winning bid meeting the reserve price.
2. Run the processor using that auction's ID:

```bash
/Applications/XAMPP/xamppfiles/bin/php process_ended_auctions.php 17
```

3. Check Mailpit for the buyer and seller emails.

Replace `17` with the actual auction ID.

To test automatic notifications, keep the worker running and let an active test auction reach its end time.

**Note:** Mailpit captures emails locally. Real Gmail delivery can be configured later.


### Watchlist notifications

Buyers can add or remove auctions from their watchlist.

When a new bid is placed:
- Buyers watching the auction receive a `bid_update` email.
- The previous highest bidder receives an `outbid` email instead.
- The buyer placing the new bid does not receive an email.
- Duplicate emails are avoided when a watcher is also outbid.

Notifications are stored in the `Notification` table and emails are sent using PHPMailer.

For local testing, emails can be viewed in Mailpit at http://localhost:8025.

The database schema includes `bid_update` as a notification type. After updating the schema, run `make db-reset` to rebuild the local database (this deletes existing local test data).


---

### Notification Center

Logged-in users can view their notifications by clicking the bell icon in the navigation bar.

- The bell displays the number of unread notifications.
- `notifications.php` shows the user's notification history, newest first.
- Unread notifications are identified by `seenAt IS NULL`.
- Users can mark individual notifications as read.
- Marking a notification as read updates `seenAt` in the database and decreases the unread count.
- Users can only view and update their own notifications.

The Notification Center uses the existing `Notification` table and requires no schema changes.

---

## Recommendations

`recommendations.php` shows a buyer open auctions they might want to bid on, in
two ranked sections. It takes no input: everything is derived from the
signed-in user's own bid history.

Three queries run. The first is an `EXISTS` probe that answers a single
question — has this user ever bid? The other two build the sections, and share
their opening CTEs: `my_bids`, the auctions the user has bid on;
`my_categories`, the distinct categories of those auctions, selected from
`my_bids`; and `bid_stats`, the highest bid and the bid count per auction.

**More in categories you've bid on** returns open auctions whose category
appears in `my_categories`, soonest to end first.

**Buyers with similar interests are bidding on** is the collaborative step, and
the one E6 asks for. `my_peers` collects every *other* buyer who has bid in one
of the user's categories, and `peer_stats` counts the distinct peers bidding on
each auction. The main query returns the open auctions those peers are
currently bidding on, in any category, ordered by that count. `Bid` is what
carries the peers back to auctions, since a buyer id lives there and not on
`Auction`.

The two aggregate CTEs are joined differently, on purpose. `bid_stats` is a
`LEFT JOIN`, because every auction needs a price whether or not anyone has bid
on it, and `COALESCE` replaces the `NULL`s it leaves with the starting price
and a count of zero. `peer_stats` is an inner `JOIN`, because an auction no
peer has bid on has no row there and should drop out — that join is what does
the filtering.

Both queries take `LIMIT 10` and end their `ORDER BY` with `auctionId`, so ties
resolve the same way on every page load instead of arbitrarily.

Both exclude auctions that have ended or lost their seller, auctions the user
is selling themselves (a dual-role account reaches both sides of the site), and
auctions the user has already bid on. `my_peers` excludes the user as well, or
they would come back as their own nearest neighbour.

Wherever every open auction has at least one bid — which is true of the seed
data — the peer set contains the whole category set, so the two sections are
deduplicated in PHP and the category section keeps anything they share. The
limit is applied before that, so the peer section can come out at nine. The
category section is not redundant, though: an auction nobody has bid on yet
cannot have a peer bidding on it, so a brand-new listing can only ever appear
there.

`print_listings()` in `utilities.php` renders either section. A row carrying a
`peerCount` gets a second badge beside the category one — "2 similar buyers" —
which is what explains a Fashion jacket sitting on a photographer's page.

An empty result is three situations, not one. A user who has never bid is told
to go and bid. A user with nothing in either section is told there is nothing
to recommend. A section with no rows is left out altogether, rather than
printing a heading above an empty list.

## Browsing and search

`browse.php` lets anyone search the auctions and re-arrange the results. Every
option travels in the URL (`method="get"`) and every value is checked against a list of allowed
values or replaced by a safe default before it touches SQL.

- **Keyword.** The search is split into words, and every word has to appear somewhere in
  the title or description. Characters `%`, `_` and `\` are escaped so they are searched for literally instead of
  acting as `LIKE` wildcards.
- **Category.** The dropdown comes from `get_categories()` in `utilities.php`. The list cannot drift from the schema, and the chosen value is only accepted if it is in the schema.
- **Status.** Active, ended or both. An auction is active while its `endDate`
  is in the future **and** it still has a seller, which is the same rule
  `AuctionOutcome` uses for "closed", so an auction cut short by a deleted
  seller is never shown as active.
- **Sort.** Six orders: soonest expiry, price both ways, newly listed, most
  bids and title. `ORDER BY` cannot take a `?` placeholder, so the user picks a
  key from `$orderings` and only the matching hard-coded SQL fragment reaches
  the query. Each order ends in `auctionId`, so ties come back in the same
  order on every page.
- **Layout.** List or grid. The List/Grid buttons submit the same form, so
  switching view keeps the search.

The conditions are collected in one `$where` array, with the user's values in
a matching `$params` array. Both are used for a `COUNT(*)` for the number of results and pages, then the page of results itself. The current price and bid count come from a `LEFT JOIN` onto a derived table that groups
`Bid` by auction. The price is derived rather than stored, so it can never disagree with the bids (3NF).

Results are 10 per page. An out-of-range page number is clamped to the last page. The pagination links
are built with `http_build_query`, so a keyword containing spaces or `&` does
not break them.

Results are printed with the listing helper functions in `utilities.php`. Both use
`listing_summary()` which shortens the description, words the bid count and works out the time remaining, so the list and card layouts always agree. All user-supplied text goes through `h()`, a wrapper for
`htmlspecialchars()`.

## Item page

`listing.php?item_id=N` shows a single auction. The id is cast to an integer,
and an id that matches no auction gets a message and a link back to browse
rather than a broken page.

The main query joins `User` for the seller's name, derived bid
information for the current price and bid count, and `AuctionOutcome` for the result of a closed auction. A second query lists the
bids, joined to `User` for each bidder's name, highest first. A closed auction
shows its outcome: who won and for how much, that the reserve was not met,
that there were no bids, or that the seller has been removed.

## My Listings

`mylistings.php` shows a seller every auction they have created, split into
**Active auctions** and **Ended auctions** with a count in each heading. It is
guarded by `require_seller()`, so buyers are sent to browse and logged-out
visitors are directed to the login page.

One prepared query fetches the seller's auctions (`WHERE a.sellerId = ?`)
with the same derived price, bid count and thumbnail as browse, plus the
reserve price and an `isActive` flag computed in SQL as `endDate > NOW()`.
Using the database clock keeps the split consistent with the browse status
filter. Active auctions are listed soonest-ending first, ended ones most
recently ended first. A seller with no auctions gets a link to create one
instead of two empty sections.

Rows are printed with the shared `print_listings()`, so they look the same as
the browse list view. Each one also carries a status badge, chosen in PHP from
the bid count and the reserve price.

The badge reaches the list through an optional last parameter on
`print_listing_li()` (`$status_badge`, default `''`), which `print_listings()`
fills from a row's `statusBadge` key if it has one. Browse and Recommendations
pass nothing, so they are unchanged.

## "Closing soon" badge

Any auction ending within the next 24 hours shows a red **Closing soon**
badge. The rule lives in one function, `closing_soon_badge($end_time)` in
`utilities.php`, which returns the badge or an empty string. It also checks that the end time has not already passed, so an auction that ended an hour ago does not count as closing soon.

The badge appears on Browse (both layouts), Recommendations, My Bids, My Listings, and the auction page. `mybids.php` shows it next to the bid status so an outbid buyer can see that time is running out.

The badge is worked out when the page is rendered and never stored, so there
is nothing to keep in sync as auctions approach their end.

## Auction comments

Buyers can ask a seller questions about an item on its listing page, and the
seller can reply. Questions and answers stay visible for everyone, including
after the auction has ended, but nothing new can be posted once it has.

`listing.php` loads the auction's comments joined to `User` for the author's
name, then groups them in PHP: a list of questions, and the replies keyed by
their question's id, so each question prints with its answers underneath.
Seller replies get a **Seller** badge. Comment text is escaped with `h()`
before `nl2br()` adds line breaks. Comments are free text from any user, so
this is what stops a posted `<script>` from running in other visitors'
browsers.

Buyers see an "Ask" form except on their own auctions. The seller sees a "Reply" box under each question.
`post_comment.php` checks everything again, since a hand-made POST could send anything:

- the user is logged in, the auction exists, and the auction is still running
- the text is not empty and is at most 1000 characters
- a question comes from a buyer who is not the auction's seller
- a reply comes from the auction's seller, and its `parentCommentId` is a
  question on the same auction

The comment is saved with a prepared statement, with `createdAt` filled in by
the database. The user is then redirected back to `listing.php?item_id=N#comments`,
so refreshing the page cannot post the comment twice. A rejection travels
back in `$_SESSION['comment_error']`, which the page shows once, in the same
way as `bid_error`.

## Listing images

`AuctionImage` stores paths, never binaries. One row per image, with
`displayOrder` fixing the order the seller chose and `UNIQUE (auctionId,
displayOrder)` keeping two images out of the same position. Deleting an
auction cascades to its images.

Paths are relative to the repository root, which is also the document root
that `php -S` serves, so a stored `imagePath` is already a usable URL and
nothing has to rewrite it.

`thumbnail_html()` in `utilities.php` builds every `<img>` on the site. It is
the one place the placeholder fallback and the escaping live, so a listing
with no image of its own can never render a broken tag. Its `$alt` argument
defaults to empty, which is correct for the browse layouts — the title sits
beside the image as a link, so the image adds nothing for a screen reader.
The listing page's main photo carries meaning on its own and passes the
auction title instead.

**Browse** shows one thumbnail per result. It comes from a scalar subquery in
the `SELECT` list, not a join, and that is on purpose: an auction with three
images joined against `AuctionImage` would come back as three rows, which
would both duplicate the card and disagree with the separate `COUNT(*)` that
drives paging. A subquery cannot change the row count. It orders by
`displayOrder` and takes the first, so the thumbnail survives the first image
being deleted later.

**The listing page** shows all of an auction's images, and runs its own query
for them rather than widening the main one, for the same reason. The first is
rendered large; the rest become a strip of thumbnails below it, shown only
when there is more than one — with a single image the strip would just repeat
the photo above it. Each thumbnail is a `<button>`, so it is reachable by
keyboard and not only by mouse.

Clicking a thumbnail calls `showImage()`, which reads the path off the clicked
button's own image and assigns it to the large one. No request is made,
because nothing is being saved: every path is already in the page when PHP
renders it. Contrast the watchlist buttons on the same page, which do need
AJAX, because they change a row the server has to remember.

**Images can be uploaded during auction creation.** Sellers can upload multiple images through `create_auction.php`. Uploaded files are validated server-side, assigned unique filenames and stored in `images/auctions/`. Their relative paths and display order are recorded in `AuctionImage`.

Image uploads are optional. Auctions created without images continue to display the existing placeholder.
## Admin console

`admin.php` is the one page an administrator has that other roles do not. It is
guarded by `require_admin()`, exactly as `mylistings.php` is guarded by
`require_seller()`, and a link to it appears in the navbar only when
`is_admin()` is true. Administrators are ordinary users elsewhere on the site:
the seed admin carries `isAdmin` alone, with `isSeller` and `isBuyer` both
false, so the existing role guards already keep it out of bidding, selling,
reviews and the watchlist without any extra checks.

The console opens with four totals — users, auctions, bids and reviews — read
in one round trip by a `SELECT` of four scalar subqueries. Below them it lists
every user and every auction, and can delete either. Both deletions are a
single statement, because the foreign keys in `schema.sql` do the rest:

| Deleting | Cascades to | Left behind |
|---|---|---|
| a user | their `Bid`, `Review`, `Notification` and `AuctionWatchlist` rows | their auctions, with `sellerId` set to `NULL` |
| an auction | its `AuctionImage`, `Bid`, `Review`, `AuctionWatchlist` and `Notification` rows | nothing |

Deleting a seller therefore does not delete what they were selling. It closes
those auctions instead — the Status column shows them flipping from Running to
Closed, and the listing page reports that the seller has been removed rather
than claiming the auction ran to term.

Two rules are enforced in SQL rather than in the markup, so a hand-made POST
cannot get around them. `DELETE FROM User ... AND isAdmin = FALSE` means an
administrator cannot delete another administrator, and since there is no way to
create one through the site, that is what stops the console from being locked
shut for good. The handler also refuses to delete the signed-in account.

Deletions are `POST`s carrying a one-shot token, the same protection
`notifications.php` uses, so no link or page refresh can trigger one. Each
outcome sets a flash: `rowCount()` decides whether the message is a confirmation
or a failure, and `flash_type` picks the alert colour.

## Running without Docker (XAMPP, MAMP, or a marker's machine)

Docker is only this project's development convenience. **Nothing in the
submitted system depends on it.** `schema.sql` and `seed.sql` are plain,
portable SQL, and the PHP connects to MariaDB or MySQL over TCP like any other
client, so the site runs unchanged on a *AMP stack.

## Running without Docker

The website can also run using XAMPP or MAMP instead of Docker.

1. Start Apache and MySQL.
2. Create a database called `bid4it` in phpMyAdmin.
3. Import `db/schema.sql`, followed by `db/seed.sql`.
4. Copy `config.example.ini` to `config.ini` and update the database connection settings.
5. Run the site using your local web server or `php -S localhost:8080` from the project folder.

Docker is still used for Mailpit in the email-testing instructions above.

The local `config.ini` is ignored by Git and should not be committed.


## Code style

Every PHP file here is formatted by [pretty-php](https://github.com/lkrms/pretty-php),
pinned in `composer.json` so everyone runs the same version. Format the
repository before committing:

```
vendor/bin/pretty-php .
```

To check without writing anything, which is the useful one before opening a
pull request:

```
vendor/bin/pretty-php --check .
```

It exits non-zero when a file needs formatting.

`.prettyphp` holds the settings. pretty-php reads a config file in preference
to command-line options, and the VS Code extension reads that same file, so the
editor and the terminal cannot disagree about what correct looks like.

Two other files stop this drifting:

- `.gitattributes` stores every text file with LF endings and checks them out
  the same way. Without it an editor writing CRLF turns a one-line change into
  a diff touching every line of the file, which is unreviewable and conflicts
  with everything else in flight.
- `.editorconfig` carries indentation, charset and trailing-whitespace rules to
  editors that are not VS Code.

`.vscode/settings.json` names pretty-php as the PHP formatter and turns on
format-on-save; `.vscode/extensions.json` recommends the extension so a fresh
clone prompts for it. Format-on-save is safe here because every file the rules cover already
satisfies them, so saving a file you have not edited leaves it byte-identical.
The vendored Bootstrap builds under `css/` and `js/` are exempted in
`.editorconfig`, since they should only change when the library is upgraded.

### SQL queries

Every SQL query is written as a heredoc assigned to `$query`, and handed to
`prepare()` or `query()` on a separate line:

```php
$query = <<<SQL
    SELECT userId, username
    FROM User
    WHERE email = ?
    SQL;
$stmt = $pdo->prepare($query);
```

pretty-php cannot check this one, so it is on whoever writes the query. The
point is that the SQL stays readable as SQL: it keeps its own line breaks and
indentation, editors highlight it, and a query can be pasted straight into
`make db-shell` without first unpicking quotes and string concatenation.

The name is always `$query`, even where a file runs several queries in a
row: each one is prepared on the line after it is built, so there is never a
second query alive at the same time to confuse it with. Query *fragments* are
the exception and keep a descriptive name, such as the `$where_sql` and
`$order_sql` that `browse.php` assembles from the search filters before
interpolating them into `$query`.

Heredoc bodies interpolate `$variables`, so a value from the user still goes
in as a `?` or `:name` placeholder and is bound at execute time. Only SQL
the code itself decides, such as that `WHERE` clause, is interpolated into
the query text.

## Configuration

`config.example.ini` holds the committed defaults. On first run the Makefile
copies it to `config.ini`, which is gitignored — change values there, never in
the example file. Both the Makefile and Docker Compose read `config.ini`, so
there is one place to change a port or a password.

| Key | Default | Notes |
| --- | --- | --- |
| `DB_HOST` | `127.0.0.1` | What PHP connects to |
| `DB_PORT` | `3306` | Host port. Change it if you already run MySQL locally |
| `DB_NAME` | `bid4it` | |
| `DB_USER` | `bid4it` | Application user. Not root |
| `DB_PASS` | `bid4it` | Local development only |
| `DB_ROOT_PASS` | `bid4it-root` | Local development only. Administrative access in phpMyAdmin |
| `PMA_PORT` | `8081` | phpMyAdmin. Kept off 8080, which the PHP server uses |
| `BASE_URL` | `http://localhost:8080` | Where the site is reachable. Only used to build links in notification emails. A `config.ini` created before this key existed falls back to the default |

The file is read by GNU make and by PHP's `parse_ini_file`, which constrains
its format: flat keys only, no `[sections]`, no quotes, and **no comments** —
a comment line breaks make's `include`.

## phpMyAdmin

http://localhost:8081 once the containers are up. Sign in as `bid4it` with
`DB_PASS`, or as `root` with `DB_ROOT_PASS` for administrative work.

## Seed data

`db/seed.sql` populates 14 users, 34 auctions spread across all twelve categories,
107 bids, 33 watchlist entries, 25 notifications, 12 reviews, and 8 auction comments. Every seed user
has the password `password123`.

All timestamps are relative to `NOW()`, so the data is demo-ready whenever it
is loaded. The set deliberately includes:

- sellers, buyers, two users who are both, and one administrator who is
  neither (`site_admin`)
- fifteen ended auctions with a winner, one whose reserve was not met, and one
  that drew no bids, so all three `AuctionOutcome` states are present
- two auctions ending within the hour, for demonstrating a live bid
- auctions with and without a reserve price, and every `itemCondition` value
- at least one auction in every category, and items with several images
- notifications in all three states: seen, delivered but unseen, and pending
- bidders clustered by interest, so collaborative filtering has real overlaps
- sellers with review averages from 2.00 to 5.00, one seller with a single
  review, and one with no sales and therefore none
- three sales deliberately left unreviewed, so their winners can write one
- answered and unanswered questions on three running auctions so a seller can demonstrate replying,
  and comments on one ended auction

Auctions 6 and 7 are the ones that end within the hour, so they will have
closed if the data has been loaded for a while. Run `make db-reset` before
recording to refresh them.

The 28 `AuctionImage` rows point at files in `images/auctions/`, which are
committed so that a fresh `make db-reset` renders a complete demo. Listings
with no image of their own fall back to `images/placeholder_image.jpeg`.
