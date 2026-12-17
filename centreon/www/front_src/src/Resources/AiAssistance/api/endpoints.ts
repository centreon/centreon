import { buildListingEndpoint } from '@centreon/ui';

// Relative to the new kernel's base (newKernelBaseEndpoint): the calls pass it
// as their baseEndpoint.
export const aiResourceFilterEndpoint = '/ai/resource-filter';
export const aiResourceExplanationEndpoint = '/ai/resource-explanation';
export const aiIncidentSummaryEndpoint = '/ai/incident-summary';
export const aiAlertCorrelationEndpoint = '/ai/alert-correlation';
export const aiGraphExplanationEndpoint = '/ai/graph-explanation';
export const aiAvailabilityEndpoint = '/ai/availability';

// The events of the resource since the start of the window. The resource's
// timeline link is used as is (no API prefix), as the timeline tab does. An
// empty start sends no date filter.
export const buildTimelineWindowEndpoint = ({
  endpoint,
  limit,
  since
}: {
  endpoint: string;
  limit: number;
  since: string;
}): string =>
  buildListingEndpoint({
    baseEndpoint: endpoint,
    parameters: {
      limit,
      page: 1,
      search: since
        ? { conditions: [{ field: 'date', values: { $gt: since } }] }
        : undefined
    }
  });
