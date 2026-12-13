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

export const logo = {
  '@id': '/centreon/api/administration/images/10',
  comment: 'Main logo',
  folder: { id: 1, name: 'logos' },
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
  folder: { id: 1, name: 'logos' },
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
  comment: xssName,
  folder: { id: 2, name: 'icons' },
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

export const foldersResponse = toCollection(
  [
    {
      comment: 'Brand logos',
      id: 1,
      image_count: 2,
      name: 'logos',
      used_by: 3
    },
    { id: 3, image_count: 0, name: 'empty' },
    { id: 2, image_count: 1, name: 'icons', used_by: 1 }
  ],
  3,
  'Folder'
);
export const emptyFoldersResponse = toCollection([], 0, 'Folder');

// Every kind of object counted, at zero: shown nowhere.
export const darkLogoDetails = {
  ...darkLogo,
  usages: { dashboard_thumbnail: 0, host_icon: 0, service_icon: 0 }
};

export const logoDetails = {
  ...logo,
  usages: {
    dashboard_thumbnail: 0,
    host_group_icon: 1,
    host_icon: 2,
    service_icon: 0
  }
};

export const synchronizationResponse = {
  files_skipped: 1,
  folders_added: 2,
  images_added: 5,
  images_removed: 3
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
