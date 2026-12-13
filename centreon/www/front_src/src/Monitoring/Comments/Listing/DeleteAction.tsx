import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';

import { type ComponentColumnProps, IconButton } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import { deleteDialogAtom } from '../atoms';
import { usePermissions } from '../hooks/usePermissions';
import type { Comment } from '../models';
import { labelDeleteComment } from '../translatedLabels';

const DeleteAction = ({ row }: ComponentColumnProps): JSX.Element | null => {
  const { t } = useTranslation();
  const { canDelete } = usePermissions();
  const openDeleteDialog = useSetAtom(deleteDialogAtom);

  const comment = row as unknown as Comment;

  if (!canDelete(comment)) {
    return null;
  }

  return (
    <IconButton
      ariaLabel={t(labelDeleteComment)}
      dataTestid={`delete-comment-${comment.id}`}
      onClick={() => openDeleteDialog({ comments: [comment], isOpen: true })}
      size="small"
      title={t(labelDeleteComment)}
    >
      <DeleteOutlineIcon fontSize="small" />
    </IconButton>
  );
};

export default DeleteAction;
