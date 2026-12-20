#!/bin/bash
LOG_FILE="/opt/iperf.log"

mkdir -p "$(dirname "$LOG_FILE")"
touch "$LOG_FILE"

/usr/bin/iperf3 -s | while read -r line; do
    if [[ "$line" =~ "Accepted connection from" ]]; then
        CLIENT_IP=$(echo "$line" | awk '{print $4}' | sed 's/,//')
    fi

    if [[ "$line" =~ "sender" ]]; then
        BITRATE=$(echo "$line" | awk '{print $(NF-3)" "$(NF-2)}')
        MAC=$(arp -n "$CLIENT_IP" 2>/dev/null | awk '/ether/ {print $3}')
        [[ -z "$MAC" ]] && MAC="unknown"
        echo "$(date '+%Y-%m-%d %H:%M:%S') $CLIENT_IP $MAC $BITRATE" >> "$LOG_FILE"
    fi
done