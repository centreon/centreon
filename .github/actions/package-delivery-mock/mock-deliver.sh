#!/usr/bin/env bash
# [TO REVERT] e2e mock of deliver-rpm.sh / deliver-deb.sh (centreon/github-actions pulp/v1, 284372e).
# Builds the same manifest entries as the real scripts from the packages in the workspace, and calls
# the real manifest_write. Contacts nothing: no token, no upload, no repository check, no publication.
set -euo pipefail
shopt -s nullglob

# shellcheck source=lib/manifest.sh
source "$(dirname "$0")/lib/manifest.sh"

case "$PACKAGE_EXTENSION" in
  rpm)
    FILES=(*.rpm)
    if [[ ${#FILES[@]} -eq 0 ]]; then
      echo "::error::No rpm package found to deliver"
      exit 1
    fi
    # same arch split and name/version/release parsing as deliver-rpm.sh
    mkdir -p noarch x86_64
    for FILE in "${FILES[@]}"; do
      ARCH=$(echo "$FILE" | grep -oP '(x86_64|noarch)' | head -1 || true)
      if [[ -z "$ARCH" ]]; then
        echo "::error::Cannot find the architecture of package $FILE"
        exit 1
      fi
      mv "$FILE" "$ARCH"
    done
    for ARCH in noarch x86_64; do
      ARCH_FILES=("$ARCH"/*.rpm)
      [[ ${#ARCH_FILES[@]} -eq 0 ]] && continue
      REPOSITORY_NAME="$REPOSITORY_PREFIX-$ARCH"
      BASE_PATH="$BASE_PATH_PREFIX/$ARCH"
      LEGACY_BASE_PATH=""
      [[ -n "$LEGACY_BASE_PATH_PREFIX" ]] && LEGACY_BASE_PATH="$LEGACY_BASE_PATH_PREFIX/$ARCH"
      for FILE in "${ARCH_FILES[@]}"; do
        sha256=$(sha256sum "$FILE" | cut -d' ' -f1)
        FILENAME=$(basename "$FILE")
        base=${FILENAME%.rpm}
        base=${base%."$ARCH"}
        release=${base##*-}
        base=${base%-*}
        version=${base##*-}
        name=${base%-*}
        manifest_add "$(jq -cn \
          --arg filename "$FILENAME" --arg name "$name" --arg version "$version" \
          --arg release "$release" --arg arch "$ARCH" --arg sha256 "$sha256" \
          --arg repository "$REPOSITORY_NAME" --arg base_path "${LEGACY_BASE_PATH:-$PULP_DOMAIN/$BASE_PATH}" \
          '{filename:$filename,name:$name,version:$version,release:$release,arch:$arch,sha256:$sha256,repository:$repository,base_path:$base_path}')"
      done
      echo "::notice::[e2e mock] ${#ARCH_FILES[@]} package(s) NOT delivered to $REPOSITORY_NAME (Pulp not contacted)"
    done
    ;;
  deb)
    FILES=(*.deb)
    if [[ ${#FILES[@]} -eq 0 ]]; then
      echo "::error::No deb package found to deliver"
      exit 1
    fi
    # same fields as record_and_publish in deliver-deb.sh
    for file in "${FILES[@]}"; do
      name=$(dpkg-deb -f "$file" Package)
      version=$(dpkg-deb -f "$file" Version)
      arch=$(dpkg-deb -f "$file" Architecture)
      sha256=$(sha256sum "$file" | cut -d' ' -f1)
      manifest_add "$(jq -cn \
        --arg filename "$file" --arg name "$name" --arg version "$version" \
        --arg arch "$arch" --arg sha256 "$sha256" --arg repository "$REPOSITORY_NAME" \
        --arg base_path "${LEGACY_BASE_PATH:-$PULP_DOMAIN/$BASE_PATH}" --arg suite "$SUITE" --arg relative_path "$POOL_PATH/$file" \
        '{filename:$filename,name:$name,version:$version,arch:$arch,sha256:$sha256,repository:$repository,base_path:$base_path,suite:$suite,relative_path:$relative_path}')"
    done
    echo "::notice::[e2e mock] ${#FILES[@]} package(s) NOT delivered to $REPOSITORY_NAME suite $SUITE (Pulp not contacted)"
    ;;
  *)
    echo "::error::PACKAGE_EXTENSION must be rpm or deb (got '$PACKAGE_EXTENSION')"
    exit 1
    ;;
esac

manifest_write "$MODULE_NAME" "${DISTRIB:-}" "$PACKAGE_EXTENSION" "${STABILITY:-}" "delivery" "$PULP_CONTENT_URL"
