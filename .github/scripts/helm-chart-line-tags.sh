#!/usr/bin/env bash
# Testing pre-release: warn when a Harbor image of the chart has no line tag yet. A hotfix line gets
# a missing one from the release line of its major (the image last released). Never fails the job.
# Env: CHART_DIR (ci/ values), CHART_REF (pre-release chart), HARBOR_REGISTRY.
set -euo pipefail

shopt -s nullglob
rendered=""
for values in "$CHART_DIR"/ci/*-values.yaml; do
  rendered+="$(helm template ci "$CHART_REF" -f "$values" --kube-version 1.29.0)"$'\n'
done
images=$(awk '$1 == "image:" || $2 == "image:" { print $NF }' <<< "$rendered" | tr -d "\"'" | grep -F "$HARBOR_REGISTRY/" | sort -u || true)

while read -r image; do
  [[ -n "$image" ]] || continue
  if digest=$(crane digest "$image" 2>/dev/null); then
    echo "$image -> $digest"
    continue
  fi
  repo=${image%:*}
  tag=${image##*:}
  if [[ "$tag" =~ ^hotfix-(.+)-next$ ]] && crane digest "$repo:release-${BASH_REMATCH[1]}-next" > /dev/null 2>&1 \
     && crane tag "$repo:release-${BASH_REMATCH[1]}-next" "$tag"; then
    echo "$image created from $repo:release-${BASH_REMATCH[1]}-next"
  else
    echo "::warning::$image does not exist yet: the chart can pull it once a bundle of the line has built it."
  fi
done <<< "$images"
