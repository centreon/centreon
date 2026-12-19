import { useFetchQuery } from '@centreon/ui';

import { reportDecoder } from '../api/decoders';
import { availabilityBaseEndpoint, withPeriod } from '../api/endpoints';
import type { PeriodQuery, Report } from '../models';

interface ReportState {
  data?: Report;
  hasFailed: boolean;
  isFetching: boolean;
  isLoading: boolean;
  // unknown, or out of the user's access: the API answers both alike
  isNotFound: boolean;
  refetch: () => void;
}

// The report of a resource over the period, once a resource is picked.
export const useReport = ({
  endpoint,
  period
}: {
  endpoint: string | null;
  period: PeriodQuery;
}): ReportState => {
  const { data, error, isFetching, isLoading, refetch } = useFetchQuery({
    baseEndpoint: availabilityBaseEndpoint,
    decoder: reportDecoder,
    getEndpoint: () => withPeriod({ endpoint: endpoint ?? '', period }),
    getQueryKey: () => ['availability-report', endpoint, period],
    // a resource not found is told on the page
    httpCodesBypassErrorSnackbar: [404],
    queryOptions: { enabled: endpoint !== null, suspense: false }
  });

  return {
    data,
    hasFailed: !!error,
    isFetching,
    isLoading,
    isNotFound: error?.statusCode === 404,
    refetch: () => {
      refetch();
    }
  };
};
