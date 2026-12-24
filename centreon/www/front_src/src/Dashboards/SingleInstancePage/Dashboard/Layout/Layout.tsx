// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { DashboardLayout } from '@centreon/ui';

import { useAtomValue } from 'jotai';
import { equals, isEmpty, isNil } from 'ramda';
import { ReactElement } from 'react';
import type { Layout } from 'react-grid-layout';

import { federatedWidgetsPropertiesAtom } from '../../../../federatedModules/atoms';
import { AddWidgetPanel } from '../AddEditWidget';
import useLinkToResourceStatus from '../hooks/useLinkToResourceStatus';
import type { Panel } from '../models';
import DashboardPanel from './Panel/Panel';
import PanelHeader from './Panel/PanelHeader';
import PanelLastRefresh from './Panel/PanelLastRefresh';
import PanelMoreActionsButton from './Panel/PanelMoreActionsButton';
import PanelPropertiesButton from './Panel/PanelPropertiesButton';
import PanelRefreshButton from './Panel/PanelRefreshButton';
import PanelViewActions from './Panel/PanelViewActions';

interface Props {
  canEdit?: boolean;
  changeLayout?: (newLayout: Array<Layout>) => void;
  containerPadding?: number;
  dashboardId: number | string;
  displayMoreActions?: boolean;
  isEditing?: boolean;
  isStatic: boolean;
  panels: Array<Panel>;
  playlistHash?: string;
  setRefreshCount?: (id) => void;
}

const PanelsLayout = ({
  isEditing,
  panels,
  isStatic,
  changeLayout,
  containerPadding,
  canEdit,
  setRefreshCount,
  displayMoreActions = true,
  playlistHash,
  dashboardId
}: Props): ReactElement => {
  const { getLinkToResourceStatusPage, changeViewMode, getPageType } =
    useLinkToResourceStatus();

  const federatedWidgetsProperties = useAtomValue(
    federatedWidgetsPropertiesAtom
  );

  return (
    <DashboardLayout.Layout
      additionalMemoProps={[dashboardId]}
      changeLayout={changeLayout}
      containerPadding={containerPadding}
      displayGrid={isEditing}
      isStatic={isStatic}
      layout={panels}
    >
      {panels.map(
        ({ i, panelConfiguration, refreshCount, data, name, options }) => {
          const isAddWidgetPanel = panelConfiguration?.isAddWidgetPanel;
          const hasTitle = !isNil(options?.name) && !isEmpty(options?.name);

          const getExpandableData = (headerData) => {
            const enableExpand = Boolean(
              federatedWidgetsProperties.find(({ moduleName }) =>
                equals(moduleName, name)
              )?.canExpand
            );

            return !enableExpand ? undefined : headerData;
          };

          const isEditable = canEdit && isEditing;

          // Public and playlist pages have no link to the other pages.
          const resourceStatusProps = {
            changeViewMode: () => changeViewMode(options?.displayType),
            linkToResourceStatus:
              displayMoreActions && data?.resources
                ? getLinkToResourceStatusPage(data, name, options)
                : undefined,
            pageType: getPageType(data)
          };

          const getOverlayActions = (headerData) => {
            const expandableData = getExpandableData(headerData);

            if (isEditable && !headerData.isExpanded) {
              return <PanelMoreActionsButton id={i} />;
            }

            const hasResourceStatusIcon =
              !hasTitle && resourceStatusProps.linkToResourceStatus;
            // Public and playlist pages refresh on their own.
            const hasRefresh = !isEditable && displayMoreActions;

            // Users who can edit reach the properties from the edition menu.
            const hasProperties =
              !canEdit && displayMoreActions && !headerData.isExpanded;

            if (
              !expandableData &&
              !hasResourceStatusIcon &&
              !hasRefresh &&
              !hasProperties
            ) {
              return null;
            }

            return (
              <PanelViewActions
                {...resourceStatusProps}
                expandableData={expandableData}
                hasTitle={hasTitle}
              >
                {hasProperties && <PanelPropertiesButton id={i} />}
                {hasRefresh && (
                  <PanelRefreshButton
                    id={i}
                    name={name}
                    path={panelConfiguration?.path}
                    setRefreshCount={setRefreshCount}
                  />
                )}
              </PanelViewActions>
            );
          };

          const getOverlayInfo = () => (
            <PanelLastRefresh id={i} path={panelConfiguration?.path} />
          );

          return (
            <DashboardLayout.Item
              additionalMemoProps={[dashboardId, panelConfiguration?.path]}
              canMove={isEditable && !isAddWidgetPanel}
              disablePadding={isAddWidgetPanel}
              hasActionsOnHover={!isEditable}
              header={
                isAddWidgetPanel || hasTitle
                  ? () => (
                      <>
                        {!isAddWidgetPanel && (
                          <PanelHeader
                            id={i}
                            {...(!isEditable && resourceStatusProps)}
                          />
                        )}
                      </>
                    )
                  : undefined
              }
              id={i}
              key={i}
              overlayActions={isAddWidgetPanel ? undefined : getOverlayActions}
              overlayInfo={
                // No refresh time while editing, nor on public and playlist
                // pages.
                isAddWidgetPanel || isEditable || !displayMoreActions
                  ? undefined
                  : getOverlayInfo
              }
            >
              {({ isInViewport }) =>
                isAddWidgetPanel ? (
                  <AddWidgetPanel />
                ) : (
                  <DashboardPanel
                    dashboardId={dashboardId}
                    id={i}
                    isInViewport={isInViewport}
                    name={name}
                    playlistHash={playlistHash}
                    refreshCount={refreshCount}
                  />
                )
              }
            </DashboardLayout.Item>
          );
        }
      )}
    </DashboardLayout.Layout>
  );
};

export default PanelsLayout;
