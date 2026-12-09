#!/usr/bin/env bash
# Gorgone-less light Central PoC (MON-215451): stack driver and e2e harness.
#
#   gls-e2e.sh up                 gls-central from env (cbd CA + bootstrap, central config through the API), new poller from env + CA, first export
#   gls-e2e.sh step0              no gorgone, upstream data in centreon_storage, poller outbound-only
#   gls-e2e.sh c1 central|poller  realtime actions (forced check, downtime, ack) in centengine.log
#   gls-e2e.sh c2 central|poller  export + reload applied (marker host, no error, after T0)
#   gls-e2e.sh c3 stop|partition|pause   explicit error <= 30 s on a disconnected poller, no replay
#   gls-e2e.sh plugins            no watcher; cbmod installs plugins.json packages, cbd reports INSTALLED / PARTIAL
#   gls-e2e.sh tls-negative       central cert not signed by the CA: poller refuses, web answers 503/504; renewal keeps the CA
#   gls-e2e.sh ca                 self-generated CA: same as at creation, kept on cbd recreate, wrong fingerprint fails closed
#   gls-e2e.sh state              state volumes: layout, retention after recreate, cbmod queue while the central is down
#   gls-e2e.sh rrd                perfdata of a gls host reaches rrdcached (.rrd files), no RRD connect error
#   gls-e2e.sh modules            LM, PPM, autodiscovery, ITEE installed and answering; CI license valid; no gorgone
#   gls-e2e.sh disco              host discovery through cbd /v1/executions: FINISH, REJECTED, TIMEOUT, cap, exit, secret, NOT_CONNECTED
#   gls-e2e.sh disco-scheduled    cron discovery job, automatic save + export to the poller, pause
#   gls-e2e.sh disco-plugin-install  provider plugin installed by the worker before the RemoteExec (14.S)
#   gls-e2e.sh svc-disco          service discovery dry-run scan without gorgone (P5a, 15.S)
#   gls-e2e.sh svc-disco-apply    apply scan, generate-and-reload over cbd, disable, audit (P5b, 15.S)
#   gls-e2e.sh svc-disco-cron     scheduled service discovery run by the worker, cron restored (P5c, 15.S)
#   gls-e2e.sh install-script     poller added with the generated install.sh command (broker channel), no secret leaked
#   gls-e2e.sh license-fingerprint LM instance fingerprint: fpm == worker, kept on recreate, regenerate, MAC mode, license valid
#   gls-e2e.sh logs | down
#
# Env: GLS_REGISTRY, GLS_WEB_TAG, GLS_ENGINE_TAG, GLS_BROKER_TAG override images.env;
# LOG_DIR (default /tmp/gls-e2e), SUMMARY_FILE (markdown summary, default none),
# GLS_CERTS_DIR (rogue PKI of the negative TLS test, default <gls>/.certs).
set -uo pipefail

# Git Bash (MSYS) on Windows rewrites arguments that look like POSIX paths
# ("/CN=..." for openssl, container paths for docker exec). Turn it off, and
# hand Windows binaries (openssl, docker) mixed C:/... paths for host files.
export MSYS_NO_PATHCONV=1 MSYS2_ARG_CONV_EXCL="*"
host_path() { if command -v cygpath >/dev/null 2>&1; then cygpath -m "$1"; else printf '%s' "$1"; fi; }

GLS_DIR=$(host_path "$(cd "$(dirname "$0")/.." && pwd)")
set -a
# shellcheck disable=SC1091
. "$GLS_DIR/images.env"
REGISTRY="${GLS_REGISTRY:-$REGISTRY}"
WEB_TAG="${GLS_WEB_TAG:-$WEB_TAG}"
ENGINE_TAG="${GLS_ENGINE_TAG:-$ENGINE_TAG}"
BROKER_TAG="${GLS_BROKER_TAG:-$BROKER_TAG}"
HTTPD_PORT="${HTTPD_PORT:-18180}"
POLLER_NAME="${POLLER_NAME:-gls-poller}"
# Run-time throwaway PKI, mounted by both compose files (gitignored).
GLS_CERTS_DIR=$(host_path "${GLS_CERTS_DIR:-$GLS_DIR/.certs}")
set +a

# Host path for every native binary (curl -o, jq, openssl, docker -f/-v): on
# Git Bash /tmp is converted to C:/.../Temp, elsewhere unchanged.
LOG_DIR=$(host_path "${LOG_DIR:-${TMPDIR:-/tmp}/gls-e2e}")
SUMMARY_FILE="${SUMMARY_FILE:-/dev/null}"
ADMIN_PW="${ADMIN_PW:-Centreon!2021}"
API="http://127.0.0.1:${HTTPD_PORT}/centreon/api/latest"
MAX_ERROR_DELAY="${MAX_ERROR_DELAY:-30}"
mkdir -p "$LOG_DIR"
# Raw API bodies and install dirs (token, appsecret, salt): never in $LOG_DIR (uploaded artifact).
PRIV_DIR=$(host_path "${GLS_PRIVATE_DIR:-${RUNNER_TEMP:-${TMPDIR:-/tmp}}/gls-private}")
mkdir -p "$PRIV_DIR" && chmod 700 "$PRIV_DIR"

# Central peer uid (contracts § 9): decimal in 1..2^63-1, generated once per
# stack, read by both compose interpolations (fpm, central-engine). Also keeps
# GLS_BROKER_TLS_SAN once the install-script step widened it (contracts § 11.S2).
if [[ -s "$LOG_DIR/central.env" ]]; then
  set -a
  # shellcheck disable=SC1091
  . "$LOG_DIR/central.env"
  set +a
else
  CENTRAL_POLLER_UID=0
  while (( CENTRAL_POLLER_UID <= 0 )); do
    CENTRAL_POLLER_UID=$(( 0x$(od -An -N8 -tx8 /dev/urandom | tr -d ' \n') & 0x7fffffffffffffff ))
  done
  printf 'CENTRAL_POLLER_UID=%s\n' "$CENTRAL_POLLER_UID" >"$LOG_DIR/central.env"
fi
export CENTRAL_POLLER_UID

# Central engine poller token, <name>:<value> (fpm CENTRAL_POLLER_TOKEN,
# central-engine POLLER_TOKEN): generated once per stack, kept in $PRIV_DIR
# (never in $LOG_DIR), never printed. Reused on every call: a new value would
# make the next `up -d` recreate fpm and central-engine.
if [[ -s "$PRIV_DIR/central-token.env" ]]; then
  set -a
  # shellcheck disable=SC1091
  . "$PRIV_DIR/central-token.env"
  set +a
else
  CENTRAL_POLLER_TOKEN="gls-central-engine:$(od -An -N32 -tx1 /dev/urandom | tr -d ' \n')"
  (umask 077 && printf 'CENTRAL_POLLER_TOKEN=%s\n' "$CENTRAL_POLLER_TOKEN" >"$PRIV_DIR/central-token.env")
fi
export CENTRAL_POLLER_TOKEN
if [[ -n "${GITHUB_ACTIONS:-}" ]]; then echo "::add-mask::${CENTRAL_POLLER_TOKEN#*:}"; fi

cc() { docker compose -p gls-central -f "$GLS_DIR/docker-compose.central.yml" "$@"; }
cp_() { docker compose -p gls-poller -f "$GLS_DIR/docker-compose.poller.yml" "$@"; }

results=()
failures=0
record() { # record <check> ok|ko [detail]
  local mark=":white_check_mark:"
  if [[ "$2" != ok ]]; then mark=":x:"; failures=$((failures + 1)); echo "::error::gls: $1 ${3:-}"; fi
  results+=("| $1 | $mark | ${3:-} |")
  echo "[$2] $1 ${3:-}"
  # up: stop at the first bootstrap ko (later steps would only cascade).
  if [[ "$2" != ok && -n "${FAIL_FAST:-}" ]]; then summary "$FAIL_FAST (stopped at the first ko)"; exit 1; fi
}
summary() {
  {
    echo "### gls e2e: $*"
    echo
    echo "| Check | Result | Detail |"
    echo "| --- | --- | --- |"
    printf '%s\n' "${results[@]}"
    echo
  } >>"$SUMMARY_FILE"
}
now() { date -u +%Y-%m-%dT%H:%M:%SZ; }

# ---------- helpers ----------

sql() { # sql <db> <query>: tab-separated, no header
  cc exec -T db sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb --skip-ssl -uroot -N -B "$0" -e "$1"' "$1" "$2"
}

clapi() { cc exec -T -u www-data fpm /usr/share/centreon/bin/centreon -u admin -p "$ADMIN_PW" "$@"; }

TOKEN=""
login() {
  TOKEN=$(curl -s -H 'Content-Type: application/json' \
    -d "{\"security\":{\"credentials\":{\"login\":\"admin\",\"password\":\"${ADMIN_PW}\"}}}" \
    "$API/login" | jq -r '.security.token // empty')
  [[ -n "$TOKEN" ]]
}

api() { # api <METHOD> <path> [json] -> prints HTTP code; raw body in $PRIV_DIR/last.json, redacted copy in $LOG_DIR/last.json
  local method=$1 path=$2 body=${3:-}
  # -w: code, then upload size and timings (logged for slow or failed calls).
  local args=(-s -o "$PRIV_DIR/last.json" -w '%{http_code} up=%{size_upload} pretransfer=%{time_pretransfer} starttransfer=%{time_starttransfer} total=%{time_total}'
    -X "$method" -H "X-AUTH-TOKEN: $TOKEN" --max-time "${API_MAX_TIME:-180}")
  # No Expect: 100-continue, whatever the body size.
  [[ -n "$body" ]] && args+=(-H 'Content-Type: application/json' -H 'Expect:' -d "$body")
  # Exactly one code on stdout: curl's, or 000 when it got none. A curl error
  # after a code (e.g. rc 23, body not written) is logged, not appended.
  local code rc out total
  out=$(curl "${args[@]}" "$API$path"); rc=$?
  code=${out%% *}; total=${out##*total=}; total=${total%%.*}
  [[ "$total" =~ ^[0-9]+$ ]] || total=0
  if (( rc != 0 || total >= 30 )); then
    echo "$(date -u +%FT%TZ) curl rc=$rc $method $path body=${#body}B ${out}" >>"$LOG_DIR/curl-errors.log"
  fi
  if (( rc != 0 )); then
    [[ -f "$PRIV_DIR/last.json" ]] || : >"$PRIV_DIR/last.json"
  fi
  # The install command carries the poller token, appsecret and salt.
  jq 'walk(if type == "object" then with_entries(select(.key | test("installation.?command"; "i") | not)) else . end)' \
    "$PRIV_DIR/last.json" >"$LOG_DIR/last.json" 2>/dev/null \
    || grep -viE 'installation.?command|appsecret|poller_token' "$PRIV_DIR/last.json" >"$LOG_DIR/last.json"
  [[ "$code" =~ ^[0-9]{3}$ ]] || code=000
  printf '%s' "$code"
}

service_ready() { # service_ready <compose fn> <service>
  local id state health
  id=$("$1" ps -a -q "$2" 2>/dev/null | head -1)
  [[ -n "$id" ]] || return 1
  state=$(docker inspect -f '{{.State.Status}}' "$id" 2>/dev/null)
  health=$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{end}}' "$id" 2>/dev/null)
  [[ "$state" == running ]] && { [[ -z "$health" ]] || [[ "$health" == healthy ]]; }
}

wait_until() { # wait_until <timeout s> <cmd...>
  local deadline=$(( $(date +%s) + $1 )); shift
  until "$@"; do (( $(date +%s) >= deadline )) && return 1; sleep 5; done
}

poller_id() { sql centreon "SELECT id FROM nagios_server WHERE name='${POLLER_NAME}'" | head -1; }

target_container() { # central|poller -> "<compose fn> <service>"
  if [[ "$1" == central ]]; then echo "cc central-engine"; else echo "cp_ poller-engine"; fi
}
target_host() { if [[ "$1" == central ]]; then echo gls-hc; else echo gls-hp; fi; }
target_poller_id() { if [[ "$1" == central ]]; then echo 1; else poller_id; fi; }

engine_logs() { # engine_logs <central|poller> <since> [-t]
  local fn svc
  read -r fn svc <<<"$(target_container "$1")"
  "$fn" logs --no-log-prefix --no-color ${3:-} --since "$2" "$svc" 2>/dev/null
}

wait_log() { # wait_log <target> <since> <fixed string> <timeout>
  local deadline=$(( $(date +%s) + $4 ))
  while (( $(date +%s) < deadline )); do
    engine_logs "$1" "$2" | grep -F -- "$3" >/dev/null && return 0
    sleep 2
  done
  return 1
}

# ---------- up / bootstrap ----------

CLAPI_LOG="$LOG_DIR/clapi.log"
clapi_log() { echo "+ clapi $*" >>"$CLAPI_LOG"; clapi "$@" >>"$CLAPI_LOG" 2>&1; }

add_host() { # add_host <name> <instance>
  clapi_log -o HOST -a ADD -v "$1;$1;127.0.0.1;;$2;"
  local p
  for p in "max_check_attempts;1" "check_period;24x7" "check_interval;1" "retry_check_interval;1" \
           "active_checks_enabled;1" "passive_checks_enabled;1" "check_command;gls_check_dummy" \
           "check_command_arguments;!0!up"; do
    clapi_log -o HOST -a setparam -v "$1;$p"
  done
}

add_service_template() { # CLAPI SERVICE ADD needs a template; STPL ADD does not.
  clapi_log -o STPL -a ADD -v "gls-stpl;gls-stpl;"
  local p
  for p in "max_check_attempts;1" "check_period;24x7" "normal_check_interval;1" "retry_check_interval;1" \
           "active_checks_enabled;1" "passive_checks_enabled;1" "check_command;gls_check_dummy"; do
    clapi_log -o STPL -a setparam -v "gls-stpl;$p"
  done
}

add_service() { # add_service <host>
  clapi_log -o SERVICE -a ADD -v "$1;gls-crit;gls-stpl"
  clapi_log -o SERVICE -a setparam -v "$1;gls-crit;check_command_arguments;!2!gls critical"
  [[ -n "$(sql centreon "SELECT s.service_id FROM service s JOIN host_service_relation r ON r.service_service_id=s.service_id JOIN host h ON h.host_id=r.host_host_id WHERE h.host_name='$1' AND s.service_description='gls-crit'")" ]]
}

# Negative TLS test only: a throwaway rogue CA + server cert with the
# central's name (CN/SAN centreon-broker), generated at run time, never
# committed. The real PKI is generated by cbd itself (contracts § 8.1).
make_rogue() {
  local d="$GLS_CERTS_DIR"
  [[ -s "$d/rogue.crt" && -s "$d/rogue.key" ]] && return 0
  rm -rf "$d"; mkdir -p "$d" "$LOG_DIR"; : >"$LOG_DIR/certs.log"
  # Self-contained openssl config: independent of the host defaults.
  printf '%s\n' '[req]' 'distinguished_name = dn' 'prompt = no' '[dn]' 'CN = unused' \
    '[ca_ext]' 'basicConstraints = critical,CA:TRUE' 'keyUsage = critical,keyCertSign,cRLSign' \
    '[srv_ext]' 'subjectAltName = DNS:centreon-broker' 'extendedKeyUsage = serverAuth' >"$d/openssl.cnf"
  if openssl req -config "$d/openssl.cnf" -extensions ca_ext -x509 -newkey rsa:2048 -nodes -days 1 \
       -subj "/CN=gls-poc-rogue-ca" -keyout "$d/rogue-ca.key" -out "$d/rogue-ca.crt" 2>>"$LOG_DIR/certs.log" &&
     openssl req -config "$d/openssl.cnf" -newkey rsa:2048 -nodes -subj "/CN=centreon-broker" \
       -keyout "$d/rogue.key" -out "$d/rogue.csr" 2>>"$LOG_DIR/certs.log" &&
     openssl x509 -req -in "$d/rogue.csr" -CA "$d/rogue-ca.crt" -CAkey "$d/rogue-ca.key" -CAcreateserial -days 1 \
       -extfile "$d/openssl.cnf" -extensions srv_ext -out "$d/rogue.crt" 2>>"$LOG_DIR/certs.log" &&
     [[ -s "$d/rogue.crt" && -s "$d/rogue.key" ]]; then
    rm -f "$d"/*.csr "$d"/*.srl "$d/openssl.cnf"
    chmod 0644 "$d"/*.crt; chmod 0600 "$d"/*.key
    return 0
  fi
  echo "::error::gls: rogue PKI generation failed in $d, openssl output:" >&2
  cat "$LOG_DIR/certs.log" >&2
  rm -rf "$d"; return 1
}

cbd_get() { # cbd_get <path>: GET on the central cbd remote API, through fpm (internal network)
  cc exec -T fpm php -d allow_url_fopen=On -r '
    $c = stream_context_create(["http" => ["header" => "Authorization: Bearer " . getenv("CENTREON_BROKER_API_TOKEN"), "timeout" => 5]]);
    echo @file_get_contents(getenv("CENTREON_BROKER_API_URL") . $argv[1], false, $c);' "$1"
}
cbd_ca_fp() { cbd_get /v1/ca | jq -r '.fingerprint_sha256 // empty' 2>/dev/null; }
cbd_ca_ready() { [[ -n "$(cbd_ca_fp)" ]]; }

cbd_pollers() { cbd_get /v1/pollers; }
poller_capable() { cbd_pollers | jq -e --arg u "$1" '.pollers[] | select(.poller_id == $u and .remote_actions == true)' >/dev/null 2>&1; }
poller_config_version() { cbd_pollers | jq -r --arg u "$1" '.pollers[] | select(.poller_id == $u) | .config_version // ""' 2>/dev/null; }
poller_tls() { cbd_pollers | jq -e --arg u "$1" '.pollers[] | select(.poller_id == $u and .remote_actions == true and .tls == true)' >/dev/null 2>&1; }

# Central engine as a poller: no volume shared with cbd, CA from the web API,
# cbd writes its own config from the deployment to its uid (contracts § 9.C).
mount_sources() { # mount_sources <central service>: volume names / host paths, one per line (never Config.Env)
  docker inspect -f '{{range .Mounts}}{{println (or .Name .Source)}}{{end}}' "$(cc ps -q "$1" | head -1)" 2>/dev/null | sed '/^$/d' | sort -u
}
ca_file_fp() { # ca_file_fp <compose fn> <service>: SHA-256 of certs/ca.crt, lowercase hex
  "$1" exec -T "$2" cat /etc/centreon-broker/certs/ca.crt 2>/dev/null \
    | openssl x509 -noout -fingerprint -sha256 2>/dev/null | sed 's/.*=//; s/://g' | tr 'A-F' 'a-f'
}
cbd_log_text() { cc exec -T centreon-broker sh -c 'cat /var/log/centreon-broker/*.log 2>/dev/null' | grep -viE 'password|token|secret'; }
cbd_own_writes() { cbd_log_text | grep -cE 'remote api: deployment [^ ]+: /etc/centreon-broker/central-broker\.json written'; }
cbd_reloads() { cbd_log_text | grep -cF 'main: configuration update requested'; }
check_engine_isolated() { # mounts of central-engine vs centreon-broker, and the CA fetched from the web
  local em bm shared ca_line efp
  em=$(mount_sources central-engine); bm=$(mount_sources centreon-broker)
  shared=$(comm -12 <(echo "$em") <(echo "$bm") | tr '\n' ' ')
  if [[ -n "$em" && -n "$bm" && -z "${shared// /}" ]]; then
    record "central-engine shares no mount with cbd (docker inspect)" ok "$(echo "$em" | tr '\n' ' ')"
  else
    record "central-engine shares no mount with cbd (docker inspect)" ko "shared: ${shared:-none}, engine: $(echo "$em" | tr '\n' ' ')"
  fi
  ca_line=$(cc logs --no-log-prefix --no-color central-engine 2>/dev/null | grep -viE 'token|secret|password' \
    | grep -F 'bootstrap: CA written to /etc/centreon-broker/certs/ca.crt from http://httpd' | tail -1)
  [[ -n "$ca_line" ]] && record "central engine CA fetched from the web API (bootstrap)" ok "$(cut -c1-160 <<<"$ca_line")" \
    || record "central engine CA fetched from the web API (bootstrap)" ko \
      "$(cc logs --no-log-prefix --no-color central-engine 2>/dev/null | grep -viE 'token|secret|password' | grep -F 'bootstrap:' | tail -3 | tr '\n' ' ' | head -c 300)"
  efp=$(ca_file_fp cc central-engine)
  [[ -n "$efp" && "$efp" == "$(cbd_ca_fp)" ]] && record "central engine ca.crt = cbd CA (GET /v1/ca)" ok \
    || record "central engine ca.crt = cbd CA (GET /v1/ca)" ko "${efp:-no ca.crt} vs $(cbd_ca_fp | cut -c1-16)"
}
check_cbd_own_config() { # check_cbd_own_config <label> <writes before> <reloads before>: after a central export
  local w0=$2 r0=$3
  wait_until 120 eval '(( $(cbd_own_writes) > w0 ))' \
    && record "$1: cbd wrote its own central-broker.json from the deployment" ok "$(cbd_log_text | grep -F 'central-broker.json written' | tail -1 | cut -c1-160)" \
    || record "$1: cbd wrote its own central-broker.json from the deployment" ko "$(cbd_log_text | grep -F 'remote api: deployment' | tail -3 | tr '\n' ' ' | head -c 300)"
  wait_until 60 eval '(( $(cbd_reloads) > r0 ))' \
    && record "$1: cbd reloaded after writing its own config" ok || record "$1: cbd reloaded after writing its own config" ko
  wait_until 300 poller_tls "$CENTRAL_POLLER_UID" \
    && record "$1: central engine still connected over TLS (/v1/pollers)" ok \
    || record "$1: central engine still connected over TLS (/v1/pollers)" ko "$(cbd_pollers | jq -c --arg u "$CENTRAL_POLLER_UID" '.pollers[]? | select(.poller_id == $u)' 2>/dev/null | head -c 300)"
}

# Legacy export chain (what the UI export page calls), driven over HTTP with
# the REST token: generate, optional hook on the generated files, move, reload.
legacy_xml() { # legacy_xml <script> <body> -> 0 when statuscode is 0
  local out="$LOG_DIR/legacy-${1%.php}.xml"
  curl -s -o "$out" --max-time 180 -H "X-AUTH-TOKEN: $TOKEN" -d "$2" \
    "http://127.0.0.1:${HTTPD_PORT}/centreon/include/configuration/configGenerate/xml/$1" || return 1
  grep -qF -e "<statuscode><![CDATA[0]]></statuscode>" -e "<statuscode>0</statuscode>" "$out"
}

engine_rpc_listen() { # engine_rpc_listen <cc|cp_> <service>: rpc_listen_address in the delivered centengine.cfg
  "$1" exec -T "$2" sh -c 'grep -E "^[[:space:]]*rpc_listen_address[[:space:]]*=" /etc/centreon-engine/centengine.cfg 2>/dev/null' \
    | tail -1 | sed 's/^[^=]*=[[:space:]]*//; s/[[:space:]]*$//' | tr -d '\r'
}
check_rpc_listen() { # check_rpc_listen <cc|cp_> <service> <label>: engine gRPC stays on loopback (D-26 side effect)
  local v; v=$(engine_rpc_listen "$1" "$2")
  [[ "$v" == 127.0.0.1 ]] && record "$3 centengine.cfg rpc_listen_address=127.0.0.1" ok \
    || record "$3 centengine.cfg rpc_listen_address=127.0.0.1" ko "got '${v:-none}'"
}

use_broker_channel() { # use_broker_channel <SQL condition> (contracts § 4)
  sql centreon "UPDATE nagios_server SET remote_channel='broker' WHERE $1"
}

cmd_up() {
  docker network inspect gls-wan >/dev/null 2>&1 || docker network create gls-wan >/dev/null
  cc pull --quiet && cp_ pull --quiet || { record "pull images" ko; return 1; }
  cc up -d || true
  if wait_until 1200 service_ready cc httpd; then record "central web up" ok; else record "central web up" ko; return 1; fi
  login || { record "REST login" ko; return 1; }

  # cbd bootstraps from env and generates its CA + server cert (contracts § 8.1, 9.C).
  local ca_fp
  if wait_until 300 cbd_ca_ready; then
    ca_fp=$(cbd_ca_fp); record "central cbd generated its CA (GET /v1/ca)" ok "sha256 ${ca_fp:0:16}..."
  else
    record "central cbd generated its CA (GET /v1/ca)" ko "$(cbd_get /v1/ca | head -c 200)"; return 1
  fi
  echo "$ca_fp" >"$LOG_DIR/broker-ca.fp"

  # Central peer: installed on the broker channel with the stack's uid (contracts § 9.W).
  local cuid=$CENTRAL_POLLER_UID crow
  crow=$(sql centreon "SELECT uid, remote_channel FROM nagios_server WHERE id=1")
  [[ "$crow" == "$cuid"$'\t'broker ]] && record "central installed on the broker channel with CENTRAL_POLLER_UID" ok "uid $cuid" \
    || record "central installed on the broker channel with CENTRAL_POLLER_UID" ko "got '$crow', want '$cuid broker'"
  # D-26: poller_type is the deployment only (docker), remote_channel alone picks the transport.
  crow=$(sql centreon "SELECT localhost, poller_type, remote_channel FROM nagios_server WHERE id=1")
  [[ "$crow" == $'1\tdocker\tbroker' ]] && record "central row id 1 = localhost 1 / docker / broker (D-26)" ok \
    || record "central row id 1 = localhost 1 / docker / broker (D-26)" ko "got '$(tr '\t' ' ' <<<"$crow")'"
  wait_until 300 poller_tls "$cuid" && record "central engine connected over TLS from its bootstrap, capable" ok \
    || { record "central engine connected over TLS from its bootstrap, capable" ko "$(cbd_pollers | head -c 300)"; return 1; }
  check_engine_isolated
  # fpm RUN_CONFIG_DELIVERY: first central export through the cbd API, no local copy.
  wait_until 600 eval '[[ -n "$(poller_config_version "$cuid")" ]]' \
    && record "fpm first central export through the cbd API (config_version)" ok "$(poller_config_version "$cuid" | cut -c1-12)" \
    || { record "fpm first central export through the cbd API (config_version)" ko "$(cbd_pollers | head -c 300)"; return 1; }

  clapi -o CMD -a ADD -v 'gls_check_dummy;check;$USER1$/check_dummy $ARG1$ "$ARG2$"' >/dev/null 2>&1 || true
  # Fixed perfdata for the rrd step.
  clapi_log -o CMD -a ADD -v 'gls_check_perf;check;$USER1$/check_dummy 0 "gls perf|gls_value=1"'
  add_service_template
  add_host gls-hc Central
  add_service gls-hc && record "fixture gls-hc/gls-crit" ok || record "fixture gls-hc/gls-crit" ko "see clapi.log"
  clapi_log -o SERVICE -a ADD -v "gls-hc;gls-perf;gls-stpl"
  clapi_log -o SERVICE -a setparam -v "gls-hc;gls-perf;check_command;gls_check_perf"
  [[ -n "$(sql centreon "SELECT s.service_id FROM service s JOIN host_service_relation r ON r.service_service_id=s.service_id JOIN host h ON h.host_id=r.host_host_id JOIN command c ON c.command_id=s.command_command_id WHERE h.host_name='gls-hc' AND s.service_description='gls-perf' AND c.command_name='gls_check_perf'")" ]] \
    && record "fixture gls-hc/gls-perf (perfdata)" ok || record "fixture gls-hc/gls-perf (perfdata)" ko "see clapi.log"

  local code w0 r0
  # TC-08: the central export carries cbd's own config (no shared volume).
  w0=$(cbd_own_writes); r0=$(cbd_reloads)
  code=$(api GET /configuration/monitoring-servers/1/generate-and-reload)
  [[ "$code" == 204 ]] && record "central export through the cbd API" ok "HTTP $code" \
    || record "central export through the cbd API" ko "HTTP $code $(head -c 300 "$LOG_DIR/last.json")"
  wait_until 120 eval 'cc exec -T central-engine grep -q "host_name *gls-hc" /etc/centreon-engine/hosts.cfg' \
    && record "delivered config in place on the central engine (gls-hc)" ok || record "delivered config in place on the central engine (gls-hc)" ko
  check_rpc_listen cc central-engine "central-engine:"
  # cbd reloads itself on the delivered central-broker.json (SQL outputs).
  wait_until 120 eval 'cc exec -T centreon-broker cat /etc/centreon-broker/central-broker.json 2>/dev/null | jq -e "[.centreonBroker.output[]? | select(.type == \"unified_sql\")] | length > 0" >/dev/null' \
    && record "central cbd runs the delivered config (unified_sql output)" ok || record "central cbd runs the delivered config (unified_sql output)" ko
  # cbd matched the deployment target on CENTRAL_POLLER_UID (contracts § 9.C4).
  cbd_log_text | grep -F "changed the configuration of this broker, reloading it" >/dev/null \
    && record "central cbd self-reload matched on CENTRAL_POLLER_UID" ok || record "central cbd self-reload matched on CENTRAL_POLLER_UID" ko
  check_cbd_own_config "central export" "$w0" "$r0"
  # The deploy did not touch the engine certs/: same CA as fetched.
  [[ "$(ca_file_fp cc central-engine)" == "$ca_fp" ]] && record "central engine CA kept after the export" ok \
    || record "central engine CA kept after the export" ko
  # The delivered cbmod identity (poller id 1, not the bootstrap uid) reaches unified_sql.
  wait_until 300 instance_running Central && record "central instance running as poller id 1 after delivery" ok \
    || record "central instance running as poller id 1 after delivery" ko "$(instances_dump)"

  # New poller, created once cbd is up: id, uid and the central CA (trust
  # anchor, out of band of the stream) from the API answer (contracts § 8.4).
  local pid uid ca_pem
  pid=$(poller_id)
  if [[ -z "$pid" ]]; then
    api POST /administration/tokens '{"name":"gls-poller-token","type":"poller","expiration_date":null}' >/dev/null
    code=$(api POST /configuration/pollers "{\"name\":\"${POLLER_NAME}\",\"poller_type\":\"vm\",\"address\":\"poller-engine\",\"poller_token_name\":\"gls-poller-token\",\"central_address\":\"centreon-broker\"}")
    cp "$LOG_DIR/last.json" "$LOG_DIR/create-poller.json"
    pid=$(jq -r '.id // empty' "$LOG_DIR/create-poller.json"); uid=$(jq -r '.uid // empty' "$LOG_DIR/create-poller.json")
    [[ -n "$pid" && -n "$uid" ]] && record "create poller ${POLLER_NAME} (API)" ok "HTTP $code id=$pid uid=$uid" \
      || { record "create poller (API id + uid)" ko "HTTP $code $(head -c 200 "$LOG_DIR/create-poller.json")"; return 1; }
    ca_pem=$(jq -r '.broker_ca.pem // empty' "$LOG_DIR/create-poller.json")
    if [[ "$ca_pem" == *"BEGIN CERTIFICATE"* && "$(jq -r '.broker_ca.fingerprint_sha256 // empty' "$LOG_DIR/create-poller.json")" == "$ca_fp" ]]; then
      record "creation answer carries the central CA (broker_ca = GET /v1/ca)" ok
    else
      record "creation answer carries the central CA (broker_ca = GET /v1/ca)" ko "$(jq -c '{broker_ca, broker_ca_warning}' "$LOG_DIR/create-poller.json" 2>/dev/null | head -c 200)"
      return 1
    fi
  else
    # Rerun on an existing poller: no creation answer, same CA from cbd.
    uid=$(sql centreon "SELECT uid FROM nagios_server WHERE id=$pid")
    ca_pem=$(cbd_get /v1/ca | jq -r '.pem // empty')
  fi
  use_broker_channel "id=$pid"
  # D-26: docker deployment, flipped by SQL so the stored dial host stays centreon-broker (11.S4, 16.W).
  sql centreon "UPDATE nagios_server SET poller_type='docker' WHERE id=$pid"
  [[ "$(sql centreon "SELECT poller_type, remote_channel FROM nagios_server WHERE id=$pid")" == $'docker\tbroker' ]] \
    && record "poller ${POLLER_NAME} = docker / broker (D-26)" ok || record "poller ${POLLER_NAME} = docker / broker (D-26)" ko
  printf 'POLLER_ID=%s\nPOLLER_UID=%s\n' "$pid" "$uid" >"$LOG_DIR/poller.env"
  add_host gls-hp "${POLLER_NAME}"
  add_service gls-hp && record "fixture gls-hp/gls-crit" ok || record "fixture gls-hp/gls-crit" ko "see clapi.log"

  # New poller from env only (contracts § 6.3): no seed, no config volume content.
  # Env only: identity + the CA from the creation answer, no file mounted.
  POLLER_ID=$pid POLLER_UID=$uid BROKER_CA_PEM=$ca_pem BROKER_CA_FINGERPRINT=$ca_fp cp_ up -d || true
  if wait_until 600 poller_capable "$uid"; then
    record "new poller connected over TLS from its bootstrap, capable" ok "uid $uid"
  else
    record "new poller connected over TLS from its bootstrap, capable" ko "$(cbd_pollers | head -c 300)"; return 1
  fi
  [[ -z "$(poller_config_version "$uid")" ]] && record "new poller has no config version before the first export" ok \
    || record "new poller has no config version before the first export" ko

  # First config through the channel: an explicit export (restart: cbmod config changes).
  code=$(api GET "/configuration/monitoring-servers/$pid/generate-and-reload")
  [[ "$code" == 204 ]] && record "first export to the new poller" ok "HTTP $code" \
    || record "first export to the new poller" ko "HTTP $code $(head -c 300 "$LOG_DIR/last.json")"
  wait_until 300 eval '[[ -n "$(poller_config_version "$uid")" ]]' \
    && record "new poller reconnected with a config version" ok "$(poller_config_version "$uid" | cut -c1-12)" \
    || record "new poller reconnected with a config version" ko
  cp_ exec -T poller-engine grep -q 'host_name *gls-hp' /etc/centreon-engine/hosts.cfg \
    && record "delivered config in place on the poller (gls-hp)" ok || record "delivered config in place on the poller (gls-hp)" ko
  check_rpc_listen cp_ poller-engine "${POLLER_NAME}:"
  # The deploy must not touch certs/: the bootstrap CA is still there, same one.
  local pfp
  pfp=$(cp_ exec -T poller-engine cat /etc/centreon-broker/certs/ca.crt 2>/dev/null \
    | openssl x509 -noout -fingerprint -sha256 2>/dev/null | sed 's/.*=//; s/://g' | tr 'A-F' 'a-f')
  [[ -n "$pfp" && "$pfp" == "$ca_fp" ]] && record "poller CA kept after the first export (= creation answer)" ok \
    || record "poller CA kept after the first export (= creation answer)" ko "${pfp:-no ca.crt} vs ${ca_fp:0:16}"
  wait_until 300 instance_running "$POLLER_NAME" && record "poller instance running after the first export" ok \
    || record "poller instance running after the first export" ko "$(instances_dump)"
  wait_until 300 service_ready cp_ poller-engine && record "poller connected to centreon-broker:5669" ok \
    || record "poller connected to centreon-broker:5669" ko

  # CLAPI on a broker poller gives a clear, synchronous result (contracts 16.W).
  local out rc
  out=$(clapi -a APPLYCFG -v "$POLLER_NAME" 2>&1); rc=$?
  printf '%s\n' "$out" >"$LOG_DIR/clapi-applycfg.log"
  if [[ $rc == 0 ]] \
    && grep -c -F "OK: All configuration has been sent to '${POLLER_NAME}' through the central broker." <<<"$out" >/dev/null \
    && grep -c -F "OK: A reload signal has been sent to '${POLLER_NAME}' through the central broker" <<<"$out" >/dev/null; then
    record "CLAPI APPLYCFG on a broker poller: sent + reload OK, exit 0" ok
  else
    record "CLAPI APPLYCFG on a broker poller: sent + reload OK, exit 0" ko "exit $rc, see clapi-applycfg.log"
  fi
  out=$(clapi -a SENDTRAPCFG -v "$pid" 2>&1); rc=$?
  printf '%s\n' "$out" >"$LOG_DIR/clapi-sendtrapcfg.log"
  [[ $rc == 1 ]] && grep -c -F "cannot be sent through the central broker" <<<"$out" >/dev/null \
    && record "CLAPI SENDTRAPCFG on a broker poller: clear error, exit 1" ok \
    || record "CLAPI SENDTRAPCFG on a broker poller: clear error, exit 1" ko "exit $rc, see clapi-sendtrapcfg.log"
  wait_until 300 poller_capable "$uid" && record "poller capable after CLAPI APPLYCFG" ok \
    || record "poller capable after CLAPI APPLYCFG" ko "$(cbd_pollers | head -c 300)"

  # The central poller token value is in no artifact file nor container log.
  local leak=0
  grep -rqF -- "${CENTRAL_POLLER_TOKEN#*:}" "$LOG_DIR" 2>/dev/null && leak=$((leak + 1))
  cc logs --no-color 2>/dev/null | grep -F -- "${CENTRAL_POLLER_TOKEN#*:}" >/dev/null && leak=$((leak + 1))
  (( leak == 0 )) && record "central poller token in no log nor artifact file" ok \
    || record "central poller token in no log nor artifact file" ko "$leak sources"
}

# ---------- negative TLS: central cert not signed by the pollers' CA ----------

swap_central_cert() { # swap_central_cert rogue|clear (clear: cbd re-signs with its kept CA)
  docker run --rm --network none -u 0 -v gls-central_central-broker-certs:/mnt/broker-certs \
    -v "$GLS_CERTS_DIR:/certs-src:ro" -v "$GLS_DIR/scripts:/gls:ro" --entrypoint /bin/sh \
    "$REGISTRY/centreon-engine-trixie:$ENGINE_TAG" /gls/install-certs.sh "$1" \
    >>"$LOG_DIR/install-certs.log" 2>&1 && cc restart centreon-broker >/dev/null 2>&1
}

cmd_tls_negative() {
  local host=gls-hp hid sid res s el code uid fp0
  uid=$(sql centreon "SELECT uid FROM nagios_server WHERE name='${POLLER_NAME}'")
  login || { record "login" ko; return; }
  read -r hid sid <<<"$(ids "$host")"
  res="[{\"type\":\"service\",\"id\":$sid,\"parent\":{\"id\":$hid}}]"
  fp0=$(cbd_ca_fp)
  make_rogue && record "rogue CA + central-named cert generated (test only)" ok || { record "rogue PKI" ko; return; }
  swap_central_cert rogue && record "central cbd restarted with a rogue cert" ok || { record "rogue cert installed" ko; return; }
  sleep 15
  poller_capable "$uid" && record "poller refuses the rogue central (no capable stream)" ko "$(cbd_pollers | head -c 200)" \
    || record "poller refuses the rogue central (no capable stream)" ok
  s=$(date +%s)
  code=$(API_MAX_TIME=$((MAX_ERROR_DELAY + 15)) api POST /monitoring/resources/check "{\"check\":{\"is_forced\":true},\"resources\":$res}")
  el=$(( $(date +%s) - s ))
  cp "$LOG_DIR/last.json" "$LOG_DIR/tls-negative-check.json"
  if [[ "$code" == 503 || "$code" == 504 ]] && grep -qF "$POLLER_NAME" "$LOG_DIR/last.json" && (( el <= MAX_ERROR_DELAY )); then
    record "realtime on the poller rejected explicitly" ok "HTTP $code in ${el} s"
  else
    record "realtime on the poller rejected explicitly <= ${MAX_ERROR_DELAY} s" ko "HTTP $code in ${el} s: $(head -c 150 "$LOG_DIR/last.json")"
  fi
  # Restore = renewal: server pair removed, cbd signs a new one with the same CA.
  swap_central_cert clear && record "central server pair removed, cbd restarted" ok || record "central server pair removed" ko
  wait_until 300 poller_capable "$uid" && record "poller reconnected over TLS after renewal" ok || record "poller reconnected over TLS after renewal" ko
  [[ -n "$fp0" && "$(cbd_ca_fp)" == "$fp0" ]] && record "renewal kept the CA" ok "sha256 ${fp0:0:16}..." \
    || record "renewal kept the CA" ko "${fp0:0:16} -> $(cbd_ca_fp | cut -c1-16)"
}

# ---------- self-generated CA (contracts § 8) ----------

cmd_ca() {
  local uid fp0 fp1 pem out rc
  uid=$(sql centreon "SELECT uid FROM nagios_server WHERE name='${POLLER_NAME}'")
  fp0=$(cat "$LOG_DIR/broker-ca.fp" 2>/dev/null)
  [[ -n "$fp0" && "$(cbd_ca_fp)" == "$fp0" ]] && record "GET /v1/ca = CA handed out at creation" ok "sha256 ${fp0:0:16}..." \
    || record "GET /v1/ca = CA handed out at creation" ko "${fp0:-none} vs $(cbd_ca_fp)"
  cc exec -T centreon-broker test -s /etc/centreon-broker/certs/ca.key >/dev/null 2>&1 \
    && ! cbd_get /v1/ca | grep -q "PRIVATE KEY" && record "CA key kept in the cbd cert volume, never served" ok \
    || record "CA key kept in the cbd cert volume, never served" ko
  # The CA survives a cbd container recreate (it lives in central-broker-certs).
  cbd_log_files
  cc up -d --force-recreate --no-deps centreon-broker >>"$LOG_DIR/ca.log" 2>&1
  wait_until 300 poller_capable "$uid" && record "poller reconnected after a cbd recreate" ok || record "poller reconnected after a cbd recreate" ko
  fp1=$(cbd_ca_fp)
  [[ -n "$fp1" && "$fp1" == "$fp0" ]] && record "cbd recreate kept the CA" ok || record "cbd recreate kept the CA" ko "${fp0:0:16} -> ${fp1:0:16}"
  # Bootstrap with the CA from env, in a throwaway container laid out like the
  # poller (empty config, certs/ dir): right fingerprint renders a config
  # (control), wrong fingerprint exits before (fail closed).
  pem=$(cbd_get /v1/ca | jq -r '.pem // empty')
  # Internal network: no way out, but local name resolution (sudo, apt fail fast).
  docker network create --internal gls-ca-boot >/dev/null 2>&1
  local -a boot=(--network gls-ca-boot
    --tmpfs /etc/centreon-engine:mode=0777 --tmpfs /etc/centreon-broker:mode=0777
    --tmpfs /etc/centreon-broker/certs:mode=0777 --tmpfs /var/lib/centreon-engine:uid=901,gid=901,mode=0770
    --tmpfs /var/lib/centreon-engine/rw:uid=901,gid=901,mode=0770
    -e POLLER_NAME=gls-boot -e POLLER_ID=999 -e POLLER_UID=gls-boot -e CENTRAL_BROKER_HOST=centreon-broker
    -e BROKER_CA_PEM="$pem")
  docker rm -f gls-ca-boot >/dev/null 2>&1
  docker run -d --name gls-ca-boot "${boot[@]}" -e BROKER_CA_FINGERPRINT="$fp1" "$REGISTRY/centreon-engine-trixie:$ENGINE_TAG" >/dev/null 2>&1
  # Past the bootstrap = the engine reads the rendered config (the container may
  # stop later on its own: no central reachable, judged from the logs only).
  if wait_until 240 eval 'docker logs gls-ca-boot 2>&1 | grep -F "Processing object config file" >/dev/null \
       && ! docker logs gls-ca-boot 2>&1 | grep -i "fingerprint mismatch" >/dev/null'; then
    record "bootstrap accepts the CA with the right fingerprint (control)" ok
  else
    record "bootstrap accepts the CA with the right fingerprint (control)" ko "$(docker logs gls-ca-boot 2>&1 | tail -3 | tr '\n' ' ' | head -c 200)"
  fi
  docker logs gls-ca-boot >"$LOG_DIR/ca-boot-ok.log" 2>&1
  docker rm -f gls-ca-boot >/dev/null 2>&1
  out=$(timeout 300 docker run --name gls-ca-boot "${boot[@]}" -e BROKER_CA_FINGERPRINT="$(printf '0%.0s' {1..64})" \
    "$REGISTRY/centreon-engine-trixie:$ENGINE_TAG" 2>&1); rc=$?
  docker rm -f gls-ca-boot >/dev/null 2>&1
  echo "$out" >"$LOG_DIR/ca-boot-failclosed.log"
  docker network rm gls-ca-boot >/dev/null 2>&1
  [[ "$rc" != 0 && "$rc" != 124 ]] && grep -qi fingerprint <<<"$out" \
    && record "bootstrap refuses a CA with a wrong fingerprint (fail closed)" ok "exit $rc" \
    || record "bootstrap refuses a CA with a wrong fingerprint (fail closed)" ko "exit $rc: $(tail -3 <<<"$out" | tr '\n' ' ' | head -c 200)"
}

# The cbmod JSON the poller engine actually loads (the image also seeds the
# package-default central-module.json in that volume).
poller_module_json() {
  cp_ exec -T poller-engine sh -c 'f=$(grep -oE "/etc/centreon-broker/[^ \",]+\.json" /etc/centreon-engine/centengine.cfg | head -1); cat "$f"' 2>/dev/null
}

service_ready_running() { local id; id=$("$1" ps -q "$2" | head -1); [[ -n "$id" ]] && [[ "$(docker inspect -f '{{.State.Status}}' "$id")" == running ]]; }

# ---------- step 0 ----------

instances_dump() { sql centreon_storage "SELECT instance_id,name,running FROM instances" | tr '\t\n' '  '; }
instance_running() { [[ "$(sql centreon_storage "SELECT COUNT(*) FROM instances WHERE name='$1' AND running=1 AND deleted=0")" -ge 1 ]]; }
service_critical() {
  [[ "$(sql centreon_storage "SELECT COUNT(*) FROM services s JOIN hosts h ON h.host_id=s.host_id WHERE h.name='$1' AND s.description='gls-crit' AND s.state=2 AND s.last_check>0")" -ge 1 ]]
}

outbound_only() { # every non-loopback LISTEN is a failure, every established socket on a listening port too
  cp_ exec -T poller-engine cat /proc/net/tcp /proc/net/tcp6 >"$LOG_DIR/poller-proc-net-tcp.txt" 2>/dev/null || return 1
  awk '
    # 127.0.0.0/8 (incl. Docker DNS 127.0.0.11), ::1, ::ffff:127.x (little-endian hex)
    function loop(a) { return a ~ /^[0-9A-F]{6}7F$/ || a == "00000000000000000000000001000000" || a ~ /^0000000000000000FFFF0000[0-9A-F]{6}7F$/ }
    $1 ~ /^[0-9]+:$/ {
      split($2, l, ":"); split($3, r, ":"); st = $4
      if (st == "0A") { lp[l[2]] = 1; if (!loop(l[1])) { print "listen on non-loopback: " $2; bad++ } }
      else if (st == "01") { est[NR] = l[2] " " r[1] " " r[2] }
    }
    END {
      for (i in est) { split(est[i], e, " "); if (e[1] in lp && !loop(e[2])) { print "inbound: " est[i]; bad++ } if (e[3] == "1625") out++ }
      printf "outbound_5669=%d bad=%d\n", out, bad
      exit (bad > 0 || out < 1)
    }' "$LOG_DIR/poller-proc-net-tcp.txt"
}

cmd_step0() {
  local n
  n=$( { cc ps -a --format '{{.Image}}'; cp_ ps -a --format '{{.Image}}'; } | grep -cE '/centreon-gorgone[^/]*:')
  [[ "$n" == 0 ]] && record "no gorgone container" ok || record "no gorgone container" ko "$n"
  { cc ps -a --format '{{.Service}}'; cp_ ps -a --format '{{.Service}}'; } | grep -qx volumes-init \
    && record "no volumes-init in gls-central nor gls-poller (volumes seeded by the images)" ko \
    || record "no volumes-init in gls-central nor gls-poller (volumes seeded by the images)" ok
  local fm
  fm=$(docker inspect -f '{{range .Mounts}}{{.Destination}} {{end}}' "$(cc ps -q fpm)" 2>/dev/null)
  [[ -n "$fm" && " $fm" != *" /etc/centreon-engine"* && " $fm" != *" /etc/centreon-broker"* ]] \
    && record "fpm has no engine/broker config mount" ok || record "fpm has no engine/broker config mount" ko "${fm:-no fpm}"
  local ports
  ports=$(cp_ ps --format '{{.Ports}}' | tr -d '[:space:]')
  [[ "$ports" != *"->"* ]] && record "poller publishes no port" ok || record "poller publishes no port" ko "$ports"
  # Central: only httpd (API) and cbd 5669 (external pollers, contracts § 11.S2) on the host; 8099 internal.
  local pub
  pub=$(docker ps --filter label=com.docker.compose.project=gls-central --format '{{.Label "com.docker.compose.service"}} {{.Ports}}' | grep -- '->' | sort)
  if grep -q "^centreon-broker .*:${GLS_BROKER_PUBLIC_PORT:-5669}->5669/tcp" <<<"$pub" && ! grep -q -- '->8099' <<<"$pub" \
     && [[ -z "$(grep -vE '^(httpd|centreon-broker) ' <<<"$pub")" ]]; then
    record "central publishes only httpd and cbd 5669 (8099 internal)" ok
  else
    record "central publishes only httpd and cbd 5669 (8099 internal)" ko "$(tr '\n' ';' <<<"$pub" | head -c 300)"
  fi
  wait_until 300 instance_running Central && record "central engine instance running (centreon_storage.instances)" ok \
    || record "central engine instance running" ko
  wait_until 300 instance_running "$POLLER_NAME" && record "poller instance running (centreon_storage.instances)" ok \
    || record "poller instance running" ko
  wait_until 420 service_critical gls-hc && record "central check result upstream (gls-hc/gls-crit CRITICAL)" ok \
    || record "central check result upstream" ko
  wait_until 420 service_critical gls-hp && record "poller check result upstream (gls-hp/gls-crit CRITICAL)" ok \
    || record "poller check result upstream" ko
  local o
  o=$(outbound_only) && record "poller has only outbound sockets" ok "$o" || record "poller has only outbound sockets" ko "$(echo "$o" | tr '\n' ' ')"
  # Delivered cbmod config (not the bootstrap): gRPC TLS with the CA, remote actions, no escape hatch.
  local mod
  mod=$(poller_module_json)
  if jq -e '.centreonBroker as $b | ($b.remote_actions == "yes") and (($b.remote_actions_insecure // "no") != "yes")
        and ([$b.output[]? | select(.type == "bbdo_client" and .encryption == "yes" and (.ca_certificate // "") != "")] | length > 0)' <<<"$mod" >/dev/null 2>&1; then
    record "poller cbmod: gRPC TLS + CA, remote_actions, no insecure" ok
  else
    record "poller cbmod: gRPC TLS + CA, remote_actions, no insecure" ko "$(head -c 300 <<<"$mod")"
  fi
}

# ---------- criterion 1: realtime ----------

ids() { # ids <host> -> "host_id service_id"
  sql centreon_storage "SELECT s.host_id, s.service_id FROM services s JOIN hosts h ON h.host_id=s.host_id WHERE h.name='$1' AND s.description='gls-crit'" | head -1
}

realtime() { # realtime <target> <label> <api path> <json> <log pattern>
  local t0 code start end
  t0=$(now); start=$(date +%s)
  code=$(api POST "$3" "$4")
  end=$(date +%s)
  if [[ "$code" != 2* ]]; then
    record "$1: $2 API" ko "HTTP $code $(head -c 200 "$LOG_DIR/last.json")"; return
  fi
  if wait_log "$1" "$t0" "$5" 30; then
    record "$1: $2 in centengine.log" ok "HTTP $code in $((end - start)) s, log <= 30 s"
  else
    record "$1: $2 in centengine.log" ko "HTTP $code, no '$5' in 30 s"
  fi
}

cmd_c1() {
  local target=${1:?central|poller} host hid sid res
  host=$(target_host "$target")
  login || { record "login" ko; return; }
  read -r hid sid <<<"$(ids "$host")"
  [[ -n "${sid:-}" ]] || { record "$target: resource ids" ko; return; }
  res="[{\"type\":\"service\",\"id\":$sid,\"parent\":{\"id\":$hid}}]"
  realtime "$target" "forced check" /monitoring/resources/check \
    "{\"check\":{\"is_forced\":true},\"resources\":$res}" "EXTERNAL COMMAND: SCHEDULE_FORCED_SVC_CHECK;$host;gls-crit;"
  local s e
  s=$(date -u +%Y-%m-%dT%H:%M:%S+00:00); e=$(date -u -d '+1 hour' +%Y-%m-%dT%H:%M:%S+00:00)
  realtime "$target" "downtime" /monitoring/resources/downtime \
    "{\"downtime\":{\"start_time\":\"$s\",\"end_time\":\"$e\",\"is_fixed\":true,\"duration\":3600,\"comment\":\"gls e2e\",\"with_services\":false},\"resources\":$res}" \
    "EXTERNAL COMMAND: SCHEDULE_SVC_DOWNTIME;$host;gls-crit;"
  realtime "$target" "acknowledgement" /monitoring/resources/acknowledge \
    "{\"acknowledgement\":{\"comment\":\"gls e2e\",\"with_services\":false,\"is_notify_contacts\":false,\"is_persistent_comment\":true,\"is_sticky\":true},\"resources\":$res}" \
    "EXTERNAL COMMAND: ACKNOWLEDGE_SVC_PROBLEM;$host;gls-crit;"
}

# ---------- criterion 2: export + reload ----------

cmd_c2() {
  local target=${1:?central|poller} pid fn svc marker t0 code started_before started_after window
  pid=$(target_poller_id "$target")
  read -r fn svc <<<"$(target_container "$target")"
  login || { record "login" ko; return; }
  marker="gls-marker-$(date +%s)"
  add_host "$marker" "$(sql centreon "SELECT name FROM nagios_server WHERE id=$pid")"
  started_before=$(docker inspect -f '{{.State.StartedAt}}' "$("$fn" ps -q "$svc")")
  local w0 r0
  if [[ "$target" == central ]]; then w0=$(cbd_own_writes); r0=$(cbd_reloads); fi
  t0=$(now)
  code=$(api GET "/configuration/monitoring-servers/$pid/generate-and-reload")
  [[ "$code" == 204 ]] && record "$target: generate-and-reload API" ok "HTTP $code" \
    || record "$target: generate-and-reload API" ko "HTTP $code $(head -c 200 "$LOG_DIR/last.json")"
  if wait_log "$target" "$t0" "Reload configuration finished." 120; then
    window=$(engine_logs "$target" "$t0" -t)
    echo "$window" >"$LOG_DIR/c2-$target-window.log"
    record "$target: reload finished after T0" ok "$(grep -F 'Reload configuration finished.' <<<"$window" | tail -1 | cut -c1-30)"
    grep -qF "Starting to reload configuration." <<<"$window" && grep -qF "Configuration reloaded, main loop continuing." <<<"$window" \
      && record "$target: reload start + success lines" ok || record "$target: reload start + success lines" ko
    grep -qE '\[config\] \[error\]|Error: ' <<<"$window" \
      && record "$target: no config error in the window" ko "$(grep -E '\[config\] \[error\]|Error: ' <<<"$window" | head -2 | tr '\n' ' ')" \
      || record "$target: no config error in the window" ok
  else
    record "$target: reload finished after T0" ko "no 'Reload configuration finished.' in 120 s"
  fi
  "$fn" exec -T "$svc" grep -q "host_name *$marker" /etc/centreon-engine/hosts.cfg \
    && record "$target: marker host in the poller hosts.cfg" ok "$marker" || record "$target: marker host in the poller hosts.cfg" ko "$marker"
  wait_until 120 eval "[[ \$(sql centreon_storage \"SELECT COUNT(*) FROM hosts WHERE name='$marker' AND enabled=1\") -ge 1 ]]" \
    && record "$target: marker host in realtime (centreon_storage.hosts)" ok || record "$target: marker host in realtime" ko
  started_after=$(docker inspect -f '{{.State.StartedAt}}' "$("$fn" ps -q "$svc")")
  [[ "$started_before" == "$started_after" ]] && record "$target: reload without container restart" ok \
    || record "$target: reload without container restart" ko "$started_before -> $started_after"
  if [[ "$target" == central ]]; then check_cbd_own_config "$target" "$w0" "$r0"; fi
}

# ---------- criterion 3: disconnected poller ----------

disrupt() {
  local cid; cid=$(cp_ ps -q poller-engine)
  case $1 in
    stop) cp_ stop -t 10 poller-engine ;;
    partition) docker network disconnect gls-wan "$cid" ;;
    pause) docker pause "$cid" ;;
  esac
}
restore() {
  local cid; cid=$(cp_ ps -a -q poller-engine)
  case $1 in
    stop) cp_ start poller-engine ;;
    partition) docker network connect gls-wan "$cid" ;;
    pause) docker unpause "$cid" ;;
  esac
}

is_explicit_error() { # is_explicit_error <mode> <check|reload> <HTTP code> (body in last.json)
  # Decision 1: explicit error, never 2xx, body naming the poller, <= 30 s (checked by the caller).
  # contracts § 4: realtime NOT_CONNECTED=503, TIMEOUT=504 (any mode); 502 = central cbd unreachable.
  if [[ "$2" == check ]]; then
    [[ "$3" == 503 || "$3" == 504 ]] && grep -qF "$POLLER_NAME" "$LOG_DIR/last.json"
    return
  fi
  # Export path: codes not pinned yet (web-sender), any non-2xx except 502 naming the poller.
  [[ "$3" != 2* && "$3" != 502 && "$3" != 000 ]] && grep -qF "$POLLER_NAME" "$LOG_DIR/last.json"
}

cmd_c3() {
  local mode=${1:?stop|partition|pause} host hid sid res t_dis s e code el
  host=gls-hp
  login || { record "login" ko; return; }
  read -r hid sid <<<"$(ids "$host")"
  res="[{\"type\":\"service\",\"id\":$sid,\"parent\":{\"id\":$hid}}]"
  service_ready cp_ poller-engine || { record "$mode: poller connected before" ko; return; }
  # Window of the commands sent while disconnected, by their own timestamp
  # argument (the web puts time() in it): a command sent just before, in the
  # same second as the disruption, must not count as a replay.
  sleep 2
  local dis_epoch restore_epoch replayed
  t_dis=$(now); dis_epoch=$(date +%s)
  disrupt "$mode"
  for what in check reload; do
    s=$(date +%s)
    if [[ $what == check ]]; then
      code=$(API_MAX_TIME=$((MAX_ERROR_DELAY + 15)) api POST /monitoring/resources/check "{\"check\":{\"is_forced\":true},\"resources\":$res}")
    else
      code=$(API_MAX_TIME=$((MAX_ERROR_DELAY + 15)) api GET "/configuration/monitoring-servers/$(poller_id)/generate-and-reload")
    fi
    e=$(date +%s); el=$((e - s))
    cp "$LOG_DIR/last.json" "$LOG_DIR/c3-$mode-$what.json"
    if is_explicit_error "$mode" "$what" "$code" && (( el <= MAX_ERROR_DELAY )); then
      record "$mode: $what rejected explicitly" ok "HTTP $code in ${el} s: $(head -c 150 "$LOG_DIR/last.json")"
    else
      record "$mode: $what rejected explicitly <= ${MAX_ERROR_DELAY} s" ko "HTTP $code in ${el} s: $(head -c 150 "$LOG_DIR/last.json")"
    fi
  done
  restore_epoch=$(date +%s)
  restore "$mode"
  wait_until 180 service_ready cp_ poller-engine && record "$mode: poller reconnected" ok || record "$mode: poller reconnected" ko
  sleep 30
  replayed=$(engine_logs poller "$t_dis" | grep -oE "EXTERNAL COMMAND: SCHEDULE_FORCED_SVC_CHECK;$host;gls-crit;[0-9]+" \
    | awk -F';' -v a="$dis_epoch" -v b="$restore_epoch" '$NF >= a && $NF < b' | head -3 | tr '\n' ' ')
  [[ -n "$replayed" ]] && record "$mode: rejected command not replayed" ko "$replayed" \
    || record "$mode: rejected command not replayed" ok
  realtime poller "$mode: forced check after reconnect" /monitoring/resources/check \
    "{\"check\":{\"is_forced\":true},\"resources\":$res}" "EXTERNAL COMMAND: SCHEDULE_FORCED_SVC_CHECK;$host;gls-crit;"
}

# ---------- state volumes (contracts § 7) ----------

engine_layout() { # engine_layout <compose fn> <service>: prints the retention path, fails with a reason
  "$1" exec -T "$2" sh -c '
    m=/proc/mounts
    grep -q " /var/lib/centreon-engine " $m || { echo "no state volume on /var/lib/centreon-engine"; exit 1; }
    grep -q " /var/lib/centreon-engine/rw tmpfs " $m || { echo "rw is not a tmpfs"; exit 1; }
    ! grep -q " /var/log/centreon-engine " $m || { echo "/var/log/centreon-engine is still a mount"; exit 1; }
    test -p /var/lib/centreon-engine/rw/centengine.cmd || { echo "no command FIFO in rw"; exit 1; }
    grep -h "state_retention_file" /etc/centreon-engine/centengine.cfg | grep -oE "/[^\" ,]+" | head -1' 2>&1
}

svc_downtime_after() { # svc_downtime_after <host> <epoch>: status newer than epoch, still in downtime
  [[ "$(sql centreon_storage "SELECT COUNT(*) FROM services s JOIN hosts h ON h.host_id=s.host_id WHERE h.name='$1' AND s.description='gls-crit' AND s.last_check>$2 AND s.scheduled_downtime_depth>0")" -ge 1 ]]
}

state_files() { # state_files <volume>: listing of a stopped engine's state volume
  docker run --rm --network none -u 0 -v "$1:/s:ro" --entrypoint /bin/ls "$REGISTRY/centreon-engine-trixie:$ENGINE_TAG" -la /s 2>&1
}

cmd_state() {
  local host=gls-hp hid sid res uid out t s e code old new t_re vol files fn svc
  uid=$(sql centreon "SELECT uid FROM nagios_server WHERE name='${POLLER_NAME}'")
  login || { record "login" ko; return; }
  read -r hid sid <<<"$(ids "$host")"
  res="[{\"type\":\"service\",\"id\":$sid,\"parent\":{\"id\":$hid}}]"

  # Layout: state volume, rw on tmpfs with the FIFO, no log volume, retention in the state volume.
  for t in central poller; do
    read -r fn svc <<<"$(target_container "$t")"
    if out=$(engine_layout "$fn" "$svc") && [[ "$out" == /var/lib/centreon-engine/* ]]; then
      record "$t: state volume, rw tmpfs, no log volume, retention in the state volume" ok "$out"
    else
      record "$t: state volume, rw tmpfs, no log volume, retention in the state volume" ko "$(tr '\n' ' ' <<<"$out")"
    fi
  done
  out=$(cc exec -T centreon-broker sh -c 'grep -q " /var/lib/centreon-broker " /proc/mounts && test -w /var/lib/centreon-broker && cat /etc/centreon-broker/central-broker.json' 2>/dev/null \
    | jq -r '.centreonBroker.cache_directory // empty' 2>/dev/null)
  [[ "${out%/}" == /var/lib/centreon-broker ]] && record "central cbd: cache_directory on central-broker-state" ok "$out" \
    || record "central cbd: cache_directory on central-broker-state" ko "cache_directory=${out:-none} or not a writable mount"

  # Retention survives a recreate: downtime set, container recreated, the new
  # engine reports the service still in downtime.
  s=$(date -u +%Y-%m-%dT%H:%M:%S+00:00); e=$(date -u -d '+2 hour' +%Y-%m-%dT%H:%M:%S+00:00); t=$(now)
  code=$(api POST /monitoring/resources/downtime \
    "{\"downtime\":{\"start_time\":\"$s\",\"end_time\":\"$e\",\"is_fixed\":true,\"duration\":7200,\"comment\":\"gls retention\",\"with_services\":false},\"resources\":$res}")
  if [[ "$code" == 2* ]] && wait_log poller "$t" "EXTERNAL COMMAND: SCHEDULE_SVC_DOWNTIME;$host;gls-crit;" 30; then
    record "retention: downtime set on the poller" ok "HTTP $code"
  else
    record "retention: downtime set on the poller" ko "HTTP $code"; return
  fi
  old=$(cp_ ps -q poller-engine)
  # The recreate drops the container logs: keep them for the artifact.
  cp_ logs --no-color --timestamps poller-engine >"$LOG_DIR/poller-before-recreate.log" 2>&1
  # retention.dat is written at shutdown: stop cleanly first (exit 0, not a SIGKILL).
  cp_ stop -t 60 poller-engine >>"$LOG_DIR/state.log" 2>&1
  code=$(docker inspect -f '{{.State.ExitCode}}' "$old" 2>/dev/null)
  [[ "$code" == 0 ]] && record "retention: poller engine stopped cleanly" ok "exit $code" \
    || record "retention: poller engine stopped cleanly" ko "exit ${code:-?}"
  ( set -a; . "$LOG_DIR/poller.env"; set +a; cp_ up -d --force-recreate -t 60 poller-engine ) >>"$LOG_DIR/state.log" 2>&1
  t_re=$(date +%s); new=$(cp_ ps -q poller-engine)
  [[ -n "$new" && "$new" != "$old" ]] && record "retention: poller-engine recreated" ok "${old:0:12} -> ${new:0:12}" \
    || record "retention: poller-engine recreated" ko "${old:0:12} -> ${new:0:12}"
  wait_until 300 poller_capable "$uid" && record "retention: poller reconnected after recreate" ok \
    || { record "retention: poller reconnected after recreate" ko; return; }
  cp_ exec -T poller-engine grep -qF "gls retention" /var/lib/centreon-engine/retention.dat \
    && record "retention: downtime in retention.dat on the state volume" ok || record "retention: downtime in retention.dat on the state volume" ko
  api POST /monitoring/resources/check "{\"check\":{\"is_forced\":true},\"resources\":$res}" >/dev/null
  wait_until 240 svc_downtime_after "$host" "$t_re" \
    && record "retention: service still in downtime after recreate (fresh status)" ok \
    || record "retention: service still in downtime after recreate (fresh status)" ko "$(sql centreon_storage "SELECT s.last_check, s.scheduled_downtime_depth FROM services s JOIN hosts h ON h.host_id=s.host_id WHERE h.name='$host' AND s.description='gls-crit'")"

  # cbmod queue: central cbd down, poller stopped cleanly -> unacked events in
  # <cache_directory>/<broker_name>.{memory,queue}.<output> on the state volume.
  local mod bname cdir qre
  mod=$(poller_module_json)
  bname=$(jq -r '.centreonBroker.broker_name // empty' <<<"$mod" 2>/dev/null)
  cdir=$(jq -r '.centreonBroker.cache_directory // empty' <<<"$mod" 2>/dev/null)
  [[ "${cdir%/}" == /var/lib/centreon-engine && -n "$bname" ]] \
    && record "queue: poller cbmod cache_directory on the state volume" ok "$cdir, broker_name $bname" \
    || { record "queue: poller cbmod cache_directory on the state volume" ko "cache_directory=${cdir:-none} broker_name=${bname:-none}"; return; }
  qre="${bname//./\\.}\\.(memory|queue)\\."
  vol=gls-poller_poller-engine-state
  cc stop -t 30 centreon-broker >>"$LOG_DIR/state.log" 2>&1
  sleep 20
  cp_ stop -t 60 poller-engine >>"$LOG_DIR/state.log" 2>&1
  files=$(state_files "$vol"); echo "$files" >"$LOG_DIR/state-queue-ls.txt"
  grep -qE " $qre" <<<"$files" \
    && record "queue: cbmod failover files in poller-engine-state while the central is down" ok "$(grep -oE "$qre[^ ]+" <<<"$files" | tr '\n' ' ')" \
    || record "queue: cbmod failover files in poller-engine-state while the central is down" ko "$(tr '\n' ' ' <<<"$files" | head -c 300)"
  cc start centreon-broker >>"$LOG_DIR/state.log" 2>&1
  cp_ start poller-engine >>"$LOG_DIR/state.log" 2>&1
  wait_until 300 poller_capable "$uid" && record "queue: poller reconnected after the central restart" ok \
    || { record "queue: poller reconnected after the central restart" ko; return; }
  wait_until 180 eval '! cp_ exec -T poller-engine ls /var/lib/centreon-engine 2>/dev/null | grep -qE "^$qre"' \
    && record "queue: failover files drained after reconnect" ok \
    || record "queue: failover files drained after reconnect" ko "$(cp_ exec -T poller-engine ls -la /var/lib/centreon-engine 2>&1 | tr '\n' ' ' | head -c 300)"
}

# ---------- plugins.json ----------

pkg_ok() { cp_ exec -T poller-engine dpkg-query -W -f '${Status}' "$1" 2>/dev/null | grep -q 'install ok installed'; }

plugin_result() { cbd_pollers | jq -c --arg u "$1" '.pollers[] | select(.poller_id == $u) | .plugins // empty' 2>/dev/null; }
plugin_done() { # plugin_done <uid> <T0> [previous deployment id]: a final plugin result of a new deployment (contracts § 10.C)
  plugin_result "$1" | jq -e --argjson t "$2" --arg prev "${3:-}" \
    '.updated_at >= $t and .status != "RUNNING" and (.deployment_id // "") != "" and .deployment_id != $prev' >/dev/null 2>&1
}
deploy_plugins() { # deploy_plugins <pid> <plugins.json>: legacy generate, add plugins.json, move, reload
  # OSS web does not generate plugins.json (module hook): drop one into the
  # generated files between "generate" and "move", like a module would.
  # Generation wipes the cache dir, hence the legacy chain, not generate-and-reload.
  legacy_xml generateFiles.php "generate=true&debug=true&poller=$1" || { echo "generate: $(head -c 200 "$LOG_DIR/legacy-generateFiles.xml")"; return 1; }
  printf '%s\n' "$2" | cc exec -T -u www-data fpm sh -c 'cat > "/var/cache/centreon/config/engine/$0/plugins.json"' "$1"
  legacy_xml moveFiles.php "poller=$1" || { echo "move: $(head -c 200 "$LOG_DIR/legacy-moveFiles.xml")"; return 1; }
  legacy_xml restartPollers.php "mode=1&poller=$1" || { echo "reload: $(head -c 200 "$LOG_DIR/legacy-restartPollers.xml")"; return 1; }
}

cmd_plugins() {
  local pkg="${GLS_PLUGIN_PKG:-centreon-plugin-applications-protocol-ftp}" bad=centreon-plugin-gls-does-not-exist
  local pid uid t0 res did err
  pid=$(poller_id); uid=$(sql centreon "SELECT uid FROM nagios_server WHERE id=$pid")
  login || { record "login" ko; return; }

  # No plugins.json watcher (contracts § 10.S2; 46-custom-deps-watcher is out of scope). An empty listing (exec failed) is a ko.
  cp_ exec -T poller-engine sh -c 'for f in /proc/[0-9]*/cmdline; do tr "\0" " " <"$f"; echo; done 2>/dev/null' >"$LOG_DIR/plugins-procs.log"
  if ! grep -q centengine "$LOG_DIR/plugins-procs.log"; then
    record "plugins: no plugins.json watcher process in the poller" ko "no process list"
  elif grep -E 'inotifywait.*plugins|45-plugin-watcher' "$LOG_DIR/plugins-procs.log" >"$LOG_DIR/plugins-watcher.log"; then
    record "plugins: no plugins.json watcher process in the poller" ko "$(head -c 200 "$LOG_DIR/plugins-watcher.log")"
  else
    record "plugins: no plugins.json watcher process in the poller" ok
  fi
  local cd
  cd=$(cp_ exec -T poller-engine ls -1 /usr/local/lib/centreon-engine/container.d/ 2>/dev/null)
  [[ -n "$cd" ]] && ! grep -q '^45-plugin-watcher' <<<"$cd" \
    && record "plugins: no 45-plugin-watcher in container.d" ok || record "plugins: no 45-plugin-watcher in container.d" ko "$(tr '\n' ' ' <<<"$cd" | head -c 200)"
  cp_ exec -T poller-engine sh -c 'tr "\0" "\n" </proc/1/environ | grep -q "^CENTREON_PLUGINS_INSTALL=."' \
    && record "plugins: CENTREON_PLUGINS_INSTALL set in the engine env" ok || record "plugins: CENTREON_PLUGINS_INSTALL set in the engine env" ko

  pkg_ok "$pkg" && { record "$pkg absent from the image before deploy" ko "already installed"; return; }
  record "$pkg absent from the image before deploy" ok

  # Good package: installed by the cbmod hook, result INSTALLED through cbd.
  t0=$(date +%s)
  err=$(deploy_plugins "$pid" "{\"$pkg\": \"\"}") && record "plugins: deploy with $pkg (generate, move, reload: statuscode 0)" ok \
    || { record "plugins: deploy with $pkg (generate, move, reload: statuscode 0)" ko "$err"; return; }
  wait_until 60 eval "cp_ exec -T poller-engine grep -qF '$pkg' /etc/centreon-engine/plugins.json" \
    && record "plugins.json delivered to the poller" ok || { record "plugins.json delivered to the poller" ko; return; }
  wait_until 600 pkg_ok "$pkg" && record "$pkg installed on the poller (dpkg-query)" ok \
    || record "$pkg installed on the poller (dpkg-query)" ko
  if wait_until 600 plugin_done "$uid" "$t0"; then
    res=$(plugin_result "$uid"); echo "$res" >"$LOG_DIR/plugins-result-1.json"
    jq -e --arg p "$pkg" '.status == "INSTALLED" and (.deployment_id // "") != "" and any(.packages[]; .name == $p and .status == "installed")' <<<"$res" >/dev/null \
      && record "plugins: cbd reports INSTALLED with $pkg installed" ok "deployment $(jq -r .deployment_id <<<"$res")" \
      || record "plugins: cbd reports INSTALLED with $pkg installed" ko "$(head -c 300 <<<"$res")"
    did=$(jq -r '.deployment_id // empty' <<<"$res")
    [[ -n "$did" && "$(cbd_get "/v1/deployments/$did" | jq -r '.plugins.status // empty' 2>/dev/null)" == INSTALLED ]] \
      && record "plugins: GET /v1/deployments/{id} carries the same result" ok \
      || record "plugins: GET /v1/deployments/{id} carries the same result" ko "$(cbd_get "/v1/deployments/$did" | head -c 300)"
  else
    record "plugins: cbd reports INSTALLED with $pkg installed" ko "no final result after T0: $(plugin_result "$uid" | head -c 300)"
  fi

  # Failing package: reported failed, the deployment is not broken.
  t0=$(date +%s)
  err=$(deploy_plugins "$pid" "{\"$pkg\": \"\", \"$bad\": \"\"}") && record "plugins: deploy with a failing package still succeeds (statuscode 0)" ok \
    || { record "plugins: deploy with a failing package still succeeds (statuscode 0)" ko "$err"; return; }
  if wait_until 600 plugin_done "$uid" "$t0" "$did"; then
    res=$(plugin_result "$uid"); echo "$res" >"$LOG_DIR/plugins-result-2.json"
    jq -e --arg p "$pkg" --arg b "$bad" '.status == "PARTIAL" and any(.packages[]; .name == $b and .status == "failed") and any(.packages[]; .name == $p and .status == "installed")' <<<"$res" >/dev/null \
      && record "plugins: cbd reports PARTIAL with $bad failed" ok "$(jq -r '[.packages[] | select(.status == "failed") | .message] | first // ""' <<<"$res" | head -c 100)" \
      || record "plugins: cbd reports PARTIAL with $bad failed" ko "$(head -c 300 <<<"$res")"
  else
    record "plugins: cbd reports PARTIAL with $bad failed" ko "no final result after T0: $(plugin_result "$uid" | head -c 300)"
  fi
  did=$(plugin_result "$uid" | jq -r '.deployment_id // empty')
  pkg_ok "$pkg" && record "plugins: $pkg still installed after the failing deploy" ok || record "plugins: $pkg still installed after the failing deploy" ko
  poller_capable "$uid" && record "plugins: poller still capable after the failing deploy" ok \
    || record "plugins: poller still capable after the failing deploy" ko "$(cbd_pollers | head -c 300)"

  # Restore: later steps recreate the poller, whose boot install reads plugins.json.
  t0=$(date +%s)
  err=$(deploy_plugins "$pid" "{\"$pkg\": \"\"}") || { record "plugins: restore deploy without $bad" ko "$err"; return; }
  wait_until 600 plugin_done "$uid" "$t0" "$did" && [[ "$(plugin_result "$uid" | jq -r .status)" == INSTALLED ]] \
    && record "plugins: restore deploy without $bad, back to INSTALLED" ok \
    || record "plugins: restore deploy without $bad, back to INSTALLED" ko "$(plugin_result "$uid" | head -c 300)"
}

# ---------- modules: LM, PPM, autodiscovery, ITEE on the light Central (phase 3 P0, contracts § 12.W-P0) ----------

MOD_NAMES="centreon-license-manager centreon-pp-manager centreon-autodiscovery-server centreon-it-edition-extensions"
MOD_RELEASE_RE="${GLS_MOD_RELEASE_RE:-^27\.01\.[0-9]+$}"   # all 4 modules on the 27.01 line
MOD_AUTODISCO_DIR=/usr/share/centreon/www/modules/centreon-autodiscovery-server
MOD_LICENSED="centreon-autodiscovery-server centreon-it-edition-extensions"
MOD_LICENSE_DIR=/etc/centreon/license.d
MOD_LICENSE_FILE=epp.license   # CI license, not machine-locked: autodiscovery, PPM, ITEE
MOD_IMAGE="${GLS_MODULES_IMAGE:-${REGISTRY}/centreon-modules-trixie:27.01-unstable}"
MOD_IMAGE_DIGEST=""
MOD_JAR="$PRIV_DIR/session.cookies"   # session id: never in $LOG_DIR

ui_login() { # legacy session cookie (internal.php, main.php)
  rm -f "$MOD_JAR"
  curl -s -o /dev/null -c "$MOD_JAR" -H 'Content-Type: application/json' \
    -d "{\"login\":\"admin\",\"password\":\"${ADMIN_PW}\"}" \
    "http://127.0.0.1:${HTTPD_PORT}/centreon/api/latest/authentication/providers/configurations/local"
  [[ -s "$MOD_JAR" ]]
}
ui_get() { # ui_get <path> -> HTTP code, body in $PRIV_DIR/ui.out
  curl -s -o "$PRIV_DIR/ui.out" -w '%{http_code}' -b "$MOD_JAR" --max-time 60 "http://127.0.0.1:${HTTPD_PORT}$1"
}
module_license() { # module_license <module>: is_valid of its license block (true/false/none)
  # Not "// none": jq's alternative operator also replaces false.
  jq -r --arg m "$1" '[.. | objects | select(((.id? // .name? // "") == $m) and has("license"))][0].license
    | if type == "object" and has("is_valid") then (.is_valid | tostring) else "none" end' \
    "$PRIV_DIR/ui.out" 2>/dev/null
}
licenses_state() { # "<module>=<is_valid> ..." for the licensed modules, from internal.php
  local code m out=""
  code=$(ui_get '/centreon/api/internal.php?object=centreon_module&action=list&types[]=module')
  [[ "$code" == 200 ]] || { echo "HTTP $code"; return 1; }
  for m in $MOD_LICENSED; do out+="$m=$(module_license "$m") "; done
  echo "${out% }"
}
licenses_are() { [[ "$(licenses_state)" == "$(printf "%s=$1 " $MOD_LICENSED | sed 's/ $//')" ]]; }

license_install() { # epp.license from the modules image into fpm, container to container (tar stream)
  local ref c rc=1
  docker pull --quiet "$MOD_IMAGE" >/dev/null 2>&1 || return 1
  ref=$(docker inspect -f '{{index .RepoDigests 0}}' "$MOD_IMAGE" 2>/dev/null) || return 1
  MOD_IMAGE_DIGEST=${ref#*@}
  c=$(docker create "$ref" 2>/dev/null) || return 1
  if docker cp "$c:$MOD_LICENSE_DIR/$MOD_LICENSE_FILE" - 2>/dev/null \
       | docker cp - "$(cc ps -q fpm):$MOD_LICENSE_DIR/" 2>/dev/null; then
    cc exec -T -u root fpm sh -c 'chown www-data: "$0" && chmod 0640 "$0" && test -s "$0"' "$MOD_LICENSE_DIR/$MOD_LICENSE_FILE" && rc=0
  fi
  docker rm "$c" >/dev/null 2>&1
  return $rc
}

gorgone_procs() { # gorgoned processes in every container of the gls projects (cmdline dumps grepped here)
  local c
  for c in $(docker ps -q --filter label=com.docker.compose.project=gls-central) \
           $(docker ps -q --filter label=com.docker.compose.project=gls-poller); do
    docker exec "$c" sh -c 'for f in /proc/[0-9]*/cmdline; do tr "\0" " " <"$f"; echo; done 2>/dev/null' 2>/dev/null
  done | grep -c 'gorgoned'
}

cmd_modules() {
  login || { record "login" ko; return; }
  local m row code st n

  # The 4 modules, installed by the container flow (installBakedModules.php).
  for m in $MOD_NAMES; do
    row=$(sql centreon "SELECT mod_release FROM modules_informations WHERE name='$m'")
    [[ "$row" =~ $MOD_RELEASE_RE ]] \
      && record "modules: $m installed" ok "$row" || record "modules: $m installed" ko "${row:-absent}"
  done
  # autodiscovery ships SourceGuardian-encoded: count PHP files whose head calls sg_load
  # (counts only, no file content printed).
  st=$(cc exec -T fpm sh -c 'find "$0" -name "*.php" -type f | { n=0; e=0; while IFS= read -r f; do
      n=$((n+1)); head -c 1024 "$f" | grep -c "sg_load" >/dev/null && e=$((e+1)); done; echo "$e $n"; }' \
      "$MOD_AUTODISCO_DIR" 2>/dev/null)
  [[ "$st" =~ ^([0-9]+)\ ([0-9]+)$ && ${BASH_REMATCH[1]} -gt 0 && ${BASH_REMATCH[1]} == "${BASH_REMATCH[2]}" ]] \
    && record "modules: autodiscovery is SourceGuardian-encoded" ok "${st%% *}/${st##* } php files" \
    || record "modules: autodiscovery is SourceGuardian-encoded" ko "${st:-no answer}"

  ui_login && record "modules: UI session login" ok || { record "modules: UI session login" ko; return; }
  code=$(ui_get '/centreon/main.php?p=62001')
  [[ "$code" == 200 ]] && record "modules: PPM page (Monitoring Connectors)" ok "HTTP $code" \
    || record "modules: PPM page (Monitoring Connectors)" ko "HTTP $code"

  # No license yet: LM answers cleanly (is_valid=false), and the licensed autodiscovery
  # API refuses with an explicit 401, not a 500. Only is_valid is ever printed.
  st=$(licenses_state)
  licenses_are false && record "modules: no license, LM answers is_valid=false (no 500)" ok "$st" \
    || record "modules: no license, LM answers is_valid=false (no 500)" ko "$st"
  code=$(api GET /auto-discovery/jobs)
  [[ "$code" == 401 ]] && jq -e '.message | test("license"; "i")' "$LOG_DIR/last.json" >/dev/null 2>&1 \
    && record "modules: no license, autodiscovery API answers 401 (license not valid)" ok \
    || record "modules: no license, autodiscovery API answers 401 (license not valid)" ko "HTTP $code $(jq -c . "$LOG_DIR/last.json" 2>/dev/null | head -c 200)"

  # CI license copied from the modules image; LM must then report it valid.
  if license_install; then
    record "modules: CI license copied from centreon-modules (by digest)" ok "${MOD_IMAGE_DIGEST:0:19}..."
    if wait_until 60 licenses_are true; then
      record "modules: LM reports the license valid (autodiscovery, ITEE)" ok "$(licenses_state)"
    else
      # Not verified upstream whether LM rereads license.d per request: restart fpm once (12.W-P0).
      cc restart fpm >/dev/null 2>&1; wait_until 300 service_ready cc fpm; ui_login
      wait_until 60 licenses_are true \
        && record "modules: LM reports the license valid (autodiscovery, ITEE)" ok "after an fpm restart: $(licenses_state)" \
        || record "modules: LM reports the license valid (autodiscovery, ITEE)" ko "$(licenses_state)"
    fi
  else
    record "modules: CI license copied from centreon-modules (by digest)" ko "$MOD_IMAGE"
  fi
  code=$(api GET /auto-discovery/jobs)
  [[ "$code" == 200 ]] && jq -e '.result == [] and .meta.total == 0' "$LOG_DIR/last.json" >/dev/null 2>&1 \
    && record "modules: licensed, autodiscovery job list API (empty)" ok "HTTP $code" \
    || record "modules: licensed, autodiscovery job list API (empty)" ko "HTTP $code $(jq -c . "$LOG_DIR/last.json" 2>/dev/null | head -c 200)"

  # Still no gorgone process anywhere.
  n=$(gorgone_procs)
  [[ "$n" == 0 ]] && record "modules: no gorgone process in any gls container" ok || record "modules: no gorgone process in any gls container" ko "$n"
  rm -f "$MOD_JAR" "$PRIV_DIR/ui.out"
}

# ---------- disco: host discovery without gorgone (phase 3 P2, contracts § 12.M, fixture phase3-p2) ----------

DISCO_STUB=/usr/lib/centreon/plugins/gls_disco_stub
DISCO_MARKER=GLS_SECRET_MARKER

disco_fixture() { # stub pluginpack / provider / command, ids 9001 (fixture § 3)
  sql centreon "
    INSERT IGNORE INTO mod_ppm_icons (icon_id, icon_file) VALUES (9001, NULL);
    INSERT IGNORE INTO mod_ppm_categories (id, name, slug) VALUES (9001, 'GLS stub', 'gls-stub');
    INSERT IGNORE INTO mod_ppm_pluginpack (pluginpack_id, name, slug, version, status, discovery_category_id, icon, complete)
      VALUES (9001, 'GLS discovery stub', 'gls-disco-stub', '1.0.0', 'installed', 9001, 9001, 1);
    INSERT IGNORE INTO host (host_id, host_name, host_alias, host_register, host_activate)
      VALUES (9001, 'gls-disco-stub-tpl', 'GLS discovery stub template', '0', '1');
    INSERT IGNORE INTO command (command_id, command_name, command_line, command_type)
      VALUES (9001, 'gls-disco-stub', '\$_PROGRAM\$ \$_STUBARGS\$', 4);
    INSERT IGNORE INTO mod_host_disco_provider_type (id, name, encryption_salt) VALUES (9001, 'gls-stub', 'gls-stub');
    INSERT IGNORE INTO mod_host_disco_provider
      (id, pluginpack_id, version, name, slug, description, type_id, command_id, need_proxy, host_template_id, uuid_attributes, parameters_template)
      VALUES (9001, 9001, '3.1', 'GLS discovery stub', 'gls-disco-stub', 'PoC stub', 9001, 9001, 0, 9001, '[\"name\",\"ip\"]',
        '[{\"name\":\"program\",\"value\":\"\"},{\"name\":\"stubargs\",\"value\":\"\"}]');" \
    >>"$LOG_DIR/disco.log" 2>&1
  [[ "$(sql centreon "SELECT COUNT(*) FROM mod_host_disco_provider WHERE id=9001")" == 1 ]]
}
disco_body() { # disco_body <case> <program> <args> <poller id>: API v2 job body (fixture § 4)
  jq -nc --arg a "gls-p2-$1" --arg p "$2" --arg s "$3" --argjson id "$4" '{
    alias: $a, execution_mode: 0, analysis_mode: 0, credential_id: null, provider_id: 9001,
    monitoring_server_id: $id, proxy: {url: null},
    job_parameters: [{name: "program", value: $p}, {name: "stubargs", value: $s}],
    mappers: [
      {type: "property", parameters: {source: [{type: "discovery", value: "discovery.results.name"}], destination: "host.name", conditions: []}},
      {type: "property", parameters: {source: [{type: "discovery", value: "discovery.results.name"}], destination: "host.alias", conditions: []}},
      {type: "property", parameters: {source: [{type: "discovery", value: "discovery.results.ip"}], destination: "host.ip", conditions: []}},
      {type: "monitoring", parameters: {value: "", type: "from_job", conditions: []}}]}'
}
disco_job_id() { sql centreon "SELECT id FROM mod_host_disco_job WHERE alias='gls-p2-$1'" | head -1; }
disco_job() { sql centreon "SELECT status, message, discovered_items FROM mod_host_disco_job WHERE id=$1"; }
disco_done() { local s; s=$(disco_job "$1" | cut -f1); [[ "$s" == 1 || "$s" == 2 ]]; }

disco_case() { # disco_case <case> <program> <args> <want status> <message prefix> [max s]
  local name=$1 pid id code row st msg t0 el
  pid=$(poller_id)
  t0=$(date +%s)
  code=$(api POST /auto-discovery/jobs "$(disco_body "$name" "$2" "$3" "$pid")")
  if [[ "$code" != 204 && "$code" != 201 ]]; then
    record "disco $name: job created" ko "HTTP $code $(jq -c . "$LOG_DIR/last.json" 2>/dev/null | head -c 200)"; return 1
  fi
  id=$(disco_job_id "$name")
  [[ -n "$id" ]] || { record "disco $name: job created" ko "no mod_host_disco_job row"; return 1; }
  wait_until "${6:-120}" disco_done "$id"; el=$(( $(date +%s) - t0 ))
  row=$(disco_job "$id"); st=$(cut -f1 <<<"$row"); msg=$(cut -f2 <<<"$row")
  [[ "$st" == "$4" && "$msg" == "$5"* ]] \
    && record "disco $name: status $4, message '$5'" ok "job $id in ${el} s" \
    || record "disco $name: status $4, message '$5'" ko "job $id status=$st message='${msg:0:150}' (${el} s)"
  echo "$id" >"$PRIV_DIR/disco-$name.id"
}

cmd_disco() {
  login || { record "login" ko; return; }
  local id rows want n c
  # Prerequisites: P0 license (job API), worker up, poller announces remote_exec.
  [[ "$(api GET /auto-discovery/jobs)" == 200 ]] && record "disco: autodiscovery API licensed" ok \
    || { record "disco: autodiscovery API licensed" ko "run the modules step first"; return; }
  wait_until 180 service_ready cc autodiscovery-worker && record "disco: worker running (heartbeat)" ok \
    || { record "disco: worker running (heartbeat)" ko "$(cc logs --no-color --tail 20 autodiscovery-worker 2>&1 | tail -c 300)"; return; }
  local puid; puid=$(sql centreon "SELECT uid FROM nagios_server WHERE name='${POLLER_NAME}'")
  cbd_pollers | jq -e --arg u "$puid" '.pollers[] | select(.poller_id == $u and .remote_exec == true)' >/dev/null 2>&1 \
    && record "disco: ${POLLER_NAME} announces remote_exec" ok || record "disco: ${POLLER_NAME} announces remote_exec" ko "$(cbd_pollers | head -c 300)"
  disco_fixture && record "disco: stub provider fixture (ids 9001)" ok || { record "disco: stub provider fixture (ids 9001)" ko "see disco.log"; return; }

  # 1 FINISH: 2 hosts, exact uuids and rows.
  disco_case finish "$DISCO_STUB" "--size 2" 1 "Finished"
  id=$(<"$PRIV_DIR/disco-finish.id")
  [[ "$(disco_job "$id" | cut -f3)" == 2 ]] && record "disco finish: discovered_items = 2" ok || record "disco finish: discovered_items = 2" ko "$(disco_job "$id" | cut -f3)"
  rows=$(sql centreon "SELECT uuid, discovery_result FROM mod_host_disco_host WHERE job_id=$id ORDER BY id")
  want=$'eb76cab9-f34e-8206-49a2-e5562b98e3d3\t{"name":"gls-disco-1","ip":"192.0.2.1","os":"linux"}\n405c6160-c68d-7308-b866-f0b936136533\t{"name":"gls-disco-2","ip":"192.0.2.2","os":"linux"}'
  [[ "$rows" == "$want" ]] && record "disco finish: mod_host_disco_host rows and uuids" ok \
    || record "disco finish: mod_host_disco_host rows and uuids" ko "$(tr '\t\n' ' ;' <<<"$rows" | head -c 300)"
  [[ "$(sql centreon "SELECT status, request_id IS NOT NULL FROM mod_host_disco_run_request WHERE job_id=$id")" == $'done\t1' ]] \
    && record "disco finish: run request done, request_id set" ok \
    || record "disco finish: run request done, request_id set" ko "$(sql centreon "SELECT status, request_id FROM mod_host_disco_run_request WHERE job_id=$id" | tr '\t\n' ' ;')"

  # 2 REJECTED by the poller allow-list (default deny outside the plugin dirs).
  disco_case rejected /bin/sh "-c true" 2 "REJECTED: program not in the allow-list"
  # 3 TIMEOUT (worker CENTREON_AUTODISCOVERY_EXEC_TIMEOUT=10).
  disco_case timeout "$DISCO_STUB" "--sleep 30" 2 "TIMEOUT: killed after 10 s"
  # 5 output over the 8 MiB cap.
  disco_case truncated "$DISCO_STUB" "--bytes 9437184" 2 "output too large ("
  # 6 plugin exit code.
  disco_case exit3 "$DISCO_STUB" "--exit 3" 2 "discovery plugin exited with code 3:"
  # 7 secret in argv: job FINISH, marker in no log.
  disco_case secret "$DISCO_STUB" "--size 1 --password=$DISCO_MARKER" 1 "Finished"
  n=0
  for c in centreon-broker fpm autodiscovery-worker; do
    cc logs --no-color "$c" 2>&1 | grep -cF "$DISCO_MARKER" >/dev/null && n=$((n + 1))
  done
  cc exec -T centreon-broker sh -c 'cat /var/log/centreon-broker/*.log 2>/dev/null' | grep -cF "$DISCO_MARKER" >/dev/null && n=$((n + 1))
  cc exec -T fpm sh -c 'cat /var/log/centreon/*.log 2>/dev/null' | grep -cF "$DISCO_MARKER" >/dev/null && n=$((n + 1))
  cp_ logs --no-color poller-engine 2>&1 | grep -cF "$DISCO_MARKER" >/dev/null && n=$((n + 1))
  cp_ exec -T poller-engine sh -c 'cat /var/log/centreon-engine/*.log /var/log/centreon-broker/*.log 2>/dev/null' | grep -cF "$DISCO_MARKER" >/dev/null && n=$((n + 1))
  (( n == 0 )) && record "disco secret: argv marker in no log of cbd, engine, fpm, worker" ok \
    || record "disco secret: argv marker in no log of cbd, engine, fpm, worker" ko "$n log sources"

  # 4 NOT_CONNECTED: poller stopped, FAILED within ~3 s; then back.
  cp_ stop -t 30 poller-engine >>"$LOG_DIR/disco.log" 2>&1
  wait_until 60 eval '! poller_capable "$puid"'
  disco_case notconnected "$DISCO_STUB" "--size 2" 2 "poller not connected" 30
  cp_ start poller-engine >>"$LOG_DIR/disco.log" 2>&1
  wait_until 300 poller_capable "$puid" && record "disco: ${POLLER_NAME} capable again" ok || record "disco: ${POLLER_NAME} capable again" ko

  [[ "$(gorgone_procs)" == 0 ]] && record "disco: no gorgone process" ok || record "disco: no gorgone process" ko
}

# ---------- disco-scheduled: cron job, automatic save + export (phase 3 P3, fixture § 6) ----------

cmd_disco_scheduled() {
  login || { record "login" ko; return; }
  local pid id code body rr st n
  pid=$(poller_id)
  disco_fixture || { record "disco-scheduled: stub provider fixture" ko; return; }
  body=$(disco_body p3-scheduled "$DISCO_STUB" "--size 1" "$pid" \
    | jq -c '.alias = "gls-p3-scheduled" | .execution_mode = 1 | .scheduling = {cron_expression: "* * * * *"} | .analysis_mode = 1 | .save_mode = 9')
  code=$(api POST /auto-discovery/jobs "$body")
  id=$(sql centreon "SELECT id FROM mod_host_disco_job WHERE alias='gls-p3-scheduled'" | head -1)
  [[ ( "$code" == 204 || "$code" == 201 ) && -n "$id" ]] && record "disco-scheduled: cron job created (* * * * *, save + export)" ok "job $id" \
    || { record "disco-scheduled: cron job created (* * * * *, save + export)" ko "HTTP $code $(jq -c . "$LOG_DIR/last.json" 2>/dev/null | head -c 200)"; return; }

  wait_until 240 eval '[[ "$(sql centreon "SELECT COUNT(*) FROM mod_host_disco_run_request WHERE job_id=$id AND trigger_source='"'"'schedule'"'"' AND status='"'"'done'"'"'")" -ge 1 ]]' \
    && record "disco-scheduled: run request from the schedule, done" ok \
    || record "disco-scheduled: run request from the schedule, done" ko "$(sql centreon "SELECT trigger_source, status FROM mod_host_disco_run_request WHERE job_id=$id" | tr '\t\n' ' ;')"
  wait_until 240 eval '[[ "$(disco_job "$id" | cut -f1)" == 5 ]]' \
    && record "disco-scheduled: job SAVE_FINISH (5)" ok \
    || record "disco-scheduled: job SAVE_FINISH (5)" ko "$(disco_job "$id" | tr '\t' ' ' | head -c 200)"
  [[ "$(sql centreon "SELECT h.host_address, ns.name FROM host h JOIN ns_host_relation r ON r.host_host_id=h.host_id JOIN nagios_server ns ON ns.id=r.nagios_server_id WHERE h.host_name='gls-disco-1'")" == $'192.0.2.1\t'"${POLLER_NAME}" ]] \
    && record "disco-scheduled: host gls-disco-1 saved on ${POLLER_NAME}" ok \
    || record "disco-scheduled: host gls-disco-1 saved on ${POLLER_NAME}" ko "$(sql centreon "SELECT host_id, host_address FROM host WHERE host_name='gls-disco-1'" | tr '\t\n' ' ;')"
  wait_until 240 eval 'cp_ exec -T poller-engine grep -rqs "gls-disco-1" /etc/centreon-engine' \
    && record "disco-scheduled: export reached ${POLLER_NAME} over cbd (gls-disco-1 in its config)" ok \
    || record "disco-scheduled: export reached ${POLLER_NAME} over cbd (gls-disco-1 in its config)" ko

  # Pause: no new schedule run afterwards.
  code=$(api PATCH "/auto-discovery/jobs/$id" '{"execution_mode": 2}')
  [[ "$code" == 204 || "$code" == 200 ]] || record "disco-scheduled: job paused" ko "HTTP $code"
  sleep 20
  n=$(sql centreon "SELECT COUNT(*) FROM mod_host_disco_run_request WHERE job_id=$id AND trigger_source='schedule'")
  sleep 75
  [[ "$(sql centreon "SELECT COUNT(*) FROM mod_host_disco_run_request WHERE job_id=$id AND trigger_source='schedule'")" == "$n" ]] \
    && record "disco-scheduled: paused job runs no more" ok "$n schedule run(s)" \
    || record "disco-scheduled: paused job runs no more" ko "$n -> more"
  [[ "$(gorgone_procs)" == 0 ]] && record "disco-scheduled: no gorgone process" ok || record "disco-scheduled: no gorgone process" ko
}

# ---------- disco-plugin-install: the worker installs the provider plugin first (contracts § 14.S) ----------

# PPM stores package names in RPM case; the poller lowercases them (deb names), as check_plugins.py.
DP_PKG="${GLS_DISCO_PKG:-centreon-plugin-Applications-Protocol-Tcp}"
DP_DEB="${DP_PKG,,}"
DP_CMD="${GLS_DISCO_PKG_CMD:-centreon_protocol_tcp.pl}"
DP_MISSING=centreon-plugin-gls-does-not-exist

cbd_post() { # cbd_post <path> <json>: POST on the cbd remote API through fpm; line 1 = HTTP code, then the body
  cc exec -T fpm php -d allow_url_fopen=On -r '
    $c = stream_context_create(["http" => ["method" => "POST", "content" => $argv[2], "timeout" => 10, "ignore_errors" => true,
      "header" => "Authorization: Bearer " . getenv("CENTREON_BROKER_API_TOKEN") . "\r\nContent-Type: application/json"]]);
    $b = @file_get_contents(getenv("CENTREON_BROKER_API_URL") . $argv[1], false, $c);
    preg_match("/ (\d{3})/", $http_response_header[0] ?? "", $m);
    echo ($m[1] ?? "000"), "\n", $b;' "$1" "$2"
}
pi_get() { cbd_get "/v1/plugin-installs/$1"; }
pi_final() { local s; s=$(pi_get "$1" | jq -r '.status // empty' 2>/dev/null); [[ -n "$s" && "$s" != ACCEPTED && "$s" != RUNNING ]]; }
pi_pkg() { pi_get "$1" | jq -r --arg p "$2" '[.status, ((.packages // [])[] | select(.name == $p) | .status, .message)] | join("|")' 2>/dev/null; }
pi_secs() { # finished_at - accepted_at of an install, numbers or ISO 8601
  pi_get "$1" | jq -r 'def t: if type == "number" then . else (sub("[.][0-9]+"; "") | sub("(Z|[+-]00:?00)$"; "") + "Z" | fromdateiso8601) end;
    (.finished_at | t) - (.accepted_at | t)' 2>/dev/null
}
dp_list_mtime() { cp_ exec -T poller-engine sh -c 'f=$(ls /var/lib/dpkg/info/"$0".list /var/lib/dpkg/info/"$0":*.list 2>/dev/null | head -1); [ -n "$f" ] && stat -c %Y "$f"' "$1" 2>/dev/null | tr -d '\r'; }
apt_lines() { local n; n=$(cp_ exec -T poller-engine sh -c 'grep -c "^Commandline:" /var/log/apt/history.log 2>/dev/null' | tr -d '\r'); echo "${n:-0}"; }
pj_sum() { cp_ exec -T poller-engine sh -c 'sha256sum /etc/centreon-engine/plugins.json 2>/dev/null || echo none' | cut -c1-64; }
dp_rr() { sql centreon "SELECT status, IFNULL(install_id,''), IFNULL(request_id,'') FROM mod_host_disco_run_request WHERE job_id=$1 ORDER BY id DESC LIMIT 1"; }
dp_rr_count() { sql centreon "SELECT COUNT(*) FROM mod_host_disco_run_request WHERE job_id=$1"; }
dp_rr_final() { local s; s=$(dp_rr "$1" | cut -f1); [[ -n "$s" && "$(dp_rr_count "$1")" -ge "$2" ]] && [[ "$s" == done || "$s" == failed ]]; }

dp_fixture() { # dp_fixture <poller id>: packs/providers 9002 (real package) and 9003 (unknown package), option on, macro linked
  sql centreon "
    INSERT IGNORE INTO mod_ppm_pluginpack (pluginpack_id, name, slug, version, status, discovery_category_id, icon, complete)
      VALUES (9002, 'GLS plugin install', 'gls-disco-tcp', '1.0.0', 'installed', 9001, 9001, 1),
             (9003, 'GLS plugin install missing', 'gls-disco-missing', '1.0.0', 'installed', 9001, 9001, 1);
    INSERT IGNORE INTO mod_ppm_plugins_installation (pluginpack_id, package_name, command, version)
      VALUES (9002, '$DP_PKG', '$DP_CMD', 0), (9003, '$DP_MISSING', 'centreon_gls_missing.pl', 0);
    INSERT IGNORE INTO command (command_id, command_name, command_line, command_type)
      VALUES (9002, 'gls-disco-tcp', '\$CENTREONPLUGINS\$/$DP_CMD --list-mode', 4),
             (9003, 'gls-disco-missing', '\$CENTREONPLUGINS\$/centreon_gls_missing.pl --list-mode', 4);
    INSERT IGNORE INTO mod_host_disco_provider
      (id, pluginpack_id, version, name, slug, description, type_id, command_id, need_proxy, host_template_id, uuid_attributes)
      VALUES (9002, 9002, '3.1', 'GLS plugin install', 'gls-disco-tcp', 'PoC 14.S', 9001, 9002, 0, 9001, '[\"name\"]'),
             (9003, 9003, '3.1', 'GLS plugin install missing', 'gls-disco-missing', 'PoC 14.S', 9001, 9003, 0, 9001, '[\"name\"]');
    DELETE FROM options WHERE \`key\` = 'ppm_synchro_plugin_install';
    INSERT INTO options (\`key\`, \`value\`) VALUES ('ppm_synchro_plugin_install', '1');
    INSERT INTO cfg_resource_instance_relations (resource_id, instance_id)
      SELECT r.resource_id, $1 FROM cfg_resource r WHERE r.resource_name = '\$CENTREONPLUGINS\$'
        AND NOT EXISTS (SELECT 1 FROM cfg_resource_instance_relations x WHERE x.resource_id = r.resource_id AND x.instance_id = $1);" \
    >>"$LOG_DIR/disco-plugin.log" 2>&1
  [[ "$(sql centreon "SELECT COUNT(*) FROM mod_host_disco_provider WHERE id IN (9002, 9003)")" == 2 ]] \
    && [[ "$(sql centreon "SELECT r.resource_line FROM cfg_resource r JOIN cfg_resource_instance_relations x ON x.resource_id = r.resource_id WHERE r.resource_name = '\$CENTREONPLUGINS\$' AND x.instance_id = $1" | head -1)" == /usr/lib/centreon/plugins* ]]
}
dp_job() { # dp_job <case> <provider id> <poller id>: creates a run-now job, prints its id
  local code
  local t0=$SECONDS
  code=$(api POST /auto-discovery/jobs "$(disco_body "$1" x x "$3" | jq -c --argjson p "$2" '.provider_id = $p | .job_parameters = []')")
  echo "HTTP ${code:-none} in $((SECONDS - t0)) s" >"$PRIV_DIR/dp-job.code"   # read by the caller (subshell)
  [[ "$code" == 204 || "$code" == 201 ]] && disco_job_id "$1"
}
dp_bad_msg() { [[ "$1" =~ program\ not\ found|REJECTED|plugin\ install|not\ an\ absolute\ path|poller\ not\ connected ]]; }
dp_check_run() { # dp_check_run <label> <job id>: last run installed the package and ran the RemoteExec
  local rr st iid rq res msg
  rr=$(dp_rr "$2"); st=$(cut -f1 <<<"$rr"); iid=$(cut -f2 <<<"$rr"); rq=$(cut -f3 <<<"$rr")
  res=$(pi_pkg "$iid" "$DP_DEB"); msg=$(disco_job "$2" | cut -f2)
  [[ -n "$iid" && "$res" == INSTALLED\|installed* ]] \
    && record "disco-plugin $1: install INSTALLED for $DP_DEB" ok "${res#*|}" \
    || record "disco-plugin $1: install INSTALLED for $DP_DEB" ko "install_id ${iid:0:12} result '${res:0:150}'"
  [[ -n "$rq" ]] && ! dp_bad_msg "$msg" \
    && record "disco-plugin $1: RemoteExec ran after the install" ok "run $st, job '${msg:0:80}'" \
    || record "disco-plugin $1: RemoteExec ran after the install" ko "run $st request_id ${rq:+set} job '${msg:0:150}'"
  DP_IID=$iid
}

cmd_disco_plugin_install() {
  login || { record "login" ko; return; }
  local pid puid id id3 n pj0 pjr0 ap0 ap1 mt0 mt1 s3 r rr code body bad
  pid=$(poller_id); puid=$(sql centreon "SELECT uid FROM nagios_server WHERE name='${POLLER_NAME}'")

  # S0 capability, fixture, S1 precondition.
  cbd_pollers | jq -e --arg u "$puid" '.pollers[] | select(.poller_id == $u and .plugin_install == true)' >/dev/null 2>&1 \
    && record "disco-plugin: ${POLLER_NAME} announces plugin_install" ok \
    || { record "disco-plugin: ${POLLER_NAME} announces plugin_install" ko "$(cbd_pollers | head -c 300)"; return; }
  disco_fixture && dp_fixture "$pid" && record "disco-plugin: fixture (packs/providers 9002 9003, option on, \$CENTREONPLUGINS\$ linked)" ok \
    || { record "disco-plugin: fixture (packs/providers 9002 9003, option on, \$CENTREONPLUGINS\$ linked)" ko "see disco-plugin.log"; return; }
  pkg_ok "$DP_DEB" && record "disco-plugin: $DP_DEB absent before the first run" ko "already installed" \
    || record "disco-plugin: $DP_DEB absent before the first run" ok
  pj0=$(pj_sum); pjr0=$(plugin_result "$puid"); ap0=$(apt_lines)

  # S2 first run: install, then the RemoteExec.
  id=$(dp_job dpi-tcp 9002 "$pid")
  [[ -n "$id" ]] || { record "disco-plugin: job on provider 9002 created" ko "$(cat "$PRIV_DIR/dp-job.code" 2>/dev/null) $(jq -c . "$LOG_DIR/last.json" 2>/dev/null | head -c 200)"; return; }
  wait_until 900 dp_rr_final "$id" 1
  pkg_ok "$DP_DEB" && record "disco-plugin first run: dpkg-query shows $DP_DEB installed" ok \
    || record "disco-plugin first run: dpkg-query shows $DP_DEB installed" ko
  dp_check_run "first run" "$id"

  # S3 second run: no reinstall, fast.
  mt0=$(dp_list_mtime "$DP_DEB"); ap1=$(apt_lines)
  code=$(api GET "/auto-discovery/jobs/$id/schedule")
  [[ "$code" == 204 || "$code" == 200 ]] || record "disco-plugin second run: run now" ko "HTTP $code"
  wait_until 300 dp_rr_final "$id" 2
  dp_check_run "second run" "$id"
  [[ "$(pi_pkg "$DP_IID" "$DP_DEB")" == *"|already installed" ]] \
    && record "disco-plugin second run: package 'already installed'" ok \
    || record "disco-plugin second run: package 'already installed'" ko "$(pi_pkg "$DP_IID" "$DP_DEB" | head -c 150)"
  mt1=$(dp_list_mtime "$DP_DEB"); s3=$(pi_secs "$DP_IID")
  [[ -n "$mt0" && "$mt1" == "$mt0" && "$(apt_lines)" == "$ap1" ]] \
    && record "disco-plugin second run: no reinstall (dpkg list mtime, apt history unchanged)" ok \
    || record "disco-plugin second run: no reinstall (dpkg list mtime, apt history unchanged)" ko "mtime $mt0 -> $mt1, apt $ap1 -> $(apt_lines)"
  [[ "$s3" =~ ^[0-9]+$ && "$s3" -le 10 ]] && record "disco-plugin second run: install answered in <= 10 s" ok "${s3} s" \
    || record "disco-plugin second run: install answered in <= 10 s" ko "'$s3' $(pi_get "$DP_IID" | jq -c '{accepted_at, finished_at}' 2>/dev/null)"

  # S4 unknown package: FAILED, no RemoteExec.
  id3=$(dp_job dpi-missing 9003 "$pid")
  if [[ -n "$id3" ]] && wait_until 900 dp_rr_final "$id3" 1; then
    r=$(disco_job "$id3"); rr=$(dp_rr "$id3")
    [[ "$(cut -f1 <<<"$r")" == 2 && "$(cut -f2 <<<"$r")" == "plugin install failed: $DP_MISSING"* && -z "$(cut -f3 <<<"$rr")" ]] \
      && record "disco-plugin unknown package: FAILED 'plugin install failed', no RemoteExec" ok \
      || record "disco-plugin unknown package: FAILED 'plugin install failed', no RemoteExec" ko "job $(cut -f1,2 <<<"$r" | tr '\t' ' ' | head -c 150), request_id ${rr##*$'\t'}"
  else
    record "disco-plugin unknown package: FAILED 'plugin install failed', no RemoteExec" ko "job ${id3:-not created}"
  fi

  # S5 forged names straight to cbd: 202 then REJECTED, nothing reaches apt.
  ap1=$(apt_lines)
  for bad in bash 'centreon-plugin-x;rm -rf /' 'centreon-plugin-a b' '../centreon-plugin-x' 'centreon-plugin-x/y' ''; do
    dp_forged "$puid" "$(jq -nc --arg n "$bad" '{($n): ""}')" "invalid package name" "name '${bad:0:24}'"
  done
  dp_forged "$puid" "$(jq -nc --arg n "$DP_DEB" '{($n): "1;id"}')" "invalid package version" "version '1;id'"
  body=$(jq -nc --arg u "$puid" '{poller_id: $u, packages: ([range(17)] | map({key: "centreon-plugin-gls-\(.)", value: ""}) | from_entries)}')
  code=$(cbd_post /v1/plugin-installs "$body" | head -1)
  [[ "$code" == 400 ]] && record "disco-plugin forged: 17 packages -> 400" ok || record "disco-plugin forged: 17 packages -> 400" ko "HTTP $code"
  body=$(jq -nc --arg u "$puid" --arg p "$DP_DEB" '{poller_id: $u, packages: {($p): ""}, timeout_s: 1801}')
  code=$(cbd_post /v1/plugin-installs "$body" | head -1)
  [[ "$code" == 400 ]] && record "disco-plugin forged: timeout_s 1801 -> 400" ok || record "disco-plugin forged: timeout_s 1801 -> 400" ko "HTTP $code"
  [[ "$(apt_lines)" == "$ap1" ]] && record "disco-plugin forged: no apt run on the poller" ok \
    || record "disco-plugin forged: no apt run on the poller" ko "apt history $ap1 -> $(apt_lines)"

  # S6 plugins.json and the 2f result untouched; a later export keeps the package.
  [[ "$(pj_sum)" == "$pj0" && "$(plugin_result "$puid")" == "$pjr0" ]] \
    && record "disco-plugin: plugins.json and /v1/pollers plugins result unchanged" ok \
    || record "disco-plugin: plugins.json and /v1/pollers plugins result unchanged" ko "sha ${pj0:0:12} -> $(pj_sum | cut -c1-12)"
  code=$(api GET "/configuration/monitoring-servers/$pid/generate-and-reload")
  sleep 30
  [[ "$code" == 204 ]] && pkg_ok "$DP_DEB" && record "disco-plugin: package kept after a later export + reload" ok \
    || record "disco-plugin: package kept after a later export + reload" ko "HTTP $code, installed: $(pkg_ok "$DP_DEB" && echo yes || echo no)"

  # S7 engine recreate: apt state lost, the next run installs again.
  ( set -a; . "$LOG_DIR/poller.env"; set +a; cp_ up -d --force-recreate -t 60 poller-engine ) >>"$LOG_DIR/disco-plugin.log" 2>&1
  wait_until 300 poller_capable "$puid" || { record "disco-plugin recreate: poller capable again" ko; return; }
  pkg_ok "$DP_DEB" && record "disco-plugin recreate: package gone with the container" ko "still installed" \
    || record "disco-plugin recreate: package gone with the container" ok
  n=$(dp_rr_count "$id")
  api GET "/auto-discovery/jobs/$id/schedule" >/dev/null
  wait_until 900 dp_rr_final "$id" $((n + 1))
  pkg_ok "$DP_DEB" && record "disco-plugin recreate: next run installed $DP_DEB again" ok \
    || record "disco-plugin recreate: next run installed $DP_DEB again" ko
  dp_check_run "after recreate" "$id"

  # S8 poller stopped: NOT_CONNECTED, no install.
  cp_ stop -t 30 poller-engine >>"$LOG_DIR/disco-plugin.log" 2>&1
  wait_until 60 eval '! poller_capable "$puid"'
  n=$(dp_rr_count "$id")
  api GET "/auto-discovery/jobs/$id/schedule" >/dev/null
  wait_until 120 dp_rr_final "$id" $((n + 1))
  r=$(disco_job "$id")
  [[ "$(cut -f1 <<<"$r")" == 2 && "$(cut -f2 <<<"$r")" == "poller not connected"* && -z "$(dp_rr "$id" | cut -f3)" ]] \
    && record "disco-plugin: poller stopped -> FAILED 'poller not connected', no RemoteExec" ok \
    || record "disco-plugin: poller stopped -> FAILED 'poller not connected', no RemoteExec" ko "$(cut -f1,2 <<<"$r" | tr '\t' ' ' | head -c 150)"
  cp_ start poller-engine >>"$LOG_DIR/disco-plugin.log" 2>&1
  wait_until 300 poller_capable "$puid" && record "disco-plugin: ${POLLER_NAME} capable again" ok || record "disco-plugin: ${POLLER_NAME} capable again" ko

  [[ "$(gorgone_procs)" == 0 ]] && record "disco-plugin: no gorgone process" ok || record "disco-plugin: no gorgone process" ko
}
dp_forged() { # dp_forged <poller uid> <packages json> <want message> <label>: 202 then REJECTED with that message
  local out code rid st
  out=$(cbd_post /v1/plugin-installs "$(jq -nc --arg u "$1" --argjson p "$2" '{poller_id: $u, packages: $p}')")
  code=$(head -1 <<<"$out"); rid=$(tail -n +2 <<<"$out" | jq -r '.request_id // empty' 2>/dev/null)
  if [[ "$code" == 202 && -n "$rid" ]] && wait_until 60 pi_final "$rid"; then
    st=$(pi_get "$rid" | jq -r '[.status, .message] | join("|")' 2>/dev/null)
    [[ "$st" == "REJECTED|$3"* ]] && record "disco-plugin forged: $4 -> REJECTED '$3'" ok \
      || record "disco-plugin forged: $4 -> REJECTED '$3'" ko "${st:0:150}"
  else
    record "disco-plugin forged: $4 -> REJECTED '$3'" ko "HTTP $code $(tail -n +2 <<<"$out" | head -c 150)"
  fi
}

# ---------- svc-disco: service discovery without gorgone, P5a dry-run (contracts § 15.S, 15.S1) ----------

SVC_HOST=gls-svc-1
SVC_HTPL=gls-svc-tpl
SVC_RULE=gls-svc-rule
SVC_RULE_ID=9101
SVC_MARKER=GLS_SVC_SECRET_MARKER

svc_host_id() { sql centreon "SELECT host_id FROM host WHERE host_name='$SVC_HOST' AND host_register='1'" | head -1; }
svc_macro() { # svc_macro <name> <value> [is_password]: host macro of gls-svc-1, value never logged
  local hid; hid=$(svc_host_id)
  sql centreon "DELETE FROM on_demand_macro_host WHERE host_host_id=$hid AND host_macro_name='\$_HOST$1\$';
    INSERT INTO on_demand_macro_host (host_macro_name, host_macro_value, is_password, host_host_id)
      VALUES ('\$_HOST$1\$', '$2', ${3:-0}, $hid);" >>"$LOG_DIR/svc-disco.log" 2>&1
}
svc_fixture() { # host template + host on POLLER_NAME, macros, rule 9101 (command 9101) linked to the template and the poller
  local pid=$1 stpl
  if [[ -z "$(svc_host_id)" ]]; then
    clapi_log -o HTPL -a ADD -v "$SVC_HTPL;$SVC_HTPL;;;;"
    add_host "$SVC_HOST" "$POLLER_NAME"
    clapi_log -o HOST -a addtemplate -v "$SVC_HOST;$SVC_HTPL"
  fi
  svc_macro GLSITEMS "eth0,eth1"; svc_macro GLSMODE ""; svc_macro GLSSECRET "$SVC_MARKER" 1
  stpl=$(sql centreon "SELECT service_id FROM service WHERE service_description='gls-stpl' AND service_register='0'" | head -1)
  [[ -n "$stpl" ]] || return 1
  SVC_STPL=$stpl
  sql centreon "
    INSERT IGNORE INTO command (command_id, command_name, command_line, command_type)
      VALUES ($SVC_RULE_ID, 'gls-svc-disco', '\$CENTREONPLUGINS\$/gls_disco_stub --disco-show \$_HOSTGLSMODE\$ --items \$_HOSTGLSITEMS\$ --password=\$_HOSTGLSSECRET\$', 4);
    INSERT IGNORE INTO mod_auto_disco_rule (rule_id, rule_alias, service_display_name, rule_activate, rule_disable, rule_update,
        command_command_id, service_template_model_id)
      VALUES ($SVC_RULE_ID, '$SVC_RULE', 'GLS-\$name\$', '1', '1', '1', $SVC_RULE_ID, $stpl);
    DELETE FROM mod_auto_disco_ht_rule_relation WHERE rule_rule_id=$SVC_RULE_ID;
    INSERT INTO mod_auto_disco_ht_rule_relation (host_host_id, rule_rule_id)
      SELECT host_id, $SVC_RULE_ID FROM host WHERE host_name='$SVC_HTPL' AND host_register='0';
    -- No poller link: develop types instance_id as nagios_server.uid while gorgone and the port read nagios_server.id (15.M note).
    DELETE FROM mod_auto_disco_inst_rule_relation WHERE rule_rule_id=$SVC_RULE_ID;
    INSERT INTO cfg_resource_instance_relations (resource_id, instance_id)
      SELECT r.resource_id, $pid FROM cfg_resource r WHERE r.resource_name = '\$CENTREONPLUGINS\$'
        AND NOT EXISTS (SELECT 1 FROM cfg_resource_instance_relations x WHERE x.resource_id = r.resource_id AND x.instance_id = $pid);" \
    >>"$LOG_DIR/svc-disco.log" 2>&1
  [[ -n "$(svc_host_id)" ]] \
    && [[ "$(sql centreon "SELECT COUNT(*) FROM mod_auto_disco_ht_rule_relation WHERE rule_rule_id=$SVC_RULE_ID")" == 1 ]] \
    && [[ "$(sql centreon "SELECT COUNT(*) FROM host_template_relation r JOIN host t ON t.host_id=r.host_tpl_id WHERE r.host_host_id=$(svc_host_id) AND t.host_name='$SVC_HTPL'")" == 1 ]]
}
svc_scan_done() { # svc_scan_done <scan id>: GET answers a final status
  local s
  [[ "$(api GET "/auto-discovery/services/scans/$1")" == 200 ]] || return 1
  s=$(jq -r '.status // empty' "$PRIV_DIR/last.json" 2>/dev/null); [[ "$s" == done || "$s" == failed ]]
}
svc_scan() { # svc_scan <json body>: SCAN_ID and SCAN_CODE set, result in $PRIV_DIR/scan.json once final
  SCAN_ID=""; rm -f "$PRIV_DIR/scan.json"
  SCAN_CODE=$(api POST /auto-discovery/services/scans "$1")
  [[ "$SCAN_CODE" == 201 ]] || return 1
  SCAN_ID=$(jq -r '.id // empty' "$PRIV_DIR/last.json" 2>/dev/null)
  [[ -n "$SCAN_ID" ]] && wait_until 180 svc_scan_done "$SCAN_ID" && cp "$PRIV_DIR/last.json" "$PRIV_DIR/scan.json"
}
svc_body() { # svc_body <dry_run true|false>: an apply scan is non-manual, as gorgone reloads pollers only when manual=0 (discovery.pm:759)
  jq -nc --arg r "$SVC_RULE" --arg h "$SVC_HOST" --argjson d "$1" \
    '{filter_rules: [$r], filter_hosts: [$h], manual: $d, dry_run: $d, force_rule: true}'
}
svc_entry() { # manual entry of gls-svc-1 / rule 9101 from the last scan
  jq -c --arg h "$(svc_host_id)" --arg r "$SVC_RULE_ID" '.result.manual[$h].rules[$r] // empty' "$PRIV_DIR/scan.json" 2>/dev/null
}
svc_state() { # services of gls-svc-1 + rule relations, for "unchanged" checks
  sql centreon "SELECT s.service_id, s.service_description, s.service_activate FROM service s JOIN host_service_relation r ON r.service_service_id=s.service_id WHERE r.host_host_id=$(svc_host_id) ORDER BY s.service_id"
  sql centreon "SELECT rule_rule_id, service_service_id FROM mod_auto_disco_rule_service_relation WHERE rule_rule_id=$SVC_RULE_ID ORDER BY 2"
}
svc_failed_case() { # svc_failed_case <label> <want message>
  local e
  if svc_scan "$(svc_body true)"; then
    e=$(svc_entry)
    jq -e --arg m "$2" '.failed == 1 and .message == $m and ((.discovery // {}) | length) == 0' <<<"$e" >/dev/null 2>&1 \
      && record "svc-disco $1: failed with '$2'" ok "scan $SCAN_ID" \
      || record "svc-disco $1: failed with '$2'" ko "scan $SCAN_ID entry $(jq -c '{failed, message}' <<<"$e" 2>/dev/null | head -c 200)"
  else
    record "svc-disco $1: failed with '$2'" ko "HTTP $SCAN_CODE scan '${SCAN_ID}' $(jq -c '{status, message}' "$PRIV_DIR/last.json" 2>/dev/null | head -c 200)"
  fi
}

cmd_svc_disco() {
  login || { record "login" ko; return; }
  local pid puid st0 st1 e n c code
  pid=$(poller_id); puid=$(sql centreon "SELECT uid FROM nagios_server WHERE name='${POLLER_NAME}'")

  # A1 fixture.
  svc_fixture "$pid" && record "svc-disco: fixture (host $SVC_HOST, template, macros, rule $SVC_RULE)" ok "host $(svc_host_id)" \
    || { record "svc-disco: fixture (host $SVC_HOST, template, macros, rule $SVC_RULE)" ko "see svc-disco.log / clapi.log"; return; }
  st0=$(svc_state)
  [[ "$(sql centreon "SELECT COUNT(*) FROM service s JOIN host_service_relation r ON r.service_service_id=s.service_id WHERE r.host_host_id=$(svc_host_id) AND s.service_description LIKE 'GLS-%'")" == 0 ]] \
    && record "svc-disco: $SVC_HOST has no GLS-* service before the scan" ok \
    || record "svc-disco: $SVC_HOST has no GLS-* service before the scan" ko

  # A2 manual dry-run scan.
  if svc_scan "$(svc_body true)"; then
    e=$(svc_entry)
    jq -e --argjson t "$SVC_STPL" '.failed == 0 and ((.discovery | keys) == ["GLS-eth0", "GLS-eth1"])
          and ([.discovery[] | select(.type == 1 and ((.service_template_model_stm_id | tostring) == ($t | tostring)))] | length) == 2
          and ((.disable // []) == [])' <<<"$e" >/dev/null 2>&1 \
      && record "svc-disco dry-run: GLS-eth0, GLS-eth1 to add (template, no disable)" ok "scan $SCAN_ID" \
      || record "svc-disco dry-run: GLS-eth0, GLS-eth1 to add (template, no disable)" ko "scan $SCAN_ID status $(jq -r .status "$PRIV_DIR/scan.json") entry $(jq -c '{failed, message, d: (.discovery // {} | keys), disable}' <<<"$e" 2>/dev/null | head -c 250)"
    n=$(jq '[.result.journal[]? | select(.type == "created" and .host_name == "'"$SVC_HOST"'")] | length' "$PRIV_DIR/scan.json" 2>/dev/null)
    [[ "$n" == 2 ]] && record "svc-disco dry-run: journal has 2 'created' entries" ok \
      || record "svc-disco dry-run: journal has 2 'created' entries" ko "${n:-none}"
  else
    record "svc-disco dry-run: GLS-eth0, GLS-eth1 to add (template, no disable)" ko "HTTP $SCAN_CODE scan '${SCAN_ID}' $(jq -c '{status, message}' "$PRIV_DIR/last.json" 2>/dev/null | head -c 200)"
  fi
  # A3 nothing written.
  st1=$(svc_state)
  [[ "$st1" == "$st0" ]] && record "svc-disco dry-run: services and rule relations unchanged" ok \
    || record "svc-disco dry-run: services and rule relations unchanged" ko "$(diff <(echo "$st0") <(echo "$st1") | head -c 200)"

  # A4 plugin output that is not XML.
  svc_macro GLSMODE "--bad-xml"
  svc_failed_case "bad XML" "load xml issue"
  svc_macro GLSMODE ""

  # A5 poller stopped.
  cp_ stop -t 30 poller-engine >>"$LOG_DIR/svc-disco.log" 2>&1
  wait_until 60 eval '! poller_capable "$puid"'
  svc_failed_case "poller stopped" "poller not connected"
  cp_ start poller-engine >>"$LOG_DIR/svc-disco.log" 2>&1
  wait_until 300 poller_capable "$puid" && record "svc-disco: ${POLLER_NAME} capable again" ok || record "svc-disco: ${POLLER_NAME} capable again" ko

  # A6 the password macro value is nowhere but in the poller argv.
  n=0
  for c in centreon-broker fpm autodiscovery-worker httpd; do
    cc logs --no-color "$c" 2>&1 | grep -cF "$SVC_MARKER" >/dev/null && n=$((n + 1))
  done
  cc exec -T centreon-broker sh -c 'cat /var/log/centreon-broker/*.log 2>/dev/null' | grep -cF "$SVC_MARKER" >/dev/null && n=$((n + 1))
  cc exec -T fpm sh -c 'cat /var/log/centreon/*.log 2>/dev/null' | grep -cF "$SVC_MARKER" >/dev/null && n=$((n + 1))
  cp_ logs --no-color poller-engine 2>&1 | grep -cF "$SVC_MARKER" >/dev/null && n=$((n + 1))
  cp_ exec -T poller-engine sh -c 'cat /var/log/centreon-engine/*.log /var/log/centreon-broker/*.log 2>/dev/null' | grep -cF "$SVC_MARKER" >/dev/null && n=$((n + 1))
  grep -rlF "$SVC_MARKER" "$PRIV_DIR"/scan.json "$LOG_DIR" 2>/dev/null | grep -c . >/dev/null && n=$((n + 1))
  [[ "$(sql centreon "SELECT COUNT(*) FROM mod_auto_disco_scan_request WHERE result LIKE '%$SVC_MARKER%'")" == 0 ]] || n=$((n + 1))
  (( n == 0 )) && record "svc-disco: password macro value in no log, scan result or scan row" ok \
    || record "svc-disco: password macro value in no log, scan result or scan row" ko "$n sources"

  # A7 no gorgone.
  [[ "$(gorgone_procs)" == 0 ]] && record "svc-disco: no gorgone process" ok || record "svc-disco: no gorgone process" ko
}

# ---------- svc-disco-apply: apply scan, generate-and-reload over cbd, disable, audit (P5b, contracts § 15.S, 15.S1) ----------

svc_service() { # svc_service <description>: "service_id<TAB>activate<TAB>template id" on gls-svc-1
  sql centreon "SELECT s.service_id, s.service_activate, IFNULL(s.service_template_model_stm_id,'') FROM service s
    JOIN host_service_relation r ON r.service_service_id=s.service_id WHERE r.host_host_id=$(svc_host_id) AND s.service_description='$1'" | head -1
}
svc_in_poller() { cp_ exec -T poller-engine grep -rqsF "$1" /etc/centreon-engine/services.cfg; }
svc_both_in_poller() { svc_in_poller GLS-eth0 && svc_in_poller GLS-eth1; }
svc_only_eth0_in_poller() { svc_in_poller GLS-eth0 && ! svc_in_poller GLS-eth1; }
svc_realtime() { # both services enabled in centreon_storage
  [[ "$(sql centreon_storage "SELECT COUNT(*) FROM services s JOIN hosts h ON h.host_id=s.host_id
    WHERE h.name='$SVC_HOST' AND s.description IN ('GLS-eth0','GLS-eth1') AND s.enabled=1")" == 2 ]]
}
svc_reloaded() { jq -e --argjson p "$1" '(.result.pollers_reloaded // []) | map(tostring) | index($p | tostring) != null' "$PRIV_DIR/scan.json" >/dev/null 2>&1; }
svc_no_reload_errors() { # svc_no_reload_errors <label>: result.reload_errors absent or empty in the last scan
  jq -e '(.result.reload_errors // []) | length == 0' "$PRIV_DIR/scan.json" >/dev/null 2>&1 \
    && record "svc-apply: $1 scan has no reload_errors" ok \
    || record "svc-apply: $1 scan has no reload_errors" ko "$(jq -c '.result.reload_errors' "$PRIV_DIR/scan.json" 2>/dev/null | head -c 200)"
}
svc_audit_restore() { sql centreon_storage "UPDATE config SET audit_log_option='${1:-1}'" >>"$LOG_DIR/svc-disco.log" 2>&1; }

cmd_svc_disco_apply() {
  login || { record "login" ko; return; }
  local pid puid audit0 t0 e s0 s1 cid n cv0 st0
  pid=$(poller_id); puid=$(sql centreon "SELECT uid FROM nagios_server WHERE name='${POLLER_NAME}'")
  svc_fixture "$pid" || { record "svc-apply: fixture" ko "see svc-disco.log"; return; }
  audit0=$(sql centreon_storage "SELECT audit_log_option FROM config LIMIT 1")
  svc_audit_restore 1
  t0=$(date +%s)
  cid=$(sql centreon "SELECT contact_id FROM contact WHERE contact_alias='${CENTREON_API_USERNAME:-admin}'" | head -1)

  # B1 apply scan creates the services, linked to the rule, poller reloaded.
  if svc_scan "$(svc_body false)"; then
    s0=$(svc_service GLS-eth0); s1=$(svc_service GLS-eth1)
    if [[ "$(cut -f2,3 <<<"$s0")" == $'1\t'"$SVC_STPL" && "$(cut -f2,3 <<<"$s1")" == $'1\t'"$SVC_STPL" ]] \
       && [[ "$(sql centreon "SELECT COUNT(*) FROM mod_auto_disco_rule_service_relation WHERE rule_rule_id=$SVC_RULE_ID AND service_service_id IN (${s0%%$'\t'*}, ${s1%%$'\t'*})")" == 2 ]]; then
      record "svc-apply: GLS-eth0, GLS-eth1 created (template, active, linked to the rule)" ok "scan $SCAN_ID"
    else
      record "svc-apply: GLS-eth0, GLS-eth1 created (template, active, linked to the rule)" ko \
        "scan $SCAN_ID status $(jq -r .status "$PRIV_DIR/scan.json") eth0 '$(tr '\t' ' ' <<<"$s0")' eth1 '$(tr '\t' ' ' <<<"$s1")' $(jq -c '{failed: .result.failed_discoveries, j: [.result.journal[]? | .type]}' "$PRIV_DIR/scan.json" 2>/dev/null | head -c 150)"
    fi
    svc_reloaded "$pid" && record "svc-apply: ${POLLER_NAME} reloaded (pollers_reloaded)" ok \
      || record "svc-apply: ${POLLER_NAME} reloaded (pollers_reloaded)" ko "$(jq -c '.result.pollers_reloaded' "$PRIV_DIR/scan.json" 2>/dev/null)"
    svc_no_reload_errors "first apply"
  else
    record "svc-apply: GLS-eth0, GLS-eth1 created (template, active, linked to the rule)" ko "HTTP $SCAN_CODE scan '${SCAN_ID}' $(jq -c '{status, message}' "$PRIV_DIR/last.json" 2>/dev/null | head -c 200)"
    svc_audit_restore "$audit0"; return
  fi

  # B2 delivered over cbd: engine config of the poller, then realtime.
  wait_until 180 svc_both_in_poller && record "svc-apply: GLS-eth0, GLS-eth1 in the ${POLLER_NAME} engine config" ok \
    || record "svc-apply: GLS-eth0, GLS-eth1 in the ${POLLER_NAME} engine config" ko
  wait_until 300 svc_realtime && record "svc-apply: both services in centreon_storage (engine runs them)" ok \
    || record "svc-apply: both services in centreon_storage (engine runs them)" ko

  # B3 item removed: dry-run lists the disable, apply disables GLS-eth1 only.
  svc_macro GLSITEMS "eth0"
  if svc_scan "$(svc_body true)"; then
    e=$(svc_entry)
    jq -e '(.disable // []) == ["GLS-eth1"]' <<<"$e" >/dev/null 2>&1 \
      && record "svc-apply: dry-run lists GLS-eth1 to disable" ok \
      || record "svc-apply: dry-run lists GLS-eth1 to disable" ko "$(jq -c '{failed, message, disable}' <<<"$e" 2>/dev/null | head -c 200)"
  else
    record "svc-apply: dry-run lists GLS-eth1 to disable" ko "HTTP $SCAN_CODE"
  fi
  if svc_scan "$(svc_body false)"; then
    [[ "$(svc_service GLS-eth1 | cut -f2)" == 0 && "$(svc_service GLS-eth0 | cut -f2)" == 1 ]] \
      && record "svc-apply: GLS-eth1 disabled (rule_disable), GLS-eth0 kept" ok \
      || record "svc-apply: GLS-eth1 disabled (rule_disable), GLS-eth0 kept" ko "eth0 '$(svc_service GLS-eth0 | tr '\t' ' ')' eth1 '$(svc_service GLS-eth1 | tr '\t' ' ')'"
    svc_no_reload_errors "apply after item removal"
    wait_until 180 svc_only_eth0_in_poller && record "svc-apply: GLS-eth1 gone from the ${POLLER_NAME} engine config" ok \
      || record "svc-apply: GLS-eth1 gone from the ${POLLER_NAME} engine config" ko
  else
    record "svc-apply: GLS-eth1 disabled (rule_disable), GLS-eth0 kept" ko "HTTP $SCAN_CODE"
  fi

  # B4 audit: 2 creations and 1 disable, by the worker API user.
  st0=$(sql centreon_storage "SELECT action_type, COUNT(*), MIN(IFNULL(log_contact_id,-1)), MAX(IFNULL(log_contact_id,-1)) FROM log_action
    WHERE object_type='service' AND object_name IN ('GLS-eth0','GLS-eth1') AND action_log_date >= $t0 AND action_type IN ('a','disable')
    GROUP BY action_type ORDER BY action_type" | tr '\t\n' ' ;')
  [[ "$st0" == "a 2 $cid $cid;disable 1 $cid $cid;" ]] \
    && record "svc-apply: audit rows (a x2, disable x1, by the API user)" ok \
    || record "svc-apply: audit rows (a x2, disable x1, by the API user)" ko "'$st0' (contact $cid)"

  # B5 unchanged rescan: nothing to change, no reload.
  cv0=$(poller_config_version "$puid"); n=$(svc_state)
  if svc_scan "$(svc_body false)"; then
    ! svc_reloaded "$pid" && [[ "$(svc_state)" == "$n" ]] \
      && record "svc-apply: unchanged rescan changes nothing, no reload" ok \
      || record "svc-apply: unchanged rescan changes nothing, no reload" ko "$(jq -c '.result.pollers_reloaded' "$PRIV_DIR/scan.json" 2>/dev/null)"
    sleep 20
    [[ "$(poller_config_version "$puid")" == "$cv0" ]] \
      && record "svc-apply: ${POLLER_NAME} config version unchanged" ok "$cv0" \
      || record "svc-apply: ${POLLER_NAME} config version unchanged" ko "$cv0 -> $(poller_config_version "$puid")"
  else
    record "svc-apply: unchanged rescan changes nothing, no reload" ko "HTTP $SCAN_CODE"
  fi

  svc_audit_restore "$audit0"
  [[ "$(gorgone_procs)" == 0 ]] && record "svc-apply: no gorgone process" ok || record "svc-apply: no gorgone process" ko
}

# ---------- svc-disco-cron: nightly service discovery run by the worker (P5c, contracts § 15.S, 15.M.7) ----------

SVC_CRON_DEFAULT="30 22 * * *"

svc_worker_cron() { cc exec -T autodiscovery-worker printenv CENTREON_SERVICE_DISCOVERY_CRON 2>/dev/null | tr -d '\r'; }
svc_worker_recreate() { # svc_worker_recreate [cron]: worker recreated with that cron (default when empty)
  if [[ -n "${1:-}" ]]; then
    GLS_SVC_DISCO_CRON="$1" cc up -d --force-recreate --no-deps autodiscovery-worker >>"$LOG_DIR/svc-disco.log" 2>&1
  else
    ( unset GLS_SVC_DISCO_CRON; cc up -d --force-recreate --no-deps autodiscovery-worker ) >>"$LOG_DIR/svc-disco.log" 2>&1
  fi
  wait_until 180 service_ready cc autodiscovery-worker
}
svc_sched_max() { sql centreon "SELECT IFNULL(MAX(id),0) FROM mod_auto_disco_scan_request WHERE trigger_source='schedule'"; }
svc_sched_done_after() { # svc_sched_done_after <id>: a schedule scan newer than <id> is done
  [[ -n "$(sql centreon "SELECT id FROM mod_auto_disco_scan_request WHERE trigger_source='schedule' AND id > $1 AND status='done' LIMIT 1")" ]]
}
svc_eth2_in_poller() { svc_in_poller GLS-eth2; }

cmd_svc_disco_cron() {
  login || { record "login" ko; return; }
  local pid m0 sid row line s2
  pid=$(poller_id)
  svc_fixture "$pid" || { record "svc-cron: fixture" ko "see svc-disco.log"; return; }

  # C0 default cron in the worker env.
  [[ "$(svc_worker_cron)" == "$SVC_CRON_DEFAULT" ]] && record "svc-cron: worker default cron '$SVC_CRON_DEFAULT'" ok \
    || record "svc-cron: worker default cron '$SVC_CRON_DEFAULT'" ko "'$(svc_worker_cron)'"

  # C1 every minute: a scheduled scan runs on its own, applies and reloads.
  svc_macro GLSITEMS "eth0,eth2"
  m0=$(svc_sched_max)
  if svc_worker_recreate "* * * * *" && [[ "$(svc_worker_cron)" == "* * * * *" ]]; then
    record "svc-cron: worker recreated with cron '* * * * *'" ok
  else
    record "svc-cron: worker recreated with cron '* * * * *'" ko "'$(svc_worker_cron)'"; svc_worker_recreate; return
  fi
  if wait_until 240 svc_sched_done_after "$m0"; then
    sid=$(sql centreon "SELECT MIN(id) FROM mod_auto_disco_scan_request WHERE trigger_source='schedule' AND id > $m0 AND status='done'")
    row=$(sql centreon "SELECT manual, dry_run FROM mod_auto_disco_scan_request WHERE id=$sid")
    [[ "$row" == $'0\t0' ]] && record "svc-cron: scheduled scan ran on its own (non-manual, apply)" ok "scan $sid" \
      || record "svc-cron: scheduled scan ran on its own (non-manual, apply)" ko "scan $sid manual/dry_run '$(tr '\t' ' ' <<<"$row")'"
  else
    record "svc-cron: scheduled scan ran on its own (non-manual, apply)" ko "$(sql centreon "SELECT id, trigger_source, status FROM mod_auto_disco_scan_request WHERE id > $m0" | tr '\t\n' ' ;' | head -c 200)"
    svc_worker_recreate; return
  fi
  s2=$(svc_service GLS-eth2)
  [[ "$(cut -f2,3 <<<"$s2")" == $'1\t'"$SVC_STPL" ]] && record "svc-cron: GLS-eth2 created by the scheduled scan" ok \
    || record "svc-cron: GLS-eth2 created by the scheduled scan" ko "'$(tr '\t' ' ' <<<"$s2")'"
  wait_until 180 svc_eth2_in_poller && record "svc-cron: GLS-eth2 delivered to the ${POLLER_NAME} engine config" ok \
    || record "svc-cron: GLS-eth2 delivered to the ${POLLER_NAME} engine config" ko
  line=$(cc logs --no-color autodiscovery-worker 2>&1 | grep -F "Service discovery scan $sid finished:" | head -1)
  [[ "$line" =~ [1-9][0-9]*\ created && "$line" =~ [1-9][0-9]*\ poller\(s\)\ reloaded ]] \
    && record "svc-cron: worker counter line (created, poller reloaded)" ok "${line##*finished: }" \
    || record "svc-cron: worker counter line (created, poller reloaded)" ko "'${line##*finished: }'"
  [[ "$(sql centreon "SELECT IFNULL(JSON_LENGTH(result, '$.reload_errors'), 0) FROM mod_auto_disco_scan_request WHERE id=$sid")" == 0 ]] \
    && record "svc-cron: scheduled scan has no reload_errors" ok \
    || record "svc-cron: scheduled scan has no reload_errors" ko "$(sql centreon "SELECT LEFT(JSON_EXTRACT(result, '$.reload_errors'), 200) FROM mod_auto_disco_scan_request WHERE id=$sid")"

  # The recreate below drops the worker logs: keep them, and the scan rows (counts only, no plugin output).
  cc logs --no-color --timestamps autodiscovery-worker >"$LOG_DIR/worker-before-cron-restore.log" 2>&1
  sql centreon "SELECT id, trigger_source, manual, dry_run, force_rule, no_generate_config, status, LEFT(IFNULL(message,''),200),
      JSON_EXTRACT(result, '$.pollers_reloaded'), JSON_LENGTH(result, '$.journal'), JSON_EXTRACT(result, '$.failed_discoveries'), JSON_EXTRACT(result, '$.reload_errors')
    FROM mod_auto_disco_scan_request ORDER BY id" >"$LOG_DIR/svc-scan-requests.tsv" 2>&1

  # C2 cron restored: default again, no further scheduled scan.
  svc_worker_recreate && [[ "$(svc_worker_cron)" == "$SVC_CRON_DEFAULT" ]] \
    && record "svc-cron: worker back on the default cron" ok \
    || record "svc-cron: worker back on the default cron" ko "'$(svc_worker_cron)'"
  m0=$(svc_sched_max); sleep 120
  [[ "$(svc_sched_max)" == "$m0" ]] && record "svc-cron: no scheduled scan in the next 2 min" ok \
    || record "svc-cron: no scheduled scan in the next 2 min" ko "$m0 -> $(svc_sched_max)"

  [[ "$(gorgone_procs)" == 0 ]] && record "svc-cron: no gorgone process" ok || record "svc-cron: no gorgone process" ko
}

# ---------- install-script: poller added with the generated command (contracts § 11) ----------

IS_NAME="${IS_NAME:-gls-poller-is}"
IS_HOST="${GLS_BROKER_PUBLIC_HOST:-host.docker.internal}"
IS_DIR="$PRIV_DIR/gls-install-poller"
IS_BAD_DIR="$PRIV_DIR/gls-install-poller-bad"

is_opt() { # is_opt <option> <command>: value of --option in the generated command (shell-quoted args)
  local cmd=$2 a prev=""
  while IFS= read -r a; do
    [[ "$prev" == "$1" ]] && { printf '%s' "$a"; return 0; }
    prev=$a
  done < <(xargs -n1 printf '%s\n' <<<"${cmd#*bash -s -- }" 2>/dev/null)
  return 1
}
is_cid() { docker ps -aq --filter "name=^${IS_NAME}-centengine$" | head -1; }
is_project() { # compose project of the installed engine, whatever name the script gives it
  local c; c=$(is_cid); [[ -n "$c" ]] && docker inspect -f '{{index .Config.Labels "com.docker.compose.project"}}' "$c"
}
is_module_json() { # cbmod config of the container's engine (path from centengine.cfg)
  docker exec "$1" sh -c 'f=$(grep -oE "/etc/centreon-broker/[^ \",]+\.json" /etc/centreon-engine/centengine.cfg | head -1); cat "$f"' 2>/dev/null
}
is_dials_external() { # the bbdo_client output dials IS_HOST:public port, TLS-checked on IS_HOST
  is_module_json "$1" | jq -e --arg h "$IS_HOST" --arg p "${GLS_BROKER_PUBLIC_PORT:-5669}" \
    '[.centreonBroker.output[]? | select(.type == "bbdo_client" and .host == $h and (.port | tostring) == $p and ((.ca_name // $h) == $h))] | length > 0' >/dev/null 2>&1
}
is_cmd_diff() { # is_cmd_diff <cmd1> <cmd2>: names of the options that differ, never their values
  local a b
  a=$(xargs -n1 printf '%s\n' <<<"${1#*bash -s -- }" 2>/dev/null | grep '^--')
  b=$(xargs -n1 printf '%s\n' <<<"${2#*bash -s -- }" 2>/dev/null | grep '^--')
  [[ -z "$2" ]] && { echo "empty GET command"; return; }
  [[ "${1%%|*}" != "${2%%|*}" ]] && echo -n "curl part differs; "
  [[ "$a" != "$b" ]] && { echo "options or order differ: [$(tr '\n' ' ' <<<"$a")] vs [$(tr '\n' ' ' <<<"$b")]"; return; }
  local o diff=""
  for o in $a; do [[ "$(is_opt "$o" "$1")" == "$(is_opt "$o" "$2")" ]] || diff+="$o "; done
  echo "values differ for: ${diff:-none (quoting or spacing)}"
}
is_engine_diag() { # why the installed engine is not capable: container state, delivered CA path
  local st mod ca
  st=$(docker inspect -f 'status={{.State.Status}} exit={{.State.ExitCode}} restarts={{.RestartCount}}' "$1" 2>/dev/null)
  mod=$(is_module_json "$1")
  ca=$(jq -r '[.centreonBroker.output[]? | select(.type == "bbdo_client") | .ca_certificate // "none"] | first // "none"' <<<"$mod" 2>/dev/null)
  echo "$st; delivered ca_certificate=$ca ($(docker exec "$1" sh -c "test -s '$ca' && echo present || echo missing" 2>/dev/null))"
}
is_run() { # is_run <dir> <command> <console file>: runs the generated command from <dir>, returns its exit code
  rm -rf "$1"; mkdir -p "$1"
  ( cd "$1" && set +x && timeout 900 bash -o pipefail -c "$2" ) >"$3" 2>&1
}

served_san() { # SAN of the cert served on the published 5669
  openssl s_client -alpn h2 -connect "127.0.0.1:${GLS_BROKER_PUBLIC_PORT:-5669}" -servername "$IS_HOST" </dev/null 2>/dev/null \
    | openssl x509 -noout -ext subjectAltName 2>/dev/null | tr -d ' \n'
}
served_verified() { # the cert on the published 5669 chains to the cbd CA and is valid for IS_HOST
  cbd_get /v1/ca | jq -r '.pem // empty' >"$PRIV_DIR/broker-ca.pem"
  openssl s_client -alpn h2 -connect "127.0.0.1:${GLS_BROKER_PUBLIC_PORT:-5669}" -servername "$IS_HOST" \
    -CAfile "$PRIV_DIR/broker-ca.pem" -verify_hostname "$IS_HOST" </dev/null 2>/dev/null | grep -cF 'Verify return code: 0 (ok)' >/dev/null
}

cmd_install_script() {
  login || { record "login" ko; return; }
  local ca_fp ca_line code pid uid cmd extra tok appsecret salt v leaks=0 rc cid san
  ca_fp=$(cbd_ca_fp)

  # SAN = what pollers dial (contracts § 11.C2): add the external name to the running central.
  san=$(served_san)
  if [[ "$san" != *"DNS:$IS_HOST"* ]]; then
    record "install-script: external name absent from the served cert before the change" ok "${san:-none}"
    GLS_BROKER_TLS_SAN="centreon-broker,$IS_HOST"; export GLS_BROKER_TLS_SAN
    printf 'GLS_BROKER_TLS_SAN=%s\n' "$GLS_BROKER_TLS_SAN" >>"$LOG_DIR/central.env"
    cc up -d centreon-broker >>"$LOG_DIR/install-script.log" 2>&1
    wait_until 300 service_ready cc centreon-broker || record "install-script: cbd up after the SAN change" ko
  fi
  san=$(served_san)
  [[ "$san" == *"DNS:$IS_HOST"* && "$san" == *"DNS:centreon-broker"* ]] \
    && record "install-script: published 5669 serves the external SAN ($IS_HOST)" ok "$san" \
    || record "install-script: published 5669 serves the external SAN ($IS_HOST)" ko "${san:-no cert on 127.0.0.1:${GLS_BROKER_PUBLIC_PORT:-5669}}"
  served_verified && record "install-script: served cert chains to the cbd CA, valid for $IS_HOST" ok \
    || record "install-script: served cert chains to the cbd CA, valid for $IS_HOST" ko
  [[ -n "$ca_fp" && "$(cbd_ca_fp)" == "$ca_fp" ]] && record "install-script: SAN change kept the CA" ok "sha256 ${ca_fp:0:16}..." \
    || record "install-script: SAN change kept the CA" ko "$(cbd_ca_fp | cut -c1-16) vs ${ca_fp:0:16}"
  { cc logs --no-color centreon-broker 2>/dev/null; cc exec -T centreon-broker sh -c 'cat /var/log/centreon-broker/*.log 2>/dev/null'; } \
    | grep -cF "tls: SAN changed" >/dev/null && record "install-script: cbd renewed its server cert (tls: SAN changed)" ok \
    || record "install-script: cbd renewed its server cert (tls: SAN changed)" ko
  local puid
  puid=$(sql centreon "SELECT uid FROM nagios_server WHERE name='${POLLER_NAME}'")
  wait_until 300 poller_capable "$CENTRAL_POLLER_UID" && wait_until 300 poller_capable "$puid" \
    && record "install-script: central engine and ${POLLER_NAME} capable after the SAN change" ok \
    || record "install-script: central engine and ${POLLER_NAME} capable after the SAN change" ko "$(cbd_pollers | head -c 300)"
  # Harness poller (gls-wan, no extra_hosts) keeps dialing centreon-broker (contracts § 11.S4).
  poller_module_json | jq -e '[.centreonBroker.output[]? | select(.type == "bbdo_client" and .host == "centreon-broker")] | length > 0' >/dev/null 2>&1 \
    && record "install-script: ${POLLER_NAME} still dials centreon-broker" ok \
    || record "install-script: ${POLLER_NAME} still dials centreon-broker" ko "$(poller_module_json | jq -c '[.centreonBroker.output[]? | select(.type == "bbdo_client") | .host]' 2>/dev/null)"
  # First base64 line of the CA PEM: a CA leak is any line of its body.
  ca_line=$(cbd_get /v1/ca | jq -r '.pem // empty' | sed -n 2p)

  # Poller created by the API on the broker channel; no SQL on it (11.S).
  pid=$(sql centreon "SELECT id FROM nagios_server WHERE name='${IS_NAME}'" | head -1)
  if [[ -z "$pid" ]]; then
    api POST /administration/tokens '{"name":"gls-is-token","type":"poller","expiration_date":null}' >/dev/null
    code=$(api POST /configuration/pollers "{\"name\":\"${IS_NAME}\",\"poller_type\":\"docker\",\"address\":\"${IS_NAME}\",\"poller_token_name\":\"gls-is-token\",\"central_address\":\"127.0.0.1:${HTTPD_PORT}\"}")
    pid=$(jq -r '.id // empty' "$PRIV_DIR/last.json"); uid=$(jq -r '.uid // empty' "$PRIV_DIR/last.json")
    cmd=$(jq -r '.installation_command // .installationCommand // empty' "$PRIV_DIR/last.json")
    [[ -n "$pid" && -n "$cmd" ]] && record "install-script: poller ${IS_NAME} created by the API with its command" ok "HTTP $code id=$pid" \
      || { record "install-script: poller ${IS_NAME} created by the API with its command" ko "HTTP $code $(head -c 200 "$LOG_DIR/last.json")"; return; }
  else
    uid=$(sql centreon "SELECT uid FROM nagios_server WHERE id=$pid")
  fi
  code=$(api GET "/configuration/pollers/installation-command/$pid?token-name=gls-is-token")
  v=$(jq -r '.installation_command // .installationCommand // empty' "$PRIV_DIR/last.json")
  if [[ -z "$cmd" ]]; then cmd=$v; fi
  [[ -n "$v" && "$v" == "$cmd" ]] && record "install-script: GET installation-command = creation answer" ok \
    || record "install-script: GET installation-command = creation answer" ko "HTTP $code, $(is_cmd_diff "$cmd" "$v")"
  [[ "$(sql centreon "SELECT remote_channel FROM nagios_server WHERE id=$pid")" == broker ]] \
    && record "install-script: broker channel set at creation" ok || record "install-script: broker channel set at creation" ko

  # Secrets of the command: masked in the job log, then searched everywhere.
  tok=$(is_opt --poller_token "$cmd"); tok=${tok#*:}
  appsecret=$(is_opt --appsecret "$cmd"); salt=$(is_opt --salt "$cmd")
  for v in "$tok" "$appsecret" "$salt"; do [[ -n "$v" ]] && echo "::add-mask::$v"; done
  if [[ -n "$tok" && -n "$appsecret" && -n "$salt" && -n "$ca_line" ]]; then
    record "install-script: token, appsecret, salt and CA read for the leak check" ok
  else
    record "install-script: token, appsecret, salt and CA read for the leak check" ko "empty value"; return
  fi
  [[ " $cmd " == *" --channel broker "* && "$(is_opt --broker_ca_sha256 "$cmd")" == "$ca_fp" && "$(is_opt --poller_id "$cmd")" == "$pid" \
     && "$(is_opt --broker_host "$cmd")" == "$IS_HOST" && "$(is_opt --broker_port "$cmd")" == "${GLS_BROKER_PUBLIC_PORT:-5669}" ]] \
    && record "install-script: broker variant (channel, external host:port, CA fingerprint, poller id)" ok \
    || record "install-script: broker variant (channel, external host:port, CA fingerprint, poller id)" ko \
         "channel=$(is_opt --channel "$cmd") host=$(is_opt --broker_host "$cmd"):$(is_opt --broker_port "$cmd") fp=$(is_opt --broker_ca_sha256 "$cmd" | cut -c1-16) id=$(is_opt --poller_id "$cmd")"
  local url
  url=$(is_opt --central_url "$cmd")
  curl -fsSI "$url/poller/install.sh" >/dev/null && record "install-script: install.sh served at the central_url" ok "$url" \
    || { record "install-script: install.sh served at the central_url" ko "$url"; return; }

  v=$(is_opt --broker_tls_hostname "$cmd")
  [[ -z "$v" || "$v" == "$IS_HOST" ]] && record "install-script: TLS check on the external name (no internal --broker_tls_hostname)" ok \
    || record "install-script: TLS check on the external name (no internal --broker_tls_hostname)" ko "--broker_tls_hostname $v"

  # Path probe: a container on a fresh default network reaches the published port by the external name.
  docker run --rm --add-host "${IS_HOST}:host-gateway" --entrypoint bash "${REGISTRY}/centreon-engine-trixie:${ENGINE_TAG}" \
    -c "timeout 5 bash -c '</dev/tcp/${IS_HOST}/${GLS_BROKER_PUBLIC_PORT:-5669}'" >>"$LOG_DIR/install-script.log" 2>&1 \
    && record "install-script: ${IS_HOST}:${GLS_BROKER_PUBLIC_PORT:-5669} reachable from a non-gls network" ok \
    || record "install-script: ${IS_HOST}:${GLS_BROKER_PUBLIC_PORT:-5669} reachable from a non-gls network" ko "see install-script.log"

  # Test-only options: images of images.env; host.docker.internal is not in the Linux DNS.
  extra=" --registry ${REGISTRY} --tag ${ENGINE_TAG} --add_host ${IS_HOST}:host-gateway"

  # Negative first: same NAME, no container yet, so only the CA check can fail it.
  local bad
  bad=${cmd/--broker_ca_sha256 $ca_fp/--broker_ca_sha256 $(printf '0%.0s' {1..64})}
  if [[ "$bad" == "$cmd" ]]; then
    record "install-script: wrong --broker_ca_sha256 fails before any container" ko "option not substituted"
  else
    is_run "$IS_BAD_DIR" "$bad$extra" "$PRIV_DIR/install-bad.console"; rc=$?
    local left
    left=$(cd "$IS_BAD_DIR" && ls -A .env docker-compose.yaml broker-ca.crt 2>/dev/null | tr '\n' ' ')
    if (( rc != 0 )) && grep -qi 'mismatch' "$PRIV_DIR/install-bad.console" && [[ -z "$left" && -z "$(is_cid)" ]]; then
      record "install-script: wrong --broker_ca_sha256 fails before any file or container" ok "exit $rc"
    else
      record "install-script: wrong --broker_ca_sha256 fails before any file or container" ko "exit $rc, files: ${left:-none}, container: $(is_cid)"
    fi
  fi

  # Fixture host on the new poller, exported once it is up.
  add_host gls-hi "${IS_NAME}"
  add_service gls-hi || record "fixture gls-hi/gls-crit" ko "see clapi.log"

  is_run "$IS_DIR" "$cmd$extra" "$PRIV_DIR/install.console"; rc=$?
  (( rc == 0 )) && record "install-script: generated command exits 0" ok \
    || { record "install-script: generated command exits 0" ko "exit $rc, see install.console"; }
  local svcs proj nets
  cid=$(is_cid); proj=$(is_project)
  printf 'IS_PROJECT=%s\n' "$proj" >"$PRIV_DIR/install.env"
  svcs=$([[ -n "$proj" ]] && docker ps -a --filter "label=com.docker.compose.project=$proj" --format '{{.Label "com.docker.compose.service"}}' | sort -u | tr '\n' ' ')
  [[ -n "$svcs" && "$svcs" != *gorgone* && "$svcs" != *trap* && $(wc -w <<<"$svcs") -eq 1 ]] \
    && record "install-script: engine only, no gorgone" ok "$svcs" || record "install-script: engine only, no gorgone" ko "${svcs:-none}"
  nets=$([[ -n "$cid" ]] && docker inspect -f '{{range $n, $c := .NetworkSettings.Networks}}{{$n}} {{end}}' "$cid")
  [[ -n "$nets" && " $nets" != *" gls-wan "* && " $nets" != *" gls-central_"* ]] \
    && record "install-script: poller on its own network only (reaches the central through the published port)" ok "$nets" \
    || record "install-script: poller on its own network only (reaches the central through the published port)" ko "${nets:-no container}"
  [[ -n "$cid" && -z "$(docker inspect -f '{{range $p, $b := .NetworkSettings.Ports}}{{range $b}}{{.HostPort}} {{end}}{{end}}' "$cid" 2>/dev/null | tr -d ' ')" ]] \
    && record "install-script: no published port" ok || record "install-script: no published port" ko
  [[ "$(stat -c %a "$IS_DIR/.env" 2>/dev/null)" == 600 ]] && record "install-script: .env mode 0600" ok \
    || record "install-script: .env mode 0600" ko "$(stat -c %a "$IS_DIR/.env" 2>&1)"
  docker inspect -f '{{range .Mounts}}{{.Destination}}={{.RW}} {{end}}' "$cid" 2>/dev/null | grep -cF '/etc/centreon-poller/broker-ca.crt=false' >/dev/null \
    && record "install-script: CA mounted read-only" ok || record "install-script: CA mounted read-only" ko
  wait_until 120 eval 'docker logs "$cid" 2>&1 | grep -cF "bootstrap: CA fingerprint verified" >/dev/null' \
    && record "install-script: bootstrap verified the CA fingerprint" ok || record "install-script: bootstrap verified the CA fingerprint" ko
  # One CA path for every poller (contracts § 11.C5): the mounted CA copied to the web-rendered default.
  docker exec "$cid" sh -c 'cmp -s /etc/centreon-poller/broker-ca.crt /etc/centreon-broker/certs/ca.crt' 2>/dev/null \
    && record "install-script: CA copied to /etc/centreon-broker/certs/ca.crt (11.C5)" ok \
    || record "install-script: CA copied to /etc/centreon-broker/certs/ca.crt (11.C5)" ko

  wait_until 300 poller_capable "$uid" && record "install-script: poller connected over TLS, capable" ok \
    || { record "install-script: poller connected over TLS, capable" ko "$(cbd_pollers | head -c 300)"; }
  code=$(api GET "/configuration/monitoring-servers/$pid/generate-and-reload")
  [[ "$code" == 204 ]] && wait_until 300 eval '[[ -n "$(poller_config_version "$uid")" ]]' \
    && record "install-script: first export applied (config_version)" ok \
    || record "install-script: first export applied (config_version)" ko "HTTP $code"
  # The delivered cbmod must dial what the command dialed (contracts § 11.S3).
  wait_until 120 is_dials_external "$cid" \
    && record "install-script: delivered cbmod dials ${IS_HOST}:${GLS_BROKER_PUBLIC_PORT:-5669} (ca_name ${IS_HOST})" ok \
    || record "install-script: delivered cbmod dials ${IS_HOST}:${GLS_BROKER_PUBLIC_PORT:-5669} (ca_name ${IS_HOST})" ko \
         "$(is_module_json "$cid" | jq -c '[.centreonBroker.output[]? | select(.type == "bbdo_client") | {host, port, ca_name}]' 2>/dev/null | head -c 200)"
  sleep 30
  wait_until 120 poller_capable "$uid" && record "install-script: poller capable after the export restart" ok \
    || record "install-script: poller capable after the export restart" ko "$(is_engine_diag "$cid")"
  wait_until 420 service_critical gls-hi && record "install-script: check result upstream (gls-hi/gls-crit CRITICAL)" ok \
    || record "install-script: check result upstream (gls-hi/gls-crit CRITICAL)" ko

  # Leak check: console + script logs + everything uploaded.
  # The CA is public: searched in the script output only (the creation answer in $LOG_DIR carries it).
  local logs=("$PRIV_DIR/install.console" "$PRIV_DIR/install-bad.console" "$IS_DIR/log" "$IS_BAD_DIR/log")
  [[ -n "$cid" ]] && docker logs "$cid" >"$PRIV_DIR/install-engine.console" 2>&1 && logs+=("$PRIV_DIR/install-engine.console")
  for v in "$tok" "$appsecret" "$salt"; do
    grep -rqF -- "$v" "${logs[@]}" "$LOG_DIR" 2>/dev/null && leaks=$((leaks + 1))
  done
  grep -rqF -- "$ca_line" "${logs[@]}" 2>/dev/null && leaks=$((leaks + 1))
  [[ -s "$IS_DIR/log/install-poller.log" ]] || leaks=$((leaks + 100))
  (( leaks == 0 )) && record "install-script: no token, appsecret, salt nor CA PEM in console, logs or artifact" ok \
    || record "install-script: no token, appsecret, salt nor CA PEM in console, logs or artifact" ko \
         "$(( leaks % 100 )) of 4 values found$( (( leaks >= 100 )) && echo ', no install-poller.log')"
  # Redacted console copies for the artifact.
  local f out
  for f in install install-bad install-engine; do
    [[ -f "$PRIV_DIR/$f.console" ]] || continue
    out=$(<"$PRIV_DIR/$f.console")
    for v in "$tok" "$appsecret" "$salt"; do out=${out//"$v"/***}; done
    printf '%s\n' "$out" >"$LOG_DIR/$f.console.log"
  done
}

# ---------- rrd: perfdata reaches rrdcached ----------

rrd_errors() { # count of RRD connect errors in the central cbd logs
  { cc logs --no-color centreon-broker 2>/dev/null; cc exec -T centreon-broker sh -c 'cat /var/log/centreon-broker/*.log 2>/dev/null'; } \
    | grep -ciE 'rrd.*could not connect'
}
rrd_ids() { # -> "index_id metric_id" of gls-hc/gls-perf/gls_value
  sql centreon_storage "SELECT i.id, m.metric_id FROM index_data i JOIN metrics m ON m.index_id=i.id WHERE i.host_name='gls-hc' AND i.service_description='gls-perf' AND m.metric_name='gls_value'" | head -1
}
rrd_files() { # rrd_files <index_id> <metric_id>: both files exist in the volumes shared with rrdcached
  cc exec -T centreon-broker sh -c 'test -s "/var/lib/centreon/status/$0.rrd" && test -s "/var/lib/centreon/metrics/$1.rrd"' "$1" "$2"
}

cmd_rrd() {
  local iid mid
  if wait_until 600 eval '[[ -n "$(rrd_ids)" ]]'; then
    read -r iid mid <<<"$(rrd_ids)"; record "rrd: gls-hc/gls-perf metric in centreon_storage" ok "index $iid metric $mid"
  else
    record "rrd: gls-hc/gls-perf metric in centreon_storage" ko; return
  fi
  wait_until 600 rrd_files "$iid" "$mid" && record "rrd: status + metric .rrd files in the rrdcached volumes" ok "status/$iid.rrd metrics/$mid.rrd" \
    || { record "rrd: status + metric .rrd files in the rrdcached volumes" ko "$(cc exec -T centreon-broker ls /var/lib/centreon/metrics /var/lib/centreon/status 2>&1 | head -c 200)"; }
  # Startup errors (rrdcached not up yet) are tolerated: none may follow.
  local n1 n2
  n1=$(rrd_errors); sleep 90; n2=$(rrd_errors)
  [[ "$n2" == "$n1" ]] && record "rrd: no RRD connect error in the central cbd after startup" ok "${n1} at startup" \
    || record "rrd: no RRD connect error in the central cbd after startup" ko "$n1 -> $n2"
}

# ---------- license-fingerprint: LM instance fingerprint in containers (phase 3, MON-216369) ----------
# CENTREON_LICENSE_FINGERPRINT=instance on fpm + worker: fingerprint = sha256 of the
# encrypted instance id in the DB, not of the MACs. Only fingerprints (sha256) are printed;
# the command's stderr stays in $PRIV_DIR.

LM_CONSOLE=/usr/share/centreon/bin/console.new   # the LM command is only wired in console.new

lm_fp() { # lm_fp <service> [--regenerate]: sets FP (stdout last line if sha256) and FP_RC
  FP=""; FP_RC=0
  cc exec -T -u www-data "$1" php "$LM_CONSOLE" centreon-license-manager:fingerprint -n --no-ansi ${2:-} \
    >"$PRIV_DIR/fp.out" 2>>"$PRIV_DIR/license-fp.err" || FP_RC=$?
  FP=$(tail -n 1 "$PRIV_DIR/fp.out" | tr -d '\r')
  [[ "$FP" =~ ^[0-9a-f]{64}$ ]] || FP=""
}
lm_fp_mac() { # lm_fp_mac [--regenerate]: same, in a one-off worker container without the env (MAC mode)
  FP=""; FP_RC=0
  cc run --rm --no-deps -T -e CENTREON_LICENSE_FINGERPRINT= autodiscovery-worker \
    su -s /bin/sh www-data -c 'exec php "$0" centreon-license-manager:fingerprint -n --no-ansi "$@"' "$LM_CONSOLE" ${1:-} \
    >"$PRIV_DIR/fp.out" 2>>"$PRIV_DIR/license-fp.err" || FP_RC=$?
  FP=$(tail -n 1 "$PRIV_DIR/fp.out" | tr -d '\r')
  [[ "$FP" =~ ^[0-9a-f]{64}$ ]] || FP=""
}
svc_env() { cc exec -T "$1" printenv CENTREON_LICENSE_FINGERPRINT 2>/dev/null | tr -d '\r'; }
svc_mac() { cc exec -T "$1" sh -c 'cat /sys/class/net/eth0/address' 2>/dev/null | tr -d '\r'; }
fp_s() { printf '%s' "${1:0:16}"; }

cmd_license_fp() {
  local f1 w1 f2 n1 w2 f3 m1 mf mw rc n

  [[ "$(svc_env fpm)" == instance && "$(svc_env autodiscovery-worker)" == instance ]] \
    && record "license-fp: CENTREON_LICENSE_FINGERPRINT=instance on fpm and worker" ok \
    || { record "license-fp: CENTREON_LICENSE_FINGERPRINT=instance on fpm and worker" ko "fpm=$(svc_env fpm) worker=$(svc_env autodiscovery-worker)"; return; }

  # Same image, different MACs, same fingerprint.
  mf=$(svc_mac fpm); mw=$(svc_mac autodiscovery-worker)
  lm_fp fpm; f1=$FP; rc=$FP_RC
  [[ -n "$f1" && $rc == 0 ]] && record "license-fp: fpm prints a sha256 fingerprint" ok "$(fp_s "$f1")" \
    || { record "license-fp: fpm prints a sha256 fingerprint" ko "exit $rc"; return; }
  lm_fp autodiscovery-worker; w1=$FP
  [[ -n "$mf" && -n "$mw" && "$mf" != "$mw" && "$w1" == "$f1" ]] \
    && record "license-fp: worker (other MAC) prints the same fingerprint" ok "$(fp_s "$w1")" \
    || record "license-fp: worker (other MAC) prints the same fingerprint" ko "worker $(fp_s "$w1") fpm $(fp_s "$f1") macs differ: $([[ "$mf" != "$mw" ]] && echo yes || echo no)"

  # Kept on an fpm recreate (same DB volume, same APP_SECRET).
  cc up -d --force-recreate --no-deps fpm >>"$LOG_DIR/license-fp.log" 2>&1
  if wait_until 300 service_ready cc fpm; then
    lm_fp fpm; f2=$FP
    [[ "$f2" == "$f1" && "$(svc_mac fpm)" != "$mf" ]] \
      && record "license-fp: unchanged after an fpm recreate (new MAC)" ok "$(fp_s "$f2")" \
      || record "license-fp: unchanged after an fpm recreate (new MAC)" ko "$(fp_s "$f1") -> $(fp_s "$f2")"
  else
    record "license-fp: unchanged after an fpm recreate (new MAC)" ko "fpm not ready after recreate"; return
  fi

  # Regenerate (intentional clone): new value, seen by the worker, then stable.
  lm_fp fpm --regenerate; n1=$FP; rc=$FP_RC
  [[ $rc == 0 && -n "$n1" && "$n1" != "$f1" ]] \
    && record "license-fp: --regenerate prints a new fingerprint" ok "$(fp_s "$f1") -> $(fp_s "$n1")" \
    || record "license-fp: --regenerate prints a new fingerprint" ko "exit $rc $(fp_s "$n1")"
  lm_fp autodiscovery-worker; w2=$FP
  lm_fp fpm; f3=$FP
  [[ -n "$n1" && "$w2" == "$n1" && "$f3" == "$n1" ]] \
    && record "license-fp: new fingerprint stable on fpm and worker" ok \
    || record "license-fp: new fingerprint stable on fpm and worker" ko "fpm $(fp_s "$f3") worker $(fp_s "$w2") new $(fp_s "$n1")"

  # MAC mode (env unset) still works; --regenerate refused there, instance id untouched.
  lm_fp_mac; m1=$FP; rc=$FP_RC
  [[ $rc == 0 && -n "$m1" && "$m1" != "$n1" ]] \
    && record "license-fp: MAC mode without the env (one-off container)" ok "$(fp_s "$m1")" \
    || record "license-fp: MAC mode without the env (one-off container)" ko "exit $rc $(fp_s "$m1")"
  lm_fp_mac --regenerate; rc=$FP_RC
  lm_fp fpm
  [[ $rc == 1 && "$FP" == "$n1" ]] \
    && record "license-fp: --regenerate refused in MAC mode, instance fingerprint kept" ok \
    || record "license-fp: --regenerate refused in MAC mode, instance fingerprint kept" ko "exit $rc, fpm $(fp_s "$FP")"

  # The non-locked CI license stays valid (fpm was recreated: new session, maybe a new httpd upstream).
  if ! { ui_login && wait_until 60 licenses_are true; }; then
    cc restart httpd >>"$LOG_DIR/license-fp.log" 2>&1; wait_until 120 service_ready cc httpd; ui_login
  fi
  wait_until 60 licenses_are true \
    && record "license-fp: CI license still valid" ok "$(licenses_state)" \
    || record "license-fp: CI license still valid" ko "$(licenses_state)"

  n=$(gorgone_procs)
  [[ "$n" == 0 ]] && record "license-fp: no gorgone process in any gls container" ok || record "license-fp: no gorgone process in any gls container" ko "$n"
  rm -f "$MOD_JAR" "$PRIV_DIR/ui.out" "$PRIV_DIR/fp.out"
}

cbd_log_files() { # cbd log files (lost on recreate), lines with credentials dropped
  cc exec -T centreon-broker sh -c 'cat /var/log/centreon-broker/*.log 2>/dev/null' | grep -viE 'password|token|secret' >>"$LOG_DIR/cbd-files.log"
}

cmd_logs() {
  cbd_log_files
  { cc ps -a; cp_ ps -a; } >"$LOG_DIR/ps.txt" 2>&1
  cc logs --no-color --timestamps >"$LOG_DIR/central.log" 2>&1
  cp_ logs --no-color --timestamps >"$LOG_DIR/poller.log" 2>&1
  sql centreon "SELECT id,name,localhost,poller_type,remote_channel,ns_activate FROM nagios_server" >"$LOG_DIR/nagios_server.tsv" 2>&1
  sql centreon_storage "SELECT instance_id,name,running,deleted,last_alive FROM instances" >"$LOG_DIR/instances.tsv" 2>&1
  return 0
}

cmd_down() { # only the gls projects this script started
  local proj
  proj=$(is_project)
  [[ -z "$proj" && -s "$PRIV_DIR/install.env" ]] && proj=$(sed -n 's/^IS_PROJECT=//p' "$PRIV_DIR/install.env")
  [[ -n "$proj" && -f "$IS_DIR/docker-compose.yaml" ]] \
    && (cd "$IS_DIR" && docker compose -p "$proj" down -v --remove-orphans >/dev/null 2>&1)
  cp_ down -v --remove-orphans >/dev/null 2>&1
  cc down -v --remove-orphans >/dev/null 2>&1
  docker network rm gls-wan >/dev/null 2>&1
  return 0
}

cmd=${1:-}; shift || true
case "$cmd" in
  up) FAIL_FAST=up; cmd_up ;;
  step0) cmd_step0 ;;
  c1) cmd_c1 "$@" ;;
  c2) cmd_c2 "$@" ;;
  c3) cmd_c3 "$@" ;;
  plugins) cmd_plugins ;;
  ca) cmd_ca ;;
  tls-negative) cmd_tls_negative ;;
  state) cmd_state ;;
  rrd) cmd_rrd ;;
  modules) cmd_modules ;;
  disco) cmd_disco ;;
  disco-scheduled) cmd_disco_scheduled ;;
  disco-plugin-install) cmd_disco_plugin_install ;;
  svc-disco) cmd_svc_disco ;;
  svc-disco-apply) cmd_svc_disco_apply ;;
  svc-disco-cron) cmd_svc_disco_cron ;;
  install-script) cmd_install_script ;;
  license-fingerprint) cmd_license_fp ;;
  logs) cmd_logs; exit 0 ;;
  down) cmd_down; exit 0 ;;
  *) sed -n '2,27p' "$0"; exit 2 ;;
esac
summary "$cmd $*"
exit $(( failures > 0 ))
