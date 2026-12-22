import { useAtomValue } from 'jotai';

import { type MembersPage, membersPageDecoder } from '../api/decoders';
import { getMembersEndpoint, withPeriod } from '../api/endpoints';
import { membersLimitAtom } from '../atoms';
import type { PeriodQuery } from '../models';
import { useAvailabilityQuery } from './useAvailabilityQuery';
import { useMembersState } from './useMembersState';

interface MembersState {
  data?: MembersPage;
  hasFailed: boolean;
  isLoading: boolean;
  refetch: () => void;
}

// A page of the members of a report: the services of a host, the hosts or
// the services of a group.
export const useMembers = ({
  endpoint,
  period
}: {
  endpoint: string;
  period: PeriodQuery;
}): MembersState => {
  const {
    state: { page, search, sort }
  } = useMembersState(endpoint);
  const limit = useAtomValue(membersLimitAtom);

  const { data, hasFailed, isFetching, refetch } = useAvailabilityQuery({
    decoder: membersPageDecoder,
    endpoint: getMembersEndpoint({
      endpoint,
      limit,
      page,
      period,
      search,
      sortField: sort.field,
      sortOrder: sort.order
    }),
    // the rows stay while they are paged, sorted or filtered
    scope: withPeriod({ endpoint, period })
  });

  return {
    data,
    hasFailed,
    isLoading: data === undefined && isFetching,
    refetch
  };
};
