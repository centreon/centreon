#!/usr/bin/env bash
set -euo pipefail

# Inputs
# BASE_SHA is latest stable release bundle tag commit sha
# HEAD_SHA is release or hotfix branch head sha
# COMPONENTS_FILE is release-components.json read at HEAD_SHA
BASE_SHA="$1"
HEAD_SHA="$2"
COMPONENTS_FILE="$3"

echo "[DEBUG] Using BASE_SHA $BASE_SHA and HEAD_SHA $HEAD_SHA to build commit list..."

# Paths to identify changes in components, from the mapping read at the target ref; the extras having
# paths (libs) count too, under the key release-trigger-builds gives them: workflow name without extension
declare -A COMPONENT_PATHS
# "exclude" (optional): paths of a component that never mark it as changed (tests nested in its folders);
# same matching as "paths", and "*" stands for any characters, "/" included
declare -A COMPONENT_EXCLUDES
ENTRIES=$(jq -r '(.components | to_entries[] | "\(.key)\t\(.value.paths | join(" "))\t\(.value.exclude // [] | join(" "))"),
  (.full_extras[]? | select((.paths // []) | length > 0)
   | "\(.workflow | sub("\\.ya?ml$"; ""))\t\(.paths | join(" "))\t\(.exclude // [] | join(" "))")' "$COMPONENTS_FILE")
while IFS=$'\t' read -r component paths excludes; do
  COMPONENT_PATHS[$component]="$paths"
  COMPONENT_EXCLUDES[$component]="$excludes"
done <<< "$ENTRIES"

# Prepare list of commit-list
mkdir -p artifacts/commit-lists

# Generate list of commits for changed components list
while read -r component; do
  echo "Generating commit list for $component"

  paths="${COMPONENT_PATHS[$component]}"

  echo "[DEBUG] Paths to consider for $component are: $paths"

  if [ -z "$paths" ]; then
    echo "No paths defined for $component, skipping"
    continue
  fi

  # The excluded paths of the component, as git pathspecs
  exclude_args=()
  read -r -a excludes <<< "${COMPONENT_EXCLUDES[$component]}"
  for pattern in "${excludes[@]}"; do
    exclude_args+=(":(exclude)$pattern" ":(exclude)$pattern/*")
  done

  # Add commits to component commit list
  echo "Adding commits for $component to file artifacts/commit-lists/${component}.txt"
  git log \
    --pretty=format:'%h %s' \
    "$BASE_SHA..$HEAD_SHA" \
    -- $paths "${exclude_args[@]}" \
    > "artifacts/commit-lists/${component}.txt"

  # DEBUG Checking content
  # echo -e "Commits added for $component are: \r\n"
  # cat "artifacts/commit-lists/${component}.txt"

done < artifacts/changed-components.txt
