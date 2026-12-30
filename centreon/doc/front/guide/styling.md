# Styling

How to style a component: which utilities to write, what to do when one does not apply, what a published component leaves to its consumers. Terms: [utility class](../glossary.md#utility-class), [theme token](../glossary.md#theme-token), [legacy styles](../glossary.md#legacy-styles). A rule marked **`packages/ui`** applies to that package only; the others apply everywhere.

## Rules

- **Style with utilities and theme tokens, never raw values**. When no token fits, `www/front_src` may use an arbitrary value (`[...]`); `packages/ui` adds a token instead ([ADR-0001](../adr/0001-web-style-new-code-with-tailwind-utilities-and-theme-tokens.md), [ADR-0002](../adr/0002-ui-style-new-code-with-tailwind-utilities-and-theme-tokens.md)). Enforced in review only.
- **Write the fewest utilities that produce the design.** See [Class lists](#class-lists). Enforced in review only.
- **No `!` important to win a conflict.** It hides the cause: find it with [When a utility does not apply](#when-a-utility-does-not-apply). Not yet enforced by a tool.
- **Read the computed style before falling back** to another mechanism. Enforced in review only.
- **Fall back in order**: the props of the MUI component, then `makeStyles` from `tss-react/mui` ([ADR-0005](../adr/0005-web-fall-back-to-mui-props-then-tss-react-never-mui-styles.md), [ADR-0006](../adr/0006-ui-fall-back-to-mui-props-then-tss-react-never-mui-styles.md)). Enforced in review only.
- **Migrate the legacy styles a change touches** ([ADR-0003](../adr/0003-web-migrate-make-styles-to-tailwind-when-touched.md), [ADR-0004](../adr/0004-ui-migrate-make-styles-to-tailwind-when-touched.md)). Enforced in review only.
- **`packages/ui`: keep a published component overridable** by its consumer's utilities. See [Published components](#published-components). Enforced in review only.

## Class lists

Re-read each `className` and remove what does not change the result:

- no class that restates a default (`items-stretch`, `static`), or what the MUI component already styles;
- no variant (`sm:`, `dark:`, `hover:`) the design does not ask for;
- no `!` important: read the computed style and fix the cause.

There is no limit on the number of classes: a complex layout may need many. A long or repeated list is a signal to simplify the markup or extract a component. A list repeated across features is a candidate for `packages/ui`.

Two facts of [`tailwindcss.css`](../../../packages/ui/src/ThemeProvider/tailwindcss.css) decide whether a class is dead:

- Most color tokens change value in dark mode by themselves: `bg-background-paper` needs no `dark:` variant. The `brand` colors keep one value on purpose.
- `flex-row` is also a project class: it sets `display: flex` and a 4px gap on top of the direction. Removing it can change the layout.

## When a utility does not apply

[`ThemeProvider`](../../../packages/ui/src/ThemeProvider/index.tsx) orders the CSS layers `theme, base, mui, components, utilities`. The styles of MUI, `sx` and `makeStyles` all land in `mui`, so a utility wins over them whatever their selector, unless they use `!important`. When it seems to lose, inspect the element in the browser and look for the cause:

| Computed style shows                             | Cause                                                                                                               | Fix                                                                    |
| ------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- |
| No rule for the class                            | The token does not exist, or the class name is built at runtime and Tailwind never sees it                          | Use an existing token; write full class names                          |
| The rule applies, on another element             | The `className` lands on the root of the MUI component, the style is on an inner slot                               | Pass the class to the slot, through `slotProps` or `classes`           |
| The rule is overridden by another utility        | Both set the same property: the selector, then the order in the stylesheet, decides, never the order in `className` | Keep one of the two                                                    |
| The rule is overridden by a rule outside a layer | An unlayered stylesheet, such as the one of `react-grid-layout`, wins over every layer                              | Change that stylesheet, or style another element: a fallback loses too |
| The rule is overridden by an `!important` style  | A `makeStyles` or `sx` rule sets it                                                                                 | Remove the `!important` when the change touches it                     |
| The rule is overridden by an inline style        | A `style` prop wins over every class                                                                                | Remove the property from `style`                                       |

Fall back only when none of these is the cause, and say why in the pull request.

## Published components

**`packages/ui`** only. A consumer restyles a component through the `className` it accepts.

- **No `!`** on a published component: it blocks the consumer's own utilities on that element. A dead class ships to every consumer too.
- **A `makeStyles` or `sx` style stays overridable**: a consumer's utility wins over it, as [`IconButton`](../../../packages/ui/src/Button/Icon/index.tsx) shows.
- **A utility is not reliably overridable by another utility.** `cx` and template strings join class names without resolving conflicts, so `p-4` in the component and `p-2` from the consumer are settled by the stylesheet order.
- **An inline `style` is not overridable** by a utility.
- When a style limits what a consumer can change, the pull request states what stays overridable.
