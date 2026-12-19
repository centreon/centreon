import { chain, uniq } from 'ramda';

import type { Resource } from '../../models';
import { isResourceString } from '../../utils';

const getIds = ({ resources }: Resource): Array<number> =>
  isResourceString(resources)
    ? []
    : (resources as Array<{ id: number | string }>).map(({ id }) => Number(id));

// The selected host group ids, in order, without duplicates; a regex selection
// names none.
export const getSelectedHostGroupIds = (
  resources: Array<Resource> = []
): Array<number> =>
  uniq(
    chain(
      getIds,
      resources.filter(({ resourceType }) => resourceType === 'host-group')
    ).filter((id) => Number.isInteger(id) && id > 0)
  );
