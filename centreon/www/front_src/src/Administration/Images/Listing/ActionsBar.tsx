import CreateNewFolderOutlinedIcon from '@mui/icons-material/CreateNewFolderOutlined';
import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';
import DriveFileMoveOutlinedIcon from '@mui/icons-material/DriveFileMoveOutlined';
import FileUploadOutlinedIcon from '@mui/icons-material/FileUploadOutlined';
import SyncIcon from '@mui/icons-material/Sync';

import { Button } from '@centreon/ui/components';

import { useAtomValue, useSetAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import RefreshButton from '../../shared/Listing/RefreshButton';
import {
  deleteImagesDialogAtom,
  folderFormAtom,
  isSynchronizeDialogOpenAtom,
  moveImagesDialogAtom,
  requestPanelAtom,
  selectedImagesAtom
} from '../atoms';
import { foldersQueryKey, useFolders } from '../hooks/useFolders';
import { imagesQueryKey } from '../hooks/useImages';
import { usePermissions } from '../hooks/usePermissions';
import type { Image } from '../models';
import {
  labelDeleteSelection,
  labelMoveSelection,
  labelNewFolder,
  labelSynchronize,
  labelUpload
} from '../translatedLabels';
import FolderFilter from './FolderFilter';
import SearchFilter from './SearchFilter';

interface Props {
  // The images the listing shows now.
  images: Array<Image>;
}

// The page's actions, left to right: upload, the folder actions, the actions
// on the selection, then the search, the folder filter and the refresh.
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

  // The selection as the images are now: a refresh may have changed them.
  const selection = images.filter(({ id }) =>
    selectedImages.some((selected) => selected.id === id)
  );

  return (
    <div className="flex w-full flex-wrap items-center gap-3">
      {canWrite && (
        <Button
          icon={<FileUploadOutlinedIcon />}
          iconVariant="start"
          onClick={() => requestPanel({ mode: 'upload' })}
          size="medium"
        >
          {t(labelUpload)}
        </Button>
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
      <RefreshButton queryKeys={[imagesQueryKey, foldersQueryKey]} />
    </div>
  );
};

export default ActionsBar;
