#!/usr/bin/env bash
# Krok before_backup för registrets deploymotor (release.hooks i
# ops/service.json). Kontrollerar de .env-krav som kontraktets
# env_requirements inte kan uttrycka. Värden skrivs aldrig ut.
set -euo pipefail

env_file="$BOMA_SHARED_DIR/.env"

env_value() {
  awk -v key="$1" '
    index($0, key "=") == 1 { value = substr($0, length(key) + 2); found = 1 }
    END {
      if (!found) exit 1
      sub(/\r$/, "", value); sub(/[ \t]+$/, "", value)
      if (value ~ /^".*"$/ || value ~ /^\047.*\047$/) value = substr(value, 2, length(value) - 2)
      printf "%s", value
    }
  ' "$env_file"
}

events=$(env_value BOMA_AUTH_EVENTS_ENABLED || true)
case "$events" in
  true|false) ;;
  *) echo "BOMA_AUTH_EVENTS_ENABLED måste vara true eller false" >&2; exit 1 ;;
esac

if [ "$events" = true ]; then
  key=$(env_value BOMA_AUTH_EVENT_SUBJECT_HASH_KEY || true)
  [ -n "$key" ] || { echo 'BOMA_AUTH_EVENT_SUBJECT_HASH_KEY krävs när identitetshändelser är aktiverade' >&2; exit 1; }
  unset key
fi

echo "[$BOMA_SERVICE] .env: identitetshändelser $events, kraven uppfyllda."
