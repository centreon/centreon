import EventBusyIcon from '@mui/icons-material/EventBusy';

import { type ComponentColumnProps, IconButton } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import { cancelDialogAtom } from '../atoms';
import { usePermissions } from '../hooks/usePermissions';
import type { Downtime } from '../models';
import { labelCancelDowntime } from '../translatedLabels';

// Offered on an active downtime the user may cancel only.
const CancelAction = ({ row }: ComponentColumnProps): JSX.Element | null => {
  const { t } = useTranslation();
  const { canCancel } = usePermissions();
  const openCancelDialog = useSetAtom(cancelDialogAtom);

  const downtime = row as unknown as Downtime;

  if (!canCancel(downtime)) {
    return null;
  }

  return (
    <IconButton
      ariaLabel={t(labelCancelDowntime)}
      dataTestid={`cancel-downtime-${downtime.id}`}
      onClick={() => openCancelDialog({ isOpen: true, items: [downtime] })}
      size="small"
      title={t(labelCancelDowntime)}
    >
      <EventBusyIcon fontSize="small" />
    </IconButton>
  );
};

export default CancelAction;
