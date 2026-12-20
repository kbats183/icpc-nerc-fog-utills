#!/bin/bash
set -o pipefail

/usr/bin/iperf3 --server --port 5202 --forceflush |
    while IFS= read -r line; do
        printf '%s\n' "$line"
        if [[ $line =~ ^Accepted\ connection\ from\ ([^,[:space:]]+) ]]; then
            client=${BASH_REMATCH[1]}
            mac=$(ip neigh show to "$client" | awk '{
                for (i = 1; i < NF; i++) {
                    if ($i == "lladdr") { print $(i + 1); exit }
                }
            }')
            printf 'client=%s mac=%s\n' "$client" "${mac:-unknown}"
        fi
    done
