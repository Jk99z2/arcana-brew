# shellcheck shell=bash disable=SC2034  # variables used by the scripts that source this
# Shared by the scripts in deploy/bin. Not run directly.
set -euo pipefail

ARCANA_HOME=${ARCANA_HOME:-$HOME/arcana}
BIN=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
SRC=$(cd "$BIN/../.." && pwd)                 # the sparse clone (~/arcana/src)
COMPOSE_FILE=$SRC/deploy/compose.yml
ENV_FILE=$ARCANA_HOME/.env
STATE=$ARCANA_HOME/state
BACKUPS=$ARCANA_HOME/backups
LOGS=$ARCANA_HOME/logs
APP=arcana-app                                # container names in deploy/compose.yml
DEFAULT_IMAGE=ghcr.io/jk99z2/arcana-brew:latest

log()  { printf '[arcana %s] %s\n' "$(date '+%F %T')" "$*"; }
warn() { log "WARNING: $*" >&2; }
die()  { log "ERROR: $*" >&2; exit 1; }

need_env() { [ -f "$ENV_FILE" ] || die "$ENV_FILE not found. Run: $BIN/install --host <hostname>"; }

# Value of KEY in ~/arcana/.env (last one wins, like compose)
env_get() { sed -n "s/^$1=//p" "$ENV_FILE" 2>/dev/null | tail -n 1; }

# The tag that update/auto-update follow
image_tag() { local t; t=$(env_get ARCANA_IMAGE); echo "${t:-$DEFAULT_IMAGE}"; }

# repo@sha256:... of a local image, for the repository of image_tag
image_digest() {
    local repo=${2:-$(image_tag)}
    repo=${repo%@*}
    case ${repo##*/} in *:*) repo=${repo%:*} ;; esac     # drop the tag, not a registry port
    local digests
    digests=$(docker image inspect --format '{{range .RepoDigests}}{{println .}}{{end}}' "$1" 2>/dev/null || true)
    grep -m 1 "^$repo@" <<<"$digests" || true
}

# The image that is live (written by install/update/rollback); empty before the first install
live_image()     { cat "$STATE/current" 2>/dev/null || true; }
previous_image() { cat "$STATE/previous" 2>/dev/null || true; }

# docker compose for this stack, pinned to the live digest
dc() {
    local image; image=$(live_image)
    if [ -n "$image" ]; then
        ARCANA_IMAGE=$image docker compose -p arcana -f "$COMPOSE_FILE" --env-file "$ENV_FILE" "$@"
    else
        docker compose -p arcana -f "$COMPOSE_FILE" --env-file "$ENV_FILE" "$@"
    fi
}

# Wait for the app's healthcheck (migrations run before Apache starts)
wait_healthy() {
    local timeout=${1:-240} waited=0 status
    while [ "$waited" -lt "$timeout" ]; do
        status=$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{else}}{{.State.Status}}{{end}}' "$APP" 2>/dev/null || echo missing)
        case $status in
            healthy) return 0 ;;
            unhealthy|exited|dead|missing) [ "$waited" -ge 30 ] && break ;;
        esac
        sleep 5; waited=$((waited + 5))
    done
    warn "app is $status after ${waited}s. Last log lines:"
    docker logs --tail 30 "$APP" 2>&1 | sed 's/^/    /' >&2 || true
    return 1
}

# One update/rollback/restore at a time (auto-update runs every 5 minutes)
take_lock() {
    mkdir -p "$STATE"
    exec 9>"$STATE/lock"
    if ! flock -n 9; then
        [ "${1:-}" = quiet ] && exit 0
        die "another update, rollback or restore is running"
    fi
}

app_host() { local u; u=$(env_get APP_URL); u=${u#*://}; echo "${u%%/*}"; }
