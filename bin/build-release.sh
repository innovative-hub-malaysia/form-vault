#!/usr/bin/env bash
# Build the distributable zips and publish them as GitHub Releases.
#
# One code, TWO zips, because websites from before 2.0.0 have the plugin in the
# folder divi-form-vault with the main file divi-form-vault.php. WordPress
# switches a plugin off when its main file is gone after an update, so these
# websites must get a zip with the old folder and the old main file:
#
#   build/form-vault-<version>.zip        folder form-vault       -> repository form-vault
#   build/divi-form-vault-<version>.zip   folder divi-form-vault  -> repository divi-form-vault
#
# NEVER rename the old repository on GitHub, and never put both zips on one
# Release: 1.2.0 takes the first zip of a Release, whatever its name is, and
# GitHub sends the old address of a renamed repository to the new one. Both
# would switch the plugin off on every old website.
#
# `git archive` guarantees only committed files ship and honours the
# export-ignore rules in .gitattributes.
#
#   bin/build-release.sh              build both zips in build/
#   bin/build-release.sh --out <dir>  the same from the last commit into <dir>, also when the working tree is not clean (tests)
#   bin/build-release.sh --publish    also tag v<version> and create one Release in each repository
set -euo pipefail

cd "$(dirname "$0")/.."
OWNER=innovative-hub-malaysia
NEW=form-vault
OLD=divi-form-vault
MAIN="$NEW.php"
MODE="${1:-}"
OUT=build
if [ "$MODE" = "--out" ]; then
  OUT="${2:?--out needs a folder}"
else
  [ -z "$(git status --porcelain)" ] || { echo "working tree not clean - commit first" >&2; exit 1; }
fi

VERSION=$(git show "HEAD:$MAIN" | sed -n 's/^ \* Version:[[:space:]]*//p' | head -1)
CONST=$(git show "HEAD:$MAIN" | sed -n "s/^define( 'DFV_VERSION', '\([^']*\)' );/\1/p" | head -1)
STABLE=$(git show HEAD:readme.txt | sed -n 's/^Stable tag:[[:space:]]*//p' | head -1)

[ -n "$VERSION" ] || { echo "no Version header in $MAIN" >&2; exit 1; }
[ "$VERSION" = "$CONST" ] || { echo "Version header $VERSION != constant $CONST" >&2; exit 1; }
[ "$VERSION" = "$STABLE" ] || { echo "Version header $VERSION != readme Stable tag $STABLE" >&2; exit 1; }

mkdir -p "$OUT"
OUT=$(cd "$OUT" && pwd)
TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT

for SLUG in "$NEW" "$OLD"; do
  ZIP="$OUT/$SLUG-$VERSION.zip"
  rm -f "$ZIP"
  git archive --format=tar --prefix="$SLUG/" HEAD | tar -x -C "$TMP"
  if [ "$SLUG" = "$OLD" ]; then
    # The only two differences: the name of the main file, and the address of the updates in its header.
    sed "s#^\( \* Update URI: .*/\)$NEW/\$#\1$OLD/#" "$TMP/$OLD/$MAIN" > "$TMP/$OLD/$OLD.php"
    rm "$TMP/$OLD/$MAIN"
  fi
  grep -q "^ \* Update URI: .*/$SLUG/\$" "$TMP/$SLUG/$SLUG.php" || { echo "wrong Update URI in $SLUG.php" >&2; exit 1; }
  [ -f "$TMP/$SLUG/lib/plugin-update-checker/plugin-update-checker.php" ] || { echo "update checker missing from zip" >&2; exit 1; }
  (cd "$TMP" && zip -qrX "$ZIP" "$SLUG")
  echo "built $ZIP ($(du -h "$ZIP" | cut -f1))"
done

if [ "$MODE" = "--publish" ]; then
  TAG="v$VERSION"
  # Both repositories must be there under their own name before anything is published. A renamed one answers with its new name.
  for SLUG in "$NEW" "$OLD"; do
    NAME=$(gh api "repos/$OWNER/$SLUG" --jq .name)
    [ "$NAME" = "$SLUG" ] || { echo "repository $SLUG is now called $NAME - stop, the old websites would get the wrong zip" >&2; exit 1; }
  done
  git rev-parse -q --verify "refs/tags/$TAG" >/dev/null || git tag -a "$TAG" -m "$TAG"
  NOTES=$(awk -v v="= $VERSION =" '$0==v {f=1; next} /^= [0-9]/ {if(f) exit} f' readme.txt)
  for SLUG in "$NEW" "$OLD"; do
    git push "https://github.com/$OWNER/$SLUG.git" HEAD "$TAG"
    gh release create "$TAG" "$OUT/$SLUG-$VERSION.zip" --repo "$OWNER/$SLUG" --verify-tag --title "$TAG" --notes "${NOTES:-$TAG}"
    echo "published $TAG in $SLUG"
  done
fi
