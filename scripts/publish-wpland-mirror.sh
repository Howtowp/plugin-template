#!/usr/bin/env bash
# Push the wpland brand build to its mirror and publish a GitHub Release.
#
# Called by .github/workflows/release.yml after the Howtowp release job, on an
# annotated v* tag. PHP 8.1 runs scripts/build-brand.php. Git then pushes that
# tree to the mirror repo's main and tags the same version.
#
# Auth: secret WPLAND_PUSH_TOKEN (fine-grained PAT or GitHub App token with
# contents:write on the mirror org). If the secret is missing, this script
# warns and exits 0. It never pushes to the source repository, and the mirror
# tree does not contain a workflow that pushes back.
#
#   WPLAND_PUSH_TOKEN=... bash scripts/publish-wpland-mirror.sh
#
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

if [ -z "${WPLAND_PUSH_TOKEN:-}" ]; then
	echo "::warning::WPLAND_PUSH_TOKEN is not set. Skipping the wpland brand mirror. The Howtowp release is unchanged."
	exit 0
fi

TAG="${TAG:-${GITHUB_REF_NAME:-}}"
if ! printf '%s' "$TAG" | grep -Eq '^v[0-9]+\.[0-9]+\.[0-9]+([-.+][0-9A-Za-z.]+)?$'; then
	echo "::error::Refusing to publish. Tag must look like v1.2.3 (got '${TAG}')."
	exit 1
fi

git fetch origin "refs/tags/${TAG}:refs/tags/${TAG}"
kind="$(git cat-file -t "refs/tags/${TAG}")"
if [ "$kind" != "tag" ]; then
	echo "::warning::${TAG} is not an annotated tag. Skipping the wpland mirror."
	exit 0
fi

if ! command -v php >/dev/null 2>&1; then
	echo "::error::php is required to build the wpland brand."
	exit 1
fi
if ! command -v rsync >/dev/null 2>&1; then
	echo "::error::rsync is required to publish the mirror tree."
	exit 1
fi
if ! command -v gh >/dev/null 2>&1; then
	echo "::error::gh is required to create the mirror GitHub Release."
	exit 1
fi

meta="$(php "$ROOT/scripts/build-brand.php" --brand=wpland)"
read_field() {
	printf '%s\n' "$meta" | php -r '$data = json_decode(stream_get_contents(STDIN), true); $key = $argv[1]; if (!is_array($data) || !isset($data[$key]) || !is_string($data[$key])) { fwrite(STDERR, "brand build is missing {$key}\n"); exit(1); } echo $data[$key];' "$1"
}
tree="$(read_field tree)"
zip="$(read_field zip)"
mirror="$(read_field mirror)"
if [ -z "$mirror" ]; then
	echo "::error::brands/wpland.json has no mirror.repo."
	exit 1
fi

source_repo="${GITHUB_REPOSITORY:-}"
if [ -z "$source_repo" ]; then
	origin_url="$(git remote get-url origin)"
	source_repo="$(printf '%s' "$origin_url" | sed -E 's#^git@github.com:##; s#^https://github.com/##; s#\.git$##')"
fi
source_lc="$(printf '%s' "$source_repo" | tr '[:upper:]' '[:lower:]')"
mirror_lc="$(printf '%s' "$mirror" | tr '[:upper:]' '[:lower:]')"
if [ "$source_lc" = "$mirror_lc" ]; then
	echo "::error::Refusing to push. Mirror ${mirror} is the source repository."
	exit 1
fi
source_owner="$(printf '%s' "$source_lc" | cut -d/ -f1)"
mirror_owner="$(printf '%s' "$mirror_lc" | cut -d/ -f1)"
if [ "$source_owner" = "$mirror_owner" ]; then
	echo "::error::Refusing to push. Mirror org ${mirror_owner} is the source org. Use a different GitHub org."
	exit 1
fi

work="$(mktemp -d)"
askpass="$(mktemp)"
notes="$(mktemp)"
cleanup() {
	rm -rf "$work"
	rm -f "$askpass" "$notes"
}
trap cleanup EXIT

cat > "$askpass" <<'EOF'
#!/bin/sh
case "$1" in
	*Username*) printf '%s\n' "x-access-token" ;;
	*) printf '%s\n' "$WPLAND_PUSH_TOKEN" ;;
esac
EOF
chmod 700 "$askpass"
export GIT_ASKPASS="$askpass"
export GIT_TERMINAL_PROMPT=0

mirror_git() {
	git -c credential.helper= -c "core.askPass=${askpass}" "$@"
}

remote="https://github.com/${mirror}.git"
if ! mirror_git ls-remote "$remote" >/dev/null; then
	echo "::error::Cannot read ${mirror}. Create the empty repository and grant WPLAND_PUSH_TOKEN contents:write on it."
	exit 1
fi

clone="${work}/mirror"
if mirror_git ls-remote --heads "$remote" main | grep -q .; then
	mirror_git clone --depth 1 --branch main "$remote" "$clone"
else
	mirror_git init -b main "$clone"
	git -C "$clone" remote add origin "$remote"
fi

rsync -a --delete --exclude '.git/' "$tree/" "$clone/"
if [ -e "$clone/.github" ]; then
	rm -rf "$clone/.github"
	echo "::warning::Removed .github from the mirror tree so this repository cannot push back."
fi

git -C "$clone" config user.name 'wpland-mirror'
git -C "$clone" config user.email 'wpland-mirror@users.noreply.github.com'
git -C "$clone" add -A

tag_exists=0
if mirror_git ls-remote --exit-code --tags "$remote" "refs/tags/${TAG}" >/dev/null 2>&1; then
	tag_exists=1
fi

if ! git -C "$clone" diff --cached --quiet; then
	if [ "$tag_exists" -eq 1 ]; then
		echo "::error::Tag ${TAG} already exists on ${mirror} and the tree differs. The tag will not be moved."
		exit 1
	fi
	git -C "$clone" commit \
		-m "Release ${TAG} (wpland brand)" \
		-m "Built from ${source_repo}. Do not push this mirror back upstream."
	mirror_git -C "$clone" push origin HEAD:main
fi

if [ "$tag_exists" -eq 0 ]; then
	git -C "$clone" tag -a "$TAG" -m "$TAG"
	mirror_git -C "$clone" push origin "refs/tags/${TAG}"
else
	echo "Tag ${TAG} already exists on ${mirror}. Leaving the tag in place."
fi

cat > "$notes" <<EOF
Wpland brand of ${TAG}.

Source of truth: https://github.com/${source_repo}
This mirror does not push changes back.
EOF

export GH_TOKEN="$WPLAND_PUSH_TOKEN"
unset GITHUB_TOKEN || true
if gh release view "$TAG" --repo "$mirror" >/dev/null 2>&1; then
	gh release upload "$TAG" "$zip" --repo "$mirror" --clobber
else
	gh release create "$TAG" "$zip" \
		--repo "$mirror" \
		--title "$TAG" \
		--notes-file "$notes" \
		--target main
fi

echo "Published ${TAG} to ${mirror}."
