#!/usr/bin/env bash
# Audits composer.lock and package-lock.json and keeps one GitHub issue in step with the result.
# Fails only when an audit could not run, so a red run never means "a new advisory came out".
set -euo pipefail

title='Security advisories'
work=$(mktemp -d)

# audit <name> <jq test for a complete report> <command...>
# Both tools exit non-zero when they find something, so the report itself says whether they ran.
audit() {
  local name=$1 complete=$2
  shift 2
  for attempt in 1 2 3; do
    "$@" > "$work/$name.json" 2> "$work/$name.log" || true
    if jq -e "$complete" "$work/$name.json" > /dev/null 2>&1; then return 0; fi
    sleep $((attempt * ${AUDIT_RETRY_SECONDS:-10}))
  done
  echo "::error::$name audit could not run"
  cat "$work/$name.log" "$work/$name.json"
  return 1
}

audit composer 'has("advisories")' composer audit --locked --abandoned=ignore --format=json
audit npm 'has("vulnerabilities")' npm audit --package-lock-only --json

{
  jq -r '.advisories[]?[]? | "- `\(.packageName)` (\(.severity // "unknown")): [\(.title)](\(.link)), affects `\(.affectedVersions)`"' "$work/composer.json"
  jq -r '.vulnerabilities[].via[]? | objects | select(.severity == "high" or .severity == "critical")
    | "- `\(.name)` (\(.severity)): [\(.title)](\(.url)), affects `\(.range)`"' "$work/npm.json"
} | sort -u > "$work/found.md"

number=$(gh issue list --state open --author 'app/github-actions' --limit 100 --json number,title \
  --jq "map(select(.title == \"$title\")) | .[0].number // empty")

if [ ! -s "$work/found.md" ]; then
  echo 'No advisories.'
  if [ -n "$number" ]; then gh issue close "$number" --comment 'The lock files have no open advisories.'; fi
  exit 0
fi

{
  # shellcheck disable=SC2016 # the backticks are Markdown
  echo 'Found in the lock files on `main`. Composer: every severity. npm: high and critical.'
  echo
  cat "$work/found.md"
} > "$work/body.md"
cat "$work/body.md" >> "${GITHUB_STEP_SUMMARY:-/dev/stdout}"

if [ -z "$number" ]; then
  gh issue create --title "$title" --body-file "$work/body.md"
elif [ "$(gh issue view "$number" --json body --jq .body | tr -d '\r')" != "$(cat "$work/body.md")" ]; then
  # Editing sends no notification; the comment does.
  gh issue edit "$number" --body-file "$work/body.md"
  gh issue comment "$number" --body 'The list of advisories changed.'
fi
