export interface NamedFolder {
  id: number;
  name: string;
}

// The API leaves an unset value out: such a field may be missing or null.
export interface Image {
  // As stored: always rendered as plain text, never as HTML.
  comment?: string | null;
  folder: NamedFolder;
  id: number;
  // Without its extension: what a rename changes.
  name: string;
  // The file name, extension included.
  path?: string | null;
  // In bytes, read from the file: missing when the file is gone.
  size?: number | null;
  // When the file last changed.
  updatedAt?: string | null;
  // How many objects show the image. Missing when the API does not count it
  // in a listing.
  usedBy?: number | null;
  // Root-relative, ready for an `<img src>`.
  url: string;
}

// What shows an image, as the detail of an image counts it.
export interface ImageUsage {
  count: number;
  kind: string;
}

export interface ImageDetails extends Image {
  usages: Array<ImageUsage>;
}

export interface Folder {
  comment?: string | null;
  id: number;
  imageCount: number;
  name: string;
  // How many objects show one of its images, when the API counts it.
  usedBy?: number | null;
}

export interface Filters {
  // Null for every folder.
  folderId: number | null;
  search: string;
}

// The sorts the database can run: the size and the date are read from the
// files of the page shown only.
export type SortField = 'name' | 'folder';
export type SortOrder = 'asc' | 'desc';

// A folder heading the images of the page that are in it.
export interface FolderRow {
  folder: Folder;
  id: string;
  isFolderRow: true;
}

export type ListingRow = (Image & { isFolderRow?: false }) | FolderRow;

export interface ImageFormValues {
  comment: string;
  folder: NamedFolder | null;
  name: string;
}

export interface FolderFormValues {
  comment: string;
  name: string;
}

export interface UpdateImagePayload {
  comment?: string;
  folder_id?: number;
  name?: string;
}

export interface FolderPayload {
  comment?: string;
  name?: string;
}

export interface SynchronizationSummary {
  filesSkipped: number;
  foldersAdded: number;
  imagesAdded: number;
  imagesRemoved: number;
}

// What the right panel shows: the upload of images, or one image.
export type PanelState =
  | { mode: 'closed' }
  | { mode: 'upload' }
  | { imageId: number; mode: 'details' };

// Why a file is not sent: checked before upload, as the API checks it too.
export type RefusalReason = 'type' | 'size' | 'empty';

export type UploadStatus =
  | { kind: 'refused'; reason: RefusalReason }
  // Picked, waiting for the user to start the upload.
  | { kind: 'ready' }
  // Waiting for a free slot: a few files go at once.
  | { kind: 'queued'; overwrite: boolean }
  // `progress` from 0 to 1.
  | { kind: 'uploading'; overwrite: boolean; progress: number }
  // The folder holds an image of that name: the user picks what to do.
  | { kind: 'conflict'; message: string }
  | { kind: 'uploaded'; overwritten: boolean }
  | { kind: 'skipped' }
  | { kind: 'failed'; message: string };

export interface UploadItem {
  file: File;
  id: string;
  // An object URL of the file, for its thumbnail; revoked once the item goes.
  previewUrl: string | null;
  status: UploadStatus;
}

// What a conflict met from now on in the batch leads to: asking, or the
// choice made once for all of them.
export type ConflictPolicy = 'ask' | 'overwrite' | 'skip';

export interface UploadTarget {
  comment: string;
  folderId: number;
}

export interface UploadState {
  conflictPolicy: ConflictPolicy;
  items: Array<UploadItem>;
  // Where the batch under way goes; null before the first one starts.
  target: UploadTarget | null;
}

// How the API answered the upload of one file.
export type UploadOutcome =
  | { kind: 'uploaded' }
  | { kind: 'conflict'; message: string }
  | { kind: 'failed'; message: string };

export interface UploadSummary {
  failed: number;
  overwritten: number;
  refused: number;
  skipped: number;
  uploaded: number;
}

export interface UploadFormValues {
  comment: string;
  // An existing folder, or a new one for the users allowed to create one.
  folder: NamedFolder | null;
  folderMode: 'existing' | 'new';
  newFolderName: string;
}
