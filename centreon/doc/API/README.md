# API Documentation Guide

`centreon-api.yaml` is the on-premise OpenAPI document; `centreon-cloud-api.yaml` the Cloud one.

## Update the documentation

| Endpoint                         | How                                                                                                       |
| -------------------------------- | --------------------------------------------------------------------------------------------------------- |
| `src/App` (API Platform)         | Run `php bin/console.new app:open-api:merge --override` from `centreon/`, then commit `centreon-api.yaml` |
| `src/Core`, legacy `/api/latest` | Edit the endpoint's file in `latest/`, referenced from `centreon-api.yaml` or `centreon-cloud-api.yaml`   |

## How to check

From `doc/API/`, after `pnpm install`:

```console
pnpm exec redocly lint centreon-api.yaml centreon-cloud-api.yaml
```

The `backend-lint` job of [`web.yml`](../../../.github/workflows/web.yml) runs the same lint, and fails when
`centreon-api.yaml` differs from the output of `app:open-api:merge`.

## How to build ?

```console
pnpm --filter redoc-centreon-web-openapi exec redocly build-docs centreon-api.yaml -o centreon-api.html
```
