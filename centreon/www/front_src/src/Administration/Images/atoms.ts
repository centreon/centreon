import { atom } from 'jotai';
import { atomWithStorage } from 'jotai/utils';
import { equals } from 'ramda';

import type {
  Filters,
  Folder,
  Image,
  PanelState,
  SortField,
  SortOrder,
  UploadState
} from './models';
import { getAttentionCount } from './Upload/uploadState';
import {
  clampPanelWidth,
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
interface ImagesDialogState {
  images: Array<Image>;
  isOpen: boolean;
}
const closedImagesDialog: ImagesDialogState = { images: [], isOpen: false };
export const deleteImagesDialogAtom = atom(closedImagesDialog);
export const moveImagesDialogAtom = atom(closedImagesDialog);

// A dialog on a folder: the folder form, for a new folder (null) or the one
// renamed, and the deletion.
interface FolderDialogState {
  folder: Folder | null;
  isOpen: boolean;
}
export const folderFormAtom = atom<FolderDialogState>({
  folder: null,
  isOpen: false
});
export const deleteFolderDialogAtom = atom<FolderDialogState>({
  folder: null,
  isOpen: false
});
export const isSynchronizeDialogOpenAtom = atom(false);

// The image being dragged onto a folder: what a drop moves.
export const draggedImageAtom = atom<Image | null>(null);

// The files picked for upload and how far each has gone. In the store rather
// than in the panel, so that closing the panel does not lose them: the
// uploads go on and the panel shows them again when it opens.
export const uploadAtom = atom<UploadState>({ items: [] });
// Derived: its readers render again when the count changes, not on each
// progress of an upload.
export const uploadAttentionCountAtom = atom((get) =>
  getAttentionCount(get(uploadAtom))
);

// What the panel shows once the changes not saved are discarded.
const pendingPanelAtom = atom<PanelState>({ mode: 'closed' });

// Opens the panel on another content, or closes it, unless the image being
// edited holds changes: those are confirmed first, then the panel goes where
// it was asked.
export const requestPanelAtom = atom(null, (get, set, target: PanelState) => {
  // Asked for what it shows already, as by a click on the row of the image
  // open: the panel stays as it is, changes included.
  if (equals(get(panelAtom), target)) {
    return;
  }

  if (get(panelAtom).mode === 'details' && get(isImageFormDirtyAtom)) {
    set(pendingPanelAtom, target);
    set(isDiscardConfirmationOpenAtom, true);

    return;
  }

  // A width remembered from a wider window fits this one: the panel then
  // follows the window's resizes itself.
  if (target.mode !== 'closed') {
    set(
      panelWidthAtom,
      clampPanelWidth(get(panelWidthAtom), window.innerWidth)
    );
  }
  set(panelAtom, target);
});

export const discardChangesAtom = atom(null, (get, set) => {
  set(isDiscardConfirmationOpenAtom, false);
  set(isImageFormDirtyAtom, false);
  set(panelAtom, get(pendingPanelAtom));
});

// "Now" for the relative times, ticking while one is shown: refetching a
// listing does not move it, so the ages would freeze without it.
const nowRefreshMs = 30_000;
export const nowAtom = atom(Date.now());
nowAtom.onMount = (setNow) => {
  setNow(Date.now());
  const timer = window.setInterval(() => setNow(Date.now()), nowRefreshMs);

  return () => window.clearInterval(timer);
};
