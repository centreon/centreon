#!/bin/bash

manageUsersAndGroups() {
  echo "Managing users and groups for apache ..."

  # centreon-engine, centreon-broker and centreon-gorgone are no longer guaranteed to be
  # installed alongside centreon-web (it is now a standalone package), so only add apache
  # to the groups that actually exist. usermod -a -G fails atomically if any listed group
  # is missing, which would otherwise leave apache out of the (always present) centreon
  # group too.
  local optional_groups=""
  for grp in centreon-engine centreon-broker centreon-gorgone; do
    getent group "$grp" >/dev/null 2>&1 && optional_groups="${optional_groups}${grp},"
  done

  if [ "$1" = "rpm" ]; then
    usermod apache -a -G "${optional_groups}centreon"
    getent passwd centreon-gorgone >/dev/null 2>&1 && usermod centreon-gorgone -a -G apache
    getent passwd centreon-broker >/dev/null 2>&1 && usermod centreon-broker -a -G apache
    usermod centreon -a -G apache
  else
    usermod www-data -a -G "${optional_groups}centreon"
    getent passwd centreon-gorgone >/dev/null 2>&1 && usermod centreon-gorgone -a -G www-data
    getent passwd centreon-broker >/dev/null 2>&1 && usermod centreon-broker -a -G www-data
    usermod centreon -a -G www-data
  fi
}

updateConfigurationFiles() {
  export MIN=$(awk 'BEGIN{srand(); print int(rand()*60)}')
  export HOUR=$(awk 'BEGIN{srand(); print int(rand()*24)}')
  sed -i -E "s/0\s0(.*)centreon\-send\-stats\.php(.*)/$MIN $HOUR\1centreon-send-stats.php\2/" /etc/cron.d/centreon

  if grep -REq "%APP_SECRET%" /usr/share/centreon/.env*; then
    # Create HASH secret for Symfony application
    echo "Updating APP_SECRET in centreon environment files ..."
    REPLY=($(dd if=/dev/urandom bs=32 count=1 status=none | /usr/bin/php -r "echo bin2hex(fread(STDIN, 32));")); sed -i "s/%APP_SECRET%/$REPLY/g" /usr/share/centreon/.env*
  fi

  echo "Updating centreon perl configuration files to central mode ..."
  sed -i -e "s/\$instance_mode = \"poller\";/\$instance_mode = \"central\";/g" /etc/centreon/conf.pm
  sed -i -e 's/mode => 1/mode => 0/g' /etc/centreon/centreontrapd.pm
}

setPhpTimezone() {
  if [ "$1" = "rpm" ]; then
    PHP_CONFIG_DIR="/etc/php.d"
    PHP_CONFIG_FILE="20-timezone.ini"
  else
    PHP_CONFIG_DIR="/etc/php/@PHP_MIN_VERSION@/mods-available"
    PHP_CONFIG_FILE="timezone.ini"
  fi

  if grep -REq "^date.timezone" $PHP_CONFIG_DIR; then
    echo "Php timezone already set, skipping automatic configuration..."
  else
    PHP_TIMEZONE=$(php -r '
      function getMachineTimezone() {
        foreach (["cat /etc/timezone 2> /dev/null", "date \"+%Z\""] as $shellCommand) {
          $timezoneName = trim(shell_exec($shellCommand));
          if (!empty($timezoneName)) {
            if (date_default_timezone_set($timezoneName) === false) {
              $timezoneName = timezone_name_from_abbr($timezoneName);
            }

            if (!empty($timezoneName) && date_default_timezone_set($timezoneName) !== false) {
              return $timezoneName;
            }
          }
        }

        return "UTC";
      }

      echo getMachineTimezone();
    ' 2>/dev/null || echo "UTC")

    echo "Setting php timezone to ${PHP_TIMEZONE} ..."
    echo "date.timezone = ${PHP_TIMEZONE}" >> $PHP_CONFIG_DIR/$PHP_CONFIG_FILE
    if [ "$1" = "deb" ]; then
      phpenmod -v @PHP_MIN_VERSION@ timezone
    fi
  fi
}

migratePhpTimezone() {
  if [ "$1" = "deb" ]; then
    OLD_PHP_CONFIG_DIR="/etc/php/8.1/mods-available"
    PHP_CONFIG_DIR="/etc/php/@PHP_MIN_VERSION@/mods-available"
    PHP_CONFIG_FILE="timezone.ini"

    if ! grep -REq "^date.timezone" $PHP_CONFIG_DIR && test -d $OLD_PHP_CONFIG_DIR && PHP_TIMEZONE=$(grep -RE "^date.timezone\s*=\s*.+" $OLD_PHP_CONFIG_DIR 2>/dev/null | head -n 1 | cut -d "=" -f2 | tr -d '[:space:]'); then
      if [ -n "${PHP_TIMEZONE}" ]; then
        echo "Setting php timezone to ${PHP_TIMEZONE} ..."
        echo "date.timezone = ${PHP_TIMEZONE}" >> $PHP_CONFIG_DIR/$PHP_CONFIG_FILE
        phpenmod -v @PHP_MIN_VERSION@ timezone
      fi
    fi
  fi
}

updateGorgoneConfiguration() {
  # make sure that gorgone configuration file has the central id set
  if [[ -f /etc/centreon-gorgone/config.d/40-gorgoned.yaml && ! "$(cat /etc/centreon-gorgone/config.d/40-gorgoned.yaml | tr -d '\n')" =~ gorgonecore.*id:.*modules: ]]; then
    echo "Forcing central id to gorgone configuration ..."
    sed -Ei 's/(gorgonecore:)/\1\n    id: 1/g' /etc/centreon-gorgone/config.d/40-gorgoned.yaml
  fi
}

manageLocales() {
  if [ "$1" = "deb" ]; then
    # Set locales on system to use in translation
    echo "Generating locales for Centreon translation ..."
    sed -i \
        -e '/^#.* en_US.UTF-8 /s/^#//' \
        -e '/^#.* fr_FR.UTF-8 /s/^#//' \
        -e '/^#.* pt_PT.UTF-8 /s/^#//' \
        -e '/^#.* pt_BR.UTF-8 /s/^#//' \
        -e '/^#.* es_ES.UTF-8 /s/^#//' \
        /etc/locale.gen > /dev/null 2>&1 || :
    locale-gen > /dev/null 2>&1 || :
  fi
}

fixPhpFpmDefaultPoolAclUsers() {
  # AlmaLinux 10 (and minimal installs): php-fpm's default www.conf lists nginx in
  # listen.acl_users, but nginx may not be installed. Remove it to prevent FPM init failure.
  if [ "$1" = "rpm" ] && [ -f /etc/php-fpm.d/www.conf ] && ! id -u nginx &>/dev/null 2>&1; then
    sed -i -E \
      -e 's/^(listen\.acl_users\s*=\s*.+),\s*nginx\s*$/\1/' \
      -e 's/^(listen\.acl_users\s*=\s*)nginx\s*,\s*/\1/' \
      /etc/php-fpm.d/www.conf
  fi
}

PHP_FPM_SOCKET=/run/php-fpm/centreon.sock
PHP_FPM_SOCKET_LISTEN_REGEX='^[[:space:]]*listen[[:space:]]*=[[:space:]]*/run/php-fpm/centreon\.sock[[:space:]]*$'
PHP_FPM_TCP_LISTEN_REGEX='^[[:space:]]*listen[[:space:]]*=[[:space:]]*127\.0\.0\.1:9042[[:space:]]*$'
PHP_FPM_TCP_PROXY_REGEX='fcgi://(127\.0\.0\.1|localhost):9042'

migratePhpFpmToUnixSocket() {
  # Kept (noreplace) files still use the former TCP listener: switch them to the socket.
  local f key value web_user=apache pool=/etc/php-fpm.d/centreon.conf
  local dropin=/etc/systemd/system/php-fpm.service.d/centreon.conf
  if [ "$1" != "rpm" ]; then
    web_user=www-data
    pool=/etc/php/@PHP_MIN_VERSION@/fpm/pool.d/centreon.conf
    dropin=/lib/systemd/system/php@PHP_MIN_VERSION@-fpm.service.d/centreon.conf
  fi

  if [ -f "$pool" ] && grep -Eq "$PHP_FPM_TCP_LISTEN_REGEX" "$pool" && cp -p "$pool" "$pool.tcp-bak"; then
    echo "Switching $pool to the unix socket $PHP_FPM_SOCKET (backup: $pool.tcp-bak) ..."
    sed -E -i "s#$PHP_FPM_TCP_LISTEN_REGEX#listen = $PHP_FPM_SOCKET#" "$pool"
    for key in mode group owner; do
      value=$web_user
      [ "$key" = "mode" ] && value=0660
      grep -Eq "^[[:space:]]*listen\.$key[[:space:]]*=" "$pool" \
        || sed -i "\#^listen = $PHP_FPM_SOCKET\$#a listen.$key = $value" "$pool"
    done
  fi

  # Apache and the systemd unit only follow when the pool is on the socket.
  if [ ! -f "$pool" ] || ! grep -Eq "$PHP_FPM_SOCKET_LISTEN_REGEX" "$pool"; then
    return 0
  fi
  if [ -f "$dropin" ] && ! grep -Eq '^RuntimeDirectory=(.*[[:space:]])?php-fpm([[:space:]]|$)' "$dropin" \
    && cp -p "$dropin" "$dropin.tcp-bak"; then
    echo "Adding RuntimeDirectory=php-fpm to $dropin (backup: $dropin.tcp-bak) ..."
    sed -i '/^\[Service\]/a RuntimeDirectory=php-fpm' "$dropin"
  fi
  for f in /etc/httpd/conf.d/*.conf /etc/apache2/sites-available/*.conf; do
    if [ -f "$f" ] && grep -Eq "$PHP_FPM_TCP_PROXY_REGEX" "$f" && cp -p "$f" "$f.tcp-bak"; then
      echo "Switching $f to the unix socket $PHP_FPM_SOCKET (backup: $f.tcp-bak) ..."
      sed -E -i "s#$PHP_FPM_TCP_PROXY_REGEX#unix:$PHP_FPM_SOCKET|fcgi://localhost#g" "$f"
    fi
  done
}

warnLegacyPhpFpmTcpListener() {
  # What the migration above left on TCP (custom listener or proxy target).
  local f pool=/etc/php-fpm.d/centreon.conf
  if [ "$1" != "rpm" ]; then
    pool=/etc/php/@PHP_MIN_VERSION@/fpm/pool.d/centreon.conf
  fi
  if [ -f "$pool" ] && ! grep -Eq "$PHP_FPM_SOCKET_LISTEN_REGEX" "$pool"; then
    echo "WARNING: $pool does not listen on $PHP_FPM_SOCKET; set listen, listen.owner, listen.group and listen.mode as in the packaged file, then restart php-fpm." >&2
  fi
  for f in /etc/httpd/conf.d/*.conf /etc/apache2/sites-available/*.conf; do
    if [ -f "$f" ] && grep -Eq '^[^#]*fcgi://[^/"]*:9042' "$f"; then
      echo "WARNING: $f still proxies to the php-fpm TCP port 9042, the web interface will not answer; replace fcgi://127.0.0.1:9042 with unix:$PHP_FPM_SOCKET|fcgi://localhost (see /usr/share/centreon/examples/centreon-apache.conf), then restart Apache." >&2
    fi
  done
}

manageApacheAndPhpFpm() {
  echo "Managing apache and php fpm configuration and services ..."
  migratePhpFpmToUnixSocket "$1"
  if [ "$1" = "rpm" ]; then
    fixPhpFpmDefaultPoolAclUsers "$1"
    systemctl daemon-reload ||:
    systemctl restart php-fpm || :
    systemctl restart httpd || :
  else
    update-alternatives --set php /usr/bin/php@PHP_MIN_VERSION@ > /dev/null 2>&1 || :
    a2enmod headers proxy proxy_fcgi proxy_wstunnel setenvif rewrite alias > /dev/null 2>&1 || :
    a2enconf php@PHP_MIN_VERSION@-fpm > /dev/null 2>&1 || :
    a2dissite 000-default > /dev/null 2>&1 || :
    a2ensite centreon > /dev/null 2>&1 || :
    systemctl daemon-reload ||:
    systemctl restart php@PHP_MIN_VERSION@-fpm || :
    systemctl restart apache2 || :
  fi
  warnLegacyPhpFpmTcpListener "$1"
}

rebuildSymfonyCache() {
  if [ "$1" = "deb" ]; then
    echo "Rebuilding Centreon application cache ..."
    rm -rf /var/cache/centreon/symfony
    su - www-data -s /bin/bash -c "/usr/share/centreon/bin/console cache:clear -q" || :
    rm -rf /var/cache/centreon/symfony.new
    su - www-data -s /bin/bash -c "/usr/share/centreon/bin/console.new cache:clear -q" || :
  fi
}

fixSymfonyCacheRights() {
  # MON-69138
  SYMFONY_CACHE_DIR="/var/cache/centreon/symfony"
  if [ -d "$SYMFONY_CACHE_DIR" ]; then
    if [ "$1" = "rpm" ]; then
      chown -R apache:apache "$SYMFONY_CACHE_DIR"
    else
      chown -R www-data:www-data "$SYMFONY_CACHE_DIR"
    fi
    chmod 755 "$SYMFONY_CACHE_DIR"
  fi
}

fixCentreonCronPermissions() {
  # MON-146883
  # Override permissions for cron scripts
  chmod 0755 /usr/share/centreon/cron/outdated-token-removal.php
  chown -R centreon:centreon /usr/share/centreon/cron/outdated-token-removal.php

  # Update log files permissions which have been potentially created by centreon user
  LOG_FILES=(
    "/var/log/centreon/centreon-tokens.log"
  )
  for LOG_FILE in "${LOG_FILES[@]}"; do
    if [ -f "$LOG_FILE" ]; then
      if [ "$1" = "rpm" ]; then
        chown apache:apache "$LOG_FILE"
      else
        chown www-data:www-data "$LOG_FILE"
      fi
    fi
  done
}

archiveLegacyPhpFpmLog() {
  # php-fpm now writes to /var/log/centreon/prod.web.log. On deb the previous
  # error log lives at a php-version-dependent path that logrotate does not
  # cover, so it would linger and keep growing. Archive it as ".old" rather
  # than deleting it, and let the administrator know.
  if [ "$1" = "deb" ]; then
    for old_log in /var/log/php*-fpm-centreon-error.log; do
      if [ -f "$old_log" ]; then
        mv "$old_log" "${old_log}.old"
        echo "NOTICE: php-fpm now writes to /var/log/centreon/prod.web.log. Previous log archived as ${old_log}.old (not covered by logrotate; remove it manually once no longer needed)."
      fi
    done
  fi
}

fixWebLogPermissions() {
  # prod.web.log must be group-writable: console commands run by the web server
  # group (e.g. centreon-broker) append to it. The application creates its log
  # files that way itself, so other log files need nothing here. prod.web.log
  # is the exception, because it is also PHP-FPM's error_log and PHP-FPM
  # creates it 0644 whatever the settings: create it first.
  # Fixing an existing file is only needed for existing configurations, where
  # older versions created it 0644. Remove that part once upgrades from those
  # versions are no longer supported.
  WEB_LOG_FILE="/var/log/centreon/prod.web.log"
  WEB_USER="www-data"
  if [ "$1" = "rpm" ]; then
    WEB_USER="apache"
  fi
  if [ -L "$WEB_LOG_FILE" ]; then
    return 0
  fi
  if [ ! -e "$WEB_LOG_FILE" ]; then
    # Normally created by the package (same attributes as in centreon-poller).
    if [ ! -d "/var/log/centreon" ]; then
      install -d -o centreon -g centreon -m 0774 /var/log/centreon
    fi
    install -o "$WEB_USER" -g "$WEB_USER" -m 0664 /dev/null "$WEB_LOG_FILE"
  elif [ -f "$WEB_LOG_FILE" ]; then
    chgrp "$WEB_USER" "$WEB_LOG_FILE"
    chmod 0664 "$WEB_LOG_FILE"
  fi
}

package_type="rpm"
if  [ "$1" = "configure" ]; then
  package_type="deb"
fi

action="$1"
if  [ "$1" = "configure" ] && [ -z "$2" ]; then
  # Alpine linux does not pass args, and deb passes $1=configure
  action="install"
elif [ "$1" = "configure" ] && [ -n "$2" ]; then
  # deb passes $1=configure $2=<current version>
  action="upgrade"
fi

case "$action" in
  "1" | "install")
    manageUsersAndGroups $package_type
    updateConfigurationFiles
    updateGorgoneConfiguration
    manageLocales $package_type
    setPhpTimezone $package_type
    manageApacheAndPhpFpm $package_type
    fixSymfonyCacheRights $package_type
    fixCentreonCronPermissions $package_type
    fixWebLogPermissions $package_type
    ;;
  "2" | "upgrade")
    manageUsersAndGroups $package_type
    updateConfigurationFiles
    updateGorgoneConfiguration
    manageLocales $package_type
    migratePhpTimezone $package_type
    manageApacheAndPhpFpm $package_type
    fixSymfonyCacheRights $package_type
    rebuildSymfonyCache $package_type
    fixCentreonCronPermissions $package_type
    archiveLegacyPhpFpmLog $package_type
    fixWebLogPermissions $package_type
    ;;
  *)
    # $1 == version being installed
    manageUsersAndGroups $package_type
    ;;
esac
