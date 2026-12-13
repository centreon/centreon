import { Alert } from '@mui/material';

import { LoadingSkeleton } from '@centreon/ui';
import { DataTable, PageHeader, PageLayout } from '@centreon/ui/components';

import { useAtomValue, useSetAtom } from 'jotai';
import { equals, isNil } from 'ramda';
import { useTranslation } from 'react-i18next';

import LoadFailure from '../shared/Listing/LoadFailure';
import { filtersAtom, panelAtom } from './atoms';
import DeleteFolderDialog from './Dialogs/DeleteFolderDialog';
import DeleteImagesDialog from './Dialogs/DeleteImagesDialog';
import FolderFormModal from './Dialogs/FolderFormModal';
import MoveImagesDialog from './Dialogs/MoveImagesDialog';
import SynchronizeDialog from './Dialogs/SynchronizeDialog';
import { foldersQueryKey, useFolders } from './hooks/useFolders';
import { imagesQueryKey, useImages } from './hooks/useImages';
import { usePermissions } from './hooks/usePermissions';
import Listing from './Listing/Listing';
import ImagesPanel from './Panel/ImagesPanel';
import {
  labelImages,
  labelImagesDescription,
  labelLoadFailed,
  labelLoadingFailed,
  labelNoImage,
  labelNoImageDescription,
  labelUpload
} from './translatedLabels';
import { defaultFilters } from './utils';

const Page = (): JSX.Element => {
  const { t } = useTranslation();
  const { canWrite } = usePermissions();
  const filters = useAtomValue(filtersAtom);
  const setPanel = useSetAtom(panelAtom);

  const { data, hasFailed, isFetching, isLoading } = useImages();
  const { folders } = useFolders();

  // The empty state only for an unfiltered, successful empty answer without
  // any folder: a filter matching nothing keeps the listing so that it can be
  // changed, and an empty folder is still listed to be kept.
  const isEmptyPage =
    !hasFailed &&
    !isNil(data) &&
    data.meta.total === 0 &&
    folders.length === 0 &&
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
          queryKeys={[imagesQueryKey, foldersQueryKey]}
        />
      );
    }

    if (isEmptyPage) {
      return (
        <DataTable.EmptyState
          aria-label="create"
          canCreate={canWrite}
          labels={{
            actions: { create: t(labelUpload) },
            description: t(labelNoImageDescription),
            title: t(labelNoImage)
          }}
          onCreate={() => setPanel({ mode: 'upload' })}
        />
      );
    }

    return (
      <Listing
        folders={folders}
        images={data?.result ?? []}
        isLoading={isLoading}
        total={data?.meta.total ?? 0}
      />
    );
  };

  return (
    // A positioning context for the panel, which opens over the listing.
    <PageLayout className="relative">
      <PageLayout.Header>
        <PageHeader>
          <PageHeader.Main>
            <PageHeader.Title
              description={t(labelImagesDescription)}
              descriptionPosition="inline"
              title={t(labelImages)}
            />
          </PageHeader.Main>
        </PageHeader>
      </PageLayout.Header>
      <PageLayout.Body>
        {/* Rendered even when empty: the body gives its first child a row sized
            to its content; the table taking that row would lose its height. */}
        <div>
          {/* After a failed refresh, the images shown are those of the last
              successful load. */}
          {hasFailed && !isNil(data) && (
            <Alert className="mb-2" severity="warning">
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
      <ImagesPanel />
      <DeleteImagesDialog />
      <MoveImagesDialog />
      <FolderFormModal />
      <DeleteFolderDialog />
      <SynchronizeDialog />
    </PageLayout>
  );
};

export default Page;
