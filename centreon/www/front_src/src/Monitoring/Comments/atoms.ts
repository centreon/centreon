import { atom } from 'jotai';
import { atomWithStorage } from 'jotai/utils';

import type { FormActions } from '../shared/Form/FormPanel';
import type {
  Comment,
  CommentFormValues,
  Filters,
  SortField,
  SortOrder
} from './models';
import {
  defaultFilters,
  defaultSelectedColumnIds,
  filtersStorageKey,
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

// "Now" for the entry times, ticking while one is shown: refetching the
// comments does not move it, so their ages would freeze without it.
const nowRefreshMs = 30_000;
export const nowAtom = atom(Date.now());
nowAtom.onMount = (setNow) => {
  setNow(Date.now());
  const timer = window.setInterval(() => setNow(Date.now()), nowRefreshMs);

  return () => window.clearInterval(timer);
};

export const pageAtom = atom(1);
export const limitAtom = atom(30);
export const sortFieldAtom = atom<SortField>('entry_time');
export const sortOrderAtom = atom<SortOrder>('desc');

export const selectedCommentsAtom = atom<Array<Comment>>([]);
// The comments of the delete dialog stay set while it closes, so that its
// text does not vanish during the closing animation.
export const deleteDialogAtom = atom<{
  comments: Array<Comment>;
  isOpen: boolean;
}>({ comments: [], isOpen: false });
export const isAddFormOpenAtom = atom(false);
// Whether the comment being written holds something a close would lose.
export const isCommentFormDirtyAtom = atom(false);
export const isDiscardConfirmationOpenAtom = atom(false);
// Published by the form for the save action of the panel header.
export const commentFormActionsAtom = atom<FormActions | null>(null);

// The resources the add form opens on: none, or the one a deep link names.
export const addFormResourcesAtom = atom<
  Pick<CommentFormValues, 'hosts' | 'services'>
>({ hosts: [], services: [] });

export const closeAddFormAtom = atom(null, (_get, set) => {
  set(isAddFormOpenAtom, false);
  set(isDiscardConfirmationOpenAtom, false);
  set(addFormResourcesAtom, { hosts: [], services: [] });
});

// Bumped when the filters are cleared: the text fields, which keep what is
// typed until it is applied, start over from the cleared filters.
export const filtersVersionAtom = atom(0);
