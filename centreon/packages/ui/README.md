# @centreon/ui

The Centreon component library. Its rules are in the [frontend `ARCHITECTURE.md`](../../www/front_src/ARCHITECTURE.md). Install the dependencies from the workspace root: see the [frontend README](../../www/front_src/README.md#install).

Run every command from `packages/ui`.

## Storybook

```bash
pnpm storybook         # on port 9001
pnpm build:storybook   # static build, in .out/
```

A story is an `index.stories.tsx` or `<Component>.stories.tsx` file next to its component. Copy the shape of [`Avatar.stories.tsx`](src/components/Avatar/Avatar.stories.tsx).

## Check

```bash
pnpm lint         # Biome
pnpm lint:fix     # the same, fixing what it can
pnpm type-check   # tsc on the package and its browser tests
```

## Test

```bash
pnpm test <path>                                  # Jest, pure logic
pnpm rstest:run <path>                            # rstest browser tests, headless
pnpm rstest:ui <path>                             # the same in a visible browser
pnpm cypress:run --spec <path>                    # one chart spec
pnpm cypress:run:updateSnapshots --spec <path>    # update its snapshots, after reviewing its diff
```

The browsers are installed once: see the [frontend README](../../www/front_src/README.md#test). How to write a test: [testing guide](../../doc/front/guide/testing.md).
