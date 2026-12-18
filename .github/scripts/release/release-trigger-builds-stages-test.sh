#!/usr/bin/env bash
# shellcheck disable=SC2001,SC2013,SC2016,SC2034,SC2086,SC2094 # the checks are strings given to eval
set -uo pipefail

# Tests the staged dispatch of release-trigger-builds.sh (the "stages" of release-components.json) with
# the mapping of this repository, a throwaway git repository and fakes of gh and yq: no network.
# Run: bash .github/scripts/release/release-trigger-builds-stages-test.sh

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SCRIPT="$SCRIPT_DIR/release-trigger-builds.sh"
REAL_MAPPING="$SCRIPT_DIR/release-components.json"

# a GIT_DIR inherited from a hook or a tool would point git at the caller's repository
# shellcheck disable=SC2046
unset $(git rev-parse --local-env-vars)

WORK="$(mktemp -d)"
trap 'rm -rf "$WORK"' EXIT
export GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@example.test GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@example.test
TAG=testing-cloud-release-20290100-29.01-1
BRANCH=release-29.01-next

mkdir -p "$WORK/bin"
# fake yq: the fixture workflows only differ by their "labels" input
cat > "$WORK/bin/yq" <<'EOF'
#!/usr/bin/env bash
file=${*: -1}
if grep -q 'labels:' "$file"; then
  echo '{"on": {"workflow_dispatch": {"inputs": {"labels": {}}}}}'
elif grep -q 'workflow_dispatch' "$file"; then
  echo '{"on": {"workflow_dispatch": {}}}'
else
  echo '{"on": {"push": {}}}'
fi
EOF
# fake gh. State in $FAKE: runs/<wf> = "id status conclusion attempt polls", events (what happened, in
# order), outcome/<wf> = one conclusion per attempt (default success), polls/<wf> = status reads a run
# stays in progress (default 1), and the knobs fail-dispatch/<wf>, fail-list, never-ends/<wf>, fail-rerun/<wf>,
# foreign/<wf> (its run is on another commit), hidden/<wf> (list reads before a new run shows up) and
# vanish/<wf> (the run stops being listed once dispatched).
cat > "$WORK/bin/gh" <<'EOF'
#!/usr/bin/env bash
set -uo pipefail
arg() { local name=$1; shift; while (( $# > 1 )); do [[ "$1" == "$name" ]] && { echo "$2"; return; }; shift; done; }
case "$1 $2" in
  "workflow run")
    wf=$3
    [[ -e "$FAKE/fail-dispatch/$wf" ]] && { echo "HTTP 502" >&2; exit 1; }
    # a run on another commit is not ours: dispatching next to it is not a double start
    if [[ -e "$FAKE/foreign/$wf" ]]; then rm -f "$FAKE/foreign/$wf"; elif [[ -e "$FAKE/runs/$wf" ]]; then echo "DOUBLE $wf" >> "$FAKE/events"; fi
    id=$(( 1000 + $(find "$FAKE/runs" -type f | wc -l) ))
    echo "$id in_progress - 1 $(cat "$FAKE/polls/$wf" 2> /dev/null || echo 1)" > "$FAKE/runs/$wf"
    echo "dispatch $wf ref=$(arg --ref "$@") $(arg -f "$@")" >> "$FAKE/events"
    ;;
  "run list")
    [[ -e "$FAKE/fail-list" ]] && { echo "HTTP 502" >&2; exit 1; }
    wf=$(arg --workflow "$@"); jq_filter=$(arg --jq "$@")
    [[ "$(arg --branch "$@")" == "$TAG" && "$(arg --event "$@")" == "workflow_dispatch" ]] \
      || echo "BADLIST $wf $*" >> "$FAKE/events"
    if [[ -e "$FAKE/vanish/$wf" && -e "$FAKE/seen-once/$wf" && "$(arg --json "$@")" == *status* ]]; then
      echo '[]' | jq -r "$jq_filter"
      exit 0
    fi
    [[ -e "$FAKE/runs/$wf" && "$(arg --json "$@")" == *status* ]] && : > "$FAKE/seen-once/$wf"
    hidden=$(cat "$FAKE/hidden/$wf" 2> /dev/null || echo 0)
    if [[ -e "$FAKE/runs/$wf" && "$(arg --json "$@")" == *status* ]] && (( hidden > 0 )); then
      echo $(( hidden - 1 )) > "$FAKE/hidden/$wf"
      echo '[]' | jq -r "$jq_filter"
      exit 0
    fi
    if [[ ! -e "$FAKE/runs/$wf" ]]; then
      echo '[]' | jq -r "$jq_filter"
      exit 0
    fi
    read -r id status conclusion attempt polls < "$FAKE/runs/$wf"
    # only a status read moves the run forward
    if [[ "$(arg --json "$@")" == *status* && "$status" == "in_progress" && ! -e "$FAKE/never-ends/$wf" ]]; then
      if (( polls <= 0 )); then
        status=completed
        conclusion=$(sed -n "${attempt}p" "$FAKE/outcome/$wf" 2> /dev/null)
        conclusion=${conclusion:-success}
        echo "complete $wf $conclusion attempt=$attempt" >> "$FAKE/events"
      else
        polls=$(( polls - 1 ))
      fi
      echo "$id $status $conclusion $attempt $polls" > "$FAKE/runs/$wf"
    fi
    [[ "$conclusion" == "-" ]] && conclusion=""
    sha=$HEAD_SHA
    [[ -e "$FAKE/foreign/$wf" ]] && sha=0000000000000000000000000000000000000000
    jq -n --argjson id "$id" --arg s "$status" --arg c "$conclusion" --argjson a "$attempt" --arg sha "$sha" \
      '[{databaseId: $id, status: $s, conclusion: $c, attempt: $a, headSha: $sha}]' | jq -r "$jq_filter"
    ;;
  "run rerun")
    for f in "$FAKE"/runs/*; do
      read -r id status conclusion attempt polls < "$f"
      [[ "$id" == "$3" ]] || continue
      wf=$(basename "$f")
      [[ "$status" == "completed" ]] || { echo "run $3 is still running" >&2; exit 1; }
      [[ -e "$FAKE/fail-rerun/$wf" ]] && { echo "HTTP 403" >&2; exit 1; }
      echo "$id in_progress - $(( attempt + 1 )) $(cat "$FAKE/polls/$wf" 2> /dev/null || echo 1)" > "$f"
      echo "rerun $wf attempt=$(( attempt + 1 ))" >> "$FAKE/events"
      exit 0
    done
    exit 1
    ;;
  *) echo "fake gh: unsupported: $*" >&2; exit 1 ;;
esac
EOF
chmod +x "$WORK/bin/yq" "$WORK/bin/gh"

FAILURES=0
CASES=0
ok() { CASES=$(( CASES + 1 )); echo "ok   - $1"; }
ko() { CASES=$(( CASES + 1 )); FAILURES=$(( FAILURES + 1 )); echo "FAIL - $1"; [[ -z "${2:-}" ]] || sed 's/^/       /' <<< "$2"; }
check() { if eval "$2"; then ok "$1"; else ko "$1" "$(tail -n 25 "$FAKE/out" 2> /dev/null; echo "--- events"; cat "$FAKE/events" 2> /dev/null)"; fi; }

# a throwaway repository holding one workflow file per workflow of the mapping; every second one takes labels
REPO=""
HEAD_SHA=""
new_repo() { # mapping file
  REPO="$WORK/repo-$CASES-$RANDOM"
  git init -q "$REPO"
  mkdir -p "$REPO/.github/workflows" "$REPO/.github/scripts/release"
  cp "$1" "$REPO/.github/scripts/release/release-components.json"
  local wf n=0
  while read -r wf; do
    n=$(( n + 1 ))
    if (( n % 2 )); then
      printf 'on:\n  workflow_dispatch:\n    inputs:\n      labels:\n        default: ""\n' > "$REPO/.github/workflows/$wf"
    else
      printf 'on:\n  workflow_dispatch:\n' > "$REPO/.github/workflows/$wf"
    fi
  done < <(jq -r '([.components[].workflow] + [.full_extras[]?.workflow]) | .[]' "$1")
  git -C "$REPO" add -A
  git -C "$REPO" commit -q -m fixture
  HEAD_SHA=$(git -C "$REPO" rev-parse HEAD)
}

new_state() {
  FAKE="$WORK/fake-$CASES-$RANDOM"
  mkdir -p "$FAKE"/{runs,outcome,polls,fail-dispatch,never-ends,fail-rerun,foreign,hidden,vanish,seen-once,runner}
  : > "$FAKE/events"
  export FAKE
}

# usage: run_dispatch <mode> <scope> <content> <mapping> [changed components...]; rc in RC, output in $FAKE/out
RC=0
run_dispatch() {
  local mode=$1 scope=$2 content=$3 mapping=$4
  shift 4
  printf '%s\n' "$@" > "$FAKE/changed"
  [[ $# -gt 0 ]] || : > "$FAKE/changed"
  (
    cd "$REPO" || exit 99
    PATH="$WORK/bin:$PATH" YQ="$WORK/bin/yq" MODE="$mode" RELEASE_SCOPE="$scope" DISPATCH_CONTENT="$content" \
      COMPONENTS_FILE="$mapping" CHANGED_FILE="$FAKE/changed" DRY_RUN="${DRY:-false}" TAG="$TAG" BRANCH="$BRANCH" \
      HEAD_SHA="$HEAD_SHA" GH_TOKEN=x GITHUB_REPOSITORY=centreon/test GITHUB_OUTPUT="$FAKE/output" \
      GITHUB_STEP_SUMMARY="$FAKE/summary" RUNNER_TEMP="$FAKE/runner" RETRY_DELAY=0 STAGE_POLL_SECONDS=0 \
      STAGE_WAIT_MINUTES="${WAIT_MINUTES:-5}" bash "$SCRIPT" dispatch
  ) > "$FAKE/out" 2>&1
  RC=$?
}

# every staged workflow was dispatched only after each selected workflow of the earlier stages succeeded,
# and nothing was dispatched twice. usage: order_respected <mapping>
order_respected() {
  local mapping=$1 line wf stage earlier
  grep -q '^DOUBLE' "$FAKE/events" && { echo "a workflow was dispatched twice" >> "$FAKE/out"; return 1; }
  declare -A stage_of=() done_ok=()
  while read -r stage wf; do stage_of[$wf]=$stage; done < <(jq -r '.stages // [] | to_entries[] | .key as $k | .value[] | "\($k) \(.)"' "$mapping")
  while read -r line; do
    set -- $line
    if [[ "$1" == "complete" && "$3" == "success" ]]; then
      done_ok[$2]=1
    elif [[ "$1" == "dispatch" && -n "${stage_of[$2]:-}" ]]; then
      for earlier in $(grep -o '^dispatch [^ ]*' "$FAKE/events" | cut -d' ' -f2); do
        [[ -n "${stage_of[$earlier]:-}" ]] || continue
        if (( stage_of[$earlier] < stage_of[$2] )) && [[ -z "${done_ok[$earlier]:-}" ]]; then
          # only a problem if that earlier workflow was dispatched before this line
          if (( $(grep -n "^dispatch $earlier " "$FAKE/events" | cut -d: -f1) < $(grep -n "^dispatch $2 " "$FAKE/events" | cut -d: -f1) )); then
            echo "$2 dispatched before $earlier succeeded" >> "$FAKE/out"
            return 1
          fi
        fi
      done
    fi
  done < "$FAKE/events"
}
dispatched() { grep -o '^dispatch [^ ]*' "$FAKE/events" | cut -d' ' -f2 | sort | tr '\n' ' '; }
expected_workflows() { # what the manifest of the last run selected
  jq -r '.[] | select(.action == "dispatch") | .workflow' "$FAKE/runner/release-trigger-builds-manifest.json" | sort | tr '\n' ' '
}

echo "# mapping of this repository: $(jq -c '.stages // "no stages"' "$REAL_MAPPING")"
jq -e '(.stages // []) | length > 0' "$REAL_MAPPING" > /dev/null || { echo "FAIL - this repository's mapping has no stages"; exit 1; }
FIRST_STAGED=$(jq -r '.stages[0][0]' "$REAL_MAPPING")
# the last staged workflow built on cloud (an onprem-only component is never dispatched there)
LAST_STAGED=$(jq -r '[.components[] | select((.scopes // ["cloud"]) | index("cloud") | not) | .workflow] as $onprem
                     | [.stages[][] | select(IN($onprem[]) | not)] | last' "$REAL_MAPPING")
SECOND_STAGE_FIRST=$(jq -r '.stages[1][0]' "$REAL_MAPPING")

# --- every content and scope with the real mapping: the order holds and everything selected is dispatched
for scope in cloud onprem; do
  for content in FULL REGULAR; do
    new_repo "$REAL_MAPPING"; new_state
    run_dispatch testing "$scope" "$content" "$REAL_MAPPING"
    check "$content $scope: succeeds, order respected, every selected workflow dispatched once" \
      '[[ $RC == 0 ]] && order_respected "$REAL_MAPPING" && [[ "$(dispatched)" == "$(expected_workflows)" ]]'
  done
  # CHANGED_ONLY: each component alone, then all of them
  mapfile -t components < <(jq -r '.components | keys[]' "$REAL_MAPPING")
  for c in "${components[@]}"; do
    new_repo "$REAL_MAPPING"; new_state
    run_dispatch testing "$scope" CHANGED_ONLY "$REAL_MAPPING" "$c"
    check "CHANGED_ONLY $scope, only $c changed: no wait on what is not built" \
      '[[ $RC == 0 ]] && order_respected "$REAL_MAPPING" && [[ "$(dispatched)" == "$(expected_workflows)" ]] && (( $(grep -c "^dispatch" "$FAKE/events") <= 1 ))'
  done
  new_repo "$REAL_MAPPING"; new_state
  run_dispatch testing "$scope" CHANGED_ONLY "$REAL_MAPPING" "${components[@]}"
  check "CHANGED_ONLY $scope, every component changed: order respected" \
    '[[ $RC == 0 ]] && order_respected "$REAL_MAPPING" && [[ "$(dispatched)" == "$(expected_workflows)" ]]'
done

# --- nothing changed
new_repo "$REAL_MAPPING"; new_state
run_dispatch testing cloud CHANGED_ONLY "$REAL_MAPPING"
check "CHANGED_ONLY with no change: nothing dispatched, success" '[[ $RC == 0 ]] && [[ -z "$(dispatched)" ]]'

# --- slow runs: a stage waits as long as it takes
new_repo "$REAL_MAPPING"; new_state
echo 7 > "$FAKE/polls/$FIRST_STAGED"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "a slow first stage is waited for" '[[ $RC == 0 ]] && order_respected "$REAL_MAPPING"'

# --- flaky run: failed jobs re-run, the sequence goes on
new_repo "$REAL_MAPPING"; new_state
printf 'failure\nfailure\nsuccess\n' > "$FAKE/outcome/$FIRST_STAGED"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "a run failing twice is re-run twice, then the next stages start" \
  '[[ $RC == 0 ]] && order_respected "$REAL_MAPPING" && (( $(grep -c "^rerun $FIRST_STAGED " "$FAKE/events") == 2 )) && grep -q "^dispatch $LAST_STAGED " "$FAKE/events"'

# --- real failure: 4 attempts, then stop; later stages never start
new_repo "$REAL_MAPPING"; new_state
printf 'failure\nfailure\nfailure\nfailure\nfailure\n' > "$FAKE/outcome/$FIRST_STAGED"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "a run failing 4 times stops the sequence: 3 re-runs, later stages not dispatched" \
  '[[ $RC != 0 ]] && (( $(grep -c "^rerun $FIRST_STAGED " "$FAKE/events") == 3 )) && ! grep -q "^dispatch $SECOND_STAGE_FIRST " "$FAKE/events" && grep -q "after 4 attempts" "$FAKE/out"'
# resume without any fix: stops again, no new re-run, nothing dispatched twice
before=$(wc -l < "$FAKE/events")
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "job 2 re-run while the run is still failed: stops again, starts nothing" \
  '[[ $RC != 0 ]] && (( $(wc -l < "$FAKE/events") == before ))'
# the release manager re-runs the component by hand and it succeeds: job 2 re-run goes on
read -r id _ < "$FAKE/runs/$FIRST_STAGED"
echo "$id completed success 5 0" > "$FAKE/runs/$FIRST_STAGED"
echo "complete $FIRST_STAGED success attempt=5" >> "$FAKE/events"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "job 2 re-run after the failed run was fixed: goes on from that stage, nothing dispatched twice" \
  '[[ $RC == 0 ]] && order_respected "$REAL_MAPPING" && grep -q "^dispatch $LAST_STAGED " "$FAKE/events" && [[ "$(dispatched)" == "$(expected_workflows)" ]]'

# --- cancelled run: never re-run automatically
new_repo "$REAL_MAPPING"; new_state
echo cancelled > "$FAKE/outcome/$FIRST_STAGED"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "a cancelled run stops the sequence and is not re-run" \
  '[[ $RC != 0 ]] && ! grep -q "^rerun" "$FAKE/events" && ! grep -q "^dispatch $SECOND_STAGE_FIRST " "$FAKE/events" && grep -q "cancelled" "$FAKE/out"'

# --- failure in a later stage: the stages before are done, the ones after never start
new_repo "$REAL_MAPPING"; new_state
printf 'failure\nfailure\nfailure\nfailure\n' > "$FAKE/outcome/$SECOND_STAGE_FIRST"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "a failure in stage 2 stops there" \
  '[[ $RC != 0 ]] && grep -q "^complete $FIRST_STAGED success" "$FAKE/events" && grep -q "Stage 2 did not succeed" "$FAKE/out" && ! grep -q "^Stage 3:" "$FAKE/out"'

# --- job 2 re-run while runs are in progress: waited for, not dispatched again
new_repo "$REAL_MAPPING"; new_state
echo "1000 in_progress - 1 3" > "$FAKE/runs/$FIRST_STAGED"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "a run already in progress is waited for, not dispatched again" \
  '[[ $RC == 0 ]] && ! grep -q "^dispatch $FIRST_STAGED " "$FAKE/events" && order_respected "$REAL_MAPPING" && grep -q "^dispatch $LAST_STAGED " "$FAKE/events"'

# --- everything already succeeded: nothing to do
run_dispatch testing cloud FULL "$REAL_MAPPING"
before=$(grep -c '^dispatch' "$FAKE/events")
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "job 2 re-run once everything succeeded: dispatches nothing" '[[ $RC == 0 ]] && (( $(grep -c "^dispatch" "$FAKE/events") == before ))'

# --- dispatch refused
new_repo "$REAL_MAPPING"; new_state
: > "$FAKE/fail-dispatch/$FIRST_STAGED"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "a refused dispatch stops the sequence before the next stage" \
  '[[ $RC != 0 ]] && ! grep -q "^dispatch $SECOND_STAGE_FIRST " "$FAKE/events" && grep -q "Dispatch failed for: $FIRST_STAGED" "$FAKE/out"'

# --- every run list asks for the workflow_dispatch runs of the tag
new_repo "$REAL_MAPPING"; new_state
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "runs are always listed on the tag, workflow_dispatch only" '[[ $RC == 0 ]] && ! grep -q "^BADLIST" "$FAKE/events"'
check "the progress lines show the status and the conclusion of each run" \
  'grep -q "stage 1: $FIRST_STAGED completed success (attempt 1)" "$FAKE/out"'

# --- a run of the same workflow on another commit (same-named branch): not ours
new_repo "$REAL_MAPPING"; new_state
echo "1000 completed failure 1 0" > "$FAKE/runs/$FIRST_STAGED"
: > "$FAKE/foreign/$FIRST_STAGED"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "a run on another commit is neither re-run nor taken as the stage's run: the workflow is dispatched on the tag" \
  '[[ $RC == 0 ]] && ! grep -q "^rerun" "$FAKE/events" && ! grep -q "^DOUBLE" "$FAKE/events" && grep -q "^dispatch $FIRST_STAGED " "$FAKE/events" && order_respected "$REAL_MAPPING"'

# --- the run stops being listed during the wait
new_repo "$REAL_MAPPING"; new_state
: > "$FAKE/vanish/$FIRST_STAGED"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "a run that stops being listed fails the stage after a few polls, later stages not dispatched" \
  '[[ $RC != 0 ]] && ! grep -q "^dispatch $SECOND_STAGE_FIRST " "$FAKE/events" && grep -q "could not be read 5 times in a row" "$FAKE/out"'

# --- the run shows up late after the dispatch
new_repo "$REAL_MAPPING"; new_state
echo 6 > "$FAKE/hidden/$FIRST_STAGED"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "a run listed late after its dispatch is waited for, not dispatched twice" \
  '[[ $RC == 0 ]] && order_respected "$REAL_MAPPING" && [[ "$(dispatched)" == "$(expected_workflows)" ]]'

# --- re-run refused by GitHub
new_repo "$REAL_MAPPING"; new_state
echo failure > "$FAKE/outcome/$FIRST_STAGED"
: > "$FAKE/fail-rerun/$FIRST_STAGED"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "a refused re-run stops the sequence" \
  '[[ $RC != 0 ]] && grep -q "re-run refused" "$FAKE/out" && ! grep -q "^dispatch $SECOND_STAGE_FIRST " "$FAKE/events"'

# --- extras marked regular: built in REGULAR too, in testing-tag mode only
mapfile -t regular_extras < <(jq -r '.full_extras[]? | select(.regular == true) | .workflow' "$REAL_MAPPING")
for wf in "${regular_extras[@]}"; do
  new_repo "$REAL_MAPPING"; new_state
  run_dispatch testing cloud REGULAR "$REAL_MAPPING"
  check "REGULAR dispatches the regular extra $wf" '[[ $RC == 0 ]] && grep -q "^dispatch $wf " "$FAKE/events"'
  new_repo "$REAL_MAPPING"; new_state
  run_dispatch testing cloud CHANGED_ONLY "$REAL_MAPPING" "$(jq -r ".components | keys[0]" "$REAL_MAPPING")"
  check "CHANGED_ONLY does not dispatch the regular extra $wf" '[[ $RC == 0 ]] && ! grep -q "^dispatch $wf " "$FAKE/events"'
done

# --- runs unreadable: never dispatch blind
new_repo "$REAL_MAPPING"; new_state
: > "$FAKE/fail-list"
run_dispatch testing cloud FULL "$REAL_MAPPING"
check "runs cannot be listed: nothing dispatched" '[[ $RC != 0 ]] && [[ -z "$(dispatched)" ]]'

# --- a run that never ends: the wait is bounded and says how to go on
new_repo "$REAL_MAPPING"; new_state
: > "$FAKE/never-ends/$FIRST_STAGED"
WAIT_MINUTES=0 run_dispatch testing cloud FULL "$REAL_MAPPING"
check "a run that never ends: the job stops with the way to keep waiting" \
  '[[ $RC != 0 ]] && grep -q "keep waiting" "$FAKE/out" && ! grep -q "^dispatch $SECOND_STAGE_FIRST " "$FAKE/events"'

# --- dry run: the plan and the order, nothing started
new_repo "$REAL_MAPPING"; new_state
DRY=true run_dispatch testing cloud FULL "$REAL_MAPPING"
check "dry run: prints each stage, dispatches nothing" \
  '[[ $RC == 0 ]] && [[ ! -s "$FAKE/events" ]] && (( $(grep -c "^\[dry-run\] stage " "$FAKE/out") == $(jq ".stages | length" "$REAL_MAPPING") ))'

# --- labels: sent to the workflows that declare the input, in a stage or not
new_repo "$REAL_MAPPING"; new_state
run_dispatch testing cloud FULL "$REAL_MAPPING"
with_labels=$(cd "$REPO/.github/workflows" && grep -l 'labels:' -- *.yml | sort | tr '\n' ' ')
check "labels=system,database goes to the workflows that take it, and only to them" \
  '[[ "$(grep "^dispatch .* labels=system,database" "$FAKE/events" | cut -d" " -f2 | sort | tr "\n" " ")" == "$(comm -12 <(tr " " "\n" <<< "$with_labels" | sed "/^$/d") <(dispatched | tr " " "\n" | sed "/^$/d") | tr "\n" " ")" ]]'

# --- legacy mode: one loop on the branch, no waiting, as before
jq '.testing_tag_builds = false' "$REAL_MAPPING" > "$WORK/legacy.json"
new_repo "$WORK/legacy.json"; new_state
: > "$FAKE/never-ends/$FIRST_STAGED"
run_dispatch legacy "" FULL "$WORK/legacy.json"
check "legacy mode: everything dispatched on the branch without waiting" \
  '[[ $RC == 0 ]] && ! grep -q "^complete" "$FAKE/events" && ! grep -q "ref=$TAG" "$FAKE/events" && grep -q "^dispatch $LAST_STAGED ref=$BRANCH" "$FAKE/events"'

# --- mapping without stages: as before, no waiting
jq 'del(.stages)' "$REAL_MAPPING" > "$WORK/nostages.json"
new_repo "$WORK/nostages.json"; new_state
: > "$FAKE/never-ends/$FIRST_STAGED"
run_dispatch testing cloud FULL "$WORK/nostages.json"
check "mapping without stages: everything dispatched on the tag without waiting" \
  '[[ $RC == 0 ]] && ! grep -q "^complete" "$FAKE/events" && grep -q "^dispatch $LAST_STAGED ref=$TAG" "$FAKE/events"'

# --- a workflow in no stage is dispatched first and never waited for
UNSTAGED=$(jq -r '([.components[].workflow] + [.full_extras[]?.workflow]) - [.stages[][]] | .[0] // empty' "$REAL_MAPPING")
if [[ -n "$UNSTAGED" ]]; then
  new_repo "$REAL_MAPPING"; new_state
  : > "$FAKE/never-ends/$UNSTAGED"
  run_dispatch testing cloud FULL "$REAL_MAPPING"
  check "$UNSTAGED is in no stage: dispatched first, the sequence does not wait for it" \
    '[[ $RC == 0 ]] && [[ "$(head -n 1 "$FAKE/events" | cut -d" " -f2)" == "$UNSTAGED" ]] && grep -q "^dispatch $LAST_STAGED " "$FAKE/events"'
fi

# --- invalid stages are refused when the mapping is read
check_stages() { # description, jq edit
  jq "$2" "$REAL_MAPPING" > "$WORK/bad.json"
  new_repo "$WORK/bad.json"; new_state
  (cd "$REPO" && HEAD_SHA="$HEAD_SHA" RUNNER_TEMP="$FAKE/runner" GITHUB_OUTPUT="$FAKE/output" bash "$SCRIPT" mapping) > "$FAKE/out" 2>&1
  RC=$?
  check "$1" '[[ $RC != 0 ]] && grep -q "not a valid mapping" "$FAKE/out"'
}
check_stages "stages naming an unknown workflow: mapping refused" '.stages += [["nope.yml"]]'
check_stages "a workflow in two stages: mapping refused" '.stages += [[.stages[0][0]]]'
check_stages "an empty stage: mapping refused" '.stages += [[]]'
check_stages "stages that is not a list of lists: mapping refused" '.stages = ["web.yml"]'
new_repo "$REAL_MAPPING"; new_state
(cd "$REPO" && HEAD_SHA="$HEAD_SHA" RUNNER_TEMP="$FAKE/runner" GITHUB_OUTPUT="$FAKE/output" bash "$SCRIPT" mapping) > "$FAKE/out" 2>&1
RC=$?
check "the mapping of this repository is valid" '[[ $RC == 0 ]]'

echo ""
echo "$CASES cases, $FAILURES failed"
(( FAILURES == 0 ))
