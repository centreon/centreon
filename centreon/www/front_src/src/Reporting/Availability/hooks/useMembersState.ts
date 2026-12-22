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
  const [states, setStates] = useAtom(membersStateAtom);
  const state = states[endpoint] ?? defaultMembersState;

  return {
    change: (changes) =>
      setStates((current) => ({
        ...current,
        // not `state`: the listing memoizes its header, whose callbacks may
        // date from an earlier state
        [endpoint]: {
          ...(current[endpoint] ?? defaultMembersState),
          ...changes
        }
      })),
    state
  };
};
