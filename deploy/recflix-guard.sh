#!/usr/bin/env bash
# Recflix availability guard (server-side only, never commit secrets).
# Keeps the public site routed to the app and keeps DB env vars on the Swarm service,
# even if Easypanel rewrites its Traefik config or recreates the service.
set -u

SVC="sites_recflix_com_br"
ENVF="/etc/recflix/recflix.env"
OVERRIDE="/etc/easypanel/traefik/config/recflix-override.yaml"
SRC="/etc/recflix/traefik-override.yaml"
LOG="/var/log/recflix-guard.log"

log() { printf '%s %s\n' "$(date -Is)" "$*" >> "$LOG"; }

exec 9>/run/recflix-guard.lock
flock -n 9 || exit 0

# 1. Keep an independent Traefik routing file for recflix.com.br.
#    Easypanel only rewrites main.yaml, so this survives its reconciliations.
#    chattr +i protects the file against being deleted/overwritten by the panel.
HAVE_CHATTR=0
command -v chattr >/dev/null 2>&1 && HAVE_CHATTR=1
[ "$HAVE_CHATTR" = 1 ] && chattr -i "$OVERRIDE" 2>/dev/null
if [ -f "$SRC" ] && ! cmp -s "$SRC" "$OVERRIDE"; then
  install -m 644 "$SRC" "$OVERRIDE.tmp" && mv -f "$OVERRIDE.tmp" "$OVERRIDE"
  log "traefik override restored"
fi
[ "$HAVE_CHATTR" = 1 ] && [ -f "$OVERRIDE" ] && chattr +i "$OVERRIDE" 2>/dev/null

if ! docker service inspect "$SVC" >/dev/null 2>&1; then
  log "service $SVC missing"
  exit 0
fi

# 2. Re-apply database credentials if Easypanel recreated the service without them.
CUR_ENV=$(docker service inspect "$SVC" --format '{{range .Spec.TaskTemplate.ContainerSpec.Env}}{{println .}}{{end}}' 2>/dev/null)
need=0
while IFS='=' read -r key _; do
  [ -z "$key" ] && continue
  printf '%s\n' "$CUR_ENV" | grep -q "^${key}=" || need=1
done < "$ENVF"

if [ "$need" = "1" ]; then
  args=()
  while IFS= read -r line; do
    [ -n "$line" ] && args+=(--env-add "$line")
  done < "$ENVF"
  if docker service update --detach=true "${args[@]}" "$SVC" >>"$LOG" 2>&1; then
    log "database env vars re-applied to $SVC"
  else
    log "failed to re-apply database env vars"
  fi
fi

# 3. Make sure the service keeps one running replica.
replicas=$(docker service ls --filter "name=^${SVC}$" --format '{{.Replicas}}' 2>/dev/null)
case "$replicas" in
  0/*) docker service scale "${SVC}=1" >>"$LOG" 2>&1; log "scaled $SVC back to 1 (was $replicas)";;
esac
