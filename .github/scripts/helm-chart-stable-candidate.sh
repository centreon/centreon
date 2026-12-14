#!/usr/bin/env bash
# Stable release (MON-220014): reuse the candidate tested on the release line, or package it
# from the stable tag when the line had no chart change. Env: CHART_DIR, CHART_REPOSITORY, OUT_DIR.
# Outputs: version, released (already on ghcr.io), digest (only when packaged here, to attest).
set -euo pipefail

output="${GITHUB_OUTPUT:-/dev/stdout}"
chart=$(basename "$CHART_DIR")
version=$(bash .github/scripts/helm-chart-version.sh)
echo "version=$version" >> "$output"

# Transitional until MON-219363 publishes a chart per release: a released version is kept as is.
if released=$(crane digest "ghcr.io/centreon/charts/$chart:$version" 2>/dev/null); then
  echo "::notice::$chart $version is already on ghcr.io ($released), nothing to promote (MON-219363)."
  echo "released=true" >> "$output"
  exit 0
fi

if digest=$(crane digest "$CHART_REPOSITORY/$chart:$version" 2>/dev/null); then
  echo "Candidate from the release line: $CHART_REPOSITORY/$chart:$version -> $digest"
  exit 0
fi

echo "No candidate from the release line, packaging $chart $version from $(git rev-parse --short HEAD)."
STABILITY=stable GITHUB_OUTPUT=/dev/null bash .github/scripts/helm-chart-package.sh
helm push "$OUT_DIR/$chart-$version.tgz" "oci://$CHART_REPOSITORY"
digest=$(crane digest "$CHART_REPOSITORY/$chart:$version")
echo "$CHART_REPOSITORY/$chart:$version -> $digest"
echo "digest=$digest" >> "$output"
