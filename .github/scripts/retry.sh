#!/usr/bin/env bash
#
# NOTICE OF LICENSE
#
# This source file is subject to the Academic Free License version 3.0
# that is bundled with this package in the file LICENSE.txt.
# It is also available through the world-wide-web at this URL:
# https://opensource.org/licenses/AFL-3.0
# If you did not receive a copy of the license and are unable to obtain
# it through the world-wide-web, please send an email to
# contact@novalo.fr so we can send you a copy immediately.
#
# @author    Novalo <contact@novalo.fr>
# @copyright 2026 Novalo
# @license   https://opensource.org/licenses/AFL-3.0 Academic Free License v3.0 (AFL-3.0)
#
# Runs a command that talks to another server again when it fails: three times
# at most, 10 then 30 seconds apart, each stopped after the seconds given.
#
# A connection that fails once made a whole run of Integration red, and a red
# run stops the deliveries until it is run again. A command that fails for a
# good reason, a tag that does not exist, still fails with its own code, three
# tries later.
#
# What the command prints is held back and given only when it succeeds, so the
# half of a list is never read as the whole. Its errors go straight to the log.
#
# Usage: retry.sh <seconds> <command...>

set -euo pipefail

SECONDS_EACH=${1:?seconds}
shift
: "${1:?command}"
PRINTED=$(mktemp)
trap 'rm -f "$PRINTED"' EXIT

for TRY in 1 2 3; do
  CODE=0
  timeout "$SECONDS_EACH" "$@" > "$PRINTED" || CODE=$?
  if [ "$CODE" -eq 0 ]; then
    cat "$PRINTED"
    exit 0
  fi
  # On the error output: the answer of the command is what a caller reads.
  echo "::warning title=Try again::$* failed ($TRY of 3)" >&2
  case $TRY in
    1) sleep 10 ;;
    2) sleep 30 ;;
  esac
done
exit "$CODE"
