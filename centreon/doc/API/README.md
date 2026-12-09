# API Documentation Guide

`centreon-api.yaml` is the on-premise OpenAPI document; `centreon-cloud-api.yaml` the Cloud one. Both reference the
files of `latest/`.

## Where an endpoint is documented

| Endpoint                         | Documentation                                                                                                                        |
| -------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------ |
| `src/App` (API Platform)         | Generated from the resource: run `php bin/console.new app:open-api:merge --override` from `centreon/` and commit `centreon-api.yaml` |
| `src/Core`, legacy `/api/latest` | Written by hand in `latest/`, referenced from `centreon-api.yaml` or `centreon-cloud-api.yaml`                                       |

## Writing an OpenAPI file

- One directory per resource, under the zone of its menu: `latest/onPremise/Configuration/Host/`,
  `latest/onPremise/Configuration/ContactGroup/`; Cloud-only files under `latest/Cloud/`, shared ones under
  `latest/Common/`.
- One file per path, named after the resource and its operations: `AddAndFindHosts.yaml`,
  `GetAndDeleteAndPartialUpdateHost.yaml`.
- Reusable pieces in the resource's `Schema/` and `QueryParameter/` folders, or in `latest/Common/` when shared.
- OpenAPI 3, YAML, in English. Describe each operation: parameters, request body, every response and error code, with
  examples.
- Add the `$ref` to the file under `paths:` of `centreon-api.yaml` or `centreon-cloud-api.yaml`.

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
