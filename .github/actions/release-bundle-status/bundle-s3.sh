# Bundle status files in S3, shared by report.sh (component final jobs) and release-trigger-builds.
# Sourced, not executed. Needs: BUCKET, aws cli 2.22.5+ (conditional writes), jq.
# The writer roles must allow PutObject on complete/*.bundle (completion markers, MON-219857).
# Functions check every command: they run inside $(...), where set -e doesn't apply.
# Layout and schemas: delivery-tooling docs/release/testing-bundles.md

BUNDLE_TAG_REGEX='^testing-(cloud|onprem)-(release|hotfix)-([0-9]{8})-([0-9]{2}\.[0-9]{2})-([1-9][0-9]*)$'

# put-object --if-match (ETag conditional writes) needs aws cli 2.22.5 or later
bundle_s3_check_aws() {
  local version
  version=$(aws --version 2>&1 | sed -n 's|^aws-cli/\([0-9.]*\).*|\1|p')
  if [[ "$(printf '%s\n' 2.22.5 "$version" | sort -V | head -n 1)" != "2.22.5" ]]; then
    echo "::error::aws cli ${version:-unknown} does not support conditional writes, 2.22.5 or later is needed"
    return 1
  fi
}

# usage: bundle_s3_put_event <key> <event json file>; written once, an existing event is kept
bundle_s3_put_event() {
  local key=$1 file=$2 err attempt
  err=$(mktemp)
  for attempt in 1 2 3; do
    if aws s3api put-object --bucket "$BUCKET" --key "$key" --body "$file" \
         --content-type application/json --if-none-match '*' > /dev/null 2> "$err"; then
      rm -f "$err"
      return 0
    fi
    if grep -q "(PreconditionFailed)" "$err"; then
      echo "::warning::Event $key already exists, not overwritten"
      rm -f "$err"
      return 0
    fi
    # 409: a concurrent request on the key, nothing was stored; anything else is not retried
    grep -q "(ConditionalRequestConflict)" "$err" || break
    (( attempt < 3 )) && sleep "$attempt"
  done
  cat "$err" >&2
  rm -f "$err"
  echo "::error::Cannot write s3://$BUCKET/$key"
  return 1
}

# usage: bundle_s3_put_marker <global key> <global status file>
# Completion marker of a complete bundle, complete/<digest>.bundle next to its status file: written once
# per package set, the S3 event that starts the cloud AMI build listens to it (MON-219857, delivery-tooling
# docs/release/testing-bundles-ami-trigger.md). Logs to stderr only: callers read the status on stdout.
bundle_s3_put_marker() {
  local key=$1 file=$2 work digest marker attempt
  work=$(mktemp -d)
  # the package set and its bytes must stay those of `ami-bundle.sh resolve` (centreon-cloud-apps): every
  # package of every expected component, all distributions, one sorted line each
  if ! jq -r '[.repos[].expected[]?] as $expected
    | [.components | to_entries[] | select(.key as $c | $expected | index($c)) | .value.packages[]?]
    | map([.repository, .distrib, .name, .version, (.release // ""), (.arch // ""), .sha256] | join(" "))
    | sort | .[]' "$file" > "$work/set.txt"; then
    rm -rf "$work"
    echo "::error::Cannot list the packages of s3://$BUCKET/$key for its completion marker" >&2
    return 1
  fi
  digest=$(sha256sum "$work/set.txt" | cut -d' ' -f1)
  marker="${key%global-build-status.json}complete/$digest.bundle"
  if ! jq --arg digest "$digest" --arg now "$(date -u +%Y-%m-%dT%H:%M:%SZ)" '
      {schema_version: 1, bundle, scope, type, major, release_number, iteration, digest: $digest,
       written_at: $now, first_completed_at: .completed_at,
       repos: ((.repos // {}) | map_values(.commit))}' "$file" > "$work/marker.json"; then
    rm -rf "$work"
    echo "::error::Cannot build the completion marker of s3://$BUCKET/$key" >&2
    return 1
  fi
  for attempt in 1 2 3; do
    if aws s3api put-object --bucket "$BUCKET" --key "$marker" --body "$work/marker.json" \
         --content-type application/json --if-none-match '*' > /dev/null 2> "$work/put.err"; then
      echo "Completion marker written: s3://$BUCKET/$marker" >&2
      rm -rf "$work"
      return 0
    fi
    # 412: this package set already has its marker (a re-run, or a writer that completed it again)
    if grep -q "(PreconditionFailed)" "$work/put.err"; then
      echo "Completion marker already written: s3://$BUCKET/$marker" >&2
      rm -rf "$work"
      return 0
    fi
    # 409: a concurrent request on the key, nothing was stored; anything else is not retried
    grep -q "(ConditionalRequestConflict)" "$work/put.err" || break
    (( attempt < 3 )) && sleep "$attempt"
  done
  cat "$work/put.err" >&2
  rm -rf "$work"
  # the job fails: its re-run writes the global status and this marker again
  echo "::error::Cannot write the completion marker s3://$BUCKET/$marker" >&2
  return 1
}

# a bundle that was complete once is closed: it takes no new repository, whatever its status reads now
# (completed_at is set on the first complete and never cleared; "or .status" for files written before it)
BUNDLE_CLOSED_JQ='(.completed_at != null) or (.status == "complete")'

# usage: bundle_s3_update_global <global key> <bundle tag> <components|repos> <name> <section json file>
# Replaces only .<kind>.<name>, recomputes the status, and writes only if nobody wrote in between
# (If-Match, retried). Prints the bundle status (complete|incomplete) on stdout. A new repository in a
# closed bundle is refused (nothing written).
bundle_s3_update_global() {
  local key=$1 bundle=$2 kind=$3 name=$4 section_file=$5
  local work attempt condition max=${MAX_ATTEMPTS:-8}
  [[ "$bundle" =~ $BUNDLE_TAG_REGEX ]] || { echo "::error::Invalid testing bundle tag '$bundle'" >&2; return 1; }
  local scope=${BASH_REMATCH[1]} type=${BASH_REMATCH[2]} number=${BASH_REMATCH[3]}
  local major=${BASH_REMATCH[4]} iteration=${BASH_REMATCH[5]}
  work=$(mktemp -d)
  for attempt in $(seq 1 "$max"); do
    if aws s3api get-object --bucket "$BUCKET" --key "$key" "$work/global.json" > "$work/head.json" 2> "$work/get.err"; then
      local etag
      etag=$(jq -r '.ETag // empty' "$work/head.json") && [[ -n "$etag" ]] \
        && jq -e 'type == "object"' "$work/global.json" > /dev/null \
        || { rm -rf "$work"; echo "::error::s3://$BUCKET/$key is not a readable status file, not overwritten" >&2; return 1; }
      condition=(--if-match "$etag")
      if [[ "$kind" == "repos" ]] && jq -e --arg n "$name" "($BUNDLE_CLOSED_JQ) and ((.repos // {}) | has(\$n) | not)" \
           "$work/global.json" > /dev/null; then
        rm -rf "$work"
        echo "::error::Bundle $bundle was complete before $name recorded in it: it takes no new repository, $name not added" >&2
        return 1
      fi
    elif grep -q -E "\(NoSuchKey\)|\(404\)" "$work/get.err"; then
      condition=(--if-none-match '*')
      jq -n --arg bundle "$bundle" --arg scope "$scope" --arg type "$type" --arg major "$major" \
        --arg number "$number" --argjson iteration "$iteration" \
        '{schema_version: 1, bundle: $bundle, scope: $scope, type: $type, major: $major,
          release_number: $number, iteration: $iteration, repos: {}, components: {}}' > "$work/global.json" \
        || { rm -rf "$work"; return 1; }
    else
      cat "$work/get.err" >&2
      rm -rf "$work"
      echo "::error::Cannot read s3://$BUCKET/$key" >&2
      return 1
    fi

    # complete once every repository taking part in the bundle (bundle_repos, recorded by each
    # trigger) has reported, and every component they expect reported success; a repository expecting
    # nothing counts as reported, so a bundle with nothing to build is complete after the last record
    jq --arg kind "$kind" --arg name "$name" --slurpfile section "$section_file" \
       --arg now "$(date -u +%Y-%m-%dT%H:%M:%SZ)" '
      (.status == "complete") as $was_complete
      | .[$kind][$name] = $section[0]
      | .updated_at = $now
      | ([.repos[]?.expected[]?] | unique) as $expected
      | ([.repos[]?.bundle_repos[]?] | unique) as $bundle_repos
      | (.repos // {} | keys) as $reported
      | .status = (if ($reported | length) > 0
                     and ($bundle_repos - $reported | length) == 0
                     and ([$expected[] as $c | .components[$c].state] | all(. == "success"))
                   then "complete" else "incomplete" end)
      | if (.status == "complete" or $was_complete) and .completed_at == null then .completed_at = $now else . end
    ' "$work/global.json" > "$work/global.new.json" && jq -e '.status' "$work/global.new.json" > /dev/null \
      || { rm -rf "$work"; echo "::error::Cannot update the $kind.$name section of s3://$BUCKET/$key" >&2; return 1; }

    if aws s3api put-object --bucket "$BUCKET" --key "$key" --body "$work/global.new.json" \
         --content-type application/json "${condition[@]}" > /dev/null 2> "$work/put.err"; then
      local status
      status=$(jq -r .status "$work/global.new.json") || status=unknown
      # every write that stores a complete status writes its marker (once per package set)
      if [[ "$status" == "complete" ]] && ! bundle_s3_put_marker "$key" "$work/global.new.json"; then
        rm -rf "$work"
        return 1
      fi
      echo "$status"
      rm -rf "$work"
      return 0
    fi
    if grep -q -E "\((PreconditionFailed|ConditionalRequestConflict|412|409)\)" "$work/put.err"; then
      echo "Global file changed since it was read (attempt $attempt/$max), retrying" >&2
      sleep $((RANDOM % 4 + attempt))
      continue
    fi
    cat "$work/put.err" >&2
    rm -rf "$work"
    echo "::error::Cannot write s3://$BUCKET/$key" >&2
    return 1
  done
  rm -rf "$work"
  echo "::error::Gave up updating s3://$BUCKET/$key after $max attempts" >&2
  return 1
}

# usage: bundle_s3_get_global <global key> <output file>
# returns 0 when read, 3 when the file doesn't exist, 1 on any other error
bundle_s3_get_global() {
  local key=$1 out=$2 err
  err=$(mktemp)
  if aws s3api get-object --bucket "$BUCKET" --key "$key" "$out" > /dev/null 2> "$err"; then
    rm -f "$err"
    return 0
  fi
  if grep -q -E "\(NoSuchKey\)|\(404\)" "$err"; then
    rm -f "$err"
    return 3
  fi
  cat "$err" >&2
  rm -f "$err"
  return 1
}
