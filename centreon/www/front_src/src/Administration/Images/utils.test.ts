import type { Folder, Image } from './models';
import {
  clampPanelWidth,
  formatSize,
  getDisplayUrl,
  getFolderNameError,
  getImageNameError,
  getRefusalReason,
  toFolderPayload,
  toListingRows,
  toUpdateImagePayload
} from './utils';

const file = (name: string, size = 1000, type = ''): File => {
  const value = new File(['x'], name, { type });
  Object.defineProperty(value, 'size', { value: size });

  return value;
};

describe('getRefusalReason', () => {
  it.each([
    ['logo.png', 'image/png'],
    ['LOGO.PNG', 'image/png'],
    ['photo.jpg', 'image/jpeg'],
    ['photo.jpeg', 'image/jpeg'],
    ['anim.gif', 'image/gif'],
    ['icon.svg', 'image/svg+xml'],
    ['icon.svg', '']
  ])('accepts %s (%s)', (name, type) => {
    expect(getRefusalReason(file(name, 1000, type))).toBeNull();
  });

  it.each([
    ['archive.zip', 'application/zip'],
    ['script.php', ''],
    ['image.webp', 'image/webp'],
    ['no-extension', ''],
    ['.png', 'image/png'],
    ['renamed.png', 'application/zip']
  ])('refuses the type of %s (%s)', (name, type) => {
    expect(getRefusalReason(file(name, 1000, type))).toBe('type');
  });

  it('refuses a file over 2,000,000 bytes, not one of exactly that size', () => {
    expect(getRefusalReason(file('big.png', 2_000_001))).toBe('size');
    expect(getRefusalReason(file('max.png', 2_000_000))).toBeNull();
  });

  it('refuses an empty file', () => {
    expect(getRefusalReason(file('empty.png', 0))).toBe('empty');
  });
});

describe('formatSize', () => {
  // Spaces vary with the ICU version: plain, or non-breaking.
  const format = (bytes: number, locale = 'en'): string =>
    formatSize(bytes, locale).replace(/\s/gu, ' ');

  it.each([
    [0, '0 byte'],
    [512, '512 byte'],
    [1000, '1 kB'],
    [12_345, '12.3 kB'],
    [2_000_000, '2 MB'],
    [1_500_000_000, '1.5 GB']
  ])('reads %i bytes as "%s"', (bytes, expected) => {
    expect(format(bytes)).toBe(expected);
  });

  it('speaks the language of the user', () => {
    expect(format(12_345, 'fr')).toBe('12,3 ko');
  });
});

describe('getFolderNameError', () => {
  it.each([
    ['logos', null],
    ['My_Folder-2', null],
    ['', 'required'],
    ['my folder', 'pattern'],
    ['../etc', 'pattern'],
    ['dossier-é', 'pattern'],
    ['dashboards', 'reserved'],
    ['centreon-map', 'reserved'],
    ['ppm', 'reserved'],
    ['a'.repeat(256), 'tooLong']
  ])('reads "%s" as %s', (name, expected) => {
    expect(getFolderNameError(name)).toBe(expected);
  });
});

describe('getImageNameError', () => {
  it.each([
    ['logo', null],
    ['Logo_dark-2', null],
    ['  ', 'required'],
    ['logo de la société', 'pattern'],
    ['../logo', 'pattern'],
    ['.hidden', 'pattern'],
    ['logo.php', 'pattern'],
    ['a'.repeat(251), 'tooLong']
  ])('reads "%s" as %s', (name, expected) => {
    expect(getImageNameError(name)).toBe(expected);
  });
});

describe('toUpdateImagePayload', () => {
  const image = {
    comment: 'Main logo',
    folder: { id: 1, name: 'logos' },
    name: 'logo'
  };

  it('sends only what changed', () => {
    expect(
      toUpdateImagePayload({
        image,
        values: { comment: 'Main logo', folderId: 1, name: 'brand ' }
      })
    ).toEqual({ name: 'brand' });
    expect(
      toUpdateImagePayload({
        image,
        values: { comment: ' Main logo ', folderId: 2, name: 'logo' }
      })
    ).toEqual({ folder_id: 2 });
  });

  it('sends an emptied comment, and nothing when nothing changed', () => {
    expect(
      toUpdateImagePayload({
        image,
        values: { comment: '', folderId: 1, name: 'logo' }
      })
    ).toEqual({ comment: '' });
    expect(
      toUpdateImagePayload({
        image,
        values: { comment: 'Main logo', folderId: 1, name: 'logo' }
      })
    ).toEqual({});
  });
});

describe('toFolderPayload', () => {
  it('sends the name of a new folder, and its comment when there is one', () => {
    expect(
      toFolderPayload({ folder: null, values: { comment: ' ', name: 'logos' } })
    ).toEqual({ name: 'logos' });
    expect(
      toFolderPayload({
        folder: null,
        values: { comment: 'Brand', name: 'logos' }
      })
    ).toEqual({ comment: 'Brand', name: 'logos' });
  });

  it('sends only what changed of a folder', () => {
    expect(
      toFolderPayload({
        folder: { comment: 'Brand', name: 'logos' },
        values: { comment: 'Brand', name: 'brand' }
      })
    ).toEqual({ name: 'brand' });
  });
});

describe('clampPanelWidth', () => {
  it('keeps the width between 550 pixels and 85 % of the window', () => {
    expect(clampPanelWidth(700, 1600)).toBe(700);
    expect(clampPanelWidth(300, 1600)).toBe(550);
    expect(clampPanelWidth(1500, 1600)).toBe(1360);
  });
});

describe('toListingRows', () => {
  const folder = (id: number, name: string, imageCount: number): Folder => ({
    id,
    imageCount,
    name,
    usedBy: 0
  });
  const image = (id: number, folderId: number, folderName: string): Image => ({
    folder: { id: folderId, name: folderName },
    id,
    name: `image-${id}`,
    path: `image-${id}.png`,
    url: `/img/${id}.png`,
    usedBy: 0
  });

  const folders = [
    folder(1, 'alpha', 0),
    folder(2, 'beta', 2),
    folder(3, 'delta', 0),
    folder(4, 'gamma', 1),
    folder(5, 'zeta', 0)
  ];
  const images = [
    image(10, 2, 'beta'),
    image(11, 2, 'beta'),
    image(12, 4, 'gamma')
  ];

  const ids = (
    rows: ReturnType<typeof toListingRows>
  ): Array<string | number> => rows.map(({ id }) => id);

  const parameters = {
    folders,
    images,
    includeEmptyFolders: true,
    isFirstPage: true,
    isLastPage: true,
    sortField: 'folder' as const,
    sortOrder: 'asc' as const
  };

  it('heads the images of each folder with the folder, empty folders where their name sorts', () => {
    expect(ids(toListingRows(parameters))).toEqual([
      'folder-1',
      'folder-2',
      10,
      11,
      'folder-3',
      'folder-4',
      12,
      'folder-5'
    ]);
  });

  it('places the empty folders before the page only on the first page, after it only on the last', () => {
    expect(
      ids(
        toListingRows({ ...parameters, isFirstPage: false, isLastPage: false })
      )
    ).toEqual(['folder-2', 10, 11, 'folder-3', 'folder-4', 12]);
  });

  it('leaves the empty folders out when asked', () => {
    expect(
      ids(toListingRows({ ...parameters, includeEmptyFolders: false }))
    ).toEqual(['folder-2', 10, 11, 'folder-4', 12]);
  });

  it('follows a descending sort', () => {
    expect(
      ids(
        toListingRows({
          ...parameters,
          images: [image(12, 4, 'gamma'), image(10, 2, 'beta')],
          sortOrder: 'desc'
        })
      )
    ).toEqual([
      'folder-5',
      'folder-4',
      12,
      'folder-3',
      'folder-2',
      10,
      'folder-1'
    ]);
  });

  it('lists the empty folders alone on a page without images', () => {
    expect(ids(toListingRows({ ...parameters, images: [] }))).toEqual([
      'folder-1',
      'folder-3',
      'folder-5'
    ]);
  });

  it('does not group the images sorted by anything but the folder', () => {
    expect(ids(toListingRows({ ...parameters, sortField: 'name' }))).toEqual([
      10, 11, 12
    ]);
  });
});

describe('getDisplayUrl', () => {
  it('changes with each version of the file', () => {
    expect(
      getDisplayUrl({
        updatedAt: '2026-12-10T09:30:00+00:00',
        url: '/centreon/img/media/logos/logo.png'
      })
    ).toBe(
      '/centreon/img/media/logos/logo.png?v=2026-12-10T09%3A30%3A00%2B00%3A00'
    );
  });

  it('is the address itself when the file has no date', () => {
    expect(getDisplayUrl({ url: '/centreon/img/media/a.png' })).toBe(
      '/centreon/img/media/a.png'
    );
  });
});
