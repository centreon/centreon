# Logging — operating the log files

Where Centreon Web writes its logs, what each file holds, and how to read them. For writing a log call: [`logging.md`](logging.md). For the pipeline that builds the records: [`logging-pipeline.md`](logging-pipeline.md).

## Files

All files live in `/var/log/centreon/`. Channels and handlers: [`config.new/packages/monolog.yaml`](../../../config.new/packages/monolog.yaml). Rotation: [`logrotate/centreon`](../../../logrotate/centreon) (weekly, 52 rotations, `copytruncate`).

| File                                                                                                                 | Holds                                                                                                         |
| -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| `prod.web.log`                                                                                                       | Catch-all: every channel not excluded below (`app`, `request`, `php`, `security`, `web`, …)                   |
| `prod.access.log`                                                                                                    | `authentication` channel: logins, logouts, token refreshes, 401, 403                                          |
| `login.log`                                                                                                          | Legacy copy of login events, for fail2ban: see [below](#loginlog-and-fail2ban)                                |
| `prod.token.log`, `prod.password.log`, `prod.upgrade.log`, `prod.plugin-pack-manager.log`, `prod.poller-install.log` | One dedicated channel each                                                                                    |
| `prod.deprecations.log`                                                                                              | Not created by default (`deprecation` goes to a null handler in prod); rotated if a local override enables it |
| `license-manager.log`, `autodiscovery_job.log`                                                                       | Module channels, historical names kept; rotated by each module's packaging, not by `logrotate/centreon`       |

Excluded from `prod.web.log`: `event`, `doctrine`, `console`, `deprecation` and every channel with its own file.

## What gets written

- `prod.web.log` buffers each request and writes it only when a record reaches `error`. A request that only logs `warning` or lower leaves **no line**: client errors (HTTP 4xx, logged at `warning`) are diagnosed from the HTTP access log.
- A 404 or 405 never triggers the write: bot scans stay out.
- Records written to `prod.web.log` do not also reach `var/log/<env>.log` (`bubble: false`).
- In dev, every record is written at once, to a daily file kept 14 days.

## Line formats

Monolog lines: `[RFC3339 date] channel.LEVEL: message {context JSON} {extra JSON}`.

```
[2026-05-06T09:44:19+00:00] app.INFO: Handled command.bus App\…\UpdateHostCommand {"dispatch_id":"6823…","duration_ms":42.187,…} {"uid":"89796c2","url":"/api/latest/…",…}
[2026-05-06T09:44:20+00:00] app.CRITICAL: Failed to handle command.bus App\…\UpdateHostCommand {…,"exception":{"exceptions":[{"type":"RuntimeException","message":"…","code":0,"file":"…","line":87,"trace":[…]}]}} {"uid":"89796c2",…}
```

`prod.web.log` also receives the native PHP-FPM `error_log` (parse error, pre-boot fatal, out of memory), in PHP's own format. Match a line by its start:

- `^\[\d{4}-\d{2}-\d{2}T` → Monolog record.
- `^\[\d{2}-[A-Z][a-z]{2}-\d{4}` → PHP-FPM native error.

## Correlating records

- `extra.uid`: one id per HTTP request or CLI run, on every channel and every file. `grep '"uid":"89796c2"' /var/log/centreon/*.log` gives the request's full chronology.
- `context.dispatch_id`: pairs the `Dispatching` and `Handled` / `Failed to handle` records of one bus dispatch.
- Secrets appear as `***`. A non-secret field whose name contains a keyword (`password_changed_at`) is masked too, by design.

## `login.log` and fail2ban

fail2ban jails watch `logpath = /var/log/centreon/login.log`. Login events are therefore written twice: to `prod.access.log` (JSON context: `event`, `status`, `user_id`, `ip_address`, `provider`) and to `login.log` in the historical pipe-delimited format `date|uid|page|option|message`. Writers: `LoggerAuthentication` (OpenID, SAML, WebSSO and facade events) and `CentreonUserLog` (legacy local and LDAP path). Messages keep the historical pattern:

```
authentication.WARNING: [local] [172.18.0.1] Authentication failed for 'admin' : invalid credentials {"event":"login.failure","status":"failure","user_id":null,"provider":"local","ip_address":"172.18.0.1"}
```
