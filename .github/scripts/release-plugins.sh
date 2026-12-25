#!/usr/bin/env bash
# Builds and publishes the plugins' beta releases for «Release plugin»
# (.github/workflows/release.yml, Bible §13). Two modes:
#
#   MODE=plan     No approval needed, changes nothing on GitHub. For every
#                 plugin (or only the pushed tag) finds the version that has
#                 no release yet, lints its PHP and builds its zip, and
#                 writes the tags to $GITHUB_OUTPUT as tags=... .
#   MODE=publish  Runs only after Chris's Approve (environment «release»).
#                 Plans again from the same commit and publishes only the
#                 tags in APPROVED_TAGS. A tag that is already released is
#                 skipped and never replaced. Each release is first made as
#                 a draft with its zip and published only once the zip is
#                 uploaded, so a cancelled run never leaves a release
#                 without its zip; a draft left by a cancelled run is
#                 deleted and made again.
#
# Needs: GH_TOKEN, GITHUB_REPOSITORY, GITHUB_SHA, GITHUB_REF_TYPE,
# GITHUB_REF_NAME, AUTO, and Noxpress Core already copied into the plugins
# (sync-core.sh).
set -euo pipefail

MODE="${MODE:?MODE must be plan or publish}"
REPO="${GITHUB_REPOSITORY:?}"

slug_of() {
  case "$1" in
    rs) echo revenue-splitter ;;
    sp) echo store-pulse ;;
    sf) echo smart-formatter ;;
    tp) echo theme-patcher ;;
    sh) echo shop-filters ;;
    pf) echo product-formats ;;
    ew) echo easy-withdrawal ;;
    sn) echo shipping-notes ;;
    bp) echo book-preview ;;
    cr) echo featured-creators ;;
    pk) echo store-pickup ;;
    hc) echo hide-catalog ;;
    vp) echo variation-picker ;;
    gl) echo greeklish-permalinks ;;
    oc) echo oros-connect ;;
    pb) echo product-bundles ;;
    po) echo pre-orders ;;
    ws) echo wish-shelf ;;
    ce) echo checkout-extras ;;
    sb) echo site-bridge ;;
    pq) echo publishing-quote ;;
    nm) echo data-migrator ;;
    hs) echo home-sections ;;
    bf) echo book-feed ;;
    lo) echo live-operator ;;
    ta) echo trade-accounts ;;
    fp) echo fast-pages ;;
    br) echo broadcast ;;
    ml) echo magic-login ;;
    ti) echo trade-feed-import ;;
    li) echo lean-images ;;
    rd) echo redirects ;;
    ss) echo search-signals ;;
    pl) echo production-ledger ;;
    pt) echo product-tabs ;;
    fm) echo forms ;;
    lv) echo live-search ;;
    fd) echo product-feed ;;
    iv) echo invoice-details ;;
    lg) echo login-guard ;;
    al) echo activity-log ;;
    mr) echo mail-relay ;;
    bs) echo back-in-stock ;;
    ev) echo events ;;
    gc) echo gift-cards ;;
    ed) echo ebook-delivery ;;
    mm) echo maintenance-mode ;;
    dr) echo discount-rules ;;
    vl) echo visitor-language ;;
    sa) echo site-alerts ;;
    cc) echo cookie-choices ;;
    *) return 1 ;;
  esac
}
name_of() {
  case "$1" in
    rs) echo "Revenue Splitter" ;;
    sp) echo "Store Pulse" ;;
    sf) echo "Smart Formatter" ;;
    tp) echo "Theme Patcher" ;;
    sh) echo "Shop Filters" ;;
    pf) echo "Product Formats" ;;
    ew) echo "Easy Withdrawal" ;;
    sn) echo "Shipping Notes" ;;
    bp) echo "Book Preview" ;;
    cr) echo "Featured Creators" ;;
    pk) echo "Store Pickup" ;;
    hc) echo "Hide Catalog" ;;
    vp) echo "Variation Picker" ;;
    gl) echo "Greeklish Permalinks" ;;
    oc) echo "orOS Connect" ;;
    pb) echo "Product Bundles" ;;
    po) echo "Pre-Orders" ;;
    ws) echo "Wish Shelf" ;;
    ce) echo "Checkout Extras" ;;
    sb) echo "Site Bridge" ;;
    pq) echo "Publishing Quote" ;;
    nm) echo "Data Migrator" ;;
    hs) echo "Home Sections" ;;
    bf) echo "Book Feed" ;;
    lo) echo "Live Operator" ;;
    ta) echo "Trade Accounts" ;;
    fp) echo "Fast Pages" ;;
    br) echo "Broadcast" ;;
    ml) echo "Magic Login" ;;
    ti) echo "Trade Feed Import" ;;
    li) echo "Lean Images" ;;
    rd) echo "Redirects" ;;
    ss) echo "Search Signals" ;;
    pl) echo "Production Ledger" ;;
    pt) echo "Product Tabs" ;;
    fm) echo "Forms" ;;
    lv) echo "Live Search" ;;
    fd) echo "Product Feed" ;;
    iv) echo "Invoice Details" ;;
    lg) echo "Login Guard" ;;
    al) echo "Activity Log" ;;
    mr) echo "Mail Relay" ;;
    bs) echo "Back in Stock" ;;
    ev) echo "Events" ;;
    gc) echo "Gift Cards" ;;
    ed) echo "Ebook Delivery" ;;
    mm) echo "Maintenance Mode" ;;
    dr) echo "Discount Rules" ;;
    vl) echo "Visitor Language" ;;
    sa) echo "Site Alerts" ;;
    cc) echo "Cookie Choices" ;;
  esac
}
header_field() {
  grep -m1 -E "^\s*\*\s*$2:" "plugins/$1/$1.php" \
    | sed -E "s/.*$2:\s*//; s/\s+\$//"
}
header_version() {
  header_field "$1" Version
}
# "Requires WordPress 6.0+, PHP 7.4+ and WooCommerce." from the
# plugin header, so WordPress-only plugins do not claim WooCommerce.
requires_line() {
  local wp php
  wp="$(header_field "$1" 'Requires at least')"
  php="$(header_field "$1" 'Requires PHP')"
  if header_field "$1" 'Requires Plugins' | grep -w woocommerce > /dev/null; then
    echo "Requires WordPress ${wp:-6.0}+, PHP ${php:-7.4}+ and WooCommerce."
  else
    echo "Requires WordPress ${wp:-6.0}+ and PHP ${php:-7.4}+."
  fi
}

# The tag a plugin would get now, or nothing if it is already released.
# $2: the version a pushed tag names, which must match the header.
missing_tag() {
  local code="$1" slug version tag
  slug="$(slug_of "$code")" || { echo "::error::Unknown plugin code '$code'" >&2; exit 1; }
  version="$(header_version "$slug")"
  tag="nox-${code}-${version}"
  if [ -n "${2:-}" ] && [ "$2" != "$version" ]; then
    echo "::error::Tag version $2 does not match plugin header $version ($slug)" >&2
    exit 1
  fi
  if gh api "repos/$REPO/releases/tags/$tag" > /dev/null 2>&1; then
    echo "$tag already released: skipping." >&2
    return 0
  fi
  echo "$tag"
}

build_zip() {
  local slug="$1"
  find "plugins/$slug" -name '*.php' -print0 | xargs -0 -n1 php -l > /dev/null
  rm -f "$slug.zip"
  (cd plugins && zip -qrX "../$slug.zip" "$slug" -x '*.DS_Store')
}

publish_one() {
  local tag="$1" code version slug name id state try
  code="$(printf '%s' "$tag" | cut -d- -f2)"
  version="${tag#nox-"${code}"-}"
  slug="$(slug_of "$code")"
  name="$(name_of "$code")"

  echo "::group::$tag"
  # A draft for this tag can only be one a cancelled run left behind.
  for id in $(gh api "repos/$REPO/releases?per_page=100" --jq ".[] | select(.draft and .tag_name == \"$tag\") | .id"); do
    echo "Deleting the unfinished draft $id of $tag."
    gh api -X DELETE "repos/$REPO/releases/$id" > /dev/null
  done

  build_zip "$slug"
  {
    echo "Free forever, made by one person. If it saves you time, you can [support noxpress](https://noxpress.tech/support/) with a t-shirt, mug or sticker, or a one-time donation; nothing is unlocked."
    echo
    echo "**Beta**: under testing before it is marked stable."
    echo
    requires_line "$slug"
    echo
    echo "### Changes"
    if [ -f "plugins/$slug/readme.txt" ]; then
      awk -v v="= $version =" '$0==v{f=1;next} /^= /{f=0} f' "plugins/$slug/readme.txt"
    fi
  } > notes.md

  gh release create "$tag" "$slug.zip" \
    --draft \
    --target "$GITHUB_SHA" \
    --title "$name $version (beta)" \
    --notes-file notes.md \
    --prerelease
  # The list API can lag a few seconds behind a new draft: look again before giving up.
  id=''
  for try in 1 2 3 4 5 6; do
    id="$(gh api "repos/$REPO/releases?per_page=100" --jq ".[] | select(.draft and .tag_name == \"$tag\") | .id" | head -n1)"
    [ -n "$id" ] && break
    sleep $((try * 5))
  done
  if [ -z "$id" ]; then
    echo "::error::The draft of $tag was not found after it was made."
    exit 1
  fi
  state="$(gh api "repos/$REPO/releases/$id" --jq "[.assets[] | select(.name == \"$slug.zip\" and .state == \"uploaded\" and .size > 0)] | length")"
  if [ "$state" != "1" ]; then
    echo "::error::$slug.zip did not finish uploading to the draft of $tag; nothing was published."
    exit 1
  fi
  gh api -X PATCH "repos/$REPO/releases/$id" -F draft=false -F prerelease=true -f make_latest=false > /dev/null
  echo "$tag published (beta)."
  echo "- $tag: published (beta)" >> "${GITHUB_STEP_SUMMARY:-/dev/null}"
  echo "::endgroup::"
}

plan() {
  local code tag
  if [ "$GITHUB_REF_TYPE" = "tag" ]; then
    code="$(echo "$GITHUB_REF_NAME" | cut -d- -f2)"
    missing_tag "$code" "${GITHUB_REF_NAME#nox-"${code}"-}"
  else
    for code in $AUTO; do
      missing_tag "$code"
    done
  fi
}

case "$MODE" in
  plan)
    tags=""
    list="$(plan)"
    for tag in $list; do
      code="$(printf '%s' "$tag" | cut -d- -f2)"
      build_zip "$(slug_of "$code")"
      tags="$tags $tag"
    done
    tags="${tags# }"
    echo "tags=$tags" >> "${GITHUB_OUTPUT:-/dev/null}"
    if [ -n "$tags" ]; then
      echo "Waiting for Approve: $tags"
    else
      echo "Every plugin version is already released. Nothing to approve."
    fi
    printf '%s\n' "$tags"
    ;;
  publish)
    approved=" ${APPROVED_TAGS:-} "
    count=0
    list="$(plan)"
    for tag in $list; do
      case "$approved" in
        *" $tag "*) publish_one "$tag"; count=$((count + 1)) ;;
        *) echo "::warning::$tag was not in the approved list: not published." ;;
      esac
    done
    echo "$count release(s) published."
    ;;
  *)
    echo "::error::Unknown MODE '$MODE'."
    exit 1
    ;;
esac
