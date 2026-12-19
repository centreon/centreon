import { chain, uniq } from 'ramda';

import type { Resource } from '../../models';
import { isResourceString } from '../../utils';

const getIds = ({ resources }: Resource): Array<number> =>
  isResourceString(resources)
    ? []
    : (resources as Array<{ id: number | string }>).map(({ id }) => Number(id));

// The ids of the host groups the widget is set up with, in their order,
// without duplicates. A regex selection names no host group and is ignored.
export const getSelectedHostGroupIds = (
  resources: Array<Resource> = []
): Array<number> =>
  uniq(
    chain(
      getIds,
      resources.filter(({ resourceType }) => resourceType === 'host-group')
    ).filter((id) => Number.isInteger(id) && id > 0)
  );
