import { Typography } from '@mui/material';

import { Button, Modal } from '@centreon/ui/components';

import { useAtom, useSetAtom } from 'jotai';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import { deleteDialogAtom, selectedCommentsAtom } from '../atoms';
import { useDeleteComments } from '../hooks/useDeleteComments';
import {
  labelCancel,
  labelDelete,
  labelDeleteCommentConfirmation,
  labelDeleteCommentsConfirmation,
  labelDeleteCommentsTitle,
  labelDeleteCommentTitle
} from '../translatedLabels';
import { getResourceLabel } from '../utils';

const DeleteDialog = (): JSX.Element => {
  const { t } = useTranslation();
  const [{ comments, isOpen }, setDeleteDialog] = useAtom(deleteDialogAtom);
  const setSelectedComments = useSetAtom(selectedCommentsAtom);
  const { deleteComments } = useDeleteComments();
  // The whole batch: the mutation's own pending flag follows only the last
  // request sent, which may be answered before the others.
  const [isDeleting, setIsDeleting] = useState(false);

  const isSingle = comments.length === 1;

  // A deletion under way cannot be walked away from: its outcome is
  // reported in this dialog's place once every request is answered.
  const close = (): void => {
    if (isDeleting) {
      return;
    }
    setDeleteDialog((current) => ({ ...current, isOpen: false }));
  };

  // Failed deletions stay selected for a retry, as does the rest of the
  // selection when a comment is deleted from its row. The selection is read
  // when the requests are done, so rows ticked meanwhile are kept.
  const confirm = async (): Promise<void> => {
    const ids = comments.map(({ id }) => id);
    setIsDeleting(true);
    try {
      const failedIds = await deleteComments(ids);
      setSelectedComments((current) =>
        current.filter(({ id }) => !ids.includes(id) || failedIds.includes(id))
      );
    } finally {
      setIsDeleting(false);
    }
    // Closes only the dialog of this batch, should another one be open by now.
    setDeleteDialog((current) =>
      current.comments === comments ? { ...current, isOpen: false } : current
    );
  };

  return (
    <Modal
      hasCloseButton={!isDeleting}
      onClose={close}
      open={isOpen}
      size="small"
    >
      <Modal.Header>
        {isSingle
          ? t(labelDeleteCommentTitle)
          : t(labelDeleteCommentsTitle, { count: comments.length })}
      </Modal.Header>
      <Modal.Body>
        <Typography>
          {isSingle
            ? t(labelDeleteCommentConfirmation, {
                // React escapes the text already: escaping it here too would
                // show an `&` as `&amp;`.
                interpolation: { escapeValue: false },
                resource: getResourceLabel(comments[0])
              })
            : t(labelDeleteCommentsConfirmation, { count: comments.length })}
        </Typography>
      </Modal.Body>
      {/* Custom buttons: the default ones leave Cancel enabled while busy. */}
      <Modal.Actions>
        <Button
          disabled={isDeleting}
          onClick={close}
          size="small"
          variant="secondary"
        >
          {t(labelCancel)}
        </Button>
        <Button
          disabled={isDeleting}
          isDanger
          onClick={confirm}
          size="small"
          type="submit"
          variant="primary"
        >
          {t(labelDelete)}
        </Button>
      </Modal.Actions>
    </Modal>
  );
};

export default DeleteDialog;
