// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import PlaylistPlayIcon from '@mui/icons-material/PlaylistPlay';

import { PageLayout } from '@centreon/ui/components';

import { useSetAtom } from 'jotai';
import { equals } from 'ramda';
import { ReactElement } from 'react';
import { generatePath, useNavigate } from 'react-router';

import routeMap from '../../../../reactRoutes/routeMap';
import { Dashboard } from '../../../api/models';
import { DashboardLayout } from '../../../models';
import { isEditingAtom } from '../../../SingleInstancePage/Dashboard/atoms';
import {
  labelCreateADashboard,
  labelDashboards,
  labelPlaylists
} from '../../../translatedLabels';
import { usePlaylistsNavigation } from '../../DashboardsNavigation/usePlaylistsNavigation';
import { useDashboardConfig } from '../DashboardConfig/useDashboardConfig';
import { pageAtom, searchAtom } from '../DashboardListing/atom';
import { useDashboardsQuickAccess } from './useDashboardsQuickAccess';

type DashboardsQuickAccessMenuProps = {
  buttonClassName?: string;
  dashboard?: Dashboard;
};

const DashboardsQuickAccessMenu = ({
  buttonClassName,
  dashboard
}: DashboardsQuickAccessMenuProps): ReactElement => {
  const { dashboards, isLoading, loadMoreRef } = useDashboardsQuickAccess();

  const { createDashboard } = useDashboardConfig();
  const { canNavigateToPlaylists, navigateToPlaylists } =
    usePlaylistsNavigation();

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
      create={createDashboard}
      elements={dashboards}
      footerActions={
        canNavigateToPlaylists
          ? [
              {
                icon: <PlaylistPlayIcon />,
                label: labelPlaylists,
                onClick: navigateToPlaylists
              }
            ]
          : undefined
      }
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
