# Centreon Web frontend

How to install, run, build and check the React application. Its structure and rules are in [`ARCHITECTURE.md`](ARCHITECTURE.md).

Run every command from `centreon/`, the pnpm workspace root. Requirements: pnpm 10 and Node 24, the versions the CI uses.

## Install

```bash
pnpm install
```

## Develop

```bash
pnpm build:dev   # rspack dev server, on port 9090
```

The dev server serves the assets only: the pages and the API come from a running Centreon platform.

## Build

```bash
pnpm build           # production build
pnpm build:analyze   # the same, with the bundle analyser
```

## Check

| Command           | Does                                                        |
| ----------------- | ----------------------------------------------------------- |
| `pnpm lint`       | Biome on `www/front_src`                                    |
| `pnpm lint:fix`   | the same, fixing what it can                                |
| `pnpm type-check` | `tsc` on the application and the browser tests (runs in CI) |

## Test

| Command                                         | Does                                                         |
| ----------------------------------------------- | ------------------------------------------------------------ |
| `pnpm test <path>`                              | Jest, pure logic                                             |
| `pnpm rstest:run <path>`                        | rstest browser tests, headless (`-t '<name>'` for one)       |
| `pnpm rstest:ui <path>`                         | the same in a visible browser, to debug                      |
| `pnpm cypress:run --spec <path>`                | one legacy Cypress component spec                            |
| `pnpm cypress:run:updateSnapshot --spec <path>` | update one legacy spec's snapshots, after reviewing its diff |

Without a path, `pnpm test` and `pnpm rstest:run` run every test.

Browsers, once: `pnpm rstest:install` for `rstest:run`, then `pnpm exec playwright install chromium` for `rstest:ui`, and `pnpm cypress:install` for Cypress.

How to write a test: [testing guide](../../doc/front/guide/testing.md).
