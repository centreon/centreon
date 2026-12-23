// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import {
  FullscreenExit as FullscreenExitIcon,
  Fullscreen as FullscreenIcon,
  SettingsOutlined as SettingsIcon,
  Share as ShareIcon
} from '@mui/icons-material';
import RefreshIcon from '@mui/icons-material/Refresh';
import { Divider } from '@mui/material';

import { PageLayout, Tooltip } from '@centreon/ui/components';

import { useIsFetching, useQueryClient } from '@tanstack/react-query';
import { useAtomValue, useSetAtom } from 'jotai';
import { inc } from 'ramda';
import { type ReactElement, useEffect } from 'react';
import { useTranslation } from 'react-i18next';

import { type Dashboard as DashboardType, resource } from '../../api/models';
import { isSharesOpenAtom } from '../../atoms';
import { DashboardAccessRightsModal } from '../../components/DashboardLibrary/DashboardAccessRights/DashboardAccessRightsModal';
import { DashboardConfigModal } from '../../components/DashboardLibrary/DashboardConfig/DashboardConfigModal';
import { useDashboardConfig } from '../../components/DashboardLibrary/DashboardConfig/useDashboardConfig';
import FavoriteAction from '../../components/DashboardLibrary/DashboardListing/Actions/favoriteAction';
import { DashboardsQuickAccessMenu } from '../../components/DashboardLibrary/DashboardsQuickAccess/DashboardsQuickAccessMenu';
import DashboardNavbar from '../../components/DashboardNavbar/DashboardNavbar';
import { AddWidgetButton } from './AddEditWidget';
import { dashboardAtom, isEditingAtom, refreshCountsAtom } from './atoms';
import { DashboardEditActions } from './components/DashboardEdit/DashboardEditActions';
import DashboardSaveBlockerModal from './components/DashboardSaveBlockerModal';
import DashboardTitle from './components/DashboardTitle';
import DeleteWidgetModal from './components/DeleteWidgetModal';
import HeaderActions from './components/HeaderActions';
import HeaderButton, { headerFrameClassName } from './components/HeaderButton';
import { useCanEditProperties } from './hooks/useCanEditDashboard';
import useDashboardDetails, { routerParams } from './hooks/useDashboardDetails';
import { useFullscreen } from './hooks/useFullscreen';
import Layout from './Layout';
import {
  labelEnterFullscreen,
  labelExitFullscreen,
  labelSettings
} from './translatedLabels';

// Framed like the other header buttons, whose height it takes.
const quickAccessButtonClassName =
  'min-h-8 min-w-0 rounded-sm border border-solid border-divider px-1 py-0 data-[is-active]:text-primary-main data-[is-active=false]:bg-background-paper data-[is-active=false]:hover:bg-action-hover';

const Dashboard = (): ReactElement => {
  const { t } = useTranslation();

  const { dashboardId } = routerParams.useParams();
  const queryClient = useQueryClient();
  const isFetchingListing = useIsFetching({ queryKey: [resource.dashboards] });

  const { dashboard, panels, refetch } = useDashboardDetails({
    dashboardId: dashboardId as string
  });
  const { editDashboard } = useDashboardConfig();

  const isEditing = useAtomValue(isEditingAtom);
  const { layout } = useAtomValue(dashboardAtom);
  const setRefreshCounts = useSetAtom(refreshCountsAtom);
  const setIsSharesOpen = useSetAtom(isSharesOpenAtom);

  const { canEdit } = useCanEditProperties();

  const { isFullscreen, toggleFullscreen } = useFullscreen();

  const refreshIframes = () => {
    const iframes = document.querySelectorAll(
      'iframe[title="Webpage Display"]'
    );

    iframes.forEach((iframe) => {
      // biome-ignore lint/correctness/noSelfAssign: false positive
      iframe.src = iframe.src;
    });
  };

  const refreshAllWidgets = (): void => {
    refreshIframes();

    setRefreshCounts((prev) => {
      return layout.reduce((acc, widget) => {
        const prevRefreshCount = prev[widget.i];

        return {
          ...acc,
          [widget.i]: inc(prevRefreshCount || 0)
        };
      }, {});
    });
  };

  const openAccessRights = (): void => {
    setIsSharesOpen(dashboard as DashboardType);
  };

  const updateFavorites = (): void => {
    refetch?.();
    queryClient.invalidateQueries({ queryKey: [resource.dashboards] });
  };

  useEffect(() => {
    return () => {
      setRefreshCounts({});
    };
  }, []);

  return (
    <PageLayout>
      <PageLayout.Header>
        <div className="flex items-center justify-between gap-3 border-divider border-b pb-2">
          {/* No width of its own: a long name must not widen the page. */}
          <div className="flex w-0 flex-1 items-center gap-3">
            <nav className="shrink-0">
              <DashboardsQuickAccessMenu
                buttonClassName={quickAccessButtonClassName}
                dashboard={dashboard}
              />
            </nav>
            <DashboardTitle
              description={dashboard?.description}
              isEditable={isEditing && canEdit}
              key={dashboardId}
              name={dashboard?.name}
            />
          </div>
          <DashboardNavbar />
          <HeaderActions isEditing={isEditing} isFullscreen={isFullscreen}>
            {!isEditing && canEdit && (
              <HeaderButton
                aria-label="refresh"
                data-testid="refresh"
                onClick={refreshAllWidgets}
              >
                <RefreshIcon fontSize="small" />
              </HeaderButton>
            )}
            {!isEditing && (
              <span
                className={`inline-flex size-8 items-center justify-center ${headerFrameClassName}`}
              >
                <FavoriteAction
                  dashboardId={dashboard?.id as number}
                  isFavorite={dashboard?.isFavorite as boolean}
                  isFetching={isFetchingListing > 0}
                  refetch={updateFavorites}
                />
              </span>
            )}
            {!isEditing && canEdit && (
              <HeaderButton
                aria-label="share"
                data-testid="share"
                onClick={openAccessRights}
              >
                <ShareIcon fontSize="small" />
              </HeaderButton>
            )}
            {isEditing && canEdit && (
              <Tooltip followCursor={false} label={t(labelSettings)}>
                <HeaderButton
                  aria-label={t(labelSettings)}
                  data-testid="dashboard-settings"
                  onClick={editDashboard(dashboard as DashboardType)}
                >
                  <SettingsIcon fontSize="small" />
                </HeaderButton>
              </Tooltip>
            )}
            {/* Fullscreen can always be left, even while editing. */}
            {(!isEditing || isFullscreen) && (
              <HeaderButton
                aria-label={t(
                  isFullscreen ? labelExitFullscreen : labelEnterFullscreen
                )}
                data-testid="fullscreen"
                onClick={toggleFullscreen}
              >
                {isFullscreen ? (
                  <FullscreenExitIcon fontSize="small" />
                ) : (
                  <FullscreenIcon fontSize="small" />
                )}
              </HeaderButton>
            )}
            {canEdit && (
              <div className="flex items-center gap-4">
                <AddWidgetButton />
                {isEditing && (
                  <Divider
                    className="border-dashed"
                    flexItem
                    orientation="vertical"
                    variant="middle"
                  />
                )}
                <DashboardEditActions panels={panels} />
              </div>
            )}
          </HeaderActions>
        </div>
      </PageLayout.Header>
      <PageLayout.Body>
        <Layout />
      </PageLayout.Body>
      <DashboardConfigModal showRefreshIntervalFields />
      <DashboardAccessRightsModal />
      <DeleteWidgetModal />
      <DashboardSaveBlockerModal panels={panels} />
    </PageLayout>
  );
};

export default Dashboard;
