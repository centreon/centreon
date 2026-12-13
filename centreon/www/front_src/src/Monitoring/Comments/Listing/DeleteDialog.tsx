import { Typography } from '@mui/material';

import { Modal } from '@centreon/ui/components';

import { useAtom } from 'jotai';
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
  const [selectedComments, setSelectedComments] = useAtom(selectedCommentsAtom);
  const { deleteComments, isMutating } = useDeleteComments();

  const isSingle = comments.length === 1;

  const close = (): void => setDeleteDialog({ comments, isOpen: false });

  // Failed deletions stay selected for a retry, as does the rest of the
  // selection when a comment is deleted from its row.
  const confirm = async (): Promise<void> => {
    const ids = comments.map(({ id }) => id);
    const failedIds = await deleteComments(ids);
    setSelectedComments(
      selectedComments.filter(
        ({ id }) => !ids.includes(id) || failedIds.includes(id)
      )
    );
    close();
  };

  return (
    <Modal onClose={close} open={isOpen} size="small">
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

export default DeleteDialog;
