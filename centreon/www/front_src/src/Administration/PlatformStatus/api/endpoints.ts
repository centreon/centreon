import { buildListingEndpoint } from '@centreon/ui';

// Served by API Platform at `./api`, not under the default `./api/latest`.
export const platformStatusBaseEndpoint = './api';

interface PickerParameters {
  page: number;
  search?: {
    conditions?: Array<{ values?: Record<string, unknown> }>;
  };
}

// The pollers a picker offers, by name.
export const getPollersEndpoint =
  (endpoint: string) =>
  ({ page, search }: PickerParameters): string => {
    // Once a value is selected the autocomplete prepends a `$ni` condition
    // excluding it, so the typed text is not necessarily the first one.
    const searchedValue = search?.conditions
      ?.map((condition) => condition?.values?.$lk)
      .find((value): value is string => typeof value === 'string');

    return buildListingEndpoint({
      apiFormat: 'JSON-LD',
      baseEndpoint: endpoint,
      // the autocomplete wraps the typed text in `%`
      customQueryParameters: searchedValue
        ? [{ name: 'name[lk]', value: searchedValue.slice(1, -1) }]
        : [],
      parameters: { limit: 30, page }
    });
  };
