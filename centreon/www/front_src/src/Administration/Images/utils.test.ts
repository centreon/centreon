import type { Folder, Image } from './models';
import {
  clampPanelWidth,
  formatSize,
  getDisplayUrl,
  getEmptyFolderPage,
  getFolderNameError,
  getImageNameError,
  getRefusalReason,
  maxConcurrentRequests,
  sendAll,
  toFolderPayload,
  toListingRows,
  toReasons,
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

describe('getEmptyFolderPage', () => {
  it.each([
    [0, 1],
    [29, 1],
    // On a boundary: with the folder after it, at the top of the next page.
    [30, 2],
    [59, 2],
    // Never past the last page.
    [90, 3]
  ])(
    'places an empty folder after %i images on page %i',
    (imagesBefore, page) => {
      expect(getEmptyFolderPage({ imagesBefore, limit: 30, total: 90 })).toBe(
        page
      );
    }
  );

  it('places it on the first page when there is no image', () => {
    expect(getEmptyFolderPage({ imagesBefore: 0, limit: 30, total: 0 })).toBe(
      1
    );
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
  const imagesOf = (
    count: number,
    { id, name }: Folder,
    firstId: number
  ): Array<Image> =>
    Array.from({ length: count }, (_, index) =>
      image(firstId + index, id, name)
    );

  // In the order the API sorts them, `_` and `-` included, which a browser
  // collation may sort otherwise: A (30 images), B (empty), C (5 images),
  // D (empty).
  const a = folder(1, 'logos_A', 30);
  const b = folder(2, 'logos-B', 0);
  const c = folder(3, 'logosC', 5);
  const d = folder(4, 'zz', 0);
  const folders = [a, b, c, d];

  const ids = (
    rows: ReturnType<typeof toListingRows>
  ): Array<string | number> => rows.map(({ id }) => id);

  const parameters = {
    folders,
    includeEmptyFolders: true,
    limit: 30,
    sortField: 'folder' as const,
    sortOrder: 'asc' as const,
    total: 35
  };

  it('ends the first page with the images of a folder filling it', () => {
    expect(
      ids(
        toListingRows({ ...parameters, images: imagesOf(30, a, 100), page: 1 })
      )
    ).toEqual(['folder-1', ...imagesOf(30, a, 100).map(({ id }) => id)]);
  });

  it('places an empty folder on a page boundary at the top of the next page, before the folder after it', () => {
    expect(
      ids(
        toListingRows({ ...parameters, images: imagesOf(5, c, 200), page: 2 })
      )
    ).toEqual([
      'folder-2',
      'folder-3',
      ...imagesOf(5, c, 200).map(({ id }) => id),
      'folder-4'
    ]);
  });

  it('follows the order of the API, not the browser', () => {
    const rows = ids(
      toListingRows({
        ...parameters,
        folders: [folder(1, 'logos_A', 1), b],
        images: [image(1, 1, 'logos_A')],
        page: 1,
        total: 1
      })
    );

    expect(rows).toEqual(['folder-1', 1, 'folder-2']);
  });

  it('places an empty folder before the first one on the first page', () => {
    expect(
      ids(
        toListingRows({
          ...parameters,
          folders: [folder(9, 'aaa', 0), a],
          images: [image(1, a.id, a.name)],
          page: 1,
          total: 30
        })
      )
    ).toEqual(['folder-9', 'folder-1', 1]);
  });

  it('follows a descending sort, walking the folders from the last one', () => {
    // The first page from the end: D, the 5 images of C, B, then 25 of A.
    const page = [...imagesOf(5, c, 200), ...imagesOf(25, a, 100)];

    expect(
      ids(
        toListingRows({
          ...parameters,
          images: page,
          page: 1,
          sortOrder: 'desc'
        })
      )
    ).toEqual([
      'folder-4',
      'folder-3',
      ...imagesOf(5, c, 200).map(({ id }) => id),
      'folder-2',
      'folder-1',
      ...imagesOf(25, a, 100).map(({ id }) => id)
    ]);
  });

  it('lists the empty folders alone when there is no image', () => {
    expect(
      ids(
        toListingRows({
          ...parameters,
          folders: [b, d],
          images: [],
          page: 1,
          total: 0
        })
      )
    ).toEqual(['folder-2', 'folder-4']);
  });

  it('leaves the empty folders out when asked', () => {
    expect(
      ids(
        toListingRows({
          ...parameters,
          images: imagesOf(5, c, 200),
          includeEmptyFolders: false,
          page: 2
        })
      )
    ).toEqual(['folder-3', ...imagesOf(5, c, 200).map(({ id }) => id)]);
  });

  it('heads the images of a folder once, its count read before they came', () => {
    expect(
      ids(
        toListingRows({
          ...parameters,
          folders: [folder(2, 'logos-B', 0)],
          images: [image(1, 2, 'logos-B')],
          page: 1,
          total: 1
        })
      )
    ).toEqual(['folder-2', 1]);
  });

  it('still lists a folder whose count was read before its last images went', () => {
    expect(
      ids(
        toListingRows({
          ...parameters,
          folders: [folder(2, 'logos-B', 3)],
          images: [],
          page: 1,
          total: 0
        })
      )
    ).toEqual(['folder-2']);
  });

  it('does not list again a folder whose images start on another page', () => {
    expect(
      ids(
        toListingRows({ ...parameters, images: imagesOf(5, c, 200), page: 2 })
      )
    ).not.toContain('folder-1');
  });

  it('does not group the images sorted by anything but the folder', () => {
    expect(
      ids(
        toListingRows({
          ...parameters,
          images: imagesOf(2, c, 200),
          page: 1,
          sortField: 'name'
        })
      )
    ).toEqual([200, 201]);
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

describe('toReasons', () => {
  it('says each reason once', () => {
    expect(toReasons(['Locked', 'Locked', 'Gone'])).toBe('Locked; Gone');
  });

  it('keeps the first three distinct reasons and marks the others left out', () => {
    expect(toReasons(['A', 'B', 'A', 'C', 'D', 'E'])).toBe('A; B; C; …');
  });
});

describe('sendAll', () => {
  it('sends a few requests at a time and answers in the order of the ids', async () => {
    const ids = Array.from({ length: 12 }, (_, index) => index + 1);
    const pending: Array<() => void> = [];
    let inFlight = 0;
    let maxInFlight = 0;

    const answers = sendAll(
      ids,
      (id) =>
        new Promise((resolve) => {
          inFlight += 1;
          maxInFlight = Math.max(maxInFlight, inFlight);
          pending.push(() => {
            inFlight -= 1;
            resolve(`answer ${id}`);
          });
        })
    );

    const settle = (): Promise<void> =>
      new Promise((resolve) => {
        setTimeout(resolve, 0);
      });

    // Answered last in, first out: the answers still follow the ids.
    for (const _id of ids) {
      await settle();
      pending.pop()?.();
    }

    await expect(answers).resolves.toEqual(ids.map((id) => `answer ${id}`));
    expect(maxInFlight).toBe(maxConcurrentRequests);
  });

  it('reads a request that throws as one without an answer', async () => {
    const answers = await sendAll([1, 2], (id) =>
      id === 1 ? Promise.reject(new Error('aborted')) : Promise.resolve(null)
    );

    expect(answers).toEqual([
      { isError: true, message: '', statusCode: 0 },
      null
    ]);
  });
});
