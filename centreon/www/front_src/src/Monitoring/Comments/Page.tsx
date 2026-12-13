import { Alert } from '@mui/material';

import { LoadingSkeleton } from '@centreon/ui';
import { DataTable, PageHeader, PageLayout } from '@centreon/ui/components';

import { useAtomValue, useSetAtom } from 'jotai';
import { equals, isNil } from 'ramda';
import { useTranslation } from 'react-i18next';

import LoadFailure from '../shared/Listing/LoadFailure';
import { filtersAtom, isAddModalOpenAtom } from './atoms';
import AddCommentModal from './Form/AddCommentModal';
import { useCommentFormDeepLink } from './hooks/useCommentFormDeepLink';
import { commentsQueryKey, useComments } from './hooks/useComments';
import { usePermissions } from './hooks/usePermissions';
import DeleteDialog from './Listing/DeleteDialog';
import Listing from './Listing/Listing';
import {
  labelAddComment,
  labelComments,
  labelCommentsDescription,
  labelLoadFailed,
  labelLoadingFailed,
  labelNoComment,
  labelNoCommentDescription
} from './translatedLabels';
import { defaultFilters } from './utils';

const Page = (): JSX.Element => {
  const { t } = useTranslation();
  const { canAdd } = usePermissions();
  const filters = useAtomValue(filtersAtom);
  const setIsAddModalOpen = useSetAtom(isAddModalOpenAtom);

  const { data, hasFailed, isFetching, isLoading } = useComments();
  useCommentFormDeepLink();

  // The empty state only for an unfiltered, successful empty answer: a filter
  // matching nothing keeps the listing so that it can be changed, and after a
  // failure the comments on screen may be stale.
  const isEmptyPage =
    !hasFailed &&
    !isNil(data) &&
    data.meta.total === 0 &&
    equals(filters, defaultFilters);

  const renderBody = (): JSX.Element => {
    if (isNil(data) && isLoading) {
      return <LoadingSkeleton />;
    }

    if (isNil(data) && hasFailed) {
      return (
        <LoadFailure
          isFetching={isFetching}
          label={labelLoadFailed}
          queryKey={commentsQueryKey}
        />
      );
    }

    if (isEmptyPage) {
      return (
        <DataTable.EmptyState
          aria-label="create"
          buttonCreateTestId="create-comment"
          canCreate={canAdd}
          labels={{
            actions: { create: t(labelAddComment) },
            description: t(labelNoCommentDescription),
            title: t(labelNoComment)
          }}
          onCreate={() => setIsAddModalOpen(true)}
        />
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
    <PageLayout>
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title
              description={t(labelCommentsDescription)}
              descriptionPosition="inline"
              title={t(labelComments)}
            />
          </PageHeader.Main>
        </PageHeader>
      </PageLayout.Header>
      <PageLayout.Body>
        {/* Rendered even when empty: the body gives its first child a row sized
            to its content; the table taking that row would lose its height. */}
        <div>
          {/* After a failed refresh, the comments shown are those of the last
              successful load. */}
          {hasFailed && !isNil(data) && (
            <Alert
              className="mb-2"
              data-testid="comments-loading-failed"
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
      <AddCommentModal />
      <DeleteDialog />
    </PageLayout>
  );
};

export default Page;
