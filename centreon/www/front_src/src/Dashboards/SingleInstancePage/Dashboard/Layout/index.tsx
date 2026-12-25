// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { getColumnsFromScreenSize } from '@centreon/ui';

import { useAtom, useAtomValue } from 'jotai';
import { equals, isEmpty, pick, propEq } from 'ramda';
import { useMemo } from 'react';
import type { Layout } from 'react-grid-layout';

import { AddEditWidgetModal } from '../AddEditWidget';
import { dashboardAtom, isEditingAtom, refreshCountsAtom } from '../atoms';
import { useCanEditProperties } from '../hooks/useCanEditDashboard';
import type { Panel } from '../models';
import PanelsLayout from './Layout';

const addWidgetId = 'add_widget_panel';

const emptyLayout: Array<Panel> = [
  {
    h: 3,
    i: addWidgetId,
    name: addWidgetId,
    panelConfiguration: {
      isAddWidgetPanel: true,
      path: ''
    },
    static: true,
    w: 6,
    x: 0,
    y: 0
  }
];

const DashboardPageLayout = (): JSX.Element => {
  const [dashboard, setDashboard] = useAtom(dashboardAtom);
  const [refreshCounts, setRefreshCounts] = useAtom(refreshCountsAtom);
  const isEditing = useAtomValue(isEditingAtom);

  const { canEdit } = useCanEditProperties();

  const changeLayout = (layout: Array<Layout>): void => {
    if (equals(getColumnsFromScreenSize(), 1)) {
      return;
    }

    // Only the positions come from the grid. Its other properties may be late
    // on the dashboard: taking them back would make both update endlessly.
    setDashboard((current) => {
      const newLayout = current.layout.map((panel) => {
        const position = layout.find(propEq(panel.i, 'i'));

        return position
          ? { ...panel, ...pick(['h', 'w', 'x', 'y'], position) }
          : panel;
      });

      return equals(current.layout, newLayout)
        ? current
        : { layout: newLayout };
    });
  };

  const setRefreshCount = (id: string): void => {
    setRefreshCounts((prev) => ({
      ...prev,
      [id]: (prev[id] || 0) + 1
    }));
  };

  const showDefaultLayout = useMemo(
    () => isEmpty(dashboard.layout) && isEditing,
    [dashboard.layout, isEditing]
  );

  const panels = showDefaultLayout
    ? emptyLayout
    : dashboard.layout.map(({ i, ...props }) => {
        return {
          i,
          refreshCount: refreshCounts[i] || 0,
          ...props
        };
      });

  return (
    <>
      <PanelsLayout
        canEdit={canEdit}
        changeLayout={changeLayout}
        displayMoreActions
        isEditing={isEditing}
        isStatic={!isEditing || showDefaultLayout}
        panels={panels}
        setRefreshCount={setRefreshCount}
      />
      <AddEditWidgetModal />
    </>
  );
};

export default DashboardPageLayout;
