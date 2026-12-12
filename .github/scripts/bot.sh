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
# What the "Novalo bot" workflow runs. Everything about a pull request is read
# through the API: its code is never checked out, and no text a contributor
# wrote is ever passed to a shell or copied into a comment.
set -euo pipefail

MARK='<!-- novalo-bot:pull-request -->'

# A first contribution is the only issue, or the only pull request, this
# person ever opened here.
welcome() {
  local count
  count=$(gh api -X GET search/issues -f q="repo:$REPO author:$AUTHOR type:$KIND" --jq .total_count)
  if [ "$count" != 1 ]; then
    return 0
  fi
  if [ "$KIND" = issue ]; then
    gh api "repos/$REPO/issues/$NUMBER/comments" -f body="Thanks for opening your first issue here, @$AUTHOR.

It is read at the next triage round, and the answer comes in this thread: either the issue it is tracked in, or a question if something is missing to reproduce it.

One thing only: if it describes a security flaw, please do not leave the details here. Use **Security > Report a vulnerability** instead, it reaches the maintainer privately." >/dev/null
    return 0
  fi
  gh api "repos/$REPO/issues/$NUMBER/comments" -f body="Thanks for your first pull request, @$AUTHOR.

What happens next:

- the CLA Assistant asks you to sign the [Contributor License Agreement](https://github.com/$REPO/blob/main/CLA.md), once;
- the CI of an outside contributor waits for the maintainer to start it;
- the comment below lists what the review will ask for, and is kept up to date as you push.

[CONTRIBUTING.md](https://github.com/$REPO/blob/main/CONTRIBUTING.md) has the rest." >/dev/null
}

label() {
  gh api "repos/$REPO/labels" -f name="$1" -f color="$2" -f description="$3" >/dev/null 2>&1 || true
}

pull_request() {
  local files body patch_config patch_main shipped=0 line
  local -a labels=() missing=() done=()

  files=$(gh api "repos/$REPO/pulls/$NUMBER/files" --paginate --jq '.[] | [.status, .filename] | @tsv')
  body=$(gh api "repos/$REPO/pulls/$NUMBER" --jq '.body // ""')

  # What it touches, as labels of their own: the section labels of the issues
  # (Catalogue, Orders...) order the work of the team and are left alone.
  label 'pr: tools' '1d76db' 'The pull request adds or changes a tool or a prompt'
  label 'pr: core' '5319e7' 'The pull request changes the classes or the controllers of the module'
  label 'pr: translations' 'fbca04' 'The pull request changes the translations'
  label 'pr: docs' '0e8a16' 'The pull request changes the documentation'
  label 'pr: ci' 'b60205' 'The pull request changes the workflows or the checks'
  label 'ready for review' '0e8a16' 'Everything the review asks for is in the pull request'
  label 'waiting for author' 'd93f0b' 'Something the review asks for is missing'
  while IFS=$'\t' read -r _ name; do
    case "$name" in
      tools/* | prompts/*) labels+=('pr: tools') ;;
      classes/* | controllers/* | src/* | sql/* | views/* | config/* | somcp.php) labels+=('pr: core') ;;
      translations/* | dev/translations.py) labels+=('pr: translations') ;;
      docs/* | *.md) labels+=('pr: docs') ;;
      .github/* | dev/*) labels+=('pr: ci') ;;
    esac
    # A change to what a shop receives; the rest never reaches a merchant.
    case "$name" in
      .github/* | dev/* | docs/* | *.md | .*) ;;
      *) shipped=1 ;;
    esac
  done <<<"$files"

  if [ "$BASE" = develop ]; then
    done+=('It targets `develop`.')
  else
    missing+=('It targets `'"$BASE"'`: pull requests go to `develop`, `main` only moves at a release.')
  fi

  # The template, filled: a sentence under its first heading, a box ticked
  # under the second. The text itself is only measured, never repeated.
  if awk '/^## What this changes/{f=1;next} /^## /{f=0} f' <<<"$body" | sed 's/<!--.*-->//g' | grep -q '[[:alnum:]]'; then
    done+=('**What this changes** says what it does.')
  else
    missing+=('**What this changes** is empty: one or two sentences, and the issue it closes.')
  fi
  if awk '/^## How it was tested/{f=1;next} /^## /{f=0} f' <<<"$body" | grep -qi '^- \[x\]'; then
    done+=('**How it was tested** has a box ticked.')
  else
    missing+=('**How it was tested** has no box ticked: say on which PrestaShop it ran.')
  fi

  if [ "$shipped" = 1 ]; then
    if grep -q $'\tCHANGELOG.md$' <<<"$files"; then
      done+=('`CHANGELOG.md` has its line.')
    else
      missing+=('`CHANGELOG.md` is not changed: a line under `## Unreleased`, written for who uses the module.')
    fi
  fi

  patch_config=$(gh api "repos/$REPO/pulls/$NUMBER/files" --paginate --jq '.[] | select(.filename == "config.xml") | .patch // ""')
  patch_main=$(gh api "repos/$REPO/pulls/$NUMBER/files" --paginate --jq '.[] | select(.filename == "somcp.php") | .patch // ""')
  if grep -qE '^[+-].*<version>' <<<"$patch_config" || grep -qE '^[+-].*\$this->version' <<<"$patch_main"; then
    missing+=('The version number is changed: it is left alone, the maintainer sets it at the release.')
  elif grep -qE $'^added\tupgrade/' <<<"$files"; then
    missing+=('A file is added under `upgrade/`: say what the upgrade needs in the description instead, it is written at the release.')
  else
    done+=('The version number and `upgrade/` are left alone.')
  fi

  if grep -qE $'\ttranslations/.*\\.xlf$' <<<"$files"; then
    if grep -q $'\tdev/translations.py$' <<<"$files"; then
      done+=('The catalogues come with `dev/translations.py`.')
    else
      missing+=('A catalogue of `translations/` is changed without `dev/translations.py`: the catalogues are generated, add the strings there and run it.')
    fi
  fi

  # One comment, rewritten at every push.
  {
    echo "$MARK"
    if [ "${#missing[@]}" -eq 0 ]; then
      echo 'Everything the review asks for before it starts is here. The CLA and the CI have their own checks below; a maintainer takes it from there.'
    else
      echo 'Before the review, this is still missing:'
      echo
      for line in "${missing[@]}"; do echo "- [ ] $line"; done
    fi
    if [ "${#done[@]}" -gt 0 ]; then
      echo
      echo 'Already there:'
      echo
      for line in "${done[@]}"; do echo "- [x] $line"; done
    fi
    if printf '%s\n' "${labels[@]:-}" | grep -qx 'pr: ci'; then
      echo
      echo 'It changes the workflows or the checks: a maintainer reads that part first.'
    fi
  } >comment.md

  local id
  id=$(gh api "repos/$REPO/issues/$NUMBER/comments" --paginate --jq ".[] | select(.user.login == \"$BOT\" and (.body | startswith(\"$MARK\"))) | .id" | head -1)
  if [ -n "$id" ]; then
    gh api -X PATCH "repos/$REPO/issues/comments/$id" -F body=@comment.md >/dev/null
  else
    gh api "repos/$REPO/issues/$NUMBER/comments" -F body=@comment.md >/dev/null
  fi

  if [ "${#missing[@]}" -eq 0 ]; then
    labels+=('ready for review')
    gh api -X DELETE "repos/$REPO/issues/$NUMBER/labels/waiting%20for%20author" >/dev/null 2>&1 || true
  else
    labels+=('waiting for author')
    gh api -X DELETE "repos/$REPO/issues/$NUMBER/labels/ready%20for%20review" >/dev/null 2>&1 || true
  fi
  printf '%s\n' "${labels[@]}" | sort -u | jq -R . | jq -sc '{labels: .}' | gh api "repos/$REPO/issues/$NUMBER/labels" --input - >/dev/null
}

# The label follows the last word of the maintainer: a review of anyone else
# moves nothing. The pull request is found by its head commit, which is all a
# review on a fork hands over; a push since the review and nothing is touched.
review() {
  local number state
  number=$(gh api "repos/$REPO/pulls?state=open&per_page=100" --paginate --jq ".[] | select(.head.sha == \"$SHA\") | .number" | head -1)
  if [ -z "$number" ]; then
    return 0
  fi
  state=$(gh api "repos/$REPO/pulls/$number/reviews" --paginate --jq ".[] | select(.user.login == \"$OWNER\" and (.state == \"APPROVED\" or .state == \"CHANGES_REQUESTED\" or .state == \"DISMISSED\")) | .state" | tail -1)
  label 'approved' '0e8a16' 'The maintainer approved the pull request'
  label 'changes requested' 'd93f0b' 'The maintainer asked for changes'
  case "$state" in
    APPROVED)
      gh api -X DELETE "repos/$REPO/issues/$number/labels/changes%20requested" >/dev/null 2>&1 || true
      gh api "repos/$REPO/issues/$number/labels" -f 'labels[]=approved' >/dev/null
      ;;
    CHANGES_REQUESTED)
      gh api -X DELETE "repos/$REPO/issues/$number/labels/approved" >/dev/null 2>&1 || true
      gh api "repos/$REPO/issues/$number/labels" -f 'labels[]=changes requested' >/dev/null
      ;;
    *)
      gh api -X DELETE "repos/$REPO/issues/$number/labels/approved" >/dev/null 2>&1 || true
      gh api -X DELETE "repos/$REPO/issues/$number/labels/changes%20requested" >/dev/null 2>&1 || true
      ;;
  esac
}

case "${1:-}" in
  welcome) welcome ;;
  review) review ;;
  pull-request) pull_request ;;
  *)
    echo "Unknown step: ${1:-}" >&2
    exit 1
    ;;
esac
