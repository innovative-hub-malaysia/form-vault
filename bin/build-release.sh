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
# The TAG in the old repository is not the commit of the source code. When GitHub does not
# answer the question for the latest release, 1.2.0 installs the source archive of the latest
# tag, and the source code has only form-vault.php. So that tag gets a commit of its own with
# exactly the files of the old zip. The commit is on no branch, and building it again from the
# same source gives the same commit. No branch of the old repository is touched.
#
# `git archive` guarantees only committed files ship and honours the
# export-ignore rules in .gitattributes.
#
#   bin/build-release.sh              build both zips in build/
#   bin/build-release.sh --out <dir>  the same from the last commit into <dir>, also when the working tree is not clean (tests)
#   bin/build-release.sh --publish    also tag v<version> and create one Release in each repository
#
# When --publish stops half-way, run it again on the same commit: it goes on where it stopped. A Release
# that is there must hold the same files as the new zip, otherwise it stops before it changes anything.
#
# --publish needs the private key in GUARDNGIN_SIGNING_KEY (environment only, never a file). The Release in
# form-vault gets two more files, the signatures <zip>.sig of BOTH zips: GuardNgin, and Form Vault itself since 2.3.0,
# install only a signed zip. A Release without them gets them when --publish runs again on the same commit. The old
# repository gets NO second file.
#
# The signature of the old zip is public before the old zip is. So the zip must be the same, bit by bit, when the script
# stops between the two and runs again: every file in it has the time of the commit, and the order is always the same.
set -euo pipefail
umask 022
export TZ=UTC
KEY="${GUARDNGIN_SIGNING_KEY:-}"
unset GUARDNGIN_SIGNING_KEY # Not for git, gh and zip.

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
CONST=$(git show HEAD:includes/boot.php | sed -n "s/^define( 'DFV_VERSION', '\([^']*\)' );/\1/p" | head -1)
STABLE=$(git show HEAD:readme.txt | sed -n 's/^Stable tag:[[:space:]]*//p' | head -1)

[ -n "$VERSION" ] || { echo "no Version header in $MAIN" >&2; exit 1; }
[ "$VERSION" = "$CONST" ] || { echo "Version header $VERSION != constant $CONST" >&2; exit 1; }
[ "$VERSION" = "$STABLE" ] || { echo "Version header $VERSION != readme Stable tag $STABLE" >&2; exit 1; }
TAG="v$VERSION"
if [ "$MODE" = "--publish" ] && git rev-parse -q --verify "refs/tags/$TAG" >/dev/null; then
  [ "$(git rev-parse "refs/tags/$TAG^{commit}")" = "$(git rev-parse HEAD)" ] || { echo "the tag $TAG is not the last commit - stop, the zips would not be what the tag says" >&2; exit 1; }
fi

mkdir -p "$OUT"
OUT=$(cd "$OUT" && pwd)
TMP=$(mktemp -d)
TIME=$(git show -s --date=format-local:%Y%m%d%H%M.%S --format=%cd HEAD)
trap 'rm -rf "$TMP"' EXIT

for SLUG in "$NEW" "$OLD"; do
  ZIP="$OUT/$SLUG-$VERSION.zip"
  rm -f "$ZIP" "$ZIP.sig"
  git -c tar.umask=0022 -c core.autocrlf=false archive --format=tar --prefix="$SLUG/" -o "$TMP/$SLUG.tar" HEAD # Not the settings of this computer.
  tar -x -C "$TMP" -f "$TMP/$SLUG.tar" # Not through a pipe: tar stops reading before git is done, and then the script stops.
  rm "$TMP/$SLUG.tar"
  if [ "$SLUG" = "$OLD" ]; then
    # The only two differences: the name of the main file, and the address of the updates in its header.
    sed "s#^\( \* Update URI: .*/\)$NEW/\$#\1$OLD/#" "$TMP/$OLD/$MAIN" > "$TMP/$OLD/$OLD.php"
    rm "$TMP/$OLD/$MAIN"
  fi
  grep -q "^ \* Update URI: .*/$SLUG/\$" "$TMP/$SLUG/$SLUG.php" || { echo "wrong Update URI in $SLUG.php" >&2; exit 1; }
  [ -f "$TMP/$SLUG/lib/plugin-update-checker/plugin-update-checker.php" ] || { echo "update checker missing from zip" >&2; exit 1; }
  find "$TMP/$SLUG" -exec touch -h -t "$TIME" {} +
  (cd "$TMP" && find "$SLUG" | LC_ALL=C sort | zip -qX "$ZIP" -@)
  echo "built $ZIP ($(du -h "$ZIP" | cut -f1))"
done

# The commit for the tag in the old repository, see above.
OLD_COMMIT=$(
  set -e # bash switches it off in $( ... )
  SOURCE=$(git rev-parse HEAD)
  GIT_DIR=$(git rev-parse --absolute-git-dir)
  GIT_WORK_TREE="$TMP/$OLD"
  GIT_INDEX_FILE="$TMP/index"
  GIT_AUTHOR_NAME=$(git show -s --format=%an HEAD)
  GIT_AUTHOR_EMAIL=$(git show -s --format=%ae HEAD)
  GIT_AUTHOR_DATE=$(git show -s --format=%aI HEAD)
  GIT_COMMITTER_NAME=$GIT_AUTHOR_NAME
  GIT_COMMITTER_EMAIL=$GIT_AUTHOR_EMAIL
  GIT_COMMITTER_DATE=$GIT_AUTHOR_DATE
  export GIT_DIR GIT_WORK_TREE GIT_INDEX_FILE GIT_AUTHOR_NAME GIT_AUTHOR_EMAIL GIT_AUTHOR_DATE GIT_COMMITTER_NAME GIT_COMMITTER_EMAIL GIT_COMMITTER_DATE
  cd "$TMP/$OLD"
  git ls-files --others -z | git -c core.autocrlf=false update-index -z --add --stdin
  git commit-tree "$(git write-tree)" -m "Form Vault $VERSION for the folder $OLD, built from $SOURCE"
)
echo "tag for $OLD: $OLD_COMMIT"

# The old zip that the websites get: the one on GitHub, or the new one.
old_zip() {
  if [ -f "$TMP/there/$OLD/$OLD-$VERSION.zip" ]; then echo "$TMP/there/$OLD/$OLD-$VERSION.zip"; else echo "$OUT/$OLD-$VERSION.zip"; fi
}

sign() {
  GUARDNGIN_SIGNING_KEY="$KEY" php bin/sign-release.php "$1" >&2
}

# What is on GitHub for this version: "create" (no Release), "upload" (a draft without a file), "sign" (the same zip, but
# a signature is missing), "signedit" (a draft in which some files are missing), "edit" (a draft with all its files),
# "done". A draft is what gh leaves when it breaks in the middle, and the small signatures are there before the zip. Everything else is a stop. The old repository comes first: its zip can be there.
todo() {
  set -e # bash switches it off in $( ... )
  local repo="$OWNER/$1" zip="$1-$VERSION.zip" old="$OLD-$VERSION.zip" draft files file more="" mine
  draft=$(gh release list --repo "$repo" --limit 1000 --json tagName,isDraft --jq ".[] | select(.tagName == \"$TAG\") | .isDraft")
  [ -n "$draft" ] || { echo create; return; }
  files=$(gh release view "$TAG" --repo "$repo" --json assets --jq '.assets[].name')
  if [ "$draft" = true ] && [ -z "$files" ]; then echo upload; return; fi
  for file in $files; do
    [ "$file" = "$zip" ] || { [ "$1" = "$NEW" ] && { [ "$file" = "$zip.sig" ] || [ "$file" = "$old.sig" ]; }; } || { echo "the Release $TAG in $1 has the file $file - stop, look at it on GitHub" >&2; return 1; }
  done
  if grep -qxF "$zip" <<< "$files"; then
    # A Release from before 2.3.0 has other times in the zip, so compare what is in it. A name that is in it twice is a
    # trick: WordPress takes the last one, and this comparison may see the first one.
    gh release download "$TAG" --repo "$repo" --pattern "$zip" --dir "$TMP/there/$1" >&2
    mine="$TMP/there/$1/$zip"
    [ -z "$(unzip -Z1 "$mine" | LC_ALL=C sort | uniq -d)" ] || { echo "the Release $TAG in $1 has another zip, with a file in it twice - stop, look at it on GitHub" >&2; return 1; }
    unzip -q "$mine" -d "$TMP/there/$1/files" >&2 </dev/null
    mkdir -p "$TMP/here/$1"
    unzip -q "$OUT/$zip" -d "$TMP/here/$1" >&2 </dev/null
    diff -r "$TMP/here/$1" "$TMP/there/$1/files" >&2 || { echo "the Release $TAG in $1 has another zip - stop, look at it on GitHub" >&2; return 1; }
  elif [ "$draft" = true ] && [ "$1" = "$NEW" ]; then
    mine="$OUT/$zip"
    printf '%s\n' "$mine" >> "$TMP/missing"
    more=yes
  else
    echo "the Release $TAG in $1 does not have the file $zip - stop, look at it on GitHub" >&2
    return 1
  fi
  if [ "$1" = "$NEW" ]; then
    # Sign the zips that are there. A new one can have another fingerprint.
    sign "$mine"
    mkdir -p "$TMP/there/sig"
    for file in "$mine.sig" "$(old_zip).sig"; do
      if grep -qxF "$(basename "$file")" <<< "$files"; then
        gh release download "$TAG" --repo "$repo" --pattern "$(basename "$file")" --dir "$TMP/there/sig" >&2
        cmp "$file" "$TMP/there/sig/$(basename "$file")" >&2 || { echo "the Release $TAG in $1 has a wrong signature $(basename "$file") - stop, look at it on GitHub" >&2; return 1; }
      else
        printf '%s\n' "$file" >> "$TMP/missing"
        more=yes
      fi
    done
    if [ -n "$more" ]; then
      if [ "$draft" = true ]; then echo signedit; else echo sign; fi
      return
    fi
  fi
  if [ "$draft" = true ]; then echo edit; else echo done; fi
}

if [ "$MODE" = "--publish" ]; then
  sign "$OUT/$NEW-$VERSION.zip" # Without a good key it stops here.
  # Both repositories must be there under their own name before anything is published. A renamed one answers with its new name.
  for SLUG in "$NEW" "$OLD"; do
    NAME=$(gh api "repos/$OWNER/$SLUG" --jq .name)
    [ "$NAME" = "$SLUG" ] || { echo "repository $SLUG is now called $NAME - stop, the old websites would get the wrong zip" >&2; exit 1; }
  done
  TODO_OLD=$(todo "$OLD")
  sign "$(old_zip)"
  TODO_NEW=$(todo "$NEW")
  git rev-parse -q --verify "refs/tags/$TAG" >/dev/null || git tag -a "$TAG" -m "$TAG"
  NOTES=$(awk -v v="= $VERSION =" '$0==v {f=1; next} /^= [0-9]/ {if(f) exit} f' readme.txt)
  git push "https://github.com/$OWNER/$NEW.git" HEAD "$TAG"
  # Only the tag. Without force: a tag that is there with other files stops everything here, before the Release.
  git push "https://github.com/$OWNER/$OLD.git" "$OLD_COMMIT:refs/tags/$TAG"
  for SLUG in "$NEW" "$OLD"; do
    if [ "$SLUG" = "$NEW" ]; then TODO=$TODO_NEW; else TODO=$TODO_OLD; fi
    if [ "$TODO" = done ]; then
      echo "$TAG is in $SLUG already, with the same files"
      continue
    fi
    FILES=("$OUT/$SLUG-$VERSION.zip")
    [ "$SLUG" = "$OLD" ] || FILES+=("$OUT/$SLUG-$VERSION.zip.sig" "$(old_zip).sig")
    if [ "$TODO" = create ]; then
      gh release create "$TAG" "${FILES[@]}" --repo "$OWNER/$SLUG" --verify-tag --title "$TAG" --notes "${NOTES:-$TAG}"
    else
      case "$TODO" in
        upload) gh release upload "$TAG" "${FILES[@]}" --repo "$OWNER/$SLUG" ;;
        sign*)
          FILES=()
          while IFS= read -r FILE; do FILES+=("$FILE"); done < "$TMP/missing"
          gh release upload "$TAG" "${FILES[@]}" --repo "$OWNER/$SLUG"
          ;;
      esac
      [ "$TODO" = sign ] || gh release edit "$TAG" --repo "$OWNER/$SLUG" --verify-tag --draft=false
    fi
    echo "published $TAG in $SLUG"
  done
fi
