#!/usr/bin/env bash
# POC: start the Centreon test stack with a given database image and report the timings.
#
# Usage: db-image-trial.sh <db-image> <disk|tmpfs>
# Env: WEB_IMAGE (required), RUNS (default 2), GITHUB_STEP_SUMMARY (optional).
# Supports the bitnami images (current), the official mariadb image and the
# Docker Hardened Images (dhi.io/mariadb), with or without a shell.
set -uo pipefail

image=$1
storage=${2:-disk}
runs=${RUNS:-2}
compose_dir="$(cd "$(dirname "$0")/../docker" && pwd)"
project=dbtrial
flags="--skip-name-resolve --innodb-flush-method=nosync --innodb-log-file-size=32M --secure-file-priv= --skip-ssl"

if ! docker pull -q "$image" >/dev/null; then
  echo "::error::Cannot pull $image"
  exit 1
fi

docker image inspect "$image" \
  -f "image=$image user={{.Config.User}} entrypoint={{.Config.Entrypoint}} cmd={{.Config.Cmd}} unpacked_bytes={{.Size}}"

has_shell=false
if docker run --rm --entrypoint bash "$image" -c 'hostname -i' >/dev/null 2>&1; then
  has_shell=true
fi
echo "has_shell=$has_shell"

overlay=$(mktemp --suffix=.yml)
{
  echo "services:"
  echo "  db:"
  case "$image" in
    *bitnami*)
      data_dir=/bitnami
      tmpfs_opts=":uid=1001,gid=0,mode=0775"
      ;;
    *)
      data_dir=/var/lib/mysql
      # the uid of the nonroot user of the hardened images is not documented
      tmpfs_opts=":mode=1777"
      echo "    environment:"
      echo "      MARIADB_ROOT_HOST: '%'"
      # read by the hardened images; the official image takes the flags as command
      echo "      MARIADB_OPTIONS: \"$flags\""
      case "$image" in
        dhi.io/*) ;;
        *) echo "    command: [\"${flags// /\", \"}\"]" ;;
      esac
      ;;
  esac
  if [[ "$storage" == "tmpfs" ]]; then
    echo "    tmpfs:"
    if [[ "$data_dir" == "/bitnami" ]]; then
      echo "      - /bitnami/mariadb$tmpfs_opts"
      echo "      - /bitnami/mysql$tmpfs_opts"
    else
      echo "      - $data_dir$tmpfs_opts"
    fi
    echo "    deploy:"
    echo "      resources:"
    echo "        limits:"
    echo "          memory: 2G"
  fi
  if [[ "$has_shell" == "true" ]]; then
    echo "    healthcheck:"
    echo "      test: [\"CMD-SHELL\", \"bash -c \\\"</dev/tcp/\$\$(hostname -i)/3306\\\"\"]"
    echo "      interval: 10s"
    echo "      start_period: 60s"
    echo "      start_interval: 500ms"
    echo "      timeout: 5s"
    echo "      retries: 20"
  else
    # no shell: the web entrypoint waits for the database by itself
    echo "    healthcheck:"
    echo "      disable: true"
    echo "  web:"
    echo "    depends_on:"
    echo "      db:"
    echo "        condition: service_started"
  fi
} > "$overlay"
echo "::group::compose overlay"
cat "$overlay"
echo "::endgroup::"

export MYSQL_IMAGE=$image
args=(-p "$project" -f "$compose_dir/docker-compose.yml" -f "$overlay")
status=0

if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
  {
    echo "### $image ($storage)"
    echo "| Run | Result | Total (s) | DB start to web start (s) | Web start to ready (s) | DB memory |"
    echo "|---|---|---|---|---|---|"
  } >> "$GITHUB_STEP_SUMMARY"
fi

epoch() { date -d "$1" +%s.%N 2>/dev/null || echo 0; }

for run in $(seq 1 "$runs"); do
  t0=$(date +%s.%N)
  timeout 300 docker compose "${args[@]}" up -d --wait --quiet-pull >/dev/null 2>&1
  rc=$?
  t1=$(date +%s.%N)

  db_start=$(docker inspect -f '{{.State.StartedAt}}' "$project-db-1" 2>/dev/null)
  web_start=$(docker inspect -f '{{.State.StartedAt}}' "$project-web-1" 2>/dev/null)
  ready=$(docker logs -t "$project-web-1" 2>&1 | grep 'Centreon is ready' | head -n1 | cut -d' ' -f1)
  api=$(curl -s -o /dev/null -w '%{http_code}' http://127.0.0.1:4000/centreon/api/latest/platform/versions)
  mem=$(docker stats --no-stream --format '{{.MemUsage}}' "$project-db-1" 2>/dev/null)

  total=$(printf '%.1f' "$(echo "$t1 - $t0" | bc)")
  db_to_web=$(printf '%.1f' "$(echo "$(epoch "$web_start") - $(epoch "$db_start")" | bc)")
  web_to_ready=$(printf '%.1f' "$(echo "$(epoch "$ready") - $(epoch "$web_start")" | bc)")
  result=ok
  if [[ "$rc" != 0 || "$api" != 200 ]]; then
    result="failed (rc=$rc api=$api)"
    status=1
    echo "::group::db logs"
    docker compose "${args[@]}" logs db 2>&1 | tail -n 60
    echo "::endgroup::"
    echo "::group::web logs"
    docker compose "${args[@]}" logs web 2>&1 | tail -n 40
    echo "::endgroup::"
  fi

  echo "run=$run result=$result total=${total}s db_to_web=${db_to_web}s web_to_ready=${web_to_ready}s db_mem=$mem"
  if [[ -n "${GITHUB_STEP_SUMMARY:-}" ]]; then
    echo "| $run | $result | $total | $db_to_web | $web_to_ready | $mem |" >> "$GITHUB_STEP_SUMMARY"
  fi

  docker compose "${args[@]}" down -v -t 0 >/dev/null 2>&1
done

rm -f "$overlay"
exit "$status"
