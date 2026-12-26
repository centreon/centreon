# ADR-0022: Escape user-controlled and database-sourced strings at the point of `www/` HTML output

- **Status:** Accepted
- **Date:** 2026-10-30
- **Scope:** Legacy

## Context

Legacy pages under `www/` (pages, templates, XML/AJAX endpoints returning markup) build HTML from strings that often carry user-controlled or database-sourced values. Put into the page unescaped, they are a stored or reflected XSS vector.

Much of the legacy code sanitizes on **input**, before the write (`HtmlAnalyzer::sanitizeAndRemoveTags()`, `htmlentities()`), and its readers print the stored value as is. Other call sites hand-roll `htmlspecialchars()`, as a [review on PR 12334](https://github.com/centreon/centreon/pull/12334#pullrequestreview-5709832198) found. The escaping policy is scattered, and input-side sanitizing alters the stored value without knowing the rendering context. `www/` has a dedicated helper, `HtmlSanitizer`, which replaces the deprecated `HtmlAnalyzer`.

Two alternatives were weighed:

- **Keep sanitizing on input.** It lost: the stored value is altered, it is escaped again or not at all depending on the reader, and the input side cannot know the output context.
- **Turn on Smarty's global auto-escape (`escape_html`).** It lost for now: it double-escapes every value already sanitized on input and breaks templates that print trusted markup, so it needs the input-side sanitizing gone first.

Settled in [#12302](https://github.com/centreon/centreon/pull/12302).

## Decision

**Escape on output.** In new code, write user-controlled data to the database **raw** and escape it only where it is rendered. Before writing raw to a column, check every existing reader that renders it, in the modules too: escape any that prints it unescaped in the same change, or sanitize on input with the same call as the existing write paths, so the stored encoding stays uniform.

**On an existing write path that sanitizes on input, keep that sanitizing** unless the same change escapes the value in every reader that renders it (pages, templates, XML/AJAX endpoints, modules included). A **new reader** of a value still sanitized on input escapes it anyway: a double-escaped quote is a display bug, a missing escape is an XSS.

**One mechanism per output:**

- `www/` PHP that emits HTML text or a quoted attribute value escapes through **`HtmlSanitizer`**, never a hand-rolled `htmlspecialchars()` or `htmlentities()`, nor `HtmlAnalyzer` except to match an existing input-side sanitizing.
- A **Smarty template** escapes with the `|escape` modifier, on a raw value passed from PHP.
- Other contexts (script, `on*` and URL attributes, QuickForm, `select2`, `CentreonXML`) apply the encoding of their context. **Never** put such a value in a `style` attribute, inline `<style>` content or an unquoted attribute.

The rule is for `www/` only.

## Consequences

- The escaping policy lives in one class: a change of flags or encoding happens in `HtmlSanitizer::sanitize()`.
- No sweep of existing calls. The rule applies to new and touched `www/` output; input-side sanitizing goes away path by path, with its readers.
- `HtmlAnalyzer` stays for its remaining callers.
- A search for `htmlspecialchars`, `htmlentities` or `HtmlAnalyzer` in `www/` is only a heuristic: a hit is confirmed by reading the code.

## When to Amend

- `www/` HTML rendering is replaced, so the backend no longer emits markup and all output goes through DTOs and the frontend.
- `HtmlSanitizer` is superseded by another escaping helper, or Smarty's global auto-escape is turned on.

## Relates to

- [html-escaping.md — HTML escaping in www/](../guide/html-escaping.md)
