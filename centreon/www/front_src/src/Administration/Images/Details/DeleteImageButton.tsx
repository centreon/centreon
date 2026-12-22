import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';

import { Button } from '@centreon/ui/components';

import { useSetAtom } from 'jotai';
import { type ReactElement, useContext } from 'react';
import { useTranslation } from 'react-i18next';

import { deleteImagesDialogAtom } from '../atoms';
import { labelDelete } from '../translatedLabels';
import { EditedImageContext } from './EditedImageContext';

const DeleteImageButton = (): ReactElement | null => {
  const { t } = useTranslation();
  const image = useContext(EditedImageContext);
  const openDeleteDialog = useSetAtom(deleteImagesDialogAtom);

  if (!image) {
    return null;
  }

  return (
    <Button
      icon={<DeleteOutlineIcon />}
      iconVariant="start"
      isDanger
      onClick={() => openDeleteDialog({ images: [image], isOpen: true })}
      size="small"
      variant="secondary"
    >
      {t(labelDelete)}
    </Button>
  );
};

export default DeleteImageButton;
