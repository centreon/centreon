import type {
  Filters,
  Folder,
  FolderFormValues,
  FolderPayload,
  Image,
  ListingRow,
  RefusalReason,
  SortField,
  SortOrder,
  UpdateImagePayload
} from './models';

export const filtersStorageKey = 'centreon-administration-images-filters';
export const selectedColumnsStorageKey =
  'centreon-administration-images-columns';
export const panelWidthStorageKey = 'centreon-administration-images-panel';

export const defaultFilters: Filters = { folderId: null, search: '' };

export const defaultSelectedColumnIds = [
  'preview',
  'name',
  'folder',
  'size',
  'updated_at',
  'used_by',
  'actions'
];

// The design system's detail panel: 550 pixels at first, up to 85 % of the
// window.
export const defaultPanelWidth = 550;
const maxPanelWidthRatio = 0.85;

export const clampPanelWidth = (width: number, windowWidth: number): number =>
  Math.max(
    defaultPanelWidth,
    Math.min(width, Math.floor(windowWidth * maxPanelWidthRatio))
  );

// Mirrors what the API accepts: the same extensions, the same size on every
// platform.
const allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'svg'];
const maxFileSize = 2_000_000;
export const acceptedFileTypes = allowedExtensions
  .map((extension) => `.${extension}`)
  .join(',');

export const uploadConcurrency = 3;

const getExtension = (fileName: string): string => {
  const dot = fileName.lastIndexOf('.');

  return dot > 0 ? fileName.slice(dot + 1).toLowerCase() : '';
};

// Why a file would be refused, or null when it may be sent. The type is read
// from the extension, and from what the browser says of the file when it
// says something: a renamed archive is refused before being sent.
export const getRefusalReason = (file: File): RefusalReason | null => {
  const isImageType = file.type === '' || file.type.startsWith('image/');

  if (!allowedExtensions.includes(getExtension(file.name)) || !isImageType) {
    return 'type';
  }

  if (file.size === 0) {
    return 'empty';
  }

  return file.size > maxFileSize ? 'size' : null;
};

const sizeUnits = ['byte', 'kilobyte', 'megabyte', 'gigabyte'];

// "512 byte", "12.3 kB", "1.5 MB" in the user's language. Decimal units, as
// the limit of 2,000,000 bytes reads as 2 MB.
export const formatSize = (bytes: number, locale: string): string => {
  const exponent = Math.min(
    sizeUnits.length - 1,
    bytes > 0 ? Math.floor(Math.log10(bytes) / 3) : 0
  );

  return new Intl.NumberFormat(locale, {
    maximumFractionDigits: exponent === 0 ? 0 : 1,
    style: 'unit',
    unit: sizeUnits[exponent],
    unitDisplay: 'short'
  }).format(bytes / 1000 ** exponent);
};

// Mirrors the API: a folder is a directory of the media folder, named with
// letters, digits, `_` and `-`; the folders of Centreon and its modules are
// reserved.
const folderNamePattern = /^[a-zA-Z0-9_-]+$/;
export const folderNameMaxLength = 255;
const reservedFolderNames = ['centreon-map', 'dashboards', 'ppm'];

export type FolderNameError = 'required' | 'pattern' | 'tooLong' | 'reserved';

export const getFolderNameError = (name: string): FolderNameError | null => {
  if (name === '') {
    return 'required';
  }

  if (name.length > folderNameMaxLength) {
    return 'tooLong';
  }

  if (!folderNamePattern.test(name)) {
    return 'pattern';
  }

  return reservedFolderNames.includes(name) ? 'reserved' : null;
};

// The name of an image, its extension aside, as the API takes it: the base
// of a file name on the server, with room left for the extension.
const imageNamePattern = /^[a-zA-Z0-9_-]+$/;
export const imageNameMaxLength = 250;
export const commentMaxLength = 21_845;

export type ImageNameError = 'required' | 'pattern' | 'tooLong';

export const getImageNameError = (name: string): ImageNameError | null => {
  const trimmed = name.trim();

  if (trimmed === '') {
    return 'required';
  }

  if (trimmed.length > imageNameMaxLength) {
    return 'tooLong';
  }

  return imageNamePattern.test(trimmed) ? null : 'pattern';
};

// The address to draw an image from: changed by every new version of the
// file, which an overwrite puts under the same address.
export const getDisplayUrl = ({
  updatedAt,
  url
}: Pick<Image, 'updatedAt' | 'url'>): string =>
  updatedAt ? `${url}?v=${encodeURIComponent(updatedAt)}` : url;

// Only what changed is sent: a rename keeps the folder, a move the name.
export const toUpdateImagePayload = ({
  image,
  values
}: {
  image: Pick<Image, 'comment' | 'folder' | 'name'>;
  values: { comment: string; folderId: number | null; name: string };
}): UpdateImagePayload => {
  const name = values.name.trim();
  const comment = values.comment.trim();

  return {
    ...(name !== image.name ? { name } : {}),
    ...(values.folderId !== null && values.folderId !== image.folder.id
      ? { folder_id: values.folderId }
      : {}),
    ...(comment !== (image.comment ?? '') ? { comment } : {})
  };
};

export const toFolderPayload = ({
  folder,
  values
}: {
  // The folder renamed; null for a new folder, which sends every field.
  folder: Pick<Folder, 'comment' | 'name'> | null;
  values: FolderFormValues;
}): FolderPayload => {
  const comment = values.comment.trim();

  if (folder === null) {
    return comment === ''
      ? { name: values.name }
      : { comment, name: values.name };
  }

  return {
    ...(values.name !== folder.name ? { name: values.name } : {}),
    ...(comment !== (folder.comment ?? '') ? { comment } : {})
  };
};

interface ListingRowsParameters {
  // The folders the user sees, in the order the API sorts them by name: they
  // head the groups and place the empty ones.
  folders: Array<Folder>;
  images: Array<Image>;
  // Whether the empty folders are shown among the others: when nothing but
  // the folders sorts and filters the listing.
  includeEmptyFolders: boolean;
  limit: number;
  // From 1.
  page: number;
  sortField: SortField;
  sortOrder: SortOrder;
  // The images in all, on every page.
  total: number;
}

const toFolderRow = (folder: Folder): ListingRow => ({
  folder,
  id: `folder-${folder.id}`,
  isFolderRow: true
});

// The page an empty folder shows on: where the images of the folders before
// it end. One falling on a page boundary goes with the folder after it, at
// the top of the next page; none goes past the last page.
export const getEmptyFolderPage = ({
  imagesBefore,
  limit,
  total
}: {
  imagesBefore: number;
  limit: number;
  total: number;
}): number => {
  const lastPage = Math.max(1, Math.ceil(total / limit));

  return Math.min(Math.floor(imagesBefore / limit) + 1, lastPage);
};

// The rows of the page: sorted by folder, each folder heads its images, and
// an empty folder shows where it falls in the folders' order, so that it can
// be renamed, deleted or dropped on. Sorted otherwise, the images follow one
// another.
export const toListingRows = ({
  folders,
  images,
  includeEmptyFolders,
  limit,
  page,
  sortField,
  sortOrder,
  total
}: ListingRowsParameters): Array<ListingRow> => {
  if (sortField !== 'folder') {
    return images;
  }

  // The folders in the order of the listing, the API's own: its collation
  // may not be the browser's.
  const orderedFolders = sortOrder === 'asc' ? folders : [...folders].reverse();
  const orderOf = (folderId: number): number => {
    const index = orderedFolders.findIndex(({ id }) => id === folderId);

    return index === -1 ? Number.POSITIVE_INFINITY : index;
  };

  // A folder not listed yet, as while the folders load, counts the images
  // the page shows of it.
  const getFolder = ({ folder }: Image): Folder =>
    folders.find(({ id }) => id === folder.id) ?? {
      id: folder.id,
      imageCount: images.filter((image) => image.folder.id === folder.id)
        .length,
      name: folder.name,
      usedBy: 0
    };

  // The folders with no image on this page that fall on it, by the images
  // counted before them: empty ones, or ones whose count is stale. A folder
  // with images on the page is never one, whatever its count says.
  const pageFolderIds = new Set(images.map(({ folder }) => folder.id));
  const emptyFolders = includeEmptyFolders
    ? orderedFolders.reduce<{ imagesBefore: number; onPage: Array<Folder> }>(
        ({ imagesBefore, onPage }, folder) => ({
          imagesBefore: imagesBefore + folder.imageCount,
          onPage:
            !pageFolderIds.has(folder.id) &&
            getEmptyFolderPage({ imagesBefore, limit, total }) === page
              ? [...onPage, folder]
              : onPage
        }),
        { imagesBefore: 0, onPage: [] }
      ).onPage
    : [];

  // The folders of the images in the order the API sorted them, the empty
  // ones slotted in before the first folder that comes after them.
  const imageGroups = images.reduce<
    Array<{ folder: Folder; images: Array<Image> }>
  >((acc, image) => {
    const group = acc[acc.length - 1];

    if (group && group.folder.id === image.folder.id) {
      return [
        ...acc.slice(0, -1),
        { ...group, images: [...group.images, image] }
      ];
    }

    return [...acc, { folder: getFolder(image), images: [image] }];
  }, []);

  const groups = emptyFolders.reduce((acc, folder) => {
    const index = acc.findIndex(
      (group) => orderOf(group.folder.id) > orderOf(folder.id)
    );
    const emptyGroup = { folder, images: [] };

    return index === -1
      ? [...acc, emptyGroup]
      : [...acc.slice(0, index), emptyGroup, ...acc.slice(index)];
  }, imageGroups);

  return groups.flatMap(({ folder, images: groupImages }) => [
    toFolderRow(folder),
    ...groupImages
  ]);
};

export const isFolderRow = (
  row: ListingRow
): row is Extract<ListingRow, { isFolderRow: true }> =>
  row.isFolderRow === true;

// Each request takes the lock of the image's folder: a large selection is
// sent a few requests at a time.
export const maxConcurrentRequests = 5;

// Sends a request for each id, `maxConcurrentRequests` at most at once, and
// resolves with the answers in the order of the ids. A request that throws
// reads as one without an answer.
export const sendAll = async (
  ids: Array<number>,
  send: (id: number) => Promise<unknown>
): Promise<Array<unknown>> => {
  const answers: Array<unknown> = new Array(ids.length);
  let next = 0;

  const sendNext = async (): Promise<void> => {
    while (next < ids.length) {
      const index = next;
      next += 1;
      answers[index] = await send(ids[index]).catch(() => ({
        isError: true,
        message: '',
        statusCode: 0
      }));
    }
  };

  await Promise.all(
    Array.from(
      { length: Math.min(maxConcurrentRequests, ids.length) },
      sendNext
    )
  );

  return answers;
};

// The distinct reasons of the failures, the first three of them: requests
// refused for the same reason say it once.
const maxReasons = 3;
export const toReasons = (reasons: Array<string>): string => {
  const distinct = [...new Set(reasons)];

  return `${distinct.slice(0, maxReasons).join('; ')}${
    distinct.length > maxReasons ? '; …' : ''
  }`;
};
