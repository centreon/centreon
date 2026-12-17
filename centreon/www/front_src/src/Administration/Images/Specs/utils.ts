import { createEvent, fireEvent, screen, within } from '@testing-library/react';

import { imageDragType } from '../hooks/useImageDrag';

// What the API answers, in the shape it answers it: snake_case keys, unset
// values left out.
const toCollection = (
  member: Array<object>,
  totalItems = member.length,
  type = 'Image'
) => ({
  '@context': `/centreon/api/contexts/${type}`,
  '@id': '/centreon/api/administration/images',
  '@type': 'Collection',
  member,
  totalItems
});

export const xssName = '<img src=x onerror=alert(1)>';

// As the API nests them in JSON-LD: every nested object carries its type.
const imageFolder = (id: number, name: string) => ({
  '@type': 'MediaImageFolderOutput',
  id,
  name
});

const folder = (fields: { id: number } & Record<string, unknown>) => ({
  '@id': `/centreon/api/administration/images/folders/${fields.id}`,
  '@type': 'MediaFolder',
  ...fields
});

// Every kind of object the API counts, at zero but for those given.
const usages = (counts: Record<string, number>) => ({
  '@type': 'MediaUsagesOutput',
  dashboard_thumbnail: 0,
  host_category_icon: 0,
  host_group_icon: 0,
  host_icon: 0,
  host_severity_icon: 0,
  host_status_map_image: 0,
  host_vrml_image: 0,
  service_category_icon: 0,
  service_icon: 0,
  service_severity_icon: 0,
  ...counts
});

export const logo = {
  '@id': '/centreon/api/administration/images/10',
  '@type': 'Media',
  comment: 'Main logo',
  folder: imageFolder(1, 'logos'),
  id: 10,
  name: 'logo',
  path: 'logo.png',
  size: 12_345,
  updated_at: '2026-12-10T09:30:00+00:00',
  url: '/centreon/img/media/logos/logo.png',
  used_by: 3
};

export const darkLogo = {
  '@id': '/centreon/api/administration/images/11',
  '@type': 'Media',
  folder: imageFolder(1, 'logos'),
  id: 11,
  name: 'logo-dark',
  path: 'logo-dark.svg',
  size: 2_000_000,
  updated_at: '2026-12-12T08:00:00+00:00',
  url: '/centreon/img/media/logos/logo-dark.svg',
  used_by: 0
};

export const server = {
  '@id': '/centreon/api/administration/images/12',
  '@type': 'Media',
  comment: xssName,
  folder: imageFolder(2, 'icons'),
  id: 12,
  name: 'server',
  path: 'server.gif',
  size: 512,
  updated_at: '2026-12-11T14:00:00+00:00',
  url: '/centreon/img/media/icons/server.gif',
  used_by: 1
};

// Sorted as asked by default: by folder, then by name.
export const imagesResponse = toCollection([server, logo, darkLogo], 3);
export const manyImagesResponse = toCollection([server, logo, darkLogo], 75);
export const emptyImagesResponse = toCollection([]);

// The second page of the 75 images: another image of the icons.
export const secondPageResponse = toCollection(
  [
    {
      ...server,
      '@id': '/centreon/api/administration/images/13',
      id: 13,
      name: 'router',
      path: 'router.gif'
    }
  ],
  75
);

// In the order the API sorts them: by name.
export const foldersResponse = toCollection(
  [
    folder({ id: 3, image_count: 0, name: 'empty', used_by: 0 }),
    folder({ id: 2, image_count: 1, name: 'icons', used_by: 1 }),
    folder({
      comment: 'Brand logos',
      id: 1,
      image_count: 2,
      name: 'logos',
      used_by: 3
    })
  ],
  3,
  'Folder'
);
export const emptyFoldersResponse = toCollection([], 0, 'Folder');

// The folders of the 75 images: their counts add up to the total.
export const manyImagesFoldersResponse = toCollection(
  foldersResponse.member.map((member) =>
    (member as { name: string }).name === 'icons'
      ? { ...member, image_count: 73 }
      : member
  ),
  3,
  'Folder'
);

export const newFolderResponse = toCollection(
  [folder({ id: 7, image_count: 1, name: 'new_folder', used_by: 0 })],
  1,
  'Folder'
);

// 102 folders, on two pages of 100: the three above, then numbered ones.
const numberedFolders = Array.from({ length: 99 }, (_, index) => {
  const number = String(index + 1).padStart(3, '0');

  return folder({
    id: 100 + index,
    image_count: 0,
    name: `z_folder_${number}`,
    used_by: 0
  });
});
export const manyFoldersPages = [
  toCollection(
    [...foldersResponse.member, ...numberedFolders.slice(0, 97)],
    102,
    'Folder'
  ),
  toCollection(numberedFolders.slice(97), 102, 'Folder')
];

// One page of 100 folders out of 1,500: more than the front reads.
export const tooManyFoldersPage = (page: number) =>
  toCollection(
    Array.from({ length: 100 }, (_, index) =>
      folder({
        id: 1000 + page * 100 + index,
        image_count: 0,
        name: `folder_${page}_${index}`,
        used_by: 0
      })
    ),
    1500,
    'Folder'
  );

// Shown nowhere.
export const darkLogoDetails = {
  '@context': '/centreon/api/contexts/Media',
  ...darkLogo,
  usages: usages({})
};

export const logoDetails = {
  '@context': '/centreon/api/contexts/Media',
  ...logo,
  usages: usages({ host_group_icon: 1, host_icon: 2 })
};

// An image stored under a path, as old versions allowed: it can only be
// commented or deleted.
const pathNamed = {
  '@id': '/centreon/api/administration/images/14',
  '@type': 'Media',
  folder: imageFolder(1, 'logos'),
  id: 14,
  name: 'old/logo',
  path: 'old/logo.png',
  size: 300,
  updated_at: '2026-12-01T10:00:00+00:00',
  url: '/centreon/img/media/logos/old/logo.png',
  used_by: 0
};
export const withPathNamedImageResponse = toCollection(
  [server, logo, darkLogo, pathNamed],
  4
);

// An image whose file is gone from the server: the API reads no size.
const missingFile = {
  '@id': '/centreon/api/administration/images/15',
  '@type': 'Media',
  folder: imageFolder(1, 'logos'),
  id: 15,
  name: 'gone',
  path: 'gone.png',
  url: '/centreon/img/media/logos/gone.png',
  used_by: 0
};
export const withMissingFileResponse = toCollection(
  [server, logo, darkLogo, missingFile],
  4
);
export const pathNamedDetails = {
  '@context': '/centreon/api/contexts/Media',
  ...pathNamed,
  usages: usages({})
};

// An image named before the rule on names: dots and parentheses.
export const legacyServerDetails = {
  '@context': '/centreon/api/contexts/Media',
  ...server,
  name: 'server (v1.2)',
  path: 'server (v1.2).gif',
  usages: usages({ service_icon: 1 })
};

const skippedFile = (folder: string, file: string, reason: string) => ({
  '@type': 'MediaSkippedFileOutput',
  file,
  folder,
  reason
});

// Seven files skipped, the API listing six of them.
export const synchronizationResponse = {
  '@context': '/centreon/api/contexts/Media',
  '@id': '/centreon/api/administration/images/synchronization',
  '@type': 'Media',
  files_skipped: 7,
  folders_added: 2,
  images_added: 5,
  images_removed: 3,
  skipped: [
    skippedFile('bad name', 'logo.png', 'unsupported_folder_name'),
    skippedFile('logos', 'notes.txt', 'unsupported_file_name'),
    skippedFile('logos', 'shell.png', 'invalid_content'),
    skippedFile('logos', 'shell2.png', 'invalid_content'),
    skippedFile('logos', 'shell3.png', 'invalid_content'),
    skippedFile('logos', 'shell4.png', 'invalid_content')
  ],
  skipped_by_reason: {
    invalid_content: 5,
    too_large: 0,
    unreadable: 0,
    unsupported_file_name: 1,
    unsupported_folder_name: 1,
    unwritable: 0
  }
};

export const synchronizationNothingSkippedResponse = {
  ...synchronizationResponse,
  files_skipped: 0,
  skipped: [],
  skipped_by_reason: {
    invalid_content: 0,
    too_large: 0,
    unreadable: 0,
    unsupported_file_name: 0,
    unsupported_folder_name: 0,
    unwritable: 0
  }
};

// A picture 48 by 24 pixels, so its size can be read once drawn.
export const darkLogoSvg =
  '<svg xmlns="http://www.w3.org/2000/svg" width="48" height="24"><rect width="48" height="24" fill="red"/></svg>';

// The fields of a multipart body, as the API reads them: the file by its name.
export const readMultipart = (body: unknown): Record<string, string> => {
  const text = String(body);
  const fields: Record<string, string> = {};
  const pattern =
    /name="([^"]+)"(?:; filename="([^"]*)")?\r\n(?:Content-Type: [^\r\n]+\r\n)?\r\n([\s\S]*?)\r\n--/g;

  for (const [, name, fileName, value] of text.matchAll(pattern)) {
    fields[name] = fileName ?? value;
  }

  return fields;
};

// The row of the listing showing a text: the panel may show it too.
export const row = (text: string): HTMLElement =>
  screen
    .getAllByText(text)
    .map((element) => element.closest('[role="row"]'))
    .find((element) => element !== null) as HTMLElement;

export const folderRow = (name: string): HTMLElement =>
  screen.getByRole('rowheader', { name: new RegExp(`^${name}`) });

// What the browser carries during the drag of an image: the page reads its
// types, and sets its data and effects.
const imageDataTransfer = {
  dropEffect: 'none',
  effectAllowed: 'all',
  setData: (): void => undefined,
  types: [imageDragType]
};

type DragEventName =
  | 'dragStart'
  | 'dragOver'
  | 'dragLeave'
  | 'drop'
  | 'dragEnd';

// A drag event as the browser fires it. The data transfer is set on the
// event: a synthetic event's own would hold nothing the page set.
export const fireDrag = (name: DragEventName, element: Element): void => {
  const event = createEvent[name](element);
  Object.defineProperty(event, 'dataTransfer', { value: imageDataTransfer });
  fireEvent(element, event);
};

// The drag of an image onto a folder.
export const dragImageOnto = (image: string, folder: string): void => {
  const source = within(row(image)).getByText(image);
  const target = screen.getByText(folder);

  fireDrag('dragStart', source);
  fireDrag('dragOver', target);
  fireDrag('drop', target);
  fireDrag('dragEnd', source);
};
