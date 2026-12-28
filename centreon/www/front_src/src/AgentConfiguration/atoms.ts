import { atom } from 'jotai';
import { atomWithStorage, createJSONStorage } from 'jotai/utils';
import { equals } from 'ramda';
import type { SetStateAction } from 'react';

import {
  formStateAtom,
  isCloseConfirmationDialogOpenAtom,
  isFormDirtyAtom
} from '../Configuration/ConfigurationBase/atoms';
import { pageAtom } from '../Configuration/ConfigurationBase/Listing/atoms';
import type { Filters, NamedEntity } from './models';
import {
  columnsAtomKey,
  defaultSelectedColumnIds,
  filtersAtomKey,
  filtersInitialValues
} from './utils';

const jsonStorage = createJSONStorage<Filters>(() => localStorage);

// The former page stored the pollers under `poller.id`.
const filtersStorage: typeof jsonStorage = {
  ...jsonStorage,
  getItem: (key, initialValue) => {
    const { 'poller.id': formerPollers, ...filters } = jsonStorage.getItem(
      key,
      initialValue
    ) as Filters & { 'poller.id'?: Filters['poller_id'] };

    return {
      ...initialValue,
      ...filters,
      poller_id: filters.poller_id ?? formerPollers ?? []
    };
  }
};

const storedFiltersAtom = atomWithStorage<Filters>(
  filtersAtomKey,
  filtersInitialValues,
  filtersStorage
);

// A filter that changes brings the listing back to its first page: the page
// it was on may not exist in the new result.
export const filtersAtom = atom(
  (get) => get(storedFiltersAtom),
  (_get, set, filters: SetStateAction<Filters>) => {
    set(storedFiltersAtom, filters);
    set(pageAtom, undefined);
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

interface PollerLink {
  agent: NamedEntity;
  poller: NamedEntity;
}

export const pollerLinkToDeleteAtom = atom<PollerLink | null>(null);

// The removal reloads the agent: the unsaved changes of its form come first.
export const askPollerLinkDeletionAtom = atom(
  null,
  (get, set, pollerLink: PollerLink) => {
    const { id, isOpen } = get(formStateAtom);

    if (isOpen && get(isFormDirtyAtom) && equals(id, pollerLink.agent.id)) {
      set(isCloseConfirmationDialogOpenAtom, true);

      return;
    }

    set(pollerLinkToDeleteAtom, pollerLink);
  }
);
