import { reportDecoder } from '../api/decoders';
import { withPeriod } from '../api/endpoints';
import type { PeriodQuery, Report } from '../models';
import { useAvailabilityQuery } from './useAvailabilityQuery';

export interface ReportQuery {
  data?: Report;
  hasFailed: boolean;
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
}): ReportQuery => {
  const { data, hasFailed, refetch, statusCode } = useAvailabilityQuery({
    decoder: reportDecoder,
    endpoint: endpoint === null ? null : withPeriod({ endpoint, period }),
    handledStatusCodes: [404]
  });

  return { data, hasFailed, isNotFound: statusCode === 404, refetch };
};
