import { buildListingDecoder } from '@centreon/ui';

import { JsonDecoder } from 'ts.data.json';

import type {
  Folder,
  Image,
  ImageDetails,
  ImageUsage,
  NamedFolder,
  SkippedFile,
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

// How many objects show the image, by kind: a nested JSON-LD object of
// counts, its own `@type` and `@id` keys aside. Without it, the image shows
// nowhere.
const usagesDecoder = JsonDecoder.optional(
  JsonDecoder.dictionary(
    JsonDecoder.oneOf<number | string>(
      [JsonDecoder.number, JsonDecoder.string],
      'Usage count or JSON-LD key'
    ),
    'Usages'
  )
).chain((usages) => {
  const counts = Object.entries(usages ?? {}).filter(
    ([kind]) => !kind.startsWith('@')
  );
  const invalid = counts.find(([, count]) => typeof count !== 'number');

  return invalid
    ? JsonDecoder.fail<Array<ImageUsage>>(
        `<Usages> decoder failed at key "${invalid[0]}": not a number`
      )
    : JsonDecoder.constant(
        counts.map(([kind, count]) => ({ count: count as number, kind }))
      );
});

export const imageDetailsDecoder = JsonDecoder.object<ImageDetails>(
  { ...imageFields, usages: usagesDecoder },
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

const skippedFileDecoder = JsonDecoder.object<SkippedFile>(
  {
    file: JsonDecoder.string,
    folder: JsonDecoder.string,
    reason: JsonDecoder.string
  },
  'Skipped file'
);

// The counts by reason, any JSON-LD key aside.
const skippedByReasonDecoder = JsonDecoder.dictionary(
  JsonDecoder.oneOf<number | string>(
    [JsonDecoder.number, JsonDecoder.string],
    'Skipped count or JSON-LD key'
  ),
  'Skipped by reason'
).chain((byReason) => {
  const counts = Object.entries(byReason).filter(
    ([reason]) => !reason.startsWith('@')
  );
  const invalid = counts.find(([, count]) => typeof count !== 'number');

  return invalid
    ? JsonDecoder.fail<SynchronizationSummary['skippedByReason']>(
        `<Skipped by reason> decoder failed at key "${invalid[0]}": not a number`
      )
    : JsonDecoder.constant(
        counts.map(([reason, count]) => ({ count: count as number, reason }))
      );
});

export const synchronizationSummaryDecoder =
  JsonDecoder.object<SynchronizationSummary>(
    {
      filesSkipped: JsonDecoder.number,
      foldersAdded: JsonDecoder.number,
      imagesAdded: JsonDecoder.number,
      imagesRemoved: JsonDecoder.number,
      skipped: JsonDecoder.array(skippedFileDecoder, 'Skipped files'),
      skippedByReason: skippedByReasonDecoder
    },
    'Synchronization summary',
    {
      filesSkipped: 'files_skipped',
      foldersAdded: 'folders_added',
      imagesAdded: 'images_added',
      imagesRemoved: 'images_removed',
      skipped: 'skipped',
      skippedByReason: 'skipped_by_reason'
    }
  );

// A refusal, as the API words it: the message, and the code naming the kind
// of conflict for a 409.
export const apiErrorDecoder = JsonDecoder.object<{
  code?: number;
  message: string;
}>(
  {
    code: JsonDecoder.optional(JsonDecoder.number),
    message: JsonDecoder.string
  },
  'API error'
);
