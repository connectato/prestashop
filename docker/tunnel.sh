#!/bin/sh
# Development only. Opens a shop to a Connectato running on this machine:
#   docker/tunnel.sh start ps9   a public HTTPS address for the shop, a new admin password
#   docker/tunnel.sh stop        the shop back on its local address
set -eu

cd "$(dirname "$0")/.."
COMPOSE="docker compose -f docker/compose.yml -f docker/compose.connector.yml"
STATE=docker/.tunnel
MODULE=/var/www/html/modules/connectato

as_shop() {
    shop=$1
    shift
    $COMPOSE exec -T -u www-data -w /var/www/html "$shop" "$@"
}

start() {
    shop=${1:-}
    case "$shop" in ps8 | ps9) ;; *) echo "Which shop? docker/tunnel.sh start ps8|ps9" >&2; exit 1 ;; esac
    if [ -f "$STATE" ]; then
        echo "A tunnel is open for $(cat "$STATE"): docker/tunnel.sh stop first." >&2
        exit 1
    fi

    TUNNEL_SHOP=$shop $COMPOSE --profile tunnel up -d --wait --wait-timeout 900 ps8 ps9 ps8-connectato ps9-connectato
    TUNNEL_SHOP=$shop $COMPOSE --profile tunnel up -d tunnel

    url=""
    tries=0
    while [ -z "$url" ]; do
        tries=$((tries + 1))
        if [ "$tries" -gt 60 ]; then
            echo "The tunnel gave no address; its log: $COMPOSE logs tunnel" >&2
            exit 1
        fi
        sleep 1
        url=$($COMPOSE logs tunnel 2>/dev/null | grep -o 'https://[a-z0-9-]*\.trycloudflare\.com' | head -n 1 || true)
    done
    host=${url#https://}

    # A new tunnel's name takes a few seconds to reach DNS.
    tries=0
    until curl -s -o /dev/null --max-time 5 "$url"; do
        tries=$((tries + 1))
        if [ "$tries" -gt 60 ]; then
            echo "$url does not answer; the tunnel's log: $COMPOSE logs tunnel" >&2
            exit 1
        fi
        sleep 2
    done

    password=$(LC_ALL=C tr -dc 'A-Za-z0-9' < /dev/urandom | head -c 24)
    as_shop "$shop" php "$MODULE/docker/scripts/shop-domain.php" "$host" 1
    as_shop "$shop" php "$MODULE/docker/scripts/admin-password.php" "$password"
    echo "$shop" > "$STATE"

    echo
    echo "Shop:        $url"
    echo "Back office: $url/admin-dev  (admin@connectato.test / $password)"
    echo "Public while open; close it with: make tunnel-stop"
}

stop() {
    if [ ! -f "$STATE" ]; then
        echo "No tunnel is open."
        return
    fi
    shop=$(cat "$STATE")

    domain=$($COMPOSE exec -T "$shop" printenv PS_DOMAIN | tr -d '\r')
    as_shop "$shop" php "$MODULE/docker/scripts/shop-domain.php" "$domain" 0
    as_shop "$shop" php "$MODULE/docker/scripts/admin-password.php" connectato
    $COMPOSE --profile tunnel stop tunnel
    $COMPOSE --profile tunnel rm -f tunnel
    rm -f "$STATE"

    echo "$shop is back on http://$domain"
}

case "${1:-}" in
    start) start "${2:-}" ;;
    stop) stop ;;
    *) echo "docker/tunnel.sh start ps8|ps9 | stop" >&2; exit 1 ;;
esac
