#!/usr/bin/env bash
# Pull the images that `docker compose up` (Bruno) or testcontainers (Cypress) will use,
# so a registry error fails this retryable step instead of the tests.
#
# Usage: pull-test-images.sh <compose-file> [cypress-step-definitions-dir]
# Env: the image variables of the start step (MYSQL_IMAGE, WEB_IMAGE, OPENID_IMAGE, SAML_IMAGE),
# and GHCR_TOKEN (optional) to log in to ghcr.io.
# With a step definitions dir, the profiles and the web image are read from the
# cy.startContainers() options (profiles, moduleName, useSlim), as js-config cypress/e2e/commands.ts
# does; WEB_IMAGE_OS and WEB_IMAGE_TAG are then required.
# WEB_IMAGE_GHCR (optional, full ref of <web image name>-test on ghcr.io): when it matches
# WEB_IMAGE, the web image is pulled from ghcr.io only and retagged as WEB_IMAGE.
set -euo pipefail

compose_file=$1
step_dir=${2:-}

if [[ -n "$step_dir" ]]; then
  # Detection never fails the step: on a miss, testcontainers pulls the rest as before.
  defs=$(cat "$step_dir"/*.ts 2>/dev/null || true)
  profiles=$(grep -oE "profiles:[[:space:]]*\[[^]]*\]" <<<"$defs" \
    | grep -oE "['\"][[:alnum:]_-]+['\"]" | tr -d "'\"" | sort -u | paste -sd, - || true)
  module=$(grep -oE "moduleName:[[:space:]]*['\"][^'\"]+['\"]" <<<"$defs" \
    | head -n1 | cut -d: -f2 | tr -d " '\"" || true)
  slim=-slim
  if grep -qE "useSlim:[[:space:]]*false" <<<"$defs"; then
    slim=
  fi
  export COMPOSE_PROFILES=$profiles
  export WEB_IMAGE="docker.centreon.com/centreon/${module:-centreon-web}${slim}-${WEB_IMAGE_OS}:${WEB_IMAGE_TAG}"
fi

ghcr_web=
if [[ -n "${WEB_IMAGE_GHCR:-}" && -n "${WEB_IMAGE:-}" ]]; then
  # name without registry nor tag, e.g. centreon-web-slim-alma9
  web_name=${WEB_IMAGE##*/}
  ghcr_name=${WEB_IMAGE_GHCR##*/}
  if [[ "${web_name%%:*}-test" == "${ghcr_name%%:*}" ]]; then
    ghcr_web=$WEB_IMAGE_GHCR
  else
    printf 'Web image %s is not %s, not pulled from ghcr.io\n' "$WEB_IMAGE" "$WEB_IMAGE_GHCR"
  fi
fi

printf 'Compose profiles: %s\n' "${COMPOSE_PROFILES:-none}"
images=$(docker compose -f "$compose_file" config --images)
printf '%s\n' "$images"
# authenticated ghcr pulls (web, keycloak, ldap...), only when a selected image is on ghcr.io,
# inside the caller's retry; any username works with GITHUB_TOKEN
if [[ -n "${GHCR_TOKEN:-}" ]] && { [[ -n "$ghcr_web" ]] || grep -q '^ghcr\.io/' <<<"$images"; }; then
  printf '%s' "$GHCR_TOKEN" | docker login ghcr.io -u github-actions --password-stdin
fi
# no fallback: a failed ghcr pull fails the step
if [[ -n "$ghcr_web" ]]; then
  docker pull "$ghcr_web"
  docker tag "$ghcr_web" "$WEB_IMAGE"
fi
# "missing" skips the web image already pulled from ghcr.io or loaded from the cache, like `up` does.
docker compose -f "$compose_file" pull --policy missing
