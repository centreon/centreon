#!/usr/bin/env bash
set -euo pipefail

# Inputs
# BASE_SHA is latest stable release bundle tag commit sha
# HEAD_SHA is release or hotfix branch head sha
# COMPONENTS_FILE is release-components.json read at HEAD_SHA
BASE_SHA="$1"
HEAD_SHA="$2"
COMPONENTS_FILE="$3"

echo "[DEBUG] Using BASE_SHA $BASE_SHA and HEAD_SHA $HEAD_SHA for diff..."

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

# Prepare list of changed-components
mkdir -p artifacts
touch artifacts/changed-components.txt

# Map git diff output of BASE_SHA <> HEAD_SHA to array
# --no-renames: a moved file counts for the component it leaves and for the one it enters
mapfile -t CHANGED_FILES < <(
  git -c core.quotePath=off diff --name-only --no-renames "$BASE_SHA" "$HEAD_SHA"
)

# Declare COMPONENT_CHANGED array
declare -A COMPONENTS_CHANGED

# Changed files matching no path of the mapping, or only excluded ones: nothing is built for them
UNMAPPED_FILES=()

# Flag component as changed if one of its paths has changed
for file in "${CHANGED_FILES[@]}"; do
  echo "Checking changes for file $file ..."
  mapped=false
  for component in "${!COMPONENT_PATHS[@]}"; do
    excluded=false
    read -r -a excludes <<< "${COMPONENT_EXCLUDES[$component]}"
    for pattern in "${excludes[@]}"; do
      # shellcheck disable=SC2053 # $pattern is a glob
      if [[ "$file" == $pattern || "$file" == $pattern/* ]]; then
        excluded=true
        break
      fi
    done
    [[ "$excluded" == "true" ]] && continue
    for path in ${COMPONENT_PATHS[$component]}; do
      #echo "Checking change(s) for file $file of component $component in path $path ..."
      if [[ "$file" == "$path" || "$file" == "$path/"* ]]; then
        echo "Component $component has changes in file $file at component path $path"
        echo "Marked $component as changed."
        COMPONENTS_CHANGED[$component]=1
        mapped=true
      fi
    done
  done
  [[ "$mapped" == "true" ]] || UNMAPPED_FILES+=("$file")
done

# Generate finale list of changed components
for component in "${!COMPONENTS_CHANGED[@]}"; do
  echo "$component" >> artifacts/changed-components.txt
done

# Sort by name for easier usage
sort -u artifacts/changed-components.txt -o artifacts/changed-components.txt

# List of the unmapped files, sorted, the ones under .github/ (rarely package content) last
printf '%s\n' "${UNMAPPED_FILES[@]}" | sort -u | sed '/^$/d' > artifacts/unmapped-files.tmp
{ grep -v '^\.github/' artifacts/unmapped-files.tmp || true; grep '^\.github/' artifacts/unmapped-files.tmp || true; } \
  > artifacts/unmapped-files.txt
rm -f artifacts/unmapped-files.tmp

# Output
echo -e "Detected changes on components: \r\n$(cat artifacts/changed-components.txt)"
echo "Changed files matching no path of the mapping: $(grep -c . artifacts/unmapped-files.txt || true)"
