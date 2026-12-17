import MonitoringListing from '../../shared/Listing/MonitoringListing';
import { listingAtoms } from '../atoms';
import type { Downtime, SortField } from '../models';
import { defaultSelectedColumnIds } from '../utils';
import ActionsBar from './ActionsBar';
import { useColumns } from './useColumns';

interface Props {
  isLoading: boolean;
  rows: Array<Downtime>;
  total: number;
}

const Listing = ({ isLoading, rows, total }: Props): JSX.Element => {
  const columns = useColumns();

  return (
    <MonitoringListing<Downtime, SortField>
      actions={<ActionsBar rows={rows} />}
      atoms={listingAtoms}
      columns={columns}
      defaultSelectedColumnIds={defaultSelectedColumnIds}
      isLoading={isLoading}
      rows={rows}
      total={total}
    />
  );
};

export default Listing;
