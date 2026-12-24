// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { PageLayout } from '@centreon/ui/components';

import { useSetAtom } from 'jotai';
import { equals } from 'ramda';
import type { ReactElement, ReactNode } from 'react';
import { generatePath, useNavigate } from 'react-router';

import routeMap from '../../../../reactRoutes/routeMap';
import { Dashboard } from '../../../api/models';
import { DashboardLayout } from '../../../models';
import { isEditingAtom } from '../../../SingleInstancePage/Dashboard/atoms';
import {
  labelCreateADashboard,
  labelDashboards
} from '../../../translatedLabels';
import { useDashboardConfig } from '../DashboardConfig/useDashboardConfig';
import { pageAtom, searchAtom } from '../DashboardListing/atom';
import { useDashboardsQuickAccess } from './useDashboardsQuickAccess';

type DashboardsQuickAccessMenuProps = {
  buttonClassName?: string;
  buttonIcon?: ReactNode;
  dashboard?: Dashboard;
};

const DashboardsQuickAccessMenu = ({
  buttonClassName,
  buttonIcon,
  dashboard
}: DashboardsQuickAccessMenuProps): ReactElement => {
  const { dashboards, isLoading, loadMoreRef } = useDashboardsQuickAccess();

  const { createDashboard } = useDashboardConfig();

  const setIsEditing = useSetAtom(isEditingAtom);
  const setSearch = useSetAtom(searchAtom);
  const setPage = useSetAtom(pageAtom);

  const navigate = useNavigate();
  const navigateToDashboard = (dashboardId: string | number) => (): void =>
    navigate(
      generatePath(routeMap.dashboard, {
        dashboardId,
        layout: DashboardLayout.Library
      })
    );

  const navigateToDashboardLibrary = (): void => {
    setIsEditing(false);
    setSearch('');
    setPage(undefined);
    navigate(
      generatePath(routeMap.dashboards, { layout: DashboardLayout.Library })
    );
  };

  return (
    <PageLayout.QuickAccess
      buttonClassName={buttonClassName}
      buttonIcon={buttonIcon}
      create={createDashboard}
      elements={dashboards}
      goBack={navigateToDashboardLibrary}
      isActive={(id) => equals(id, Number(dashboard?.id))}
      isLoading={isLoading}
      labels={{
        create: labelCreateADashboard,
        goBack: labelDashboards
      }}
      loadMoreRef={loadMoreRef}
      navigateToElement={navigateToDashboard}
    />
  );
};

export { DashboardsQuickAccessMenu };
