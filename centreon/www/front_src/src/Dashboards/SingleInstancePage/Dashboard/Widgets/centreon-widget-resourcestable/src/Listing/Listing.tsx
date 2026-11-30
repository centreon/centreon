// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { useTheme } from '@mui/material';

import { MemoizedListing, SeverityCode } from '@centreon/ui';

import { useAtomValue } from 'jotai';
import { equals } from 'ramda';
import type { ReactElement } from 'react';

import type { CommonWidgetProps, Resource, SortOrder } from '../../../models';
import { isOnPublicPageLocalAtom, openTicketContextAtom } from '../atom';
import type { PanelOptions } from '../models';
import Actions from './Actions';
import AcknowledgeForm from './Actions/Acknowledge';
import DowntimeForm from './Actions/Downtime';
import CloseTicketModal from './Columns/CloseTicket/Modal';
import OpenTicketModal from './Columns/OpenTicket/Modal';
import { rowColorConditions } from './colors';
import {
  DisplayType as DisplayTypeEnum,
  type ExportParameters,
  exportableColumnIds,
  type NamedEntity
} from './models';
import useListing from './useListing';

interface ListingProps
  extends Pick<
    CommonWidgetProps<PanelOptions>,
    'dashboardId' | 'id' | 'playlistHash'
  > {
  changeViewMode?: (displayType: DisplayTypeEnum) => void;
  displayType?: DisplayTypeEnum;
  hostSeverities: Array<NamedEntity>;
  isEditingDashboard?: boolean;
  isFromPreview?: boolean;
  limit?: number;
  refreshCount: number;
  refreshIntervalToUse: number | false;
  resources: Array<Resource>;
  selectedColumnIds?: Array<string>;
  serviceSeverities: Array<NamedEntity>;
  setPanelOptions?: (partialOptions: object) => void;
  sortField?: string;
  sortOrder?: SortOrder;
  states: Array<string>;
  statusTypes: Array<'hard' | 'soft'>;
  statuses: Array<string>;
  widgetPrefixQuery: string;
  isInViewport: boolean;
}

const Listing = ({
  displayType = DisplayTypeEnum.All,
  refreshCount,
  refreshIntervalToUse,
  resources,
  states,
  statuses,
  setPanelOptions,
  limit,
  selectedColumnIds,
  sortField,
  sortOrder,
  changeViewMode,
  isEditingDashboard,
  isFromPreview,
  playlistHash,
  dashboardId,
  id,
  widgetPrefixQuery,
  statusTypes,
  hostSeverities,
  serviceSeverities,
  isInViewport
}: ListingProps): ReactElement => {
  const theme = useTheme();
  const isOnPublicPage = useAtomValue(isOnPublicPageLocalAtom);
  const { isOpenTicketEnabled, provider } = useAtomValue(openTicketContextAtom);

  const {
    selectColumns,
    resetColumns,
    changeSort,
    changeLimit,
    changePage,
    columns,
    page,
    isLoading,
    data,
    exactCount,
    isExactCountLoading,
    requestExactCount,
    goToResourceStatusPage,
    hasMetaService,
    selectedResources,
    setSelectedResources,
    resourcesToAcknowledge,
    resourcesToSetDowntime,
    cancelAcknowledge,
    confirmAcknowledge,
    cancelSetDowntime,
    confirmSetDowntime,
    defaultSelectedColumnIds,
    resourcesToOpenTicket,
    onTicketClose
  } = useListing({
    changeViewMode,
    dashboardId,
    displayType,
    hostSeverities,
    id,
    isFromPreview,
    isInViewport,
    limit,
    playlistHash,
    refreshCount,
    refreshIntervalToUse,
    resources,
    serviceSeverities,
    setPanelOptions,
    sortField,
    sortOrder,
    states,
    statuses,
    statusTypes,
    widgetPrefixQuery
  });

  const isApproximate = data?.meta?.is_approximate === true;
  const showApproximate = isApproximate && exactCount === null;
  const effectiveTotalRows = exactCount ?? data?.meta?.total;

  const visibleColumnIds = (
    selectedColumnIds ?? defaultSelectedColumnIds
  ).filter((id) => columns.some((col) => col.id === id));

  // The export is only offered when viewing a dashboard: not while editing
  // it, nor in the widget preview, nor in a playlist.
  const isExportVisible =
    !isEditingDashboard && !isFromPreview && !playlistHash;

  const exportedVisibleColumnIds = visibleColumnIds.filter((id) =>
    exportableColumnIds.includes(id)
  );
  const exportParameters: ExportParameters | undefined = isExportVisible
    ? {
        columnIds: [
          ...new Set([
            ...exportedVisibleColumnIds,
            ...columns
              .map(({ id }) => id)
              .filter((id) => exportableColumnIds.includes(id))
          ])
        ],
        displayType,
        hostSeverities,
        limit: limit || 10,
        page: page || 1,
        pageRowCount: data?.result?.length || 0,
        resources,
        serviceSeverities,
        sortField,
        sortOrder,
        states,
        statuses,
        statusTypes,
        visibleColumnIds: exportedVisibleColumnIds
      }
    : undefined;
  const serializedExportParameters = JSON.stringify(exportParameters);

  return (
    <>
      <MemoizedListing
        actions={
          <Actions
            displayType={displayType}
            exportParameters={exportParameters}
            hasMetaService={hasMetaService}
            isOpenTicketEnabled={isOpenTicketEnabled}
            setPanelOptions={setPanelOptions}
          />
        }
        actionsBarMemoProps={[
          displayType,
          hasMetaService,
          isOpenTicketEnabled,
          serializedExportParameters
        ]}
        approximateTotalRows={showApproximate}
        checkable
        columnConfiguration={{
          selectedColumnIds: visibleColumnIds,
          sortable: true
        }}
        columns={columns}
        currentPage={(page || 1) - 1}
        getHighlightRowCondition={({ status }): boolean =>
          equals(status?.severity_code, SeverityCode.High)
        }
        isActionBarVisible={!isOnPublicPage}
        isApproximateCountLoading={isExactCountLoading}
        limit={limit}
        loading={isLoading}
        memoProps={[
          data,
          sortField,
          sortOrder,
          page,
          isLoading,
          columns,
          displayType,
          selectedResources,
          showApproximate,
          isExactCountLoading,
          exactCount,
          // MemoizedListing does not re-render on actionsBarMemoProps, so the
          // export action must also be part of its memo props to follow the
          // edit mode.
          serializedExportParameters
        ]}
        onApproximateCountClick={requestExactCount}
        onLimitChange={changeLimit}
        onPaginate={changePage}
        onResetColumns={resetColumns}
        onRowClick={goToResourceStatusPage}
        onSelectColumns={selectColumns}
        onSelectRows={setSelectedResources}
        onSort={changeSort}
        rowColorConditions={rowColorConditions(theme)}
        rows={data?.result}
        selectedRows={selectedResources}
        sortField={sortField}
        sortOrder={sortOrder}
        subItems={{
          canCheckSubItems: true,
          enable: true,
          getRowProperty: (): string => 'parent_resource',
          labelCollapse: 'Collapse',
          labelExpand: 'Expand'
        }}
        totalRows={effectiveTotalRows}
      />
      {resourcesToAcknowledge.length > 0 && (
        <AcknowledgeForm
          onClose={cancelAcknowledge}
          onSuccess={confirmAcknowledge}
          resources={resourcesToAcknowledge}
        />
      )}
      {resourcesToSetDowntime.length > 0 && (
        <DowntimeForm
          onClose={cancelSetDowntime}
          onSuccess={confirmSetDowntime}
          resources={resourcesToSetDowntime}
        />
      )}

      {resourcesToOpenTicket.length > 0 && (
        <OpenTicketModal
          close={onTicketClose}
          isOpen
          providerID={provider?.id}
          resource={resourcesToOpenTicket[0]}
        />
      )}
      <CloseTicketModal providerID={provider?.id} />
    </>
  );
};

export default Listing;
