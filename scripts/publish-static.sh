#!/usr/bin/env bash
set -euo pipefail

# Run in a GitHub Actions checkout after the frontend has been built.
: "${GITHUB_WORKSPACE:?GITHUB_WORKSPACE must point to the project checkout}"
test -f "$GITHUB_WORKSPACE/dist/index.html"
cd "$GITHUB_WORKSPACE"

publish_dir=$(mktemp -d "${RUNNER_TEMP:-/tmp}/vora-site-build.XXXXXXXX")
remote_refs=$(mktemp "${RUNNER_TEMP:-/tmp}/vora-site-refs.XXXXXXXX")
cleanup() {
  git -C "$GITHUB_WORKSPACE" worktree remove --force "$publish_dir" >/dev/null 2>&1 || true
  rm -f "$remote_refs"
}
trap cleanup EXIT

git ls-remote --heads origin refs/heads/site-build > "$remote_refs"
git worktree add --detach "$publish_dir" HEAD
cd "$publish_dir"
if test -s "$remote_refs"; then
  git fetch --no-tags origin refs/heads/site-build
  git switch -C site-build FETCH_HEAD
else
  git switch --orphan site-build
fi

git rm -r --ignore-unmatch . >/dev/null
cp -a "$GITHUB_WORKSPACE/dist/." .
git add -A
if git diff --cached --quiet; then
  echo 'Built website has not changed.'
  exit 0
fi

git -c user.name='github-actions[bot]' -c user.email='41898282+github-actions[bot]@users.noreply.github.com' commit -m 'Update built website'
git push origin HEAD:refs/heads/site-build
