import { Typography } from '@mui/material';

import { Modal } from '@centreon/ui/components';

import { useAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import {
  deleteImagesDialogAtom,
  panelAtom,
  selectedImagesAtom
} from '../atoms';
import { useDeleteImages } from '../hooks/useImageBatches';
import {
  labelCancel,
  labelDelete,
  labelDeleteImageConfirmation,
  labelDeleteImagesConfirmation,
  labelDeleteImagesTitle,
  labelDeleteImageTitle,
  labelDeleteUsedWarning,
  labelDeleteUsedWarningOne
} from '../translatedLabels';
import { getFileName } from '../utils';

// The confirmation of the deletion of one image or of a selection, telling
// how many objects show them: those lose their icon. Once done, the images
// deleted leave the selection and the panel.
const DeleteImagesDialog = (): JSX.Element => {
  const { t } = useTranslation();
  const [{ images, isOpen }, setDialog] = useAtom(deleteImagesDialogAtom);
  const [selected, setSelected] = useAtom(selectedImagesAtom);
  const [panel, setPanel] = useAtom(panelAtom);
  const { isMutating, run } = useDeleteImages();

  const isSingle = images.length === 1;
  const usedBy = images.reduce(
    (total, image) => total + (image.usedBy ?? 0),
    0
  );
  // React escapes the text already: escaping it here too would show an `&`
  // as `&amp;`.
  const interpolation = { escapeValue: false };

  const close = (): void => setDialog({ images, isOpen: false });

  const confirm = async (): Promise<void> => {
    const ids = images.map(({ id }) => id);
    const failedIds = await run(ids);
    const deletedIds = ids.filter((id) => !failedIds.includes(id));

    setSelected(selected.filter(({ id }) => !deletedIds.includes(id)));
    if (panel.mode === 'details' && deletedIds.includes(panel.imageId)) {
      setPanel({ mode: 'closed' });
    }
    close();
  };

  return (
    <Modal onClose={close} open={isOpen} size="small">
      <Modal.Header>
        {isSingle
          ? t(labelDeleteImageTitle)
          : t(labelDeleteImagesTitle, { count: images.length })}
      </Modal.Header>
      <Modal.Body>
        <Typography>
          {isSingle
            ? t(labelDeleteImageConfirmation, {
                interpolation,
                name: getFileName(images[0])
              })
            : t(labelDeleteImagesConfirmation, { count: images.length })}
        </Typography>
        {usedBy > 0 && (
          <Typography className="mt-2 font-medium">
            {usedBy === 1
              ? t(labelDeleteUsedWarningOne)
              : t(labelDeleteUsedWarning, { count: usedBy })}
          </Typography>
        )}
      </Modal.Body>
      <Modal.Actions
        disabled={isMutating}
        isDanger
        labels={{ cancel: t(labelCancel), confirm: t(labelDelete) }}
        onCancel={close}
        onConfirm={confirm}
      />
    </Modal>
  );
};

export default DeleteImagesDialog;
