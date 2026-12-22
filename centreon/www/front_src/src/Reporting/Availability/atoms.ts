import { atom } from 'jotai';

import type { SortOrder } from './models';

export interface MembersState {
  page: number;
  search: string;
  sort: { field: string; order: SortOrder };
}

export const defaultMembersState: MembersState = {
  page: 1,
  search: '',
  sort: { field: 'name', order: 'asc' }
};

// By the endpoint listed: another report starts on the first page, unfiltered,
// by name; going back to one finds its listing as it was left.
export const membersStateAtom = atom<Record<string, MembersState>>({});

export const membersLimitAtom = atom(10);
