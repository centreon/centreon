import { atom } from 'jotai';
import { atomWithStorage, createJSONStorage } from 'jotai/utils';

import Navigation from './models';

const navigationAtom = atom<Navigation | null>(null);

// Each tab keeps its own menu: the stored value is only read on load.
const navigationMenuStorage = {
  ...createJSONStorage<boolean>(() => localStorage),
  subscribe: undefined
};

/** Whether the menu is expanded. Kept across reloads, reset on logout. */
export const isSidebarOpenAtom = atomWithStorage(
  'centreon-navigation-menu-open',
  false,
  navigationMenuStorage,
  // Read before the first render, or the menu flashes collapsed on load.
  { getOnInit: true }
);

/** Whether a submenu popover of the collapsed menu is displayed. */
export const isNavigationPopoverOpenAtom = atom(false);

export default navigationAtom;
