import { atom } from 'jotai';
import { atomWithStorage } from 'jotai/utils';

import type {
  Filters,
  Folder,
  Image,
  PanelState,
  SortField,
  SortOrder,
  UploadState
} from './models';
import {
  defaultFilters,
  defaultPanelWidth,
  defaultSelectedColumnIds,
  filtersStorageKey,
  panelWidthStorageKey,
  selectedColumnsStorageKey
} from './utils';

// The listing state survives a reload. Read from the storage on init, so that
// the first request and the filter fields start from what was stored.
const readOnInit = { getOnInit: true };

export const filtersAtom = atomWithStorage<Filters>(
  filtersStorageKey,
  defaultFilters,
  undefined,
  readOnInit
);
export const selectedColumnIdsAtom = atomWithStorage<Array<string>>(
  selectedColumnsStorageKey,
  defaultSelectedColumnIds,
  undefined,
  readOnInit
);
export const panelWidthAtom = atomWithStorage<number>(
  panelWidthStorageKey,
  defaultPanelWidth,
  undefined,
  readOnInit
);

export const pageAtom = atom(1);
export const limitAtom = atom(30);
export const sortFieldAtom = atom<SortField>('folder');
export const sortOrderAtom = atom<SortOrder>('asc');

export const selectedImagesAtom = atom<Array<Image>>([]);

export const panelAtom = atom<PanelState>({ mode: 'closed' });
// Whether the image being edited holds changes a close would lose.
export const isImageFormDirtyAtom = atom(false);
export const isDiscardConfirmationOpenAtom = atom(false);

// The images a dialog acts on. Kept while the dialog closes, so that its text
// does not vanish during the closing animation.
export interface ImagesDialogState {
  images: Array<Image>;
  isOpen: boolean;
}
const closedImagesDialog: ImagesDialogState = { images: [], isOpen: false };
export const deleteImagesDialogAtom = atom(closedImagesDialog);
export const moveImagesDialogAtom = atom(closedImagesDialog);

// The folder form: a new folder, or the folder renamed.
export interface FolderFormState {
  folder: Folder | null;
  isOpen: boolean;
}
export const folderFormAtom = atom<FolderFormState>({
  folder: null,
  isOpen: false
});
export const deleteFolderDialogAtom = atom<{
  folder: Folder | null;
  isOpen: boolean;
}>({ folder: null, isOpen: false });
export const isSynchronizeDialogOpenAtom = atom(false);

// The image being dragged onto a folder: what a drop moves.
export const draggedImageAtom = atom<Image | null>(null);

// The files picked for upload and how far each has gone. In the store rather
// than in the panel, so that closing the panel does not lose them: the
// uploads go on and the panel shows them again when it opens.
export const uploadAtom = atom<UploadState>({
  conflictPolicy: 'ask',
  items: [],
  target: null
});

// Closes the panel, unless the image being edited holds changes: those are
// confirmed first.
export const requestClosePanelAtom = atom(null, (get, set) => {
  if (get(panelAtom).mode === 'details' && get(isImageFormDirtyAtom)) {
    set(isDiscardConfirmationOpenAtom, true);

    return;
  }

  set(panelAtom, { mode: 'closed' });
});

export const discardChangesAtom = atom(null, (_get, set) => {
  set(isDiscardConfirmationOpenAtom, false);
  set(isImageFormDirtyAtom, false);
  set(panelAtom, { mode: 'closed' });
});
