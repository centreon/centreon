import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';
import DriveFileMoveOutlinedIcon from '@mui/icons-material/DriveFileMoveOutlined';

import { type ComponentColumnProps, IconButton } from '@centreon/ui';

import { useSetAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { deleteImagesDialogAtom, moveImagesDialogAtom } from '../atoms';
import { usePermissions } from '../hooks/usePermissions';
import type { Image } from '../models';
import { labelDeleteImage, labelMoveImage } from '../translatedLabels';

// Move, the keyboard's way to what dragging does, and delete.
const RowActions = ({ row }: ComponentColumnProps): ReactElement | null => {
  const { t } = useTranslation();
  const { canWrite } = usePermissions();
  const openMoveDialog = useSetAtom(moveImagesDialogAtom);
  const openDeleteDialog = useSetAtom(deleteImagesDialogAtom);

  const image = row as unknown as Image;

  if (!canWrite) {
    return null;
  }

  return (
    <div className="flex items-center gap-1">
      <IconButton
        ariaLabel={t(labelMoveImage)}
        onClick={() => openMoveDialog({ images: [image], isOpen: true })}
        size="small"
        title={t(labelMoveImage)}
      >
        <DriveFileMoveOutlinedIcon fontSize="small" />
      </IconButton>
      <IconButton
        ariaLabel={t(labelDeleteImage)}
        onClick={() => openDeleteDialog({ images: [image], isOpen: true })}
        size="small"
        title={t(labelDeleteImage)}
      >
        <DeleteOutlineIcon fontSize="small" />
      </IconButton>
    </div>
  );
};

export default RowActions;
