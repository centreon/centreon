import { Typography } from '@mui/material';

import { useSnackbar } from '@centreon/ui';
import { Modal } from '@centreon/ui/components';

import { useAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import {
  deleteFolderDialogAtom,
  filtersAtom,
  pageAtom,
  selectedImagesAtom
} from '../atoms';
import { useFolderMutations } from '../hooks/useFolderMutations';
import {
  labelCancel,
  labelDelete,
  labelDeleteEmptyFolderConfirmation,
  labelDeleteFolderConfirmation,
  labelDeleteFolderConfirmationOne,
  labelDeleteFolderTitle,
  labelDeleteUsedWarning,
  labelDeleteUsedWarningOne,
  labelFolderDeleted
} from '../translatedLabels';

// The confirmation of the deletion of a folder with its images, telling how
// many images go and how many objects show them.
const DeleteFolderDialog = (): JSX.Element => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
  const [{ folder, isOpen }, setDialog] = useAtom(deleteFolderDialogAtom);
  const [filters, setFilters] = useAtom(filtersAtom);
  const [page, setPage] = useAtom(pageAtom);
  const [selected, setSelected] = useAtom(selectedImagesAtom);
  const { deleteFolder, isMutating } = useFolderMutations();

  const imageCount = folder?.imageCount ?? 0;
  const usedBy = folder?.usedBy ?? 0;

  const close = (): void => setDialog({ folder, isOpen: false });

  const confirm = async (): Promise<void> => {
    if (folder === null) {
      return;
    }

    const { error } = await deleteFolder(folder.id);

    if (!error) {
      showSuccessMessage(t(labelFolderDeleted));
      setSelected(selected.filter((image) => image.folder.id !== folder.id));
      // A filter on the folder gone would show nothing.
      if (filters.folderId === folder.id) {
        setFilters({ ...filters, folderId: null });
      }
      if (page > 1) {
        setPage(1);
      }
    }

    close();
  };

  const description = (): string => {
    if (imageCount === 0) {
      return t(labelDeleteEmptyFolderConfirmation);
    }

    return imageCount === 1
      ? t(labelDeleteFolderConfirmationOne)
      : t(labelDeleteFolderConfirmation, { count: imageCount });
  };

  return (
    <Modal onClose={close} open={isOpen} size="small">
      <Modal.Header>
        {t(labelDeleteFolderTitle, {
          interpolation: { escapeValue: false },
          name: folder?.name
        })}
      </Modal.Header>
      <Modal.Body>
        <Typography>{description()}</Typography>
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

export default DeleteFolderDialog;
