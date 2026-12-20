import { Listing as ListingComponent } from '@centreon/ui';

import type { ReactElement } from 'react';

import type { Session } from '../models';
import { useColumns } from './useColumns';

interface Props {
  // The sessions load again: the rows shown may be out of date.
  isFetching: boolean;
  sessions: Array<Session>;
}

// Every session on one page, in the API's order: the API sends them all at
// once, so there is nothing to paginate nor sort server-side.
const Listing = ({ isFetching, sessions }: Props): ReactElement => {
  // The viewer's own session is always listed: a viewer who may act has at
  // least that row with its actions.
  const columns = useColumns({
    mayAct: sessions.some(({ actions }) => actions !== null)
  });

  return (
    <ListingComponent<Session>
      columns={columns}
      isActionBarVisible={false}
      loading={isFetching}
      paginated={false}
      rows={sessions}
      totalRows={sessions.length}
    />
  );
};

export default Listing;
