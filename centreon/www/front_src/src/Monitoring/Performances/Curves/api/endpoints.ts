import {
  type BuildListingEndpointParameters,
  buildListingEndpoint
} from '@centreon/ui';

// Curves are served by API Platform at `./api`, not the legacy `./api/latest`.
export const curvesBaseEndpoint = './api';

export const curvesEndpoint = '/configuration/graph_curves';

export const getCurveEndpoint = ({ id }: { id: number | string }): string =>
  `${curvesEndpoint}/${id}`;

export const duplicateCurvesEndpoint = `${curvesEndpoint}/_duplicate`;

// The form's own selectors.
export const metricNamesEndpoint = `${curvesEndpoint}/metric_names`;
export const curveServicesEndpoint = `${curvesEndpoint}/services`;

const suggestionsLimit = 10;

interface SelectorParameters {
  page?: number;
  search?: string;
}

const getSelectorEndpoint =
  (baseEndpoint: string) =>
  ({ page = 1, search = '' }: SelectorParameters): string =>
    buildListingEndpoint({
      apiFormat: 'JSON-LD',
      baseEndpoint,
      // Left out when empty: `buildListingEndpoint` drops empty values.
      customQueryParameters: [{ name: 'search', value: search.trim() }],
      parameters: {
        limit: suggestionsLimit,
        page
      } as BuildListingEndpointParameters['parameters']
    });

export const getMetricNamesEndpoint = getSelectorEndpoint(metricNamesEndpoint);
export const getCurveServicesEndpoint = getSelectorEndpoint(
  curveServicesEndpoint
);
