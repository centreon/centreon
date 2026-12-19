import { Listing as ListingComponent } from '@centreon/ui';

import type { ReactElement } from 'react';

import type { Session } from '../models';
import { useColumns } from './useColumns';

interface Props {
  isLoading: boolean;
  sessions: Array<Session>;
}

// Every session on one page, in the API's order, as the legacy page listed
// them: no pagination, no sort, no selection.
const Listing = ({ isLoading, sessions }: Props): ReactElement => {
  // The viewer's own session is always listed: a viewer who may act has at
  // least that row with its actions.
  const columns = useColumns({
    mayAct: sessions.some(({ actions }) => actions !== null)
  });

  return (
    <ListingComponent<Session>
      columns={columns}
      isActionBarVisible={false}
      loading={isLoading}
      paginated={false}
      rows={sessions}
      totalRows={sessions.length}
    />
  );
};

export default Listing;
