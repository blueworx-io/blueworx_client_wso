#!/usr/bin/env bash
#
# Build the deployable plugin zip from an explicit allowlist, then verify the
# artifact it just built.
#
#   bash bin/build-zip.sh [output-dir]      # default output-dir: parent of the repo
#   npm run build:zip
#
# WHY AN ALLOWLIST
# Zipping the repo once shipped the whole development workspace — .superpowers/,
# .claude/, docs/, dotfiles — a 631-file archive that was the source of almost
# every Plugin Check finding. An allowlist means a new development directory is
# excluded because nobody added it, rather than shipped because nobody
# remembered to exclude it.
#
# WHY NOT Compress-Archive
# PowerShell's Compress-Archive writes backslash entry paths on Windows, and
# WordPress (Linux) then reports "Plugin file does not exist." on activate. GNU
# tar cannot write zip format at all. This script insists on a tool that
# produces correct forward-slash zip entries, and proves it afterwards.
#
# WHAT ENFORCES THIS IN CI
# The foundation's release workflow builds the release zip from
# scripts/plugin-zip-excludes.txt and checks its content on every pull request.
# That is the enforcing copy; this script is for building one by hand.

set -euo pipefail

# The packaged slug is deliberately decoupled from the repository folder name.
# WordPress names the installed folder after the top-level directory inside the
# zip, and Plugin Check derives the expected Text Domain from that slug — which
# must be lowercase and hyphenated. The repo folder stays "blueworx_client_wso";
# the shipped slug is hyphenated so folder, slug and Text Domain all agree.
SLUG="blueworx-client-wso"
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT_DIR="${1:-$(cd "$ROOT/.." && pwd)}"

# ---------------------------------------------------------------------------
# THE ALLOWLIST — what ships.
# ---------------------------------------------------------------------------
INCLUDE=(
	"$SLUG.php"
	"uninstall.php"
	"readme.txt"
	"CHANGELOG.md"
	"includes"
	"assets"
	"blocks"
	"blueworx-page-lock"
	"plugin-update-checker"
)

# Belt and braces. The allowlist alone already excludes these, so a hit here
# means one is nested inside a shipped directory — exactly the case a human
# misses.
FORBIDDEN_SEGMENTS=( "tests" "docs" "bin" "node_modules" "vendor" ".superpowers" ".claude" ".agents" ".github" ".git" )
FORBIDDEN_FILES=( "*.spec.js" "phpunit.xml*" "phpcs.xml*" "composer.json" "composer.lock" "package.json" "package-lock.json" "playwright.config.js" "CLAUDE.md" "approved-deps.json" ".gitignore" ".gitattributes" ".env*" "*.pem" "*.key" )

say() { printf '%s\n' "$*"; }
die() { printf 'ERROR: %s\n' "$*" >&2; exit 1; }

# --- pick an archiver that writes real zip entries with forward slashes -------
ZIP_TOOL=""
for candidate in "/c/Windows/System32/tar.exe" "$(command -v bsdtar || true)" "$(command -v tar || true)"; do
	[ -n "$candidate" ] && [ -x "$candidate" ] || continue
	if "$candidate" --version 2>&1 | grep -qi 'bsdtar\|libarchive'; then
		ZIP_TOOL="bsdtar:$candidate"
		break
	fi
done
if [ -z "$ZIP_TOOL" ] && command -v zip >/dev/null 2>&1; then
	ZIP_TOOL="zip:$(command -v zip)"
fi
[ -n "$ZIP_TOOL" ] || die "no zip-capable archiver found (need bsdtar or zip; GNU tar cannot write zip)"

TOOL_KIND="${ZIP_TOOL%%:*}"
TOOL_BIN="${ZIP_TOOL#*:}"
say "Archiver : $TOOL_KIND ($TOOL_BIN)"

VERSION="$(grep -oE "define\( 'BLUEWORX_CLIENT_WSO_VERSION', '[^']+'" "$ROOT/$SLUG.php" | grep -oE "[0-9]+\.[0-9]+\.[0-9]+")"
[ -n "$VERSION" ] || die "could not read the plugin version from $SLUG.php"
say "Version  : $VERSION"

# The version lives in the FILENAME only. The folder inside the archive stays
# "$SLUG/" — WordPress identifies a plugin by that folder, so putting the
# version there would make every release look like a different plugin.
ZIP="$OUT_DIR/$SLUG-$VERSION.zip"

# --- stage -------------------------------------------------------------------
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/$SLUG"
for item in "${INCLUDE[@]}"; do
	[ -e "$ROOT/$item" ] || die "allowlisted path is missing from the repo: $item"
	cp -R "$ROOT/$item" "$STAGE/$SLUG/"
done

# --- build -------------------------------------------------------------------
mkdir -p "$OUT_DIR"
# Exactly one zip per plugin is ever present: an older build left beside the new
# one is how the wrong version reaches a live site.
rm -f "$OUT_DIR/$SLUG.zip" "$OUT_DIR"/"$SLUG"-*.zip
case "$TOOL_KIND" in
	bsdtar) ( cd "$STAGE" && "$TOOL_BIN" -a -c -f "$ZIP" "$SLUG" ) ;;
	zip)    ( cd "$STAGE" && "$TOOL_BIN" -q -r -X "$ZIP" "$SLUG" ) ;;
esac
[ -f "$ZIP" ] || die "no zip was produced at $ZIP"

# --- verify the artifact, not the intent -------------------------------------
if command -v unzip >/dev/null 2>&1; then
	ENTRIES="$(unzip -Z1 "$ZIP")"
elif [ "$TOOL_KIND" = "bsdtar" ]; then
	ENTRIES="$("$TOOL_BIN" -tf "$ZIP")"
else
	die "need unzip (or bsdtar) to list the zip — refusing to ship an unverified artifact"
fi

fail=0
check() { # check <description> <offending-entries>
	if [ -n "$2" ]; then
		printf 'FAIL: %s\n%s\n' "$1" "$(printf '%s\n' "$2" | sed 's/^/    /')" >&2
		fail=1
	else
		say "  ok: $1"
	fi
}

say "Verifying $ZIP"

check "every entry uses forward slashes" "$(printf '%s\n' "$ENTRIES" | grep -F '\' || true)"
check "every entry is nested under $SLUG/" "$(printf '%s\n' "$ENTRIES" | grep -vE "^$SLUG/" || true)"

# The vendored update checker keeps its own library files in a vendor/ folder, so
# that one folder is skipped for this scan only. Anything else nested in the
# checker (tests, .github, node_modules...) still fails, and so does a Composer
# vendor/ at the top of the plugin.
SEGMENT_ENTRIES="$(printf '%s\n' "$ENTRIES" | grep -v "^$SLUG/plugin-update-checker/vendor/" || true)"
offenders=""
for seg in "${FORBIDDEN_SEGMENTS[@]}"; do
	hit="$(printf '%s\n' "$SEGMENT_ENTRIES" | grep -E "(^|/)$(printf '%s' "$seg" | sed 's/\./\\./g')(/|$)" || true)"
	[ -n "$hit" ] && offenders="$offenders$hit"$'\n'
done
check "no development directories ship" "$(printf '%s' "$offenders" | sed '/^$/d')"

offenders=""
for pat in "${FORBIDDEN_FILES[@]}"; do
	hit="$(printf '%s\n' "$ENTRIES" | grep -E "(^|/)${pat//\*/[^/]*}$" || true)"
	[ -n "$hit" ] && offenders="$offenders$hit"$'\n'
done
check "no development files ship" "$(printf '%s' "$offenders" | sed '/^$/d')"

check "the main plugin file sits directly inside $SLUG/" \
	"$(printf '%s\n' "$ENTRIES" | grep -qxF "$SLUG/$SLUG.php" && true || echo "missing $SLUG/$SLUG.php")"

[ "$fail" -eq 0 ] || die "the zip is not shippable — see the failures above"

say ""
say "Built $ZIP ($SLUG $VERSION, $(printf '%s\n' "$ENTRIES" | grep -c . ) entries)"
