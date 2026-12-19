import { useAtom } from 'jotai';

import {
  defaultMembersState,
  type MembersState,
  membersStateAtom
} from '../atoms';

interface MembersStateHandle {
  change: (changes: Partial<MembersState>) => void;
  state: MembersState;
}

// The page, filter and sort of the members of a report.
export const useMembersState = (endpoint: string): MembersStateHandle => {
  const [stored, setStored] = useAtom(membersStateAtom);
  const state =
    stored.endpoint === endpoint ? stored.state : defaultMembersState;

  return {
    change: (changes) =>
      setStored({ endpoint, state: { ...state, ...changes } }),
    state
  };
};
