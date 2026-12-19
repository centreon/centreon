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

// The members listing shown, by the endpoint it lists: another report starts
// on the first page, unfiltered, by name, as its sortable fields differ.
export const membersStateAtom = atom<{
  endpoint: string | null;
  state: MembersState;
}>({ endpoint: null, state: defaultMembersState });

export const membersLimitAtom = atom(10);
