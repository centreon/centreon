import { Typography } from '@mui/material';

import { useSnackbar } from '@centreon/ui';
import { Modal } from '@centreon/ui/components';

import { useAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import { isSynchronizeDialogOpenAtom } from '../atoms';
import { useSynchronize } from '../hooks/useSynchronize';
import {
  labelCancel,
  labelSynchronizationDone,
  labelSynchronize,
  labelSynchronizeDescription,
  labelSynchronizeTitle
} from '../translatedLabels';

// Brings the database in line with the image folders on the server, once
// confirmed, then tells what changed.
const SynchronizeDialog = (): JSX.Element => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
  const [isOpen, setIsOpen] = useAtom(isSynchronizeDialogOpenAtom);
  const { isMutating, synchronize } = useSynchronize();

  const confirm = async (): Promise<void> => {
    const summary = await synchronize();

    if (summary) {
      showSuccessMessage(t(labelSynchronizationDone, { ...summary }));
    }
    setIsOpen(false);
  };

  return (
    <Modal onClose={() => setIsOpen(false)} open={isOpen} size="small">
      <Modal.Header>{t(labelSynchronizeTitle)}</Modal.Header>
      <Modal.Body>
        <Typography>{t(labelSynchronizeDescription)}</Typography>
      </Modal.Body>
      <Modal.Actions
        disabled={isMutating}
        labels={{ cancel: t(labelCancel), confirm: t(labelSynchronize) }}
        onCancel={() => setIsOpen(false)}
        onConfirm={confirm}
      />
    </Modal>
  );
};

export default SynchronizeDialog;
