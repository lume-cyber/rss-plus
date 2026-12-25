#!/usr/bin/env bash
set -euo pipefail

cd -- "$(dirname -- "${BASH_SOURCE[0]}")"
umask 077

CONFIG=.env.rssplus

docker info >/dev/null
docker compose version >/dev/null

if [ ! -f "$CONFIG" ]; then
    TMP=$(mktemp .env.rssplus.XXXXXX)
    trap 'rm -f "$TMP"' EXIT

    cp .env.rssplus.example "$TMP"

    if [ -t 0 ]; then
        read -rp "Local HTTP port [5280]: " PORT
        PORT=${PORT:-5280}

        if ! [[ "$PORT" =~ ^[1-9][0-9]{0,4}$ ]] || (( PORT > 65535 )); then
            echo "Invalid port."
            exit 1
        fi

        sed -i "s/^RSSPLUS_PORT=.*/RSSPLUS_PORT=$PORT/" "$TMP"
    fi

    IMAGE=$(docker compose --env-file "$TMP" config --images)
    docker image inspect "$IMAGE" >/dev/null 2>&1 || docker pull "$IMAGE"

    sed -i '/^RSSPLUS_IMAGE=/d' "$TMP"
    printf '\nRSSPLUS_IMAGE=%s\n' "$IMAGE" >> "$TMP"

    if [ -t 0 ] && [ "${RSSPLUS_BIND_IP:-127.0.0.1}" = "127.0.0.1" ]; then
        read -rp "Enable feed management via localhost or SSH tunnel? [Y/n]: " ENABLE

        if [[ "${ENABLE:-Y}" =~ ^[Yy]$ ]]; then
            read -rsp "Admin password (minimum 12 characters): " PW
            echo
            read -rsp "Confirm password: " CONFIRM
            echo

            if [ "$PW" != "$CONFIRM" ] || [ "${#PW}" -lt 12 ]; then
                echo "Passwords do not match or are too short."
                exit 1
            fi

            HASH=$(printf '%s' "$PW" | docker run --rm -i \
                --network none --entrypoint php85 "$IMAGE" \
                -r 'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT);')

            unset PW CONFIRM

            sed -i '/^RSSPLUS_ADMIN_ENABLED=/d;
                    /^RSSPLUS_ADMIN_ALLOW_HTTP=/d;
                    /^RSSPLUS_ADMIN_PASSWORD_HASH=/d' "$TMP"

            printf "\nRSSPLUS_ADMIN_ENABLED=true\n" >> "$TMP"
            printf "RSSPLUS_ADMIN_ALLOW_HTTP=true\n" >> "$TMP"
            printf "RSSPLUS_ADMIN_PASSWORD_HASH='%s'\n" "$HASH" >> "$TMP"

            unset HASH
        fi
    fi

    chmod 600 "$TMP"
    mv "$TMP" "$CONFIG"
    trap - EXIT
else
    echo "Existing configuration retained."
fi

docker compose --env-file "$CONFIG" config --quiet
docker compose --env-file "$CONFIG" up -d --wait --wait-timeout 180

echo "RSS+ is running."
echo "Configuration: $CONFIG"
echo "Default access: localhost or SSH tunnel."
echo "Do not expose HTTP administrator access to the LAN or internet."
