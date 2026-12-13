import { Add } from '@mui/icons-material';
import EventBusyIcon from '@mui/icons-material/EventBusy';

import { Button } from '@centreon/ui/components';

import { useAtomValue, useSetAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import RefreshButton from '../../shared/Listing/RefreshButton';
import SearchFilter from '../../shared/Listing/SearchFilter';
import { labelAdd } from '../../shared/translatedLabels';
import { getActionableRows } from '../../shared/utils';
import {
  cancelDialogAtom,
  filterAtoms,
  isAddModalOpenAtom,
  selectedDowntimesAtom
} from '../atoms';
import { downtimesQueryKey } from '../hooks/useDowntimes';
import { usePermissions } from '../hooks/usePermissions';
import type { Downtime, Filters as FiltersModel } from '../models';
import { labelCancelSelection } from '../translatedLabels';
import { defaultFilters } from '../utils';
import Filters from './Filters';

const advancedFilterKeys: ReadonlyArray<keyof FiltersModel> = [
  'hostName',
  'serviceName',
  'author',
  'comment',
  'statuses',
  'types',
  'recurrence'
];

interface Props {
  // The downtimes the listing shows now.
  rows: Array<Downtime>;
}

const ActionsBar = ({ rows }: Props): JSX.Element => {
  const { t } = useTranslation();
  const { canAdd, canCancel } = usePermissions();

  const selectedDowntimes = useAtomValue(selectedDowntimesAtom);
  const openCancelDialog = useSetAtom(cancelDialogAtom);
  const setIsAddModalOpen = useSetAtom(isAddModalOpenAtom);

  // As the downtimes are now: still active, and of a kind of resource the
  // user may schedule downtimes on.
  const cancellableDowntimes = getActionableRows({
    isAllowed: canCancel,
    rows,
    selected: selectedDowntimes
  });

  return (
    <div className="flex w-full flex-wrap items-center gap-3">
      {canAdd && (
        <Button
          data-testid="add-downtime"
          icon={<Add />}
          iconVariant="start"
          onClick={() => setIsAddModalOpen(true)}
          size="medium"
        >
          {t(labelAdd)}
        </Button>
      )}
      {cancellableDowntimes.length > 0 && (
        <Button
          data-testid="cancel-downtimes"
          icon={<EventBusyIcon />}
          iconVariant="start"
          isDanger
          onClick={() =>
            openCancelDialog({ isOpen: true, items: cancellableDowntimes })
          }
          size="medium"
          variant="secondary"
        >
          {t(labelCancelSelection, { count: cancellableDowntimes.length })}
        </Button>
      )}
      <div className="flex flex-1 justify-center">
        <div className="w-full max-w-120">
          <SearchFilter<FiltersModel>
            advancedFilterKeys={advancedFilterKeys}
            atoms={filterAtoms}
            defaultFilters={defaultFilters}
            Panel={Filters}
          />
        </div>
      </div>
      <RefreshButton queryKey={downtimesQueryKey} />
    </div>
  );
};

export default ActionsBar;
