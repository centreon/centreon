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

First rstest run: `pnpm rstest:install` (Playwright Chromium).

`packages/ui` has `lint`, `type-check`, `test`, `rstest:*`, `cypress:*` and `storybook`; run them from that directory.

## Feature

One folder per feature in `www/front_src/src/`.

- Reference: `www/front_src/src/Configuration/HostGroups` (built on `www/front_src/src/Configuration/ConfigurationBase`).
  Standalone page: `www/front_src/src/AgentConfiguration`.
- Layout, inside each feature folder: `api/endpoints.ts`, `api/decoders.ts`; at the feature root `models.ts`, `atoms.ts`,
  `translatedLabels.ts`.
- Code style: Biome owns it (`biome.json`, extending `packages/js-config/biome/biome.json`). Do not
  restate or fight it.
- Components: function components only (error boundaries excepted). Components are default exports
  (lazy routes and federated modules need them); hooks, atoms, models and labels are named exports.
- Component types: a component returns `ReactElement` (imported from `react`) and takes children as
  `ReactNode`, never `JSX.Element`, which most existing code still uses: do not copy it. Not yet
  enforced by a tool.
- Routing: routes are lazy-loaded (`www/front_src/src/reactRoutes/`).
- Modules and widgets: loaded at runtime through Module Federation (`www/front_src/src/federatedModules/`).
- Data: `useFetchQuery` / `useMutationQuery` from `@centreon/ui` (TanStack Query over native `fetch`),
  always with a `ts.data.json` decoder from the feature's `api/decoders.ts`. No new `useRequest`, axios or
  `useEffect` fetching.
- State: Jotai atoms in `atoms.ts`. No Redux, no new React Context.
- Forms: `Form` from `@centreon/ui` with an inputs hook (`useFormInputs.tsx`, as in HostGroups) and
  `useValidationSchema.ts` (Yup); submit through `useMutationQuery`.
- Labels: English constants in `translatedLabels.ts`; `t()` only ever takes those constants, never a
  string literal. Dynamic values use i18next interpolation, never concatenation: `'Exit {{name}}'`
  with `t(labelExit, { name })`.
- Module- or feature-specific detail goes in an `ARCHITECTURE.md` inside that scope, not here.

## Styling

Styling moves from `tss-react` (`makeStyles` in `*.styles.ts`) to Tailwind v4. Most existing code uses
`makeStyles`; do not copy it.

- New code uses Tailwind utilities and the theme tokens of `packages/ui/src/ThemeProvider/tailwindcss.css`
  (no `tailwind.config`): [ADR-0001](../../doc/front/adr/0001-web-style-new-code-with-tailwind-utilities-and-theme-tokens.md) (Web), [ADR-0002](../../doc/front/adr/0002-ui-style-new-code-with-tailwind-utilities-and-theme-tokens.md) (UI).
- A change migrates the `makeStyles` rules it touches: [ADR-0003](../../doc/front/adr/0003-web-migrate-make-styles-to-tailwind-when-touched.md), [ADR-0004](../../doc/front/adr/0004-ui-migrate-make-styles-to-tailwind-when-touched.md).
- Fallback for what Tailwind cannot express: [ADR-0005](../../doc/front/adr/0005-web-fall-back-to-mui-props-then-tss-react-never-mui-styles.md), [ADR-0006](../../doc/front/adr/0006-ui-fall-back-to-mui-props-then-tss-react-never-mui-styles.md).

Utilities override MUI by design (`packages/ui/src/ThemeProvider/index.tsx` orders the CSS layers
`…,mui,components,utilities`). If one seems not to apply, check the computed style before falling back.

## Guides

- [`test-setup/MIGRATING_FROM_CYPRESS.md`](../../test-setup/MIGRATING_FROM_CYPRESS.md): migrating a Cypress
  component spec to rstest.

## Tests

| Kind                | Tool                                    | Files                |
| ------------------- | --------------------------------------- | -------------------- |
| Pure logic          | Jest                                    | `*.test.ts(x)`       |
| Components          | rstest (Chromium, Testing Library, MSW) | `*.browser.test.tsx` |
| Components (legacy) | Cypress, being migrated to rstest       | `*.cypress.spec.tsx` |

Every new component test is an rstest browser test, never a Cypress spec ([ADR-0028](../../doc/front/adr/0028-web-write-new-component-tests-with-rstest.md), [ADR-0029](../../doc/front/adr/0029-ui-write-new-component-tests-with-rstest.md)). In `packages/ui`,
the chart specs (`packages/ui/src/Graph/` except `Chart` and `BarChart`, `packages/ui/src/components/Zoom`) are on Cypress; its
other components are tested with rstest, run from `packages/ui` with the same commands.

Copy the shape of `www/front_src/src/Configuration/Hosts/Specs/`:

- `initialize.tsx`: sets up i18n, a Jotai store (permissions, feature flags), mocks every API call
  with `interceptAPIRequest` from `@test-setup/api` (with an `alias`), and renders with `render` from
  `@test-setup/render`. Mock responses go in `utils.ts`.
- `<Feature>.<Area>.tsx` files export `describe` blocks; `<Feature>*.browser.test.tsx` entries
  compose them and calls `expect.hasAssertions()` in a `beforeEach`.
- In a test: await every `userEvent.*`, `findBy*`, `waitFor` and `waitForRequest('@alias')`. There
  are no implicit retries like Cypress `should`: anything that appears after an async step needs
  `findBy*` or `waitFor`, not a plain `getBy*` + `expect`. Find elements by the labels from
  `translatedLabels.ts`; assert sent payloads with `const { request } = await waitForRequest('@alias')`.
  No whole-page snapshots: assert what matters explicitly ([ADR-0032](../../doc/front/adr/0032-web-make-every-test-assert.md), [ADR-0036](../../doc/front/adr/0036-web-query-elements-by-label-role-or-text.md), [ADR-0040](../../doc/front/adr/0040-web-mock-every-api-call-and-assert-the-sent-request.md)).
- Never update snapshots wholesale to make a test pass. Run the one test file, inspect the diff,
  update only intended changes ([ADR-0038](../../doc/front/adr/0038-web-snapshot-one-region-and-review-every-snapshot-diff.md)).

Migrating a Cypress spec: test for test, nothing dropped ([ADR-0034](../../doc/front/adr/0034-web-migrate-a-cypress-spec-test-for-test.md), [ADR-0035](../../doc/front/adr/0035-ui-migrate-a-cypress-spec-test-for-test.md)); the guide above maps
each command.

## Definition of done

A frontend change is done when the `verify-frontend` skill
([`.claude/skills/verify-frontend/verify.sh`](../../../.claude/skills/verify-frontend/verify.sh),
repository root: Biome, type-check and the related tests on the changed files) ends with
`RESULT: PASS`, or `RESULT: PARTIAL` with every "Not checked" item stated in the summary and the PR.
