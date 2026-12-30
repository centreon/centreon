# Frontend architecture

React / TypeScript app (`www/front_src/src/`) and its shared packages (`packages/`).
Terms: see the frontend glossary.
Decisions: ADRs of scope `Web` (files `NNNN-web-*.md`) for
`www/front_src`, and of scope `UI` (files `NNNN-ui-*.md`) for `packages/`.

Claude Code: a hook ([`.claude/hooks/biome-on-edit.sh`](../../../.claude/hooks/biome-on-edit.sh))
runs Biome on each frontend file edited with Edit or Write and reports the remaining lint errors.
Other tools: run Biome after each edit.

## Packages

| Path                  | Content                                                                                                                     |
| --------------------- | --------------------------------------------------------------------------------------------------------------------------- |
| `packages/ui`         | `@centreon/ui`: component library, published to npm and used by the centreon-modules frontends. A breaking change cascades. |
| `packages/ui-context` | `@centreon/ui-context`: shared state                                                                                        |
| `packages/js-config`  | `@centreon/js-config`: shared Biome, TS, Jest, Cypress, Rspack configs                                                      |
| `test-setup/`         | Shared test helpers (`@test-setup/api`, `@test-setup/render`, MSW worker)                                                   |

## Commands

Run from `centreon/` (pnpm workspace root; CI uses pnpm 10 and Node 24):

| Command                                         | Does                                                                                                        |
| ----------------------------------------------- | ----------------------------------------------------------------------------------------------------------- |
| `pnpm build`                                    | rspack production build                                                                                     |
| `pnpm build:dev` / `pnpm centreon:watch`        | rspack dev server                                                                                           |
| `pnpm lint` / `pnpm lint:fix`                   | Biome on `www/front_src`                                                                                    |
| `pnpm type-check`                               | `tsc` on app and browser tests (runs in CI)                                                                 |
| `pnpm test`                                     | Jest                                                                                                        |
| `pnpm rstest:run <path>`                        | rstest browser tests (`-t '<name>'` for one)                                                                |
| `pnpm rstest:ui <path>`                         | the same in a visible browser, to debug                                                                     |
| `pnpm cypress:run --spec <path>`                | legacy Cypress component tests                                                                              |
| `pnpm cypress:run:updateSnapshot --spec <path>` | update one legacy spec's snapshots, after reviewing its diff (`packages/ui`: `cypress:run:updateSnapshots`) |

First rstest run: `pnpm rstest:install` (headless Chromium). `pnpm rstest:ui` also needs
`pnpm exec playwright install chromium` once.

`packages/ui` has `lint`, `type-check`, `test`, `rstest:*`, `cypress:*` and `storybook`; run them from that directory.

## Feature

One folder per feature in `www/front_src/src/`.

- Reference: `www/front_src/src/Configuration/HostGroups` (built on `www/front_src/src/Configuration/ConfigurationBase`).
  Standalone page: `www/front_src/src/AgentConfiguration`.
- Layout, inside each feature folder: `api/endpoints.ts`, `api/decoders.ts`; at the feature root `models.ts`, `atoms.ts`,
  `translatedLabels.ts`; `Form/` when it has one. A file the feature does not need is absent
  ([ADR-0014](../../doc/front/adr/0014-web-organise-code-by-feature-with-a-fixed-layout.md)).
- Code style: the Biome configuration is the code style (`biome.json`, extending `packages/js-config/biome/biome.json`).
  No document restates a rule and no code works around one: a disagreement is a change to that shared
  configuration, which the module frontends extend too.
- Components: reuse one from `@centreon/ui` before writing a new one. Function components only; the only
  class is an error boundary, whose fallback is a function component. Enforced in review only.
- Exports: a component file default-exports its component (lazy routes and federated modules need it);
  hooks, atoms, models, decoders, endpoints and labels are named exports. Enforced in review only.
- Routing: every route is a `React.lazy` with a dynamic `import()` (`www/front_src/src/reactRoutes/`). The
  build warns above 300 KB per asset: split the page further. Enforced in review only.
- Modules and widgets: loaded at runtime through Module Federation (`www/front_src/src/federatedModules/`).
- Data: `useFetchQuery` / `useMutationQuery` from `@centreon/ui`, with a decoder from the feature's
  `api/decoders.ts` ([data fetching guide](../../doc/front/guide/data-fetching.md)).
- State: Jotai atoms in `atoms.ts`. No Redux, no new React Context: not yet enforced by a tool
  ([ADR-0020](../../doc/front/adr/0020-web-keep-client-state-in-jotai-atoms.md)).
- Forms: `Form` from `@centreon/ui`, with `useFormInputs.tsx`, `useValidationSchema.ts` (Yup) and
  `defaultValues.ts` in the feature's `Form/`; submit through `useMutationQuery`
  ([ADR-0022](../../doc/front/adr/0022-web-build-forms-with-form-an-inputs-hook-and-a-yup-schema.md)).
- Labels: English constants in `translatedLabels.ts`, the only argument `t()` takes
  ([translation guide](../../doc/front/guide/translation.md)).
- Module- or feature-specific detail goes in an `ARCHITECTURE.md` inside that scope, not here.

## Styling

Styling moves from `tss-react` (`makeStyles` in `*.styles.ts`) to Tailwind v4. Most existing code uses
`makeStyles`; do not copy it.

- New code uses Tailwind utilities and the theme tokens of `packages/ui/src/ThemeProvider/tailwindcss.css`
  (no `tailwind.config`): [ADR-0001](../../doc/front/adr/0001-web-style-new-code-with-tailwind-utilities-and-theme-tokens.md) (Web), [ADR-0002](../../doc/front/adr/0002-ui-style-new-code-with-tailwind-utilities-and-theme-tokens.md) (UI).
- A change migrates the `makeStyles` rules it touches: [ADR-0003](../../doc/front/adr/0003-web-migrate-make-styles-to-tailwind-when-touched.md), [ADR-0004](../../doc/front/adr/0004-ui-migrate-make-styles-to-tailwind-when-touched.md).
- Fallback for what Tailwind cannot express: [ADR-0005](../../doc/front/adr/0005-web-fall-back-to-mui-props-then-tss-react-never-mui-styles.md), [ADR-0006](../../doc/front/adr/0006-ui-fall-back-to-mui-props-then-tss-react-never-mui-styles.md).

How to write class lists and what to do when a utility does not apply: [styling guide](../../doc/front/guide/styling.md).

## Guides

- [Styling](../../doc/front/guide/styling.md): class lists, utilities that do not apply, what a published component keeps overridable.
- [Data fetching](../../doc/front/guide/data-fetching.md): data hooks, query parameters, decoders, errors, cancellation.
- [Testing](../../doc/front/guide/testing.md): which runner, finding elements, API mocks, assertions.
- [Translation](../../doc/front/guide/translation.md): label constants, interpolation, plurals, the `.po` files, what CI checks.
- [`test-setup/MIGRATING_FROM_CYPRESS.md`](../../test-setup/MIGRATING_FROM_CYPRESS.md): migrating a Cypress
  component spec to rstest.

## Tests

| Kind                | Tool                                    | Files                |
| ------------------- | --------------------------------------- | -------------------- |
| Pure logic          | Jest                                    | `*.test.ts(x)`       |
| Components          | rstest (Chromium, Testing Library, MSW) | `*.browser.test.tsx` |
| Components (legacy) | Cypress, being migrated to rstest       | `*.cypress.spec.tsx` |

How to write one: [testing guide](../../doc/front/guide/testing.md). Copy the shape of
`www/front_src/src/Configuration/Hosts/Specs/`.

## `packages/ui`

Rules specific to the published package; the rest of this file applies too.

- Entry points: what a consumer may use is re-exported by name from an entry point `package.json` declares in
  `exports` (`src/index.ts`, `src/components/index.ts`), custom hooks included; the rest is private. A consumer
  never imports a file path. Enforced in review only.
- Tests: run from `packages/ui`, with the same commands. The chart specs (`packages/ui/src/Graph/` except
  `Chart` and `BarChart`, `packages/ui/src/components/Zoom`) stay on Cypress ([ADR-0029](../../doc/front/adr/0029-ui-write-new-component-tests-with-rstest.md)).
- A published component stays overridable by its consumer's utilities: no `!`
  ([styling guide](../../doc/front/guide/styling.md#published-components)).
- A component that fetches takes its endpoint as a prop, and its decoder when the consumer owns the response
  shape ([ADR-0016](../../doc/front/adr/0016-ui-fetch-through-use-fetch-query-and-use-mutation-query.md), [ADR-0018](../../doc/front/adr/0018-ui-decode-every-api-response-with-a-json-decoder.md)).
- A message id is public API ([translation guide](../../doc/front/guide/translation.md#labels-of-packagesui)).
- A `data-testid` the package renders is public API: a consumer's test may select on it
  ([ADR-0042](../../doc/front/adr/0042-ui-keep-centreon-ui-backward-compatible-for-the-module-frontends.md)).

## Definition of done

A frontend change is done when the `verify-frontend` skill
([`.claude/skills/verify-frontend/verify.sh`](../../../.claude/skills/verify-frontend/verify.sh),
repository root: Biome, type-check and the related tests on the changed files) ends with
`RESULT: PASS`, or `RESULT: PARTIAL` with every "Not checked" item stated in the summary and the PR.
