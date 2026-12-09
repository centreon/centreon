#!/usr/bin/env bash
set -euo pipefail

# Installs the Cypress binary of the package in the current directory: the archive
# hosted in Pulp when the job can read it, the publisher download otherwise.
#
# PULP_CONTENT_URL and PULP_OIDC_AUDIENCE select Pulp; the job also needs
# "id-token: write" (pull requests from forks have none and use the publisher).

CACHE_FOLDER="${CYPRESS_CACHE_FOLDER:-${HOME}/.cache/Cypress}"

install_from_pulp() {
  if [[ -z "${PULP_CONTENT_URL:-}" || -z "${PULP_OIDC_AUDIENCE:-}" || -z "${ACTIONS_ID_TOKEN_REQUEST_URL:-}" ]]; then
    echo "Pulp is not configured or the job has no identity token."
    return 1
  fi

  local version url token archive
  version=$(node -p "require('cypress/package.json').version")
  url="${PULP_CONTENT_URL%/}/default/installers-internal/ci-binaries/cypress/${version}/linux-x64/cypress.tar.zst"

  token=$(
    curl -fsSL --retry 5 --retry-all-errors --connect-timeout 15 \
      -H "Authorization: bearer ${ACTIONS_ID_TOKEN_REQUEST_TOKEN}" \
      -G --data-urlencode "audience=${PULP_OIDC_AUDIENCE}" \
      "${ACTIONS_ID_TOKEN_REQUEST_URL}" | jq -r '.value'
  )
  echo "::add-mask::${token}"

  archive=$(mktemp)
  if ! curl -fsSL --retry 3 --connect-timeout 15 -H "Authorization: Bearer ${token}" -o "${archive}" "${url}"; then
    rm -f "${archive}"
    echo "Cypress ${version} could not be downloaded from ${url}."
    return 1
  fi

  # The archive holds <version>/Cypress, the layout of the Cypress cache folder.
  rm -rf "${CACHE_FOLDER:?}/${version}"
  install -d "${CACHE_FOLDER}"
  if ! tar -C "${CACHE_FOLDER}" -I zstd -xf "${archive}"; then
    rm -rf "${archive}" "${CACHE_FOLDER:?}/${version}"
    echo "The archive of Cypress ${version} could not be extracted."
    return 1
  fi
  rm -f "${archive}"
  echo "Cypress ${version} installed from Pulp."
}

if ! install_from_pulp; then
  echo "Installing the Cypress binary from the publisher."
  pnpm cypress install --force
fi

pnpm cypress verify
