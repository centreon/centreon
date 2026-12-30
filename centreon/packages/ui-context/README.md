# @centreon/ui-context

The state Centreon Web shares with the module frontends: user, permissions, platform features, refresh intervals. Despite its name, the package exports [Jotai](https://jotai.org) atoms, not a React Context.

```ts
import { userAtom } from "@centreon/ui-context";
```

[`src/index.ts`](src/index.ts) lists every atom and type it exports. Lint it from `packages/ui-context` with `pnpm lint` or `pnpm lint:fix`.
