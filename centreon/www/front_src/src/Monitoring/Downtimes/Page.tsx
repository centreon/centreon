import { Alert } from '@mui/material';

import { LoadingSkeleton } from '@centreon/ui';
import {
  Button,
  DataTable,
  PageHeader,
  PageLayout
} from '@centreon/ui/components';

import { useAtom, useSetAtom } from 'jotai';
import { equals, isNil } from 'ramda';
import { useTranslation } from 'react-i18next';

import LoadFailure from '../shared/Listing/LoadFailure';
import {
  filtersAtom,
  filtersVersionAtom,
  isAddFormOpenAtom,
  pageAtom
} from './atoms';
import AddDowntimePanel from './Form/AddDowntimePanel';
import { useDeepLinks } from './hooks/useDeepLinks';
import { downtimesQueryKey, useDowntimes } from './hooks/useDowntimes';
import { usePermissions } from './hooks/usePermissions';
import CancelDialog from './Listing/CancelDialog';
import Listing from './Listing/Listing';
import {
  labelDowntimes,
  labelDowntimesDescription,
  labelLoadFailed,
  labelLoadingFailed,
  labelNoDowntime,
  labelNoDowntimeDescription,
  labelScheduleDowntime,
  labelShowPastDowntimes
} from './translatedLabels';
import { allStatuses, defaultFilters } from './utils';

const Page = (): JSX.Element => {
  const { t } = useTranslation();
  const { canAdd } = usePermissions();
  const [filters, setFilters] = useAtom(filtersAtom);
  const setFiltersVersion = useSetAtom(filtersVersionAtom);
  const setPage = useSetAtom(pageAtom);
  const setIsAddFormOpen = useSetAtom(isAddFormOpenAtom);

  // A filter link is applied first: the filters stored from an earlier visit,
  // which it replaces, are not asked for.
  const { hasPendingFilterLink } = useDeepLinks();
  const { data, hasFailed, isFetching, isLoading } = useDowntimes({
    enabled: !hasPendingFilterLink
  });

  // The empty state only for an unfiltered, successful empty answer: a filter
  // matching nothing keeps the listing so that it can be changed, and after a
  // failure the downtimes on screen may be stale.
  const isEmptyPage =
    !hasFailed &&
    !isNil(data) &&
    data.meta.total === 0 &&
    equals(filters, defaultFilters);

  // The default filters keep the active downtimes only: the empty state leads
  // to the others, which the listing then shows with its filters.
  const showPastDowntimes = (): void => {
    setFilters({ ...defaultFilters, statuses: allStatuses });
    setFiltersVersion((version) => version + 1);
    setPage(1);
  };

  const renderBody = (): JSX.Element => {
    if (isNil(data) && (isLoading || hasPendingFilterLink)) {
      return <LoadingSkeleton />;
    }

    if (isNil(data) && hasFailed) {
      return (
        <LoadFailure
          isFetching={isFetching}
          label={labelLoadFailed}
          queryKey={downtimesQueryKey}
        />
      );
    }

    if (isEmptyPage) {
      return (
        <div className="flex flex-col items-center">
          <DataTable.EmptyState
            buttonCreateTestId="create-downtime"
            canCreate={canAdd}
            labels={{
              actions: { create: t(labelScheduleDowntime) },
              description: t(labelNoDowntimeDescription),
              title: t(labelNoDowntime)
            }}
            onCreate={() => setIsAddFormOpen(true)}
          />
          <Button onClick={showPastDowntimes} size="small" variant="ghost">
            {t(labelShowPastDowntimes)}
          </Button>
        </div>
      );
    }

    return (
      <Listing
        isLoading={isLoading}
        rows={data?.result ?? []}
        total={data?.meta.total ?? 0}
      />
    );
  };

  return (
    // Relative: the add panel spans the page, from its top.
    <PageLayout className="relative">
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title
              description={t(labelDowntimesDescription)}
              descriptionPosition="inline"
              title={t(labelDowntimes)}
            />
          </PageHeader.Main>
        </PageHeader>
      </PageLayout.Header>
      <PageLayout.Body>
        {/* Rendered even when empty: the body gives its first child a row sized
            to its content; the table taking that row would lose its height. */}
        <div>
          {/* After a failed refresh, the downtimes shown are those of the last
              successful load. */}
          {hasFailed && !isNil(data) && (
            <Alert
              className="mb-2"
              data-testid="downtimes-loading-failed"
              severity="warning"
            >
              {t(labelLoadingFailed)}
            </Alert>
          )}
        </div>
        <DataTable
          isEmpty={isEmptyPage}
          variant={isEmptyPage ? 'grid' : 'listing'}
        >
          {renderBody()}
        </DataTable>
      </PageLayout.Body>
      <AddDowntimePanel />
      <CancelDialog />
    </PageLayout>
  );
};

export default Page;
