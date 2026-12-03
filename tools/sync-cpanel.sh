#!/bin/bash
set -euo pipefail

export PATH="/usr/local/bin:/usr/bin:/bin:${PATH:-}"
REPOSITORY=/home/owzxfdum/repositories/cung-online

cd "$REPOSITORY"
BEFORE_PULL=$(/usr/bin/git rev-parse HEAD)
/usr/bin/git pull --ff-only origin main
AFTER_PULL=$(/usr/bin/git rev-parse HEAD)

if [ "$BEFORE_PULL" != "$AFTER_PULL" ]; then
  {
    echo "=== Deploy $(date -u +%Y-%m-%dT%H:%M:%SZ) $BEFORE_PULL -> $AFTER_PULL ==="
    TASKS=$(awk '
      /^[[:space:]]*tasks:[[:space:]]*$/ { in_tasks=1; next }
      in_tasks && /^[[:space:]]*-[[:space:]]+/ {
        sub(/^[[:space:]]*-[[:space:]]+/, "")
        gsub(/\r$/, "")
        print
        next
      }
      in_tasks && /^[^[:space:]]/ { exit }
    ' .cpanel.yml)
    eval "$TASKS"
    echo "=== Deploy finished ==="
  } > /home/owzxfdum/cpanel-deploy.log 2>&1
fi
