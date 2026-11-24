
document.addEventListener('DOMContentLoaded', function () {

    // Find the live bidding section
    const panel = document.getElementById('live-bids');
    if (!panel) return;

    const auctionId = panel.dataset.auctionId;
    const priceDisplay = document.getElementById('live-current-bid');
    const bidList = document.getElementById('live-bids-list');
    const status = document.getElementById('live-bids-status');

    if (!bidList || !status) return;

    let updating = false;

    async function updateBids() {
        if (updating) return;
        updating = true;

        try {
            // Get the latest bids from PHP
            const response = await fetch(
                'get_bids.php?auctionId=' + encodeURIComponent(auctionId),
                { cache: 'no-store' }
            );

            if (!response.ok) {
                throw new Error('Could not retrieve bids');
            }

            const data = await response.json();

            // Update the current highest bid
            if (priceDisplay && data.highestBid !== null) {
                priceDisplay.textContent =
                    '£' + Number(data.highestBid).toFixed(2);
            }

            // Clear the old table rows
            bidList.replaceChildren();

            // Display a message when there are no bids
            if (data.bids.length === 0) {
                const row = document.createElement('tr');
                const cell = document.createElement('td');

                cell.colSpan = 3;
                cell.textContent = 'No bids yet.';

                row.appendChild(cell);
                bidList.appendChild(row);
            }

            // Create one table row for every bid
            for (const bid of data.bids) {
                const row = document.createElement('tr');

                // Column 1: Bidder
                const bidderCell = document.createElement('td');
                bidderCell.textContent = bid.bidderName;

                // Column 2: Amount
                const amountCell = document.createElement('td');
                amountCell.textContent =
                    '£' + Number(bid.amount).toFixed(2);

                // Column 3: Time
                const timeCell = document.createElement('td');
                timeCell.textContent = bid.createdAt;

                // Add the three cells to the row
                row.appendChild(bidderCell);
                row.appendChild(amountCell);
                row.appendChild(timeCell);

                // Add the row to the table
                bidList.appendChild(row);
            }

            status.textContent =
                'Updates automatically every 5 seconds';

        } catch (error) {
            status.textContent = 'Could not refresh bids.';
            console.error(error);

        } finally {
            updating = false;
        }
    }

    // Load bids immediately
    updateBids();

    // Refresh every 5 seconds
    setInterval(updateBids, 5000);
});
