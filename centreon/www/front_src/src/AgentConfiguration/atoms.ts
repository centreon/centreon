import { atom } from 'jotai';
import { atomWithStorage } from 'jotai/utils';
import type { SetStateAction } from 'react';

import { pageAtom } from '../Configuration/ConfigurationBase/Listing/atoms';
import type { Filters, NamedEntity } from './models';
import {
  columnsAtomKey,
  defaultSelectedColumnIds,
  filtersAtomKey,
  filtersInitialValues
} from './utils';

const storedFiltersAtom = atomWithStorage<Filters>(
  filtersAtomKey,
  filtersInitialValues
);

// A filter that changes brings the listing back to its first page: the page
// it was on may not exist in the new result.
export const filtersAtom = atom(
  (get) => get(storedFiltersAtom),
  (_get, set, filters: SetStateAction<Filters>) => {
    set(storedFiltersAtom, filters);
    set(pageAtom, 1);
  }
);

export const selectedColumnIdsAtom = atomWithStorage<Array<string>>(
  columnsAtomKey,
  defaultSelectedColumnIds
);

export const isWelcomePageDisplayedAtom = atom<boolean>(true);

// The poller the installation command is generated for. `null` keeps the modal
// closed, an empty object opens it on no poller.
export const pollerToGenerateCommandAtom = atom<Partial<NamedEntity> | null>(
  null
);

export const pollerLinkToDeleteAtom = atom<{
  agent: NamedEntity;
  poller: NamedEntity;
} | null>(null);
