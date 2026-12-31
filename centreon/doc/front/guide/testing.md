# Testing

How to write a frontend test: which runner, where it goes, how to find elements, what to assert. How to run the tests: [Commands](../../../www/front_src/ARCHITECTURE.md#commands). Translating a Cypress spec: [`MIGRATING_FROM_CYPRESS.md`](../../../test-setup/MIGRATING_FROM_CYPRESS.md).

## Rules

- **A component is tested in a [browser test](../glossary.md#browser-test)**, never in a new Cypress spec ([ADR-0028](../adr/0028-web-write-new-component-tests-with-rstest.md), [ADR-0029](../adr/0029-ui-write-new-component-tests-with-rstest.md)) and never in Jest. Only the [chart specs of `packages/ui`](../../../www/front_src/ARCHITECTURE.md#packagesui) stay on Cypress. Some Jest tests still render a component: do not copy them. Enforced in review only.
- **Jest tests pure logic**: endpoint builders, decoders, utilities, hooks without rendering.
- **Every test asserts.** Every `*.browser.test.tsx` file calls `expect.hasAssertions()` in a `beforeEach`: no shared setup does it. Then a test whose assertions never ran fails. A test that only checks that nothing throws asserts that the root is rendered. Not yet enforced by a tool.
- **Await every `userEvent.*`, `findBy*`, `waitFor` and `waitForRequest`.** Nothing retries implicitly: an assertion left unawaited runs after the test ended. Enforced in review only.
- **Mock every API call** ([API mock](../glossary.md#api-mock)) the component makes, with an alias. An unmocked request goes to the network and fails nothing. Not yet enforced by a tool.
- **Fix the code behind an unhandled promise rejection or an uncaught error**, never filter the error: it fails the whole file, even when every test passed. Enforced in review only.
- **Assert the request the component sends**: its URL for a listing, its body for a write. A filter missing from a URL or a field missing from a payload is invisible on the page, and a mock no test waits for may never match. Enforced in review only.
- **Mock the network, never the data hooks**: a mocked hook skips the endpoint builder and the decoder. Enforced in review only.
- **Find elements the way a user does**; a `data-testid` is the last resort. See [Finding elements](#finding-elements). Enforced in review only.
- **Assert what matters explicitly.** Snapshot the HTML of one region at most, never the whole page: an unreadable diff is accepted unread. Enforced in review only.
- **No skipped or focused test.** Biome checks it.

## Placement

| Test                   | File                                           | Example                                                                                   |
| ---------------------- | ---------------------------------------------- | ----------------------------------------------------------------------------------------- |
| Pure logic             | `*.test.ts` next to the logic                  | [`buildListingEndpoint`](../../../packages/ui/src/api/buildListingEndpoint/index.test.ts) |
| A feature              | `*.browser.test.tsx` in the feature's `Specs/` | [`Configuration/Hosts/Specs/`](../../../www/front_src/src/Configuration/Hosts/Specs/)     |
| A UI package component | `*.browser.test.tsx` next to the component     | [`Form.browser.test.tsx`](../../../packages/ui/src/Form/Form.browser.test.tsx)            |

A feature's `Specs/` holds:

- `initialize.tsx`: sets up i18n and a Jotai store (permissions, feature flags), resets the URL state, registers the API mocks and renders the feature.
- `utils.ts`: the mock responses.
- `<Feature>.<Area>.tsx`: one file of `describe` blocks per area.
- `<Feature>*.browser.test.tsx`: the entries, which compose the areas.

## Finding elements

In this order; the first two are [semantic queries](../glossary.md#semantic-query):

1. **A control** (button, field, link, tab): its role and accessible name, `getByRole('button', { name: labelSave })`, or its label, `getByLabelText`.
2. **An image**: its alternative text, `getByAltText`, or its role.
3. **Other content**: its text. A translated text comes from its [label constant](../glossary.md#label-constant), a value from the API comes from the mock data that returned it.
4. **`data-testid`**, when none of the above reaches the element. The pull request says why.

Needing a test id is a sign that the markup lacks a label or a role: fix the markup first. Existing test id queries stay until their test is touched.

## API mocks

`@test-setup/api` registers the mocks (`interceptAPIRequest`) and gives back the requests they received (`waitForRequest`, `getRequestCalls`). How they match, wait and reset: [The API mocks](../../../test-setup/MIGRATING_FROM_CYPRESS.md#the-api-mocks).

- `waitForRequest` resolves before the page applies the response: check what the page shows next with `findBy*` or `waitFor`, never a plain `getBy*`.
- A test that expects data asserts that data: a mock the decoder rejects becomes an error result, not a test failure.

## Legacy Cypress specs

- **Migrate test for test**: the spec is the record of what the team decided to cover, including the cases added after a bug. The rules are in [The rules that keep a migration honest](../../../test-setup/MIGRATING_FROM_CYPRESS.md#the-rules-that-keep-a-migration-honest). A bug the migration reveals is fixed in the same pull request or stated in it.
- **Never regenerate [visual snapshots](../glossary.md#visual-snapshot) wholesale**: it records the regression as the new truth. Run the one spec, read its `*.diff.png`, and update that spec's baselines only when the change is intended.
