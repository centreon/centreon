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

// How many files are sent at once.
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
// letters, digits, `_` and `-`; the folders of the modules are reserved.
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

const compareNames = (a: string, b: string): number =>
  a.localeCompare(b, undefined, { sensitivity: 'base' });

interface ListingRowsParameters {
  // The folders the user sees, to head the groups and to place the empty ones.
  folders: Array<Folder>;
  images: Array<Image>;
  // Whether the empty folders are shown among the others: when nothing but
  // the folders sorts and filters the listing.
  includeEmptyFolders: boolean;
  isFirstPage: boolean;
  isLastPage: boolean;
  sortField: SortField;
  sortOrder: SortOrder;
}

const toFolderRow = (folder: Folder): ListingRow => ({
  folder,
  id: `folder-${folder.id}`,
  isFolderRow: true
});

// The rows of the page: sorted by folder, each folder heads its images, and
// an empty folder shows where its name sorts, so that it can be renamed,
// deleted or dropped on. Sorted otherwise, the images follow one another.
export const toListingRows = ({
  folders,
  images,
  includeEmptyFolders,
  isFirstPage,
  isLastPage,
  sortField,
  sortOrder
}: ListingRowsParameters): Array<ListingRow> => {
  if (sortField !== 'folder') {
    return images;
  }

  const direction = sortOrder === 'asc' ? 1 : -1;
  const compare = (a: string, b: string): number =>
    direction * compareNames(a, b);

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

  const pageFolderNames = images.map(({ folder }) => folder.name);
  const first = pageFolderNames[0];
  const last = pageFolderNames[pageFolderNames.length - 1];

  // An empty folder belongs to this page when its name sorts within the
  // folders of the page, or before them on the first page, or after them on
  // the last one.
  const isOnPage = ({ name }: Folder): boolean => {
    if (first === undefined) {
      return isFirstPage;
    }

    return (
      (isFirstPage || compare(name, first) >= 0) &&
      (isLastPage || compare(name, last) <= 0)
    );
  };

  const emptyFolders = includeEmptyFolders
    ? folders.filter(
        (folder) =>
          folder.imageCount === 0 &&
          !pageFolderNames.includes(folder.name) &&
          isOnPage(folder)
      )
    : [];

  // The folders of the images in the order the API sorted them, the empty
  // ones slotted in where their name sorts.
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
      (group) => compare(group.folder.name, folder.name) > 0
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
