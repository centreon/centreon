import type { InputProps } from '@centreon/ui';

import { monitoringBaseEndpoint } from '../api/endpoints';

// A form selector reading its options from one of the pages' own selector
// endpoints, filtered with the `name[lk]` operator they take.
export const connectedSelector = (
  endpoint: string,
  decoder: unknown,
  queryKey: string
): InputProps['connectedAutocomplete'] =>
  ({
    additionalConditionParameters: [],
    baseEndpoint: monitoringBaseEndpoint,
    chipColor: 'primary',
    customQueryParameters: [],
    decoder,
    endpoint,
    filterKey: 'name',
    limitTags: 10,
    queryKey,
    useNewAPIFormat: true
  }) as InputProps['connectedAutocomplete'];
