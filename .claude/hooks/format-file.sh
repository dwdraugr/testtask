#!/usr/bin/env bash
#
# PostToolUse formatter. Reads the hook payload on stdin, formats the file that
# was just written, and stays silent. Formatting is not a conversation — the
# opinionated checks live in .githooks/pre-commit instead.

set -uo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"

FILE="$(jq -r '.tool_response.filePath // .tool_input.file_path // empty')"

[ -z "$FILE" ] && exit 0
[ -f "$FILE" ] || exit 0

case "$FILE" in
    "$REPO_ROOT"/backend/*.php)
        FIXER="$REPO_ROOT/backend/vendor/bin/php-cs-fixer"
        [ -x "$FIXER" ] || exit 0
        PHP_CS_FIXER_IGNORE_ENV=1 "$FIXER" fix "$FILE" \
            --config="$REPO_ROOT/backend/.php-cs-fixer.dist.php" \
            --quiet --using-cache=no >/dev/null 2>&1
        ;;

    "$REPO_ROOT"/frontend/*.ts | "$REPO_ROOT"/frontend/*.tsx | \
    "$REPO_ROOT"/frontend/*.mts | "$REPO_ROOT"/frontend/*.css | \
    "$REPO_ROOT"/frontend/*.json | "$REPO_ROOT"/frontend/*.mjs)
        [ -d "$REPO_ROOT/frontend/node_modules" ] || exit 0
        (
            cd "$REPO_ROOT/frontend" || exit 0
            ./node_modules/.bin/prettier --write --log-level=silent "$FILE" >/dev/null 2>&1
            ./node_modules/.bin/eslint --fix --no-warn-ignored "$FILE" >/dev/null 2>&1
        )
        ;;
esac

exit 0
