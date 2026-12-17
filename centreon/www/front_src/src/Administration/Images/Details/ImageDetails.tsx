import ContentCopyIcon from '@mui/icons-material/ContentCopy';
import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';
import { Alert } from '@mui/material';

import {
  IconButton,
  LoadingSkeleton,
  useCopyToClipboard,
  useLocale
} from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import { useSetAtom } from 'jotai';
import { type ReactElement, type ReactNode, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { deleteImagesDialogAtom } from '../atoms';
import Checkerboard from '../Checkerboard';
import { toIntlLocale } from '../dates';
import { imageQueryKey, useImage } from '../hooks/useImage';
import { usePermissions } from '../hooks/usePermissions';
import DateTime from '../Listing/DateTime';
import { emptyCellValue } from '../Listing/emptyCellValue';
import LoadFailure from '../Listing/LoadFailure';
import Picture from '../Picture';
import {
  labelComment,
  labelCopyFailed,
  labelCopyUrl,
  labelDelete,
  labelDetailsLoadFailed,
  labelDetailsReloadFailed,
  labelDimensions,
  labelDimensionsValue,
  labelFile,
  labelFileMissing,
  labelFolder,
  labelImageNotFound,
  labelModified,
  labelNotUsed,
  labelPreviewOf,
  labelSize,
  labelUrl,
  labelUrlCopied,
  labelUsage,
  labelUsageCount,
  labelUsageDashboardThumbnail,
  labelUsageHostCategoryIcon,
  labelUsageHostGroupIcon,
  labelUsageHostIcon,
  labelUsageHostSeverityIcon,
  labelUsageHostStatusMapImage,
  labelUsageHostVrmlImage,
  labelUsageServiceCategoryIcon,
  labelUsageServiceIcon,
  labelUsageServiceSeverityIcon
} from '../translatedLabels';
import { formatSize, getDisplayUrl } from '../utils';
import EditImageForm from './EditImageForm';

// The kinds of objects the API counts; another kind shows as named.
const usageLabels: Record<string, string> = {
  dashboard_thumbnail: labelUsageDashboardThumbnail,
  host_category_icon: labelUsageHostCategoryIcon,
  host_group_icon: labelUsageHostGroupIcon,
  host_icon: labelUsageHostIcon,
  host_severity_icon: labelUsageHostSeverityIcon,
  host_status_map_image: labelUsageHostStatusMapImage,
  host_vrml_image: labelUsageHostVrmlImage,
  service_category_icon: labelUsageServiceCategoryIcon,
  service_icon: labelUsageServiceIcon,
  service_severity_icon: labelUsageServiceSeverityIcon
};

const Fact = ({
  children,
  label
}: {
  children: ReactNode;
  label: string;
}): ReactElement => (
  <div className="grid grid-cols-[--spacing(32)_1fr] items-baseline gap-3">
    <dt className="text-sm text-text-secondary">{label}</dt>
    <dd className="m-0 min-w-0 break-words text-text-primary">{children}</dd>
  </div>
);

interface Props {
  imageId: number;
}

const ImageDetails = ({ imageId }: Props): ReactElement => {
  const { t } = useTranslation();
  const locale = toIntlLocale(useLocale());
  const { canWrite } = usePermissions();
  const openDeleteDialog = useSetAtom(deleteImagesDialogAtom);
  const { hasFailed, image, isFetching, isLoading, isNotFound } =
    useImage(imageId);
  const { copy } = useCopyToClipboard({
    errorMessage: t(labelCopyFailed),
    successMessage: t(labelUrlCopied)
  });

  // Read from the picture once drawn: the API does not store them.
  const [dimensions, setDimensions] = useState<{
    height: number;
    width: number;
  } | null>(null);

  // Gone since read, as deleted by another user: nothing left to edit.
  if (isNotFound) {
    return (
      <div className="p-5">
        <Alert severity="warning">{t(labelImageNotFound)}</Alert>
      </div>
    );
  }

  if (!image && isLoading) {
    return (
      <div className="p-5">
        <LoadingSkeleton height={240} variant="rectangular" width="100%" />
      </div>
    );
  }

  if (!image) {
    return (
      <LoadFailure
        isFetching={isFetching}
        label={labelDetailsLoadFailed}
        queryKeys={[imageQueryKey]}
      />
    );
  }

  const fileName = image.path;
  // The URL users paste elsewhere: absolute.
  const absoluteUrl = new URL(image.url, window.location.origin).href;
  const { usedBy } = image;

  return (
    <div className="flex flex-col gap-6 p-5">
      {hasFailed && (
        <Alert severity="warning">{t(labelDetailsReloadFailed)}</Alert>
      )}
      <Checkerboard className="h-60 w-full">
        <Picture
          alt={t(labelPreviewOf, {
            interpolation: { escapeValue: false },
            name: fileName
          })}
          className="max-h-full max-w-full object-contain"
          iconSize="large"
          onLoad={(event) =>
            setDimensions({
              height: event.currentTarget.naturalHeight,
              width: event.currentTarget.naturalWidth
            })
          }
          src={getDisplayUrl(image)}
        />
      </Checkerboard>
      <dl className="m-0 flex flex-col gap-2">
        <Fact label={t(labelFile)}>{fileName}</Fact>
        <Fact label={t(labelFolder)}>{image.folder.name}</Fact>
        <Fact label={t(labelSize)}>
          {image.size === null || image.size === undefined
            ? t(labelFileMissing)
            : formatSize(image.size, locale)}
        </Fact>
        <Fact label={t(labelDimensions)}>
          {dimensions ? t(labelDimensionsValue, dimensions) : emptyCellValue}
        </Fact>
        <Fact label={t(labelModified)}>
          <DateTime date={image.updatedAt} />
        </Fact>
        <Fact label={t(labelUrl)}>
          <span className="flex items-center gap-1">
            <code className="min-w-0 truncate text-sm" title={absoluteUrl}>
              {absoluteUrl}
            </code>
            <IconButton
              ariaLabel={t(labelCopyUrl)}
              onClick={() => copy(absoluteUrl)}
              size="small"
              title={t(labelCopyUrl)}
            >
              <ContentCopyIcon fontSize="small" />
            </IconButton>
          </span>
        </Fact>
        <Fact label={t(labelUsage)}>
          {usedBy === 0 || image.usages.length === 0 ? (
            t(labelNotUsed)
          ) : (
            <ul aria-label={t(labelUsage)} className="m-0 list-none p-0">
              {image.usages
                .filter(({ count }) => count > 0)
                .map(({ count, kind }) => (
                  <li key={kind}>
                    {t(labelUsageCount, {
                      count,
                      interpolation: { escapeValue: false },
                      kind: usageLabels[kind] ? t(usageLabels[kind]) : kind
                    })}
                  </li>
                ))}
            </ul>
          )}
        </Fact>
        {!canWrite && (
          <Fact label={t(labelComment)}>{image.comment || emptyCellValue}</Fact>
        )}
      </dl>
      {canWrite && (
        <>
          <EditImageForm image={image} />
          <div className="flex justify-start border-t border-divider pt-4">
            <Button
              icon={<DeleteOutlineIcon />}
              iconVariant="start"
              isDanger
              onClick={() =>
                openDeleteDialog({
                  images: [image],
                  isOpen: true
                })
              }
              size="small"
              variant="secondary"
            >
              {t(labelDelete)}
            </Button>
          </div>
        </>
      )}
    </div>
  );
};

export default ImageDetails;
