import { Typography } from '@mui/material';

import { Button, Modal } from '@centreon/ui/components';

import { type PrimitiveAtom, useAtom, useSetAtom } from 'jotai';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import type { MonitoredResource } from '../models';
import { getResourceLabel } from '../utils';

type Item = MonitoredResource & { id: number };

export interface BatchActionDialogState<T extends Item> {
  isOpen: boolean;
  // Kept while the dialog closes, so that its text does not vanish during the
  // closing animation.
  items: Array<T>;
}

interface Labels {
  confirmMany: string;
  confirmOne: string;
  // `{{count}}`.
  descriptionMany: string;
  // `{{resource}}`.
  descriptionOne: string;
  dismiss: string;
  // `{{count}}`.
  titleMany: string;
  titleOne: string;
}

interface Props<T extends Item> {
  dialogAtom: PrimitiveAtom<BatchActionDialogState<T>>;
  labels: Labels;
  // Resolves with the ids that failed but may succeed when sent again.
  run: (ids: Array<number>) => Promise<Array<number>>;
  selectedAtom: PrimitiveAtom<Array<T>>;
}

// The confirmation of a destructive action on one item or on a selection.
// Once done, the items it was run on leave the selection, but for those worth
// trying again; the rest of the selection stays.
const BatchActionDialog = <T extends Item>({
  dialogAtom,
  labels,
  run,
  selectedAtom
}: Props<T>): JSX.Element => {
  const { t } = useTranslation();
  const [{ isOpen, items }, setDialog] = useAtom(dialogAtom);
  const setSelected = useSetAtom(selectedAtom);
  // The whole batch: the mutation's own pending flag follows only the last
  // request sent, which may be answered before the others.
  const [isRunning, setIsRunning] = useState(false);

  const isSingle = items.length === 1;

  // An action under way cannot be walked away from: its outcome is reported
  // in this dialog's place once every request is answered.
  const close = (): void => {
    if (isRunning) {
      return;
    }
    setDialog((current) => ({ ...current, isOpen: false }));
  };

  // The selection is read once the requests are answered, so that rows
  // ticked meanwhile are kept.
  const confirm = async (): Promise<void> => {
    const ids = items.map(({ id }) => id);
    setIsRunning(true);
    try {
      const retryableIds = await run(ids);
      setSelected((current) =>
        current.filter(
          ({ id }) => !ids.includes(id) || retryableIds.includes(id)
        )
      );
    } finally {
      setIsRunning(false);
    }
    // Closes only the dialog of this batch, should another one be open by now.
    setDialog((current) =>
      current.items === items ? { ...current, isOpen: false } : current
    );
  };

  return (
    <Modal
      hasCloseButton={!isRunning}
      onClose={close}
      open={isOpen}
      size="small"
    >
      <Modal.Header>
        {isSingle
          ? t(labels.titleOne)
          : t(labels.titleMany, { count: items.length })}
      </Modal.Header>
      <Modal.Body>
        <Typography>
          {isSingle
            ? t(labels.descriptionOne, {
                // React escapes the text already: escaping it here too would
                // show an `&` as `&amp;`.
                interpolation: { escapeValue: false },
                resource: getResourceLabel(items[0])
              })
            : t(labels.descriptionMany, { count: items.length })}
        </Typography>
      </Modal.Body>
      {/* Custom buttons: the default ones leave the dismiss one enabled while
          busy. */}
      <Modal.Actions>
        <Button
          disabled={isRunning}
          onClick={close}
          size="small"
          variant="secondary"
        >
          {t(labels.dismiss)}
        </Button>
        <Button
          disabled={isRunning}
          isDanger
          onClick={confirm}
          size="small"
          type="submit"
          variant="primary"
        >
          {t(isSingle ? labels.confirmOne : labels.confirmMany)}
        </Button>
      </Modal.Actions>
    </Modal>
  );
};

export default BatchActionDialog;
