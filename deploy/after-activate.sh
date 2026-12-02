#!/usr/bin/env bash
# Krok after_activate för registrets deploymotor (release.hooks i
# ops/service.json). Körs i den aktiverade releasen efter motorns prov; ett
# fel här återställer föregående release. Stegen är de som tjänstens gamla
# scripts/deploy_release.sh (borttaget) gjorde efter växlingen och som motorn saknar.
# Anropen går direkt till ursprungsservern (förbi Cloudflare).
set -euo pipefail

db="$BOMA_SHARED_DIR/database/database.sqlite"
base=$BOMA_PUBLIC_URL
work=$(mktemp -d)
trap 'rm -rf -- "$work"' EXIT

fetch() {
  curl --silent --show-error --max-time 20 --resolve "$BOMA_HOST:443:$BOMA_ORIGIN_IP" "$@"
}

# Sessionsraderna ska inte bära IP-adress eller webbläsare (se
# App\Session\PrivacyDatabaseSessionHandler); äldre rader rensas.
if [ -s "$db" ]; then
  sqlite3 "$db" ".timeout 10000" "UPDATE sessions SET ip_address = NULL, user_agent = NULL WHERE ip_address IS NOT NULL OR user_agent IS NOT NULL;"
fi

"$BOMA_PHP" artisan schedule:list --no-ansi >/dev/null

# Inloggningen startar mot auth.boma.nu med kakor under /enkat/.
fetch --dump-header "$work/auth" --output /dev/null "$base/auth/boma"
grep -qi '^location: https://auth\.boma\.nu/' "$work/auth" || { echo 'Inloggningen leder inte till auth.boma.nu' >&2; exit 1; }
grep -Eqi '^set-cookie: XSRF-TOKEN=.*path=/enkat/([;[:space:]]|$)' "$work/auth" || { echo 'XSRF-TOKEN saknar path=/enkat/' >&2; exit 1; }
grep -Eqi '^set-cookie: enkat_session=.*path=/enkat/([;[:space:]]|$)' "$work/auth" || { echo 'enkat_session saknar path=/enkat/' >&2; exit 1; }

# API:t kräver CSRF-token.
fetch --cookie-jar "$work/cookies" --output "$work/home.html" "$base/?csrf-check=$BOMA_RELEASE"
token=$(sed -n 's/.*name="csrf-token" content="\([^"]*\)".*/\1/p' "$work/home.html" | head -n 1)
[ -n "$token" ] || { echo 'Startsidan saknar csrf-token' >&2; exit 1; }
without=$(fetch --output /dev/null --write-out '%{http_code}' --cookie "$work/cookies" \
  --header 'Accept: application/json' --header 'Content-Type: application/json' \
  --request POST --data '{"code":"INVALID1"}' "$base/api/join")
[ "$without" = 419 ] || { echo "POST /api/join utan token gav $without, väntade 419" >&2; exit 1; }
with=$(fetch --output /dev/null --write-out '%{http_code}' --cookie "$work/cookies" \
  --header 'Accept: application/json' --header 'Content-Type: application/json' \
  --header "X-CSRF-TOKEN: $token" \
  --request POST --data '{"code":"INVALID1"}' "$base/api/join")
[ "$with" != 419 ] || { echo 'POST /api/join med token gav 419' >&2; exit 1; }

echo "[$BOMA_SERVICE] Efterkontroll OK: sessionsrader rensade, schemat läst, inloggningsstart och CSRF."
