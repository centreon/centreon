import BatchActionDialog from '../../shared/Listing/BatchActionDialog';
import { cancelDialogAtom, selectedDowntimesAtom } from '../atoms';
import { useCancelDowntimes } from '../hooks/useCancelDowntimes';
import type { Downtime } from '../models';
import {
  labelCancelDowntime,
  labelCancelDowntimeConfirmation,
  labelCancelDowntimes,
  labelCancelDowntimesConfirmation,
  labelCancelDowntimesTitle,
  labelCancelDowntimeTitle,
  labelKeep
} from '../translatedLabels';

const labels = {
  confirmMany: labelCancelDowntimes,
  confirmOne: labelCancelDowntime,
  descriptionMany: labelCancelDowntimesConfirmation,
  descriptionOne: labelCancelDowntimeConfirmation,
  dismiss: labelKeep,
  titleMany: labelCancelDowntimesTitle,
  titleOne: labelCancelDowntimeTitle
};

const CancelDialog = (): JSX.Element => {
  const { cancelDowntimes, isMutating } = useCancelDowntimes();

  return (
    <BatchActionDialog<Downtime>
      dialogAtom={cancelDialogAtom}
      isMutating={isMutating}
      labels={labels}
      run={cancelDowntimes}
      selectedAtom={selectedDowntimesAtom}
    />
  );
};

export default CancelDialog;
