# @centreon/js-config

The build, lint and test configurations shared by Centreon Web, `@centreon/ui` and the module frontends.

| Folder      | Holds                                                                                    | Used from                                       |
| ----------- | ---------------------------------------------------------------------------------------- | ----------------------------------------------- |
| `biome/`    | Lint and format rules, the rules for test files (`tests.json`) and the plugins           | `extends` and `plugins` of a `biome.json`       |
| `tsconfig/` | Base compiler options (`index.json`) and the stricter type-check ones (`typecheck.json`) | `extends` of a `tsconfig.json`                  |
| `rspack/`   | Base configuration with module federation, and the dev, dev server and module patches    | `rspack.config.js`, merged with `webpack-merge` |
| `jest/`     | Base Jest configuration                                                                  | `jest.config.js`                                |
| `cypress/`  | Configuration and commands of the legacy component specs                                 | `cypress.config.ts` and `cypress/support/`      |
| `eslint/`   | Former ESLint configurations, for the projects that do not use Biome yet                 | `.eslintrc.js`                                  |

## Use a configuration

Extend or require the file, then add what is specific to the package:

- Biome: [`packages/ui/biome.json`](../ui/biome.json)
- TypeScript: [`packages/ui/tsconfig.json`](../ui/tsconfig.json) and [`packages/ui/tsconfig.typecheck.json`](../ui/tsconfig.typecheck.json)
- rspack: [`rspack.config.js`](../../rspack.config.js) and [`rspack.config.dev.js`](../../rspack.config.dev.js)
- Jest: [`packages/ui/jest.config.cjs`](../ui/jest.config.cjs)
- Cypress: [`packages/ui/cypress.config.ts`](../ui/cypress.config.ts)

## Change a configuration

A change here applies to every consumer, the module frontends included. Check Centreon Web from `centreon/` and `@centreon/ui` from `packages/ui`, with `pnpm lint`, `pnpm type-check` and `pnpm test` in each.
