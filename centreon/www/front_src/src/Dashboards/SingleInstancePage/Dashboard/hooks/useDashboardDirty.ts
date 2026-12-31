// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { useAtomValue } from 'jotai';
import { equals, map, pick } from 'ramda';
import { useMemo } from 'react';

import { dashboardAtom } from '../atoms';
import { Panel } from '../models';
import useDashboardPropertiesDraft from './useDashboardPropertiesDraft';

const filterByProps = map(
  pick(['h', 'i', 'minH', 'minW', 'options', 'w', 'x', 'y', 'data'])
);

const useDashboardDirty = (initialPanels: Array<Panel>): boolean => {
  const { layout: panels } = useAtomValue(dashboardAtom);

  const { isDirty: arePropertiesDirty } = useDashboardPropertiesDraft();

  const areInitialPanels = useMemo(
    () => equals(filterByProps(initialPanels), filterByProps(panels)),
    [initialPanels, panels]
  );

  return arePropertiesDirty || !areInitialPanels;
};

export default useDashboardDirty;
