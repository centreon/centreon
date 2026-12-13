import ContentCopyIcon from '@mui/icons-material/ContentCopy';
import DeleteOutlineIcon from '@mui/icons-material/DeleteOutline';

import {
  IconButton,
  LoadingSkeleton,
  useCopyToClipboard,
  useLocale
} from '@centreon/ui';
import { Button } from '@centreon/ui/components';

import { useSetAtom } from 'jotai';
import { type ReactNode, useState } from 'react';
import { useTranslation } from 'react-i18next';

import { toIntlLocale } from '../../shared/dates';
import DateTime from '../../shared/Listing/DateTime';
import { emptyCellValue } from '../../shared/Listing/emptyCellValue';
import LoadFailure from '../../shared/Listing/LoadFailure';
import { deleteImagesDialogAtom } from '../atoms';
import Checkerboard from '../Checkerboard';
import { imageQueryKey, useImage } from '../hooks/useImage';
import { usePermissions } from '../hooks/usePermissions';
import type { ImageDetails as ImageDetailsModel } from '../models';
import {
  labelComment,
  labelCopyFailed,
  labelCopyUrl,
  labelDelete,
  labelDetailsLoadFailed,
  labelDimensions,
  labelDimensionsValue,
  labelFile,
  labelFolder,
  labelModified,
  labelNotUsed,
  labelPreviewOf,
  labelSize,
  labelUrl,
  labelUrlCopied,
  labelUsage,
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
import { formatSize, getFileName } from '../utils';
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

// How many objects show the image: as the API counts them in all, or the sum
// of its counts by kind.
export const getUsedBy = ({ usages, usedBy }: ImageDetailsModel): number =>
  usedBy ?? usages.reduce((total, { count }) => total + count, 0);

const Fact = ({
  children,
  label
}: {
  children: ReactNode;
  label: string;
}): JSX.Element => (
  <div className="grid grid-cols-[8rem_1fr] items-baseline gap-3">
    <dt className="text-sm text-text-secondary">{label}</dt>
    <dd className="m-0 min-w-0 break-words text-text-primary">{children}</dd>
  </div>
);

interface Props {
  imageId: number;
}

// One image: large, over squares that show its transparency, with what is
// known of it and what shows it; edited and deleted by the users who may.
const ImageDetails = ({ imageId }: Props): JSX.Element => {
  const { t } = useTranslation();
  const locale = toIntlLocale(useLocale());
  const { canWrite } = usePermissions();
  const openDeleteDialog = useSetAtom(deleteImagesDialogAtom);
  const { image, isFetching, isLoading } = useImage(imageId);
  const { copy } = useCopyToClipboard({
    errorMessage: t(labelCopyFailed),
    successMessage: t(labelUrlCopied)
  });

  // Read from the picture once drawn: the API does not store them.
  const [dimensions, setDimensions] = useState<{
    height: number;
    width: number;
  } | null>(null);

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

  const fileName = getFileName(image);
  // The URL users paste elsewhere: absolute.
  const absoluteUrl = new URL(image.url, window.location.origin).href;
  const usedBy = getUsedBy(image);

  return (
    <div className="flex flex-col gap-6 p-5">
      <Checkerboard className="h-60 w-full">
        <img
          alt={t(labelPreviewOf, {
            interpolation: { escapeValue: false },
            name: fileName
          })}
          className="max-h-full max-w-full object-contain"
          onLoad={(event) =>
            setDimensions({
              height: event.currentTarget.naturalHeight,
              width: event.currentTarget.naturalWidth
            })
          }
          src={image.url}
        />
      </Checkerboard>
      <dl className="m-0 flex flex-col gap-2">
        <Fact label={t(labelFile)}>{fileName}</Fact>
        <Fact label={t(labelFolder)}>{image.folder.name}</Fact>
        <Fact label={t(labelSize)}>
          {image.size === null || image.size === undefined
            ? emptyCellValue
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
                    {usageLabels[kind] ? t(usageLabels[kind]) : kind}: {count}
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
                  images: [{ ...image, usedBy }],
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
