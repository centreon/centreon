import { Listing } from '@centreon/ui';

import { useAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { membersLimitAtom } from '../atoms';
import { useMembers } from '../hooks/useMembers';
import { useMembersState } from '../hooks/useMembersState';
import { useReportPath } from '../hooks/useReportPath';
import { useReportSearchParams } from '../hooks/useReportSearchParams';
import type { MemberAvailability, ResourceType, SortOrder } from '../models';
import LoadFailure from '../Report/LoadFailure';
import Section from '../Report/Section';
import {
  labelHosts,
  labelMembersLoadFailed,
  labelNoMember,
  labelServices
} from '../translatedLabels';
import MembersSearch from './MembersSearch';
import { useMemberColumns } from './useMemberColumns';

interface Props {
  endpoint: string;
  type: ResourceType;
  withHost?: boolean;
}

// The members of a report, paged, sorted and filtered by the API: only those
// the user may see.
const MembersListing = ({
  endpoint,
  type,
  withHost = false
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { period } = useReportSearchParams();
  const { getMemberLink } = useReportPath(type);
  const { data, hasFailed, isLoading, refetch } = useMembers({
    endpoint,
    period
  });
  const { change, state } = useMembersState(endpoint);
  const [limit, setLimit] = useAtom(membersLimitAtom);
  const columns = useMemberColumns({
    getLink: getMemberLink,
    type,
    withHost
  });

  if (hasFailed) {
    return <LoadFailure message={labelMembersLoadFailed} retry={refetch} />;
  }

  return (
    <Section title={t(type === 'host' ? labelHosts : labelServices)}>
      {/* the action bar of the listing brings its own space above it */}
      <div className="-mt-4">
        <Listing<MemberAvailability>
          actions={<MembersSearch endpoint={endpoint} />}
          actionsBarMemoProps={[endpoint]}
          columns={columns}
          // the listing counts pages from 0, the API from 1
          currentPage={state.page - 1}
          getId={(member) =>
            member.host ? `${member.host.id}-${member.id}` : member.id
          }
          // the table grows with its rows: the page scrolls, not the table
          innerScrollDisabled
          labelNoResultFound={t(labelNoMember)}
          limit={limit}
          loading={isLoading}
          onLimitChange={(updatedLimit) => {
            setLimit(Number(updatedLimit));
            change({ page: 1 });
          }}
          onPaginate={(updatedPage) => change({ page: updatedPage + 1 })}
          onSort={({ sortField, sortOrder }) =>
            change({
              page: 1,
              sort: { field: sortField, order: sortOrder as SortOrder }
            })
          }
          rows={data?.members ?? []}
          sortField={state.sort.field}
          sortOrder={state.sort.order}
          totalRows={data?.total ?? 0}
        />
      </div>
    </Section>
  );
};

export default MembersListing;
