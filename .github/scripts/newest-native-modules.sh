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
# Puts on a test shop the newest release of each module shipped with
# PrestaShop that the tools work on (SomcpNativeModules).
#
# A merchant updates those modules from the back office without changing
# PrestaShop, so the versions a release of PrestaShop ships are not the ones
# shops run. Integration calls every tool on a shop prepared here, which is
# how a release that moved a table or a class is met before a merchant
# meets it.
#
# The newest release is the highest x.y.z tag of the module's repository,
# taken from its sources with its Composer dependencies: nothing depends on
# how each module packages its releases. A module already at that version
# keeps the files PrestaShop came with.
#
# Only the files are put here. dev/shop-tests/native-modules.php --newest
# then installs or upgrades each module from inside the shop, without the
# console: its module command asks PrestaShop's distribution service first,
# and a test must not hang on someone else's server.
#
# Usage: newest-native-modules.sh <module root> <prestashop root>

set -euo pipefail

MODULE=${1:?module root}
SHOP=${2:?prestashop root}
WORK=$(mktemp -d)
RETRY=$MODULE/.github/scripts/retry.sh

while read -r NAME SOURCE; do
  # v3.2.2 or 3.2.2, as each repository names its tags: sorted by the number.
  REFS=$("$RETRY" 60 git ls-remote --tags --refs "https://github.com/$SOURCE")
  TAG=$(sed 's#.*refs/tags/##' <<< "$REFS" \
    | grep -E '^v?[0-9]+\.[0-9]+\.[0-9]+$' | sed -E 's/^(v?)(.*)$/\2 \1\2/' | sort -V | tail -1 | cut -d ' ' -f 2)
  if [ -z "$TAG" ]; then
    echo "::error title=Modules of PrestaShop::no release of $NAME could be read from $SOURCE"
    exit 1
  fi
  LATEST=${TAG#v}
  HAVE=""
  if [ -f "$SHOP/modules/$NAME/config.xml" ]; then
    HAVE=$(php -r '$x = @simplexml_load_file($argv[1]); echo $x ? trim((string) $x->version) : "";' "$SHOP/modules/$NAME/config.xml")
  fi
  if [ "$HAVE" = "$LATEST" ]; then
    echo "$NAME $LATEST: the one this PrestaShop came with"
  else
    echo "$NAME $LATEST: replaces ${HAVE:-nothing}"
    "$RETRY" 120 git -c advice.detachedHead=false clone --quiet --depth 1 --branch "$TAG" "https://github.com/$SOURCE" "$WORK/$NAME"
    rm -rf "$WORK/$NAME/.git"
    if [ -f "$WORK/$NAME/composer.json" ]; then
      composer install --working-dir="$WORK/$NAME" --no-dev --no-interaction --no-progress --quiet
    fi
    rm -rf "$SHOP/modules/$NAME"
    mv "$WORK/$NAME" "$SHOP/modules/$NAME"
    # The container was compiled with the classes of the release replaced.
    rm -rf "$SHOP"/var/cache/*
  fi
done < <(php "$MODULE/.github/scripts/check-native-modules.php" "$MODULE" --list \
  | php -r 'foreach (json_decode(stream_get_contents(STDIN), true) as $name => $m) { echo $name, " ", $m["source"], "\n"; }')
