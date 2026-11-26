
#!/bin/sh

# Run from the bid4it project folder
cd "$(dirname "$0")/.."

# Require an auction ID or --all
if [ "$#" -ne 1 ]; then
    echo "Usage: auction_end_worker.sh AUCTION_ID"
    echo "   or: auction_end_worker.sh --all"
    exit 1
fi

PHP_BIN="${PHP_BIN:-php}"

echo "Auction-end worker started."

# Check for ended auctions every 60 seconds
while true
do
    "$PHP_BIN" process_ended_auctions.php "$1"
    sleep 60
done
