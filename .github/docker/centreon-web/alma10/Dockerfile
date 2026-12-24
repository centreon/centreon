ARG REGISTRY_URL=ghcr.io/centreon/centreon
ARG FROM_IMAGE_VERSION=develop-alma10

FROM ${REGISTRY_URL}/centreon-web-dependencies-collect:${FROM_IMAGE_VERSION}

ARG STABILITY
ARG MAJOR_VERSION
ARG WEB_MINOR_VERSION

COPY --chmod=755 ./.github/docker/centreon-web/alma10/entrypoint /usr/share/centreon
COPY --chown=apache:apache ./.github/docker/centreon-web/alma10/configuration /usr/share/centreon/www/install/tmp

COPY ./.github/docker/centreon-web/sql/* /usr/local/src/sql/data/

RUN --mount=type=bind,src=packages-centreon,dst=/tmp/packages-centreon bash -e <<EOF

if ! grep -q '^tsflags=nodocs' /etc/dnf/dnf.conf; then
  echo 'tsflags=nodocs' >> /etc/dnf/dnf.conf
fi

if [[ "$STABILITY" == "testing" ]]; then
  dnf config-manager --set-disabled 'centreon*unstable*'
elif [[ "$STABILITY" == "stable" ]]; then
  dnf config-manager --set-disabled 'centreon*unstable*' --set-disabled 'centreon*testing*'
fi
dnf config-manager --set-disabled 'centreon-plugin*unstable*' --set-disabled 'centreon-plugin*testing*'

# Flaky mirrors: retry metadata, then skip unavailable non-centreon repos.
SKIP_OPTS=
ok=0
for i in 1 2 3; do
  if dnf clean metadata && dnf makecache --setopt=timeout=60 --setopt=retries=5; then
    ok=1
    break
  fi
  echo "dnf makecache failed (attempt \$i/3)" >&2
  if [ "\$i" -lt 3 ]; then sleep 15; fi
done
if [ "\$ok" != 1 ]; then
  SKIP_OPTS=\$(dnf -q repolist --enabled | awk '\$1 != "repo" && \$1 !~ /^centreon/ {printf " --setopt=%s.skip_if_unavailable=True", \$1}')
  echo "::warning::dnf metadata refresh failed 3 times, skipping unavailable OS repos:\$SKIP_OPTS"
fi

# mod_ssl for the HTTPS overlay; soft when OS repos are skipped (04-tls.sh falls back).
if ! dnf install -y \$SKIP_OPTS mod_ssl; then
  [ -n "\$SKIP_OPTS" ] || exit 1
  echo "::warning::mod_ssl not installed, 04-tls.sh will install it at runtime"
fi
if rpm -q mod_ssl >/dev/null; then
  # Drop the snake-oil vhost so HTTP mode starts; 04-tls.sh adds Listen 443 in HTTPS mode.
  echo '# Emptied for CI, see 04-tls.sh' > /etc/httpd/conf.d/ssl.conf
fi

if [[ "$STABILITY" == "stable" ]]; then
  dnf install -y \$SKIP_OPTS \
    centreon-poller-${MAJOR_VERSION}.${WEB_MINOR_VERSION} \
    centreon-trap-${MAJOR_VERSION}.${WEB_MINOR_VERSION} \
    centreon-web-${MAJOR_VERSION}.${WEB_MINOR_VERSION}
else
  dnf install -y \$SKIP_OPTS /tmp/packages-centreon/centreon-*.rpm
fi

sed -i -E 's#^date\.timezone.+#date.timezone = Europe/Paris#g' /etc/php.d/20-timezone.ini

if [[ "$STABILITY" == "stable" ]]; then
  # Released packages may predate the postinstall that creates it 0664.
  [ -e /var/log/centreon/prod.web.log ] || install -o apache -g apache -m 0664 /dev/null /var/log/centreon/prod.web.log
else
  # Packages from this build: the centreon-web postinstall must have created it.
  find /var/log/centreon/prod.web.log -perm 0664 -user apache -group apache | grep -q . || {
    echo "prod.web.log was not created 0664 apache:apache by the centreon-web postinstall" >&2
    ls -l /var/log/centreon >&2
    exit 1
  }
fi

# Tune php-fpm for CI: ondemand mode to avoid spawning idle workers at startup
sed -i 's/^pm = .*/pm = ondemand/' /etc/php-fpm.d/*.conf
sed -i 's/^pm\.max_children = .*/pm.max_children = 10/' /etc/php-fpm.d/*.conf
if grep -Eq '^[;[:space:]]*pm\.process_idle_timeout\s*=' /etc/php-fpm.d/www.conf; then
  sed -Ei 's|^[;[:space:]]*pm\.process_idle_timeout\s*=.*|pm.process_idle_timeout = 10s|' /etc/php-fpm.d/www.conf
else
  echo 'pm.process_idle_timeout = 10s' >> /etc/php-fpm.d/www.conf
fi

systemctl stop gorgoned
systemctl stop centengine
systemctl stop cbd
systemctl stop httpd
systemctl stop php-fpm
systemctl stop snmpd
systemctl stop crond

dnf clean all

EOF

EXPOSE 80

ENTRYPOINT ["/usr/share/centreon/container.sh"]

ENV CENTREON_DATASET="1"
ENV CENTREON_LANG="en_US"
