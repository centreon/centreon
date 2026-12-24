#!/usr/bin/env bash
# Runs the "Check configuration generation on dataset S" CI step. See centreon/tests/config-generate/README.md, "In CI".
#
# Generates the configuration of the poller of dataset S and writes the time, memory and SQL statements of each
# generation to the job summary. With BASE_REF set (the target branch of a pull request), the code of that branch
# generates it too, on the same runner: the step fails when the generated objects differ, or when this branch sends
# more than 5 % more SQL statements, uses more than 5 % more PHP memory, or is more than 20 % slower.
#
# Environment: BASE_REF (optional), RUNNER_TEMP, GITHUB_WORKSPACE.

# pipefail: a failed git archive must fail the step, not leave tar an empty archive.
set -euo pipefail

# The code a generation loads from paths relative to its own files: TREE_ENTRIES of qualify.php.
tree_entries=(www src config lib GPL_LIB api bootstrap.php container.php composer.json)

# qualify.php resolves its paths from the centreon directory.
cd "$(dirname "$0")/../../../centreon"

# The generation reads the encryption keys of Engine from this fixed path. Test keys, drawn for this run only.
engine_context="${RUNNER_TEMP}/engine-context.json"
printf '{"app_secret":"%s","salt":"%s"}\n' "$(openssl rand -hex 32)" "$(openssl rand -base64 32)" > "${engine_context}"
sudo install -d /etc/centreon-engine
sudo install -m 644 "${engine_context}" /etc/centreon-engine/engine-context.json
sudo install -d -o "${USER}" -g "$(id -gn)" /var/cache/centreon/config /var/lib/centreon
# The VMWare connector file is given to the centreon group, which a Centreon server has but the runner has not. A
# centreon group sharing the runner's own group id lets that chgrp succeed without changing the generated files.
getent group centreon > /dev/null || sudo groupadd --non-unique --gid "$(id -g)" centreon

# Extracts the code of a commit into a new directory, from the repository root: run from a subdirectory, git archive
# keeps only the paths under it.
extract_tree() {
  local commit="$1" target="$2"
  mkdir -p "${target}"
  git -C "${GITHUB_WORKSPACE}" archive "${commit}" "${tree_entries[@]/#/centreon/}" \
    | tar -x --strip-components=1 -C "${target}"
}

if [[ -n "${BASE_REF:-}" ]]; then
  git fetch --no-tags --depth=1 origin "${BASE_REF}"
  baseline_dir="${RUNNER_TEMP}/config-generate-baseline"
  current_dir="${RUNNER_TEMP}/config-generate-current"
  extract_tree FETCH_HEAD "${baseline_dir}"
  extract_tree HEAD "${current_dir}"
  php tests/config-generate/qualify.php scenarios S --baseline "${baseline_dir}" --current "${current_dir}" \
    --baseline-ref "${BASE_REF}" --baseline-commit "$(git rev-parse FETCH_HEAD)"
else
  php tests/config-generate/qualify.php scenarios S
fi
