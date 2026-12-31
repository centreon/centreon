# Data fetching

How the frontend calls the API: which hook, how to build the URL, how to validate the response, what happens on an error or an unmount. It applies to `www/front_src` and `packages/ui`. How to mock and assert a call in a component test: [Testing](testing.md#api-mocks).

## Rules

- **Read with `useFetchQuery`, write with `useMutationQuery`** ([ADR-0015](../adr/0015-web-fetch-through-use-fetch-query-and-use-mutation-query.md), [ADR-0016](../adr/0016-ui-fetch-through-use-fetch-query-and-use-mutation-query.md)). No new axios or `useRequest` import: not yet enforced by a tool. No `useEffect` fetching: enforced in review only.
- **A call no hook can make uses `customFetch`**, never axios. See [Calls outside the hooks](#calls-outside-the-hooks). Not yet enforced by a tool.
- **Send a query parameter only when its value is defined and non-empty.** Do not count on the API to ignore an empty filter: it may filter on it or answer with an error. Enforced in review only.
- **Condition on the value sent, never on its container.** See [Query parameters](#query-parameters). Enforced in review only.
- **Every endpoint builder written or changed has a Jest test of the built URL**, with and without the value. Enforced in review only.
- **Pass a decoder with every call that returns data** ([ADR-0017](../adr/0017-web-decode-every-api-response-with-a-json-decoder.md), [ADR-0018](../adr/0018-ui-decode-every-api-response-with-a-json-decoder.md)). The prop is optional: without it, the response is typed but not checked. Enforced in review only.
- **Write a decoder once per response shape** and reuse it in every call that returns that shape. Enforced in review only.
- **Handle the empty result of an endpoint that may answer 204.** See [Responses](#responses). Enforced in review only.

`packages/ui` only: what a published component that fetches takes from its consumer is set by [ADR-0016](../adr/0016-ui-fetch-through-use-fetch-query-and-use-mutation-query.md) for the endpoint and [ADR-0018](../adr/0018-ui-decode-every-api-response-with-a-json-decoder.md) for the decoder.

## Query parameters

[`buildListingEndpoint`](../../../packages/ui/src/api/buildListingEndpoint/index.ts) drops a parameter whose value is `undefined`, `null`, `''`, `[]` or `{}`; it keeps `0` and `false`. It does not look inside `search`:

| `search`                                            | Standard format                 | `JSON-LD` format |
| --------------------------------------------------- | ------------------------------- | ---------------- |
| `undefined`                                         | not sent                        | not sent         |
| `{}`, or only an empty `conditions` or `lists` list | `search={"$and":[]}`            | not sent         |
| a `regex` with an empty `value`                     | a `$rg` condition on empty text | not sent         |
| a filter with a value                               | sent                            | **not sent**     |

- **Standard format:** pass `search: undefined` when the user set no filter.
- **`JSON-LD` format:** `search` is always ignored. Pass each filter through `customQueryParameters`, such as `name[lk]`.
- **The `$ni` trap:** once a value is selected, the connected autocomplete adds a `$ni` condition that excludes it. `search` and its first condition then exist while the user typed nothing. Look for the `$lk` value itself, as [`getParentTemplatesEndpoint`](../../../www/front_src/src/Configuration/HostTemplates/api/endpoints.ts) does.
- **A parameter the API requires even when empty** is added to the URL outside `buildListingEndpoint`, which would drop it. The builder's test says so.

The built URL is the contract, so the test reads the URL: [`endpoints.test.ts`](../../../www/front_src/src/Configuration/HostTemplates/api/endpoints.test.ts) covers a typed text, a selection alone and no search.

## Responses

- **Listing:** [`buildListingDecoder`](../../../packages/ui/src/api/buildListingDecoder.ts) wraps the decoder of one item; the feature writes only that one. Give it the same `apiFormat` as the endpoint. Example: [`HostGroups/api/decoders.ts`](../../../www/front_src/src/Configuration/HostGroups/api/decoders.ts).
- **A response the decoder rejects becomes an error result**, `{ isError: true, message, statusCode }`, like an HTTP error. [`customFetch`](../../../packages/ui/src/api/customFetch.ts) resolves with it and does not throw. The hooks show its message in a snackbar.
- **Read `error` from `useFetchQuery`, not `isError`**: its `isError` comes from TanStack Query and stays `false`, because the promise resolved. `data` keeps the last valid response. `isError` from `useMutationQuery` is reliable, and `mutateAsync` resolves with the error result.
- **A rejected answer to a write calls the `onError` passed to the hook**, although the API applied the write. An `onError` passed to `mutateAsync` does not run: the promise resolves.
- **A `204 No Content` skips the decoder**: `customFetch` returns `{ isError: false, message: '' }`. `useFetchQuery` then reports neither new data nor an error; `useMutationQuery` calls `onSuccess` with that object.
- **A write answered with invalid JSON, or an empty body, resolves to `null`**, whatever its status, and `onSuccess` runs. A `text/*` response is read as text and is not concerned. Do not assume that `onSuccess` receives an object.
- **A test of the error path** mocks a response the decoder rejects, or an HTTP error, and asserts the error shown.

## Cancellation

- **A read is cancelled when a component that uses it unmounts**, even when another mounted component shares its query key: that one stays pending, without an answer. For a shared read, set `doNotCancelCallsOnUnmount` in every component that uses it: the read is then cancelled only when its last user unmounts.
- **A write is never cancelled**: `useMutationQuery` passes no signal, so a mutation already sent runs to its end.

## Calls outside the hooks

`customFetch` gives the same base URL, decoding and error result as the hooks, without their cache, snackbar and cancellation:

- Check `isError` on the result: nothing is thrown and nothing is shown. Test a write for `null` first: its HTTP status is then unknown.
- Pass a `signal` when the caller can be cancelled. [`useInheritedMacros`](../../../www/front_src/src/Configuration/ConfigurationBase/Form/Macros/useInheritedMacros.ts) shows both, inside `useQueries`.
- For a write, set `isMutation: true` along with `method`, or the payload is not sent, and set the `Content-Type` header.
