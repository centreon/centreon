# Bruno API tests

How to run the Bruno collections of `web-api-workspace/` against a running Centreon Web. When to add a Bruno test: [`doc/php/guide/testing.md`](../../doc/php/guide/testing.md).

## Prerequisites

- Node.js 24 and pnpm.
- Docker, with access to `docker.centreon.com` for the Centreon Web image.

## Install

From `centreon/tests/api/`, install the pinned Bruno CLI:

```bash
pnpm install --frozen-lockfile
```

## Start the platform

From `centreon/tests/api/web-api-workspace/`:

```bash
docker compose --profile web -f ../../../../.github/docker/docker-compose.yml up -d --wait
./global-setup.sh
```

`global-setup.sh` imports the shared fixtures into the `web` container. A collection may also ship a `setup-web.sh`, which CI runs in the container before the collection.

## Run a collection

From `centreon/tests/api/web-api-workspace/`, as CI does:

```bash
node ../../../../.github/scripts/bruno-test-api/bruno-collections-run-workspace.js <Collection>
```

`<Collection>` is a folder of `collections/`, such as `Host`. The script runs `npx bru run` in that folder with the global environment of `environments/` and the collection's own, skips requests tagged `ignore`, and writes its reports to `artifacts/<Collection>/`.

## Excluding a collection from CI

Add `tags: ignore` to the `meta` block of its `collection.bru`:

```
meta {
  name: My Collection
  tags: ignore
}
```

## Troubleshooting

- Check the variables of `environments/Web-global-environment.yml` (server, port, credentials).
- Check that the API answers at the configured base URL.
- The full output of `bru run` is in the console; the reports in `artifacts/`.
