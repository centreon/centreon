#!/usr/bin/env bash
# Package the pre-release (Harbor images) and, on testing branches, the release candidate.
# Stable: the release candidate only (helm-chart-stable-candidate.sh).
# The chart major and appVersion come from .version (MAJOR). Env: CHART_DIR, STABILITY, REF_NAME, RUN_NUMBER, HARBOR_REGISTRY, OUT_DIR.
set -euo pipefail

output="${GITHUB_OUTPUT:-/dev/stdout}"
chart=$(basename "$CHART_DIR")
version=$(bash .github/scripts/helm-chart-version.sh)
MAJOR=$(. ./.version && echo "$MAJOR")

if [[ "$STABILITY" == stable ]]; then
  helm package "$CHART_DIR" --version "$version" --app-version "$MAJOR" --destination "$OUT_DIR"
  echo "candidate=$version" >> "$output"
  exit 0
fi

case "$STABILITY" in
  unstable)
    # Harbor tags: "develop" once validated on develop, MAJOR on dev-XX.XX.x.
    if [[ "$REF_NAME" == develop ]]; then image_tag=develop; else image_tag="$MAJOR"; fi
    prerelease="$version-$(tr -c 'a-z0-9\n' '-' <<< "$REF_NAME").$RUN_NUMBER"
    ;;
  testing)
    # Line tag (MON-219723): latest validated image of each component, whichever bundle built it.
    if [[ "$REF_NAME" =~ ^testing-(cloud|onprem)-(release|hotfix)-[0-9]{8}-([0-9]{2}\.[0-9]{2})-[1-9][0-9]*$ ]]; then
      image_tag="${BASH_REMATCH[2]}-${BASH_REMATCH[3]}-next"
    elif [[ "$REF_NAME" =~ ^(release|hotfix)-[0-9]{2}\.[0-9]{2}-next$ ]]; then
      image_tag="$REF_NAME"
    else
      echo "::error::No line tag for the testing ref '$REF_NAME'."
      exit 1
    fi
    prerelease="$version-rc.$RUN_NUMBER"
    ;;
  *)
    echo "::error::No pre-release for stability '$STABILITY'."
    exit 1
    ;;
esac

src="$(mktemp -d)/$chart"
cp -r "$CHART_DIR" "$src"
sed -i -E "s#(repository: *)ghcr\.io/centreon/(centreon-[a-z0-9-]+)#\1$HARBOR_REGISTRY/\2-trixie#" "$src/values.yaml"
# Pre-release tags float: pull them again at every pod start.
sed -i -E "\%repository: *${HARBOR_REGISTRY//./\\.}/%,/pullPolicy:/ s#(pullPolicy: *)IfNotPresent#\1Always#" "$src/values.yaml"
grep -E '^\s*(repository|pullPolicy):' "$src/values.yaml"
helm package "$src" --version "$prerelease" --app-version "$image_tag" --destination "$OUT_DIR"
echo "prerelease=$prerelease" >> "$output"
echo "image_tag=$image_tag" >> "$output"

if [[ "$STABILITY" == testing ]]; then
  helm package "$CHART_DIR" --version "$version" --app-version "$MAJOR" --destination "$OUT_DIR"
  echo "candidate=$version" >> "$output"
fi
