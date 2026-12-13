import {
  createdFolderDecoder,
  foldersListDecoder,
  imageDetailsDecoder,
  imagesListDecoder,
  synchronizationSummaryDecoder
} from './decoders';

// The shapes the API answers in JSON-LD: every object, nested ones included,
// carries its `@type`, and the resources their `@id`.
const imageFolder = { '@type': 'MediaImageFolderOutput', id: 1, name: 'logos' };

const image = {
  '@id': '/centreon/api/administration/images/10',
  '@type': 'Media',
  comment: 'Main logo',
  folder: imageFolder,
  id: 10,
  name: 'logo',
  path: 'logo.png',
  size: 12_345,
  updated_at: '2026-12-10T09:30:00+00:00',
  url: '/centreon/img/media/logos/logo.png',
  used_by: 3
};

describe('imageDetailsDecoder', () => {
  it('reads the usages of an image by kind, the JSON-LD keys aside', () => {
    const decoded = imageDetailsDecoder.decode({
      '@context': '/centreon/api/contexts/Media',
      ...image,
      usages: {
        '@type': 'MediaUsagesOutput',
        host_group_icon: 1,
        host_icon: 2,
        service_icon: 0
      }
    });

    expect(decoded.isOk() && decoded.value).toMatchObject({
      folder: { id: 1, name: 'logos' },
      updatedAt: '2026-12-10T09:30:00+00:00',
      usages: [
        { count: 1, kind: 'host_group_icon' },
        { count: 2, kind: 'host_icon' },
        { count: 0, kind: 'service_icon' }
      ],
      usedBy: 3
    });
  });

  it('reads an image without usages as shown nowhere', () => {
    const decoded = imageDetailsDecoder.decode(image);

    expect(decoded.isOk() && decoded.value.usages).toEqual([]);
  });

  it('refuses a count that is not a number', () => {
    expect(
      imageDetailsDecoder
        .decode({ ...image, usages: { host_icon: 'many' } })
        .isOk()
    ).toBe(false);
  });
});

describe('the other decoders of the page', () => {
  it('read the listings, the folder created and the synchronization summary', () => {
    const collection = (member: Array<object>) => ({
      '@context': '/centreon/api/contexts/Media',
      '@id': '/centreon/api/administration/images',
      '@type': 'Collection',
      member,
      totalItems: member.length
    });
    const folder = {
      '@id': '/centreon/api/administration/images/folders/1',
      '@type': 'MediaFolder',
      comment: null,
      id: 1,
      image_count: 2,
      name: 'logos',
      used_by: 3
    };

    expect(imagesListDecoder.decode(collection([image])).isOk()).toBe(true);
    expect(foldersListDecoder.decode(collection([folder])).isOk()).toBe(true);
    expect(
      createdFolderDecoder
        .decode({ '@context': '/centreon/api/contexts/MediaFolder', ...folder })
        .isOk()
    ).toBe(true);
    expect(
      synchronizationSummaryDecoder
        .decode({
          '@context': '/centreon/api/contexts/Media',
          '@id': '/centreon/api/administration/images/synchronization',
          '@type': 'Media',
          files_skipped: 1,
          folders_added: 2,
          images_added: 5,
          images_removed: 3
        })
        .isOk()
    ).toBe(true);
  });
});
