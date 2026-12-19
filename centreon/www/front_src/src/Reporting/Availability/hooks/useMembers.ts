import { useFetchQuery } from '@centreon/ui';

import { useAtomValue } from 'jotai';

import { type MembersPage, membersPageDecoder } from '../api/decoders';
import { availabilityBaseEndpoint, getMembersEndpoint } from '../api/endpoints';
import { membersLimitAtom } from '../atoms';
import type { PeriodQuery } from '../models';
import { useMembersState } from './useMembersState';

interface MembersState {
  data?: MembersPage;
  isLoading: boolean;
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

  const { data, isLoading } = useFetchQuery({
    baseEndpoint: availabilityBaseEndpoint,
    decoder: membersPageDecoder,
    getEndpoint: () =>
      getMembersEndpoint({
        endpoint,
        limit,
        page,
        period,
        search,
        sortField: sort.field,
        sortOrder: sort.order
      }),
    getQueryKey: () => [
      'availability-members',
      endpoint,
      period,
      sort,
      page,
      limit,
      search
    ],
    queryOptions: { placeholderData: (previous) => previous, suspense: false }
  });

  return { data, isLoading };
};
