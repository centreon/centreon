import BatchActionDialog from '../../shared/Listing/BatchActionDialog';
import { labelCancel } from '../../shared/translatedLabels';
import { deleteDialogAtom, selectedCommentsAtom } from '../atoms';
import { useDeleteComments } from '../hooks/useDeleteComments';
import type { Comment } from '../models';
import {
  labelDelete,
  labelDeleteCommentConfirmation,
  labelDeleteCommentsConfirmation,
  labelDeleteCommentsTitle,
  labelDeleteCommentTitle
} from '../translatedLabels';

const labels = {
  confirmMany: labelDelete,
  confirmOne: labelDelete,
  descriptionMany: labelDeleteCommentsConfirmation,
  descriptionOne: labelDeleteCommentConfirmation,
  dismiss: labelCancel,
  titleMany: labelDeleteCommentsTitle,
  titleOne: labelDeleteCommentTitle
};

const DeleteDialog = (): JSX.Element => {
  const { deleteComments, isMutating } = useDeleteComments();

  return (
    <BatchActionDialog<Comment>
      dialogAtom={deleteDialogAtom}
      isMutating={isMutating}
      labels={labels}
      run={deleteComments}
      selectedAtom={selectedCommentsAtom}
    />
  );
};

export default DeleteDialog;
