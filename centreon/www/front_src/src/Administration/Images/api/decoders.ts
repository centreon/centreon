import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import type {
  Folder,
  Image,
  ImageDetails,
  ImageUsage,
  NamedFolder,
  SynchronizationSummary
} from '../models';

const optionalString = JsonDecoder.optional(
  JsonDecoder.nullable(JsonDecoder.string)
);
const optionalNumber = JsonDecoder.optional(
  JsonDecoder.nullable(JsonDecoder.number)
);

const namedFolderDecoder = JsonDecoder.object<NamedFolder>(
  { id: JsonDecoder.number, name: JsonDecoder.string },
  'Image folder'
);

const imageFields = {
  comment: optionalString,
  folder: namedFolderDecoder,
  id: JsonDecoder.number,
  name: JsonDecoder.string,
  path: JsonDecoder.string,
  size: optionalNumber,
  updatedAt: optionalString,
  url: JsonDecoder.string,
  usedBy: JsonDecoder.number
};
const imageKeys = { updatedAt: 'updated_at', usedBy: 'used_by' };

export const imageDecoder = JsonDecoder.object<Image>(
  imageFields,
  'Image',
  imageKeys
);

export const imagesListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: imageDecoder,
  entityDecoderName: 'Image',
  listingDecoderName: 'Images list'
});

// How many objects show the image, by kind: an object of counts. Without
// it, the image shows nowhere.
export const imageDetailsDecoder = JsonDecoder.object<ImageDetails>(
  {
    ...imageFields,
    usages: JsonDecoder.optional(
      JsonDecoder.dictionary(JsonDecoder.number, 'Usages')
    ).map(
      (usages): Array<ImageUsage> =>
        Object.entries(usages ?? {}).map(([kind, count]) => ({ count, kind }))
    )
  },
  'Image details',
  imageKeys
);

export const folderDecoder = JsonDecoder.object<Folder>(
  {
    comment: optionalString,
    id: JsonDecoder.number,
    imageCount: JsonDecoder.number,
    name: JsonDecoder.string,
    usedBy: JsonDecoder.number
  },
  'Folder',
  { imageCount: 'image_count', usedBy: 'used_by' }
);

export const foldersListDecoder = buildListingDecoder({
  apiFormat: 'JSON-LD',
  entityDecoder: folderDecoder,
  entityDecoderName: 'Folder',
  listingDecoderName: 'Folders list'
});

// The folder created: only its id is read, to send the files into it.
export const createdFolderDecoder = JsonDecoder.object<{ id: number }>(
  { id: JsonDecoder.number },
  'Created folder'
);

export const synchronizationSummaryDecoder =
  JsonDecoder.object<SynchronizationSummary>(
    {
      filesSkipped: JsonDecoder.number,
      foldersAdded: JsonDecoder.number,
      imagesAdded: JsonDecoder.number,
      imagesRemoved: JsonDecoder.number
    },
    'Synchronization summary',
    {
      filesSkipped: 'files_skipped',
      foldersAdded: 'folders_added',
      imagesAdded: 'images_added',
      imagesRemoved: 'images_removed'
    }
  );

// The reason of a refused upload, as the API words it.
export const uploadErrorDecoder = JsonDecoder.object<{ message: string }>(
  { message: JsonDecoder.string },
  'Upload error'
);
