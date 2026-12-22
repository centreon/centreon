import { useAtom } from 'jotai';
import { map } from 'ramda';

import {
  defaultMembersState,
  type MembersState,
  membersLimitAtom,
  membersStateAtom
} from '../atoms';

interface MembersStateHandle {
  change: (changes: Partial<MembersState>) => void;
  changeLimit: (limit: number) => void;
  limit: number;
  state: MembersState;
}

// The page, filter and sort of the members of a report, and the page size that
// every report shares.
export const useMembersState = (endpoint: string): MembersStateHandle => {
  const [states, setStates] = useAtom(membersStateAtom);
  const [limit, setLimit] = useAtom(membersLimitAtom);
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
    changeLimit: (updatedLimit) => {
      setLimit(updatedLimit);
      // the page another listing was left on may no longer exist
      setStates(map((current) => ({ ...current, page: 1 })));
    },
    limit,
    state
  };
};
