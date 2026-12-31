# Translation

How to write a text the user reads: where the label goes, how a value or a plural gets in, which files to update. The frontend translates with `react-i18next`. The message id is the English text, and the translations come from the `messages.po` files of [`lang/`](../../../lang/).

## Rules

- **Every user-facing string is a [label constant](../glossary.md#label-constant)** of a `translatedLabels.ts`. `t()` takes the constant, never a string literal: a search or a test finds the constant, not the literal. Not yet enforced by a tool.
- **Name it `label…` and export it as one plain string**: `export const labelName = 'Name';`. The CI extraction reads only that form. See [What CI checks](#what-ci-checks). Enforced in review only.
- **A dynamic value goes through interpolation**, never concatenation: the constant holds the placeholder, `'Exit {{name}}'`, and the call passes the value, `t(labelExit, { name })`. The translator sees the whole sentence and can move the value. Enforced in review only.
- **Reuse an existing message id** rather than adding a near duplicate: search `lang/fr_FR.UTF-8/LC_MESSAGES/messages.po` before writing a new text. Enforced in review only.
- **A new message id goes in the French `messages.po`**, translated, in the pull request that adds it. See [Adding a message id](#adding-a-message-id). CI checks it.

## Where a label goes

- **One feature uses it**: the feature's `translatedLabels.ts`, as in [`HostGroups`](../../../www/front_src/src/Configuration/HostGroups/translatedLabels.ts).
- **Several features share it**: the nearest common `translatedLabels.ts`, as in [`ConfigurationBase`](../../../www/front_src/src/Configuration/ConfigurationBase/translatedLabels.ts).
- **It is not specific to Centreon Web**: `packages/ui`, with the component that shows it. See [Labels of `packages/ui`](#labels-of-packagesui).

## Plurals

i18next plural forms are not used: the `.po` files hold one entry per message id, without `_one` or `_other` variants. Passing `count` to `t()` only fills the `{{count}}` placeholder.

- **A sentence**: two constants, one singular and one plural, chosen on the count, as in [`useDelete`](../../../www/front_src/src/Configuration/ConfigurationBase/Dialogs/Delete/useDelete.ts).
- **A single word**: `pluralizedT({ count, label })` from [`usePluralizedTranslation`](../../../packages/ui/src/utils/usePluralizedTranslation.ts), with the singular constant. In French, zero is singular.

`pluralizedT` applies English plural rules to the translated word. Check the French result: a word with an irregular plural needs two constants.

## Adding a message id

1. Search the id in `lang/`. An id already in a file is not added again: a duplicate makes gettext fail.
2. Add the `msgid` and its French `msgstr` to `lang/fr_FR.UTF-8/LC_MESSAGES/messages.po`.
3. Run `msgfmt -c -o /dev/null <file>` on it (`msgfmt` comes with gettext).

Leave the five other locales alone: CI adds the id to them (see [What CI checks](#what-ci-checks)), and the application shows the English id until a translator fills it. Only an id the extraction does not read goes in the six files by hand, with an empty `msgstr` outside French.

- **A label built at runtime** needs one entry per final text: `labelDeleteResource(type)` needs one for each `type`.
- **No double quote in a message id**: the conversion to the JSON the application loads keeps the `.po` escape, `\"`, so the translation is never found.
- **The `.po` files belong to `@centreon/owners-doc`** in `CODEOWNERS`: the pull request needs their review.

## What CI checks

The `translation-build` job of [`web.yml`](../../../../.github/workflows/web.yml) runs when a pull request changes the frontend, the backend or `lang/`:

1. [`make_translation.sh`](../../../../.github/scripts/translation/make_translation.sh) extracts the message ids from the code, `packages/ui` included, and adds the missing ones to the job's copy of the six files, with an empty `msgstr`.
2. `msgfmt`, without `-c`, compiles each file: a syntax error or a duplicate id fails the job.
3. [`check-french-translations.sh`](../../../../.github/scripts/translation/check-french-translations.sh) fails on any empty or fuzzy entry in the French files. A label extracted from the code but absent from the French file therefore fails too. A pull request that targets another feature branch skips this step.

A string split with `+` on one line is extracted with a wrong id, `Hello ' + 'world`, which step 3 then reports.

CI does not check:

- **the five other locales**: a missing id or an empty `msgstr` passes;
- **a label the extraction does not read**: a function, a string split over several lines, an `as const`, a name that does not start with `label`. Absent from the French file, it ships untranslated with a green job;
- **the header and format checks** of `msgfmt -c`.

The synchronized files reach the repository in two ways:

- **on `develop`**, the job commits them, or opens a pull request when it cannot push. It does nothing while an earlier one is open;
- **on a pull request**, the `update-translations` label makes the job commit them to the branch. The French texts are still to fill.

## Labels of `packages/ui`

- **A label the consumer may override** is a prop with the constant as default, as in [`Pagination`](../../../packages/ui/src/Pagination/Pagination.tsx). Enforced in review only.
- **Every message id is public API, and so is a constant the package entry exports** ([ADR-0042](../adr/0042-ui-keep-centreon-ui-backward-compatible-for-the-module-frontends.md)): a consumer's test may find an element by them, and a changed id loses its translations. Enforced in review only.
- **The message ids go in the same files** of `lang/`.

## In tests

Find an element by its label constant ([Finding elements](testing.md#finding-elements)). An interpolated label is the exception: look for the rendered text, `'Exit my dashboard'`, not the constant.
