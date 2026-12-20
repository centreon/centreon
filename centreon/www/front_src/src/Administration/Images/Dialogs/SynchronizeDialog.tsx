import { Typography } from '@mui/material';

import { useSnackbar } from '@centreon/ui';
import { Button, Modal } from '@centreon/ui/components';

import { useAtom } from 'jotai';
import { type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { isSynchronizeDialogOpenAtom } from '../atoms';
import { useSynchronize } from '../hooks/useSynchronize';
import type { SynchronizationSummary } from '../models';
import {
  labelCancel,
  labelClose,
  labelSynchronizationDone,
  labelSynchronizationResultTitle,
  labelSynchronize,
  labelSynchronizeDescription,
  labelSynchronizeTitle
} from '../translatedLabels';
import SynchronizationResult from './SynchronizationResult';

// Brings the database in line with the image folders on the server, once
// confirmed, then tells what changed. Files skipped stay on the server
// unlisted: the snackbar warns, and the dialog stays open to tell why.
const SynchronizeDialog = (): ReactElement => {
  const { t } = useTranslation();
  const { showSuccessMessage, showWarningMessage } = useSnackbar();
  const [isOpen, setIsOpen] = useAtom(isSynchronizeDialogOpenAtom);
  const { isMutating, synchronize } = useSynchronize();

  // Kept while the dialog closes, so that its text does not change during
  // the closing animation; dropped when it opens again.
  const [result, setResult] = useState<SynchronizationSummary | null>(null);
  const [wasOpen, setWasOpen] = useState(isOpen);
  if (isOpen !== wasOpen) {
    setWasOpen(isOpen);
    if (isOpen) {
      setResult(null);
    }
  }

  const close = (): void => setIsOpen(false);
  // Not while the scan runs: what it skipped would have nowhere to show.
  const requestClose = (): void => {
    if (!isMutating) {
      close();
    }
  };

  const confirm = async (): Promise<void> => {
    const summary = await synchronize();

    if (summary === null) {
      close();

      return;
    }

    const message = t(labelSynchronizationDone, { ...summary });

    if (summary.filesSkipped === 0) {
      showSuccessMessage(message);
      close();

      return;
    }

    showWarningMessage(message);
    setResult(summary);
  };

  if (result) {
    return (
      <Modal onClose={close} open={isOpen} size="medium">
        <Modal.Header>{t(labelSynchronizationResultTitle)}</Modal.Header>
        <Modal.Body>
          <SynchronizationResult summary={result} />
        </Modal.Body>
        <Modal.Actions>
          <Button onClick={close} size="small" variant="secondary">
            {t(labelClose)}
          </Button>
        </Modal.Actions>
      </Modal>
    );
  }

  return (
    <Modal onClose={requestClose} open={isOpen} size="small">
      <Modal.Header>{t(labelSynchronizeTitle)}</Modal.Header>
      <Modal.Body>
        <Typography>{t(labelSynchronizeDescription)}</Typography>
      </Modal.Body>
      <Modal.Actions
        disabled={isMutating}
        labels={{ cancel: t(labelCancel), confirm: t(labelSynchronize) }}
        onCancel={requestClose}
        onConfirm={confirm}
      />
    </Modal>
  );
};

export default SynchronizeDialog;
