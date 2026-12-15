import type { SelectEntry } from '@centreon/ui';

import { atom } from 'jotai';
import { atomWithStorage } from 'jotai/utils';

import type { FormActions } from '../shared/Form/FormPanel';
import type { BatchActionDialogState } from '../shared/Listing/BatchActionDialog';
import type { Downtime, Filters, SortField, SortOrder } from './models';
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

export const pageAtom = atom(1);
export const limitAtom = atom(30);
export const sortFieldAtom = atom<SortField>('start_time');
export const sortOrderAtom = atom<SortOrder>('desc');

export const selectedDowntimesAtom = atom<Array<Downtime>>([]);
export const cancelDialogAtom = atom<BatchActionDialogState<Downtime>>({
  isOpen: false,
  items: []
});
export const isAddFormOpenAtom = atom(false);
// Whether the downtime being written holds something a close would lose.
export const isDowntimeFormDirtyAtom = atom(false);
export const isDiscardConfirmationOpenAtom = atom(false);
// Published by the form for the save action of the panel header.
export const downtimeFormActionsAtom = atom<FormActions | null>(null);

// The resources the add form opens on: none, or the one a deep link names.
export const addFormResourcesAtom = atom<{
  hosts: Array<SelectEntry>;
  services: Array<SelectEntry>;
}>({ hosts: [], services: [] });

export const closeAddFormAtom = atom(null, (_get, set) => {
  set(isAddFormOpenAtom, false);
  set(isDiscardConfirmationOpenAtom, false);
  set(addFormResourcesAtom, { hosts: [], services: [] });
});

// Bumped when the filters are cleared or replaced: the text fields, which
// keep what is typed until it is applied, start over from the new filters.
export const filtersVersionAtom = atom(0);

export const filterAtoms = { filtersAtom, filtersVersionAtom, pageAtom };

export const listingAtoms = {
  limitAtom,
  pageAtom,
  selectedAtom: selectedDowntimesAtom,
  selectedColumnIdsAtom,
  sortFieldAtom,
  sortOrderAtom
};
