import { Typography } from '@mui/material';

import { Listing } from '@centreon/ui';

import { useAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { membersLimitAtom } from '../atoms';
import { useMembers } from '../hooks/useMembers';
import { useMembersState } from '../hooks/useMembersState';
import type {
  MemberAvailability,
  PeriodQuery,
  ResourceType,
  SortOrder
} from '../models';
import { labelNoMember } from '../translatedLabels';
import MembersSearch from './MembersSearch';
import { useMemberColumns } from './useMemberColumns';

interface Props {
  endpoint: string;
  getLink: (member: MemberAvailability) => string | null;
  period: PeriodQuery;
  title: string;
  type: ResourceType;
  withHost?: boolean;
}

// The members of a report, paged, sorted and filtered by the API: only those
// the user may see.
const MembersListing = ({
  endpoint,
  getLink,
  period,
  title,
  type,
  withHost = false
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { data, isLoading } = useMembers({ endpoint, period });
  const { change, state } = useMembersState(endpoint);
  const [limit, setLimit] = useAtom(membersLimitAtom);
  const columns = useMemberColumns({ getLink, type, withHost });

  return (
    <section
      aria-label={title}
      className="flex flex-col gap-2 rounded-sm border border-solid border-divider bg-background-paper p-4"
    >
      <div className="flex flex-wrap items-center justify-between gap-2">
        <Typography component="h2" variant="h6">
          {title}
        </Typography>
        <MembersSearch endpoint={endpoint} />
      </div>
      <Listing<MemberAvailability>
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
    </section>
  );
};

export default MembersListing;
