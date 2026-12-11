import { atom } from 'jotai';
import { atomWithStorage } from 'jotai/utils';

import Navigation from './models';

const navigationAtom = atom<Navigation | null>(null);

// Each tab keeps its own menu: the stored value is only read on load. The
// browser can block the storage (blocked cookies, private contexts) or have
// it full: the menu then simply is not kept, and the app still renders.
const navigationMenuStorage = {
  getItem: (key: string, initialValue: boolean): boolean => {
    try {
      return window.localStorage.getItem(key) === 'true' || initialValue;
    } catch {
      return initialValue;
    }
  },
  removeItem: (key: string): void => {
    try {
      window.localStorage.removeItem(key);
    } catch {
      // Nothing was stored.
    }
  },
  setItem: (key: string, value: boolean): void => {
    try {
      window.localStorage.setItem(key, JSON.stringify(value));
    } catch {
      // Kept for this visit only.
    }
  }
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
