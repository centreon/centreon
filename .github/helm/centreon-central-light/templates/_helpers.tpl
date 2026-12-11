{{- define "ccl.name" -}}
{{- .Chart.Name | trunc 63 | trimSuffix "-" -}}
{{- end -}}

{{- define "ccl.labels" -}}
helm.sh/chart: {{ printf "%s-%s" .Chart.Name .Chart.Version | replace "+" "_" }}
app.kubernetes.io/name: {{ include "ccl.name" . }}
app.kubernetes.io/instance: {{ .Release.Name }}
app.kubernetes.io/version: {{ .Chart.AppVersion | quote }}
app.kubernetes.io/managed-by: {{ .Release.Service }}
{{- end -}}

{{/* (dict "ctx" $ "component" "x") */}}
{{- define "ccl.selectorLabels" -}}
app.kubernetes.io/name: {{ include "ccl.name" .ctx }}
app.kubernetes.io/instance: {{ .ctx.Release.Name }}
app.kubernetes.io/component: {{ .component }}
{{- end -}}

{{/* repository[:tag][@digest] */}}
{{- define "ccl.image" -}}
{{- $ref := .repository -}}
{{- with .tag }}{{ $ref = printf "%s:%s" $ref (toString .) }}{{ end -}}
{{- with .digest }}{{ $ref = printf "%s@%s" $ref . }}{{ end -}}
{{- if and (not .tag) (not .digest) }}{{ fail (printf "image %s needs a tag or a digest" .repository) }}{{ end -}}
{{- $ref -}}
{{- end -}}

{{/* image + pullPolicy lines of a container */}}
{{- define "ccl.imageSpec" -}}
image: {{ include "ccl.image" . }}
imagePullPolicy: {{ .pullPolicy | default "IfNotPresent" }}
{{- end -}}

{{- define "ccl.secretName" -}}
{{- default (printf "%s-secrets" .Release.Name) .Values.secrets.existingSecret -}}
{{- end -}}

{{/* (dict "ctx" $ "name" "ENV" "key" "KEY") */}}
{{- define "ccl.secretEnv" -}}
- name: {{ .name }}
  valueFrom:
    secretKeyRef:
      name: {{ include "ccl.secretName" .ctx }}
      key: {{ .key }}
{{- end -}}

{{- define "ccl.tzEnv" -}}
- { name: TZ, value: {{ .Values.timezone | default "UTC" | quote }} }
{{- end -}}

{{- define "ccl.dbHost" -}}
{{- if .Values.database.bundled -}}db{{- else -}}{{ required "database.externalHost is required when database.bundled=false" .Values.database.externalHost }}{{- end -}}
{{- end -}}

{{- define "ccl.pvcName" -}}
{{- printf "%s-%s" .ctx.Release.Name .name -}}
{{- end -}}

{{- define "ccl.serverName" -}}
{{- if .Values.httpd.serverName -}}
{{- .Values.httpd.serverName -}}
{{- else if .Values.ingress.enabled -}}
{{- if .Values.ingress.tls }}https://{{ end }}{{ required "ingress.host is required when ingress.enabled" .Values.ingress.host }}
{{- else -}}
localhost
{{- end -}}
{{- end -}}

{{/* type / nodePort / loadBalancer fields of an exposable Service */}}
{{- define "ccl.serviceSpecType" -}}
type: {{ .type | default "ClusterIP" }}
{{- if and (eq (.type | default "ClusterIP") "LoadBalancer") .loadBalancerSourceRanges }}
loadBalancerSourceRanges:
  {{- toYaml .loadBalancerSourceRanges | nindent 2 }}
{{- end }}
{{- if and (ne (.type | default "ClusterIP") "ClusterIP") .externalTrafficPolicy }}
externalTrafficPolicy: {{ .externalTrafficPolicy }}
{{- end }}
{{- end -}}

{{- define "ccl.podScheduling" -}}
{{- with .Values.nodeSelector }}
nodeSelector:
  {{- toYaml . | nindent 2 }}
{{- end }}
{{- with .Values.tolerations }}
tolerations:
  {{- toYaml . | nindent 2 }}
{{- end }}
{{- with .Values.affinity }}
affinity:
  {{- toYaml . | nindent 2 }}
{{- end }}
{{- with .Values.imagePullSecrets }}
imagePullSecrets:
  {{- toYaml . | nindent 2 }}
{{- end }}
{{- end -}}

{{/* Root init step: create a volume directory and give it to an owner.
     Copies the image's content first (Docker named-volume copy-up). */}}
{{- define "ccl.seedFn" -}}
seed() {
  mkdir -p "$2"
  [ -d "$1" ] && cp -an "$1/." "$2/"
  chown "$3" "$2"
  chmod "$4" "$2"
}
{{- end -}}

{{/* Internal cbd Service: BBDO for the central engine, remote API for the web. */}}
{{- define "ccl.brokerHost" -}}centreon-broker{{- end -}}
{{- define "ccl.brokerApiUrl" -}}http://{{ include "ccl.brokerHost" . }}:8099{{- end -}}

{{/* SAN of the cbd server certificate: in-cluster names, then the public one. */}}
{{- define "ccl.brokerTlsSan" -}}
{{- $h := include "ccl.brokerHost" . -}}
{{- $san := list $h (printf "%s.%s.svc" $h .Release.Namespace) (printf "%s.%s.svc.cluster.local" $h .Release.Namespace) -}}
{{- with .Values.broker.publicHost }}{{ $san = append $san . }}{{ end -}}
{{- $san = concat $san .Values.broker.extraTlsSan -}}
{{- $san | uniq | join "," -}}
{{- end -}}

{{/* Database TLS (external DB) */}}
{{- define "ccl.dbTlsCaPath" -}}/etc/centreon-db-tls/ca.pem{{- end -}}

{{- define "ccl.dbTlsEnv" -}}
{{- $tls := .Values.database.tls -}}
{{- if $tls.enabled }}
{{- if and $tls.verifyServerCert (not $tls.caCert) }}
{{- fail "database.tls.caCert is required with database.tls.verifyServerCert" }}
{{- end }}
- { name: DATABASE_SSL_ENABLED, value: "1" }
- { name: DATABASE_VERIFY_SERVER_CERT, value: {{ ternary "1" "0" (and $tls.verifyServerCert true) | quote }} }
{{- if $tls.caCert }}
- { name: DATABASE_CA_PATH, value: {{ include "ccl.dbTlsCaPath" . | quote }} }
{{- end }}
{{- end }}
{{- end -}}

{{- define "ccl.dbTlsVolume" -}}
{{- if and .Values.database.tls.enabled .Values.database.tls.caCert }}
- name: db-tls-ca
  configMap:
    name: {{ .Release.Name }}-db-ca
{{- end }}
{{- end -}}

{{- define "ccl.dbTlsMounts" -}}
{{- if and .Values.database.tls.enabled .Values.database.tls.caCert }}
- { name: db-tls-ca, mountPath: {{ include "ccl.dbTlsCaPath" . | dir }}, readOnly: true }
{{- end }}
{{- end -}}

{{/* Env shared by every container of the fpm image (fpm, worker). */}}
{{- define "ccl.webEnv" -}}
{{ include "ccl.tzEnv" . }}
{{ include "ccl.secretEnv" (dict "ctx" . "name" "APP_SECRET" "key" "APP_SECRET") }}
{{ include "ccl.secretEnv" (dict "ctx" . "name" "SALT" "key" "SALT") }}
- { name: CENTREON_LICENSE_FINGERPRINT, value: {{ .Values.fpm.licenseFingerprint | quote }} }
- { name: MYSQL_HOST, value: {{ include "ccl.dbHost" . | quote }} }
- { name: MYSQL_PORT, value: {{ .Values.database.port | toString | quote }} }
- { name: MYSQL_DB_CONFIGURATION, value: {{ .Values.database.configurationDb | quote }} }
- { name: MYSQL_DB_STORAGE, value: {{ .Values.database.storageDb | quote }} }
- { name: MYSQL_USER, value: {{ .Values.database.user | quote }} }
{{ include "ccl.secretEnv" (dict "ctx" . "name" "MYSQL_ROOT_USER" "key" "MYSQL_ROOT_USER") }}
{{ include "ccl.secretEnv" (dict "ctx" . "name" "MYSQL_ROOT_PASSWORD" "key" "MYSQL_ROOT_PASSWORD") }}
{{ include "ccl.secretEnv" (dict "ctx" . "name" "MYSQL_PASSWORD" "key" "MYSQL_PASSWORD") }}
{{- if not .Values.database.bundled }}
- { name: CENTREON_DB_GRANT_SCOPE, value: "schemas" }
{{- end }}
- { name: PHP_TIMEZONE, value: {{ .Values.timezone | quote }} }
- { name: CENTREON_BROKER_API_URL, value: {{ include "ccl.brokerApiUrl" . | quote }} }
{{ include "ccl.secretEnv" (dict "ctx" . "name" "CENTREON_BROKER_API_TOKEN" "key" "BROKER_API_TOKEN") }}
- { name: CENTREON_INTERNAL_API_BASE_URL, value: "http://httpd:80" }
- { name: DEBUG, value: {{ ternary "1" "0" .Values.fpm.debug | quote }} }
{{- include "ccl.dbTlsEnv" . }}
{{- end -}}

{{- define "ccl.valkeyHostPort" -}}
{{- if .Values.valkey.enabled -}}
valkey:6379
{{- else -}}
{{ required "valkey.external.host is required when valkey.enabled=false" .Values.valkey.external.host }}:{{ .Values.valkey.external.port }}
{{- end -}}
{{- end -}}

{{/* (dict "ctx" $ "name" "ENV") */}}
{{- define "ccl.valkeyPasswordEnv" -}}
{{- $ext := .ctx.Values.valkey.external -}}
{{- if and (not .ctx.Values.valkey.enabled) $ext.existingSecret -}}
- name: {{ .name }}
  valueFrom:
    secretKeyRef:
      name: {{ $ext.existingSecret }}
      key: {{ $ext.existingSecretKey }}
{{- else -}}
{{ include "ccl.secretEnv" (dict "ctx" .ctx "name" .name "key" "VALKEY_PASSWORD") }}
{{- end -}}
{{- end -}}

{{/* Install run id: a new fpm image, chart version or install.runId re-runs
     the install Job (upgrade). */}}
{{- define "ccl.installId" -}}
{{- printf "%s|%s|%s" (include "ccl.image" .Values.images.fpm) .Chart.Version (toString .Values.install.runId) | sha256sum | trunc 10 -}}
{{- end -}}

{{/* Waits for the install Job's marker (options.helm_install_id), as root. */}}
{{- define "ccl.waitInstall" -}}
{{ include "ccl.waitInstallAs" (dict "ctx" . "user" "") }}
{{- end -}}

{{/* Same, as database.user when "user" is set (CronJobs: no root password
     in the pod; the query fails until the install Job's GRANTs too). */}}
{{- define "ccl.waitInstallAs" -}}
{{- $ := .ctx -}}
- name: wait-install
  {{- include "ccl.imageSpec" $.Values.images.fpm | nindent 2 }}
  command: ["/bin/sh", "-c"]
  args:
    - |
      until [ "$(mysql --skip-ssl -N -s -h"$MYSQL_HOST" -P"$MYSQL_PORT" -u"$MYSQL_LOGIN" "$MYSQL_DB_CONFIGURATION" \
          -e "SELECT value FROM options WHERE \`key\` = 'helm_install_id'" 2>/dev/null)" = "$INSTALL_ID" ]; do
        echo "Waiting for install $INSTALL_ID..."
        sleep 5
      done
      echo "Install $INSTALL_ID done."
  env:
    - { name: MYSQL_HOST, value: {{ include "ccl.dbHost" $ | quote }} }
    - { name: MYSQL_PORT, value: {{ $.Values.database.port | toString | quote }} }
    - { name: MYSQL_DB_CONFIGURATION, value: {{ $.Values.database.configurationDb | quote }} }
    - { name: INSTALL_ID, value: {{ include "ccl.installId" $ | quote }} }
    {{- if .user }}
    - { name: MYSQL_LOGIN, value: {{ .user | quote }} }
    {{- include "ccl.secretEnv" (dict "ctx" $ "name" "MYSQL_PWD" "key" "MYSQL_PASSWORD") | nindent 4 }}
    {{- else }}
    {{- include "ccl.secretEnv" (dict "ctx" $ "name" "MYSQL_LOGIN" "key" "MYSQL_ROOT_USER") | nindent 4 }}
    {{- include "ccl.secretEnv" (dict "ctx" $ "name" "MYSQL_PWD" "key" "MYSQL_ROOT_PASSWORD") | nindent 4 }}
    {{- end }}
{{- end -}}

{{/* Env of the fpm image's runtime (fpm replicas and the install Job). */}}
{{- define "ccl.fpmEnv" -}}
{{ include "ccl.webEnv" . }}
- { name: RUN_INSTALL, value: "true" }
- { name: RUN_CONFIG_DELIVERY, value: "false" }
- { name: RRD_VOLUMES_CHOWN, value: "false" }
{{ include "ccl.secretEnv" (dict "ctx" . "name" "CENTRAL_POLLER_UID" "key" "CENTRAL_POLLER_UID") }}
- { name: CENTRAL_POLLER_ID, value: {{ .Values.centralEngine.pollerId | quote }} }
- { name: CENTREON_API_USERNAME, value: {{ .Values.api.username | quote }} }
{{ include "ccl.secretEnv" (dict "ctx" . "name" "CENTREON_API_PASSWORD" "key" "CENTREON_API_PASSWORD") }}
- { name: CENTREON_RRDCACHED_HOST, value: rrdcached }
- { name: RRDCACHED_HOST, value: rrdcached }
- { name: RRDCACHED_PORT, value: "42217" }
- { name: PHP_MEMORY_LIMIT, value: {{ .Values.fpm.phpMemoryLimit | quote }} }
- { name: PHP_MAX_EXECUTION_TIME, value: {{ .Values.fpm.phpMaxExecutionTime | toString | quote }} }
- { name: PHP_SESSION_HANDLER, value: redis }
- { name: PHP_SESSION_SAVE_PATH, value: {{ printf "tcp://%s" (include "ccl.valkeyHostPort" .) | quote }} }
{{ include "ccl.valkeyPasswordEnv" (dict "ctx" . "name" "PHP_SESSION_REDIS_PASSWORD") }}
- { name: CENTREON_BROKER_TLS, value: "1" }
- { name: CENTREON_BROKER_TLS_HOSTNAME, value: {{ include "ccl.brokerHost" . | quote }} }
- { name: CENTREON_BROKER_POLLER_HOST, value: {{ required "broker.publicHost is required" .Values.broker.publicHost | quote }} }
- { name: CENTREON_BROKER_POLLER_PORT, value: {{ .Values.broker.publicPort | toString | quote }} }
- { name: ENGINE_STATE_RETENTION_FILE, value: /var/lib/centreon-engine/retention.dat }
{{- end -}}

{{/* Spreads the replicas of a component over the nodes (soft). */}}
{{/* Scheduling of a replicated web component (fpm, httpd): podScheduling,
     plus preferred anti-affinity and a hostname spread (dict ctx component). */}}
{{- define "ccl.webScheduling" -}}
{{- $ := .ctx -}}
{{- $sel := include "ccl.selectorLabels" (dict "ctx" $ "component" .component) | fromYaml -}}
{{- with $.Values.nodeSelector }}
nodeSelector:
  {{- toYaml . | nindent 2 }}
{{- end }}
{{- with $.Values.tolerations }}
tolerations:
  {{- toYaml . | nindent 2 }}
{{- end }}
{{- $aff := deepCopy ($.Values.affinity | default dict) }}
{{- if and $.Values.spread.preferredAntiAffinity (not (hasKey $aff "podAntiAffinity")) }}
{{- $term := dict "weight" 100 "podAffinityTerm" (dict "topologyKey" "kubernetes.io/hostname" "labelSelector" (dict "matchLabels" $sel)) }}
{{- $_ := set $aff "podAntiAffinity" (dict "preferredDuringSchedulingIgnoredDuringExecution" (list $term)) }}
{{- end }}
{{- with $aff }}
affinity:
  {{- toYaml . | nindent 2 }}
{{- end }}
{{- with $.Values.imagePullSecrets }}
imagePullSecrets:
  {{- toYaml . | nindent 2 }}
{{- end }}
topologySpreadConstraints:
  - maxSkew: 1
    topologyKey: kubernetes.io/hostname
    whenUnsatisfiable: {{ $.Values.spread.whenUnsatisfiable }}
    # Count only the pods of the same revision (rolling updates).
    matchLabelKeys: [pod-template-hash]
    labelSelector:
      matchLabels:
        {{- toYaml $sel | nindent 8 }}
{{- end -}}

{{/* NetworkPolicy peer: (dict "ctx" $ "component" "x") */}}
{{- define "ccl.np.from" -}}
- podSelector:
    matchLabels:
      {{- include "ccl.selectorLabels" (dict "ctx" .ctx "component" .component) | nindent 6 }}
{{- end -}}

{{/* Readiness of the fpm image (entrypoint done). */}}
{{- define "ccl.dockerReady" -}}
exec:
  command: [test, -f, /tmp/docker.ready]
{{- end -}}
