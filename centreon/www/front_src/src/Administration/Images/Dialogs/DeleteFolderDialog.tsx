import { Alert, Typography } from '@mui/material';

import { useSnackbar } from '@centreon/ui';
import { Modal } from '@centreon/ui/components';

import { useQueryClient } from '@tanstack/react-query';
import { useAtom } from 'jotai';
import { type ReactElement, useState } from 'react';
import { useTranslation } from 'react-i18next';

import {
  deleteFolderDialogAtom,
  filtersAtom,
  pageAtom,
  panelAtom,
  selectedImagesAtom
} from '../atoms';
import { useFolderMutations } from '../hooks/useFolderMutations';
import { imageQueryKey } from '../hooks/useImage';
import type { ImageDetails } from '../models';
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
const DeleteFolderDialog = (): ReactElement => {
  const { t } = useTranslation();
  const { showSuccessMessage } = useSnackbar();
  const [{ folder, isOpen }, setDialog] = useAtom(deleteFolderDialogAtom);
  const [filters, setFilters] = useAtom(filtersAtom);
  const [page, setPage] = useAtom(pageAtom);
  const [selected, setSelected] = useAtom(selectedImagesAtom);
  const [panel, setPanel] = useAtom(panelAtom);
  const queryClient = useQueryClient();
  const { deleteFolder, isMutating } = useFolderMutations();

  const imageCount = folder?.imageCount ?? 0;
  const usedBy = folder?.usedBy ?? 0;

  // Why the API refused the deletion, as a folder sharing its directory: the
  // dialog stays open to tell it.
  // Kept with its folder: the dialog opened on another folder does not show
  // it.
  const [conflict, setConflict] = useState<{
    folderId: number;
    message: string;
  } | null>(null);
  const conflictMessage =
    conflict !== null && conflict.folderId === folder?.id
      ? conflict.message
      : null;

  const close = (): void => {
    setConflict(null);
    setDialog({ folder, isOpen: false });
  };

  const confirm = async (): Promise<void> => {
    if (folder === null) {
      return;
    }

    // The image the panel shows, as last loaded: it goes with its folder.
    const shownImage =
      panel.mode === 'details'
        ? queryClient.getQueryData<ImageDetails>([imageQueryKey, panel.imageId])
        : undefined;

    const { error } = await deleteFolder(folder.id);

    if (error?.statusCode === 409) {
      setConflict({ folderId: folder.id, message: error.message });

      return;
    }

    if (!error) {
      if (shownImage?.folder.id === folder.id) {
        setPanel({ mode: 'closed' });
      }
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
        {conflictMessage && (
          <Alert className="mt-3" severity="error">
            {conflictMessage}
          </Alert>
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
