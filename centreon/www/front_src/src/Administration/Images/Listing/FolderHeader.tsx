import FolderOutlinedIcon from '@mui/icons-material/FolderOutlined';
import MoreHorizIcon from '@mui/icons-material/MoreHoriz';

import { Menu } from '@centreon/ui/components';

import { useAtomValue, useSetAtom } from 'jotai';
import { type DragEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';

import {
  deleteFolderDialogAtom,
  draggedImageAtom,
  folderFormAtom
} from '../atoms';
import { useMoveImages } from '../hooks/useImageBatches';
import { imageDragType } from '../hooks/useImageDrag';
import { usePermissions } from '../hooks/usePermissions';
import type { FolderRow } from '../models';
import {
  labelDeleteFolder,
  labelDropHere,
  labelEmptyFolder,
  labelFolderActions,
  labelFolderImageCount,
  labelFolderImageCountOne,
  labelRenameFolder
} from '../translatedLabels';

interface Props {
  row: FolderRow;
}

// The header of the images of a folder: its name, comment and count, the
// actions on it for the users who keep the folders. An image dragged from
// another folder and dropped on it moves there, keeping its id.
const FolderHeader = ({ row }: Props): JSX.Element => {
  const { t } = useTranslation();
  const { folder } = row;
  const { canWrite, isFolderAdmin } = usePermissions();
  const draggedImage = useAtomValue(draggedImageAtom);
  const setDraggedImage = useSetAtom(draggedImageAtom);
  const openFolderForm = useSetAtom(folderFormAtom);
  const openDeleteDialog = useSetAtom(deleteFolderDialogAtom);
  const { move } = useMoveImages();

  const [isDropTarget, setIsDropTarget] = useState(false);

  // Dropping an image on its own folder would move nothing.
  const canDrop =
    canWrite && draggedImage !== null && draggedImage.folder.id !== folder.id;

  const dragOver = (event: DragEvent): void => {
    if (!canDrop || !event.dataTransfer.types.includes(imageDragType)) {
      return;
    }

    event.preventDefault();
    event.dataTransfer.dropEffect = 'move';
    setIsDropTarget(true);
  };

  const drop = (event: DragEvent): void => {
    event.preventDefault();
    setIsDropTarget(false);

    if (!canDrop || draggedImage === null) {
      return;
    }

    setDraggedImage(null);
    move([draggedImage.id], folder.id);
  };

  const count =
    folder.imageCount === 1
      ? t(labelFolderImageCountOne)
      : t(labelFolderImageCount, { count: folder.imageCount });

  return (
    // biome-ignore lint/a11y/noStaticElementInteractions: a drop target; the Move action is the keyboard's way
    <div
      className={`flex size-full items-center gap-3 px-3 ${
        isDropTarget
          ? 'bg-primary-light outline-2 outline-primary-main -outline-offset-2 dark:bg-primary-dark'
          : 'bg-background-default'
      }`}
      data-drop-target={isDropTarget}
      onDragLeave={() => setIsDropTarget(false)}
      onDragOver={dragOver}
      onDrop={drop}
      title={canDrop ? t(labelDropHere, { name: folder.name }) : undefined}
    >
      <FolderOutlinedIcon className="text-text-secondary" fontSize="small" />
      <span className="shrink-0 font-bold text-text-primary">
        {folder.name}
      </span>
      <span className="shrink-0 text-sm text-text-secondary">({count})</span>
      {folder.imageCount === 0 && (
        <span className="shrink-0 text-sm italic text-text-secondary">
          {t(labelEmptyFolder)}
        </span>
      )}
      {folder.comment && (
        <span
          className="min-w-0 truncate text-sm text-text-secondary"
          title={folder.comment}
        >
          {folder.comment}
        </span>
      )}
      {isFolderAdmin && (
        <div className="ml-auto">
          <Menu>
            <Menu.Button
              ariaLabel={t(labelFolderActions, {
                interpolation: { escapeValue: false },
                name: folder.name
              })}
              hasArrow={false}
            >
              <MoreHorizIcon fontSize="small" />
            </Menu.Button>
            <Menu.Items>
              <Menu.Item
                onClick={() => openFolderForm({ folder, isOpen: true })}
              >
                {t(labelRenameFolder)}
              </Menu.Item>
              <Menu.Item
                className="text-error-dark dark:text-error-light"
                onClick={() => openDeleteDialog({ folder, isOpen: true })}
              >
                {t(labelDeleteFolder)}
              </Menu.Item>
            </Menu.Items>
          </Menu>
        </div>
      )}
    </div>
  );
};

export default FolderHeader;
