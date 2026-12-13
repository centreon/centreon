import { Typography } from '@mui/material';

import { Modal } from '@centreon/ui/components';

import { type PrimitiveAtom, useAtom } from 'jotai';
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
  isMutating: boolean;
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
  isMutating,
  labels,
  run,
  selectedAtom
}: Props<T>): JSX.Element => {
  const { t } = useTranslation();
  const [{ isOpen, items }, setDialog] = useAtom(dialogAtom);
  const [selected, setSelected] = useAtom(selectedAtom);

  const isSingle = items.length === 1;

  const close = (): void => setDialog({ isOpen: false, items });

  const confirm = async (): Promise<void> => {
    const ids = items.map(({ id }) => id);
    const retryableIds = await run(ids);
    setSelected(
      selected.filter(
        ({ id }) => !ids.includes(id) || retryableIds.includes(id)
      )
    );
    close();
  };

  return (
    <Modal onClose={close} open={isOpen} size="small">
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
      <Modal.Actions
        disabled={isMutating}
        isDanger
        labels={{
          cancel: t(labels.dismiss),
          confirm: t(isSingle ? labels.confirmOne : labels.confirmMany)
        }}
        onCancel={close}
        onConfirm={confirm}
      />
    </Modal>
  );
};

export default BatchActionDialog;
