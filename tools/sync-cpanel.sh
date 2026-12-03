#!/bin/bash
set -euo pipefail

REPOSITORY=/home/owzxfdum/repositories/cung-online

cd "$REPOSITORY"
BEFORE_PULL=$(/usr/bin/git rev-parse HEAD)
/usr/bin/git pull --ff-only origin main
AFTER_PULL=$(/usr/bin/git rev-parse HEAD)

if [ "$BEFORE_PULL" != "$AFTER_PULL" ]; then
  TASKS=$(/usr/bin/awk '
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
fi
