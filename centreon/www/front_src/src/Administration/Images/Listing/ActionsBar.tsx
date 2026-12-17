import CreateNewFolderOutlinedIcon from '@mui/icons-material/CreateNewFolderOutlined';
import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';
import DriveFileMoveOutlinedIcon from '@mui/icons-material/DriveFileMoveOutlined';
import FileUploadOutlinedIcon from '@mui/icons-material/FileUploadOutlined';
import SyncIcon from '@mui/icons-material/Sync';
import { Badge } from '@mui/material';

import { Button } from '@centreon/ui/components';

import { useAtomValue, useSetAtom } from 'jotai';
import { useId } from 'react';
import { useTranslation } from 'react-i18next';

import {
  deleteImagesDialogAtom,
  folderFormAtom,
  isSynchronizeDialogOpenAtom,
  moveImagesDialogAtom,
  panelAtom,
  requestPanelAtom,
  selectedImagesAtom,
  uploadAtom
} from '../atoms';
import { foldersQueryKey, useFolders } from '../hooks/useFolders';
import { imageQueryKey } from '../hooks/useImage';
import { imagesQueryKey } from '../hooks/useImages';
import { usePermissions } from '../hooks/usePermissions';
import type { Image } from '../models';
import {
  labelDeleteSelection,
  labelMoveSelection,
  labelNewFolder,
  labelSynchronize,
  labelUpload,
  labelUploadsNeedAttention
} from '../translatedLabels';
import { getAttentionCount } from '../Upload/uploadState';
import FolderFilter from './FolderFilter';
import RefreshButton from './RefreshButton';
import SearchFilter from './SearchFilter';

interface Props {
  images: Array<Image>;
}

const ActionsBar = ({ images }: Props): JSX.Element => {
  const { t } = useTranslation();
  const { canWrite, isFolderAdmin } = usePermissions();
  const { folders } = useFolders();

  const selectedImages = useAtomValue(selectedImagesAtom);
  const requestPanel = useSetAtom(requestPanelAtom);
  const openFolderForm = useSetAtom(folderFormAtom);
  const openSynchronizeDialog = useSetAtom(isSynchronizeDialogOpenAtom);
  const openMoveDialog = useSetAtom(moveImagesDialogAtom);
  const openDeleteDialog = useSetAtom(deleteImagesDialogAtom);

  // Uploads go on with the panel closed: the files waiting for a decision or
  // failed meanwhile are counted on the button that opens it again.
  const isUploadPanelOpen = useAtomValue(panelAtom).mode === 'upload';
  const attentionCount = getAttentionCount(useAtomValue(uploadAtom));
  const hasUploadAttention = !isUploadPanelOpen && attentionCount > 0;
  const attentionId = useId();

  // The selection as the images are now: a refresh may have changed them.
  const selection = images.filter(({ id }) =>
    selectedImages.some((selected) => selected.id === id)
  );

  return (
    <div className="flex w-full flex-wrap items-center gap-3">
      {canWrite && (
        <Badge
          badgeContent={attentionCount}
          color="warning"
          invisible={!hasUploadAttention}
          slotProps={{ badge: { 'aria-hidden': true } }}
        >
          <Button
            aria-describedby={hasUploadAttention ? attentionId : undefined}
            icon={<FileUploadOutlinedIcon />}
            iconVariant="start"
            onClick={() => requestPanel({ mode: 'upload' })}
            size="medium"
          >
            {t(labelUpload)}
          </Button>
          {hasUploadAttention && (
            <span className="sr-only" id={attentionId}>
              {t(labelUploadsNeedAttention, { count: attentionCount })}
            </span>
          )}
        </Badge>
      )}
      {isFolderAdmin && (
        <>
          <Button
            icon={<CreateNewFolderOutlinedIcon />}
            iconVariant="start"
            onClick={() => openFolderForm({ folder: null, isOpen: true })}
            size="medium"
            variant="secondary"
          >
            {t(labelNewFolder)}
          </Button>
          <Button
            icon={<SyncIcon />}
            iconVariant="start"
            onClick={() => openSynchronizeDialog(true)}
            size="medium"
            variant="secondary"
          >
            {t(labelSynchronize)}
          </Button>
        </>
      )}
      {canWrite && selection.length > 0 && (
        <>
          <Button
            icon={<DriveFileMoveOutlinedIcon />}
            iconVariant="start"
            onClick={() => openMoveDialog({ images: selection, isOpen: true })}
            size="medium"
            variant="secondary"
          >
            {t(labelMoveSelection, { count: selection.length })}
          </Button>
          <Button
            icon={<DeleteOutlineIcon />}
            iconVariant="start"
            isDanger
            onClick={() =>
              openDeleteDialog({ images: selection, isOpen: true })
            }
            size="medium"
            variant="secondary"
          >
            {t(labelDeleteSelection, { count: selection.length })}
          </Button>
        </>
      )}
      <div className="flex flex-1 justify-center gap-3">
        <div className="w-full max-w-120">
          <SearchFilter />
        </div>
        <FolderFilter folders={folders} />
      </div>
      <RefreshButton
        queryKeys={[imagesQueryKey, foldersQueryKey, imageQueryKey]}
      />
    </div>
  );
};

export default ActionsBar;
