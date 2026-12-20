import { SnackbarProvider } from '@centreon/ui';
import {
  type UserPermissions,
  userAtom,
  userPermissionsAtom
} from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, interceptRequest, Method } from '@test-setup/api';
import { worker } from '@test-setup/mswWorker';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { HttpResponse, http } from 'msw';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter as Router } from 'react-router';

import Images from '..';
import {
  foldersEndpoint,
  getFolderEndpoint,
  getImageEndpoint,
  imagesEndpoint,
  sameSiteHeader,
  synchronizationEndpoint
} from '../api/endpoints';
import { folderNameTakenCode, imageNameTakenCode } from '../api/errors';
import { filtersAtom, panelWidthAtom, selectedColumnIdsAtom } from '../atoms';
import type { Filters } from '../models';
import {
  defaultFilters,
  filtersStorageKey,
  panelWidthStorageKey,
  selectedColumnsStorageKey
} from '../utils';
import {
  darkLogoDetails,
  darkLogoSvg,
  emptyFoldersResponse,
  emptyImagesResponse,
  foldersResponse,
  imagesResponse,
  legacyServerDetails,
  logoDetails,
  manyFoldersPages,
  manyImagesFoldersResponse,
  manyImagesResponse,
  pathNamedDetails,
  readMultipart,
  synchronizationNothingSkippedResponse,
  synchronizationResponse,
  tooManyFoldersPage,
  withMissingFileResponse,
  withPathNamedImageResponse
} from './utils';

export interface InitializeProps {
  canWrite?: boolean;
  // The images whose deletion the API refuses (503).
  deleteFails?: Array<number>;
  // The images deleted by someone else meanwhile: their deletion answers 404.
  deleteGone?: Array<number>;
  // The images whose deletion gets no answer.
  deleteUnreachable?: Array<number>;
  // The deletions wait to be answered until `releaseDeletes()`.
  holdDeletes?: boolean;
  // How the API refuses a folder create or rename.
  folderRefusal?:
    | 'nameTaken'
    | 'onDisk'
    | 'sharedDirectory'
    | 'missingDirectory';
  // The images whose file is gone from the disk: their rename and move are
  // refused (409).
  missingFiles?: Array<number>;
  // The images moved by someone else since loaded: their edit is refused
  // (409).
  movedMeanwhile?: Array<number>;
  // The folder deletion refused: another folder shares its directory.
  deleteFolderConflict?: boolean;
  // An image whose stored name holds a path is listed.
  withPathNamedImage?: boolean;
  // An image whose file is gone from the server is listed.
  withMissingFile?: boolean;
  isEmpty?: boolean;
  isFolderAdmin?: boolean;
  // The listing answers an error.
  listFails?: boolean;
  // 75 images in all, on several pages.
  many?: boolean;
  // The images whose move the API refuses: the folder is out of reach (422).
  moveFails?: Array<number>;
  // The images whose move meets an image of the same name (409).
  moveConflicts?: Array<number>;
  // The images whose move gets no answer.
  moveUnreachable?: Array<number>;
  // The folder whose directory is a link to a missing place: an upload or a
  // move into it is refused (409).
  brokenLinkFolder?: number;
  noFolders?: boolean;
  // 102 folders, on two pages.
  manyFolders?: boolean;
  // 1,500 folders: more than the pages read hold.
  tooManyFolders?: boolean;
  // The folders answer an error.
  foldersFail?: boolean;
  // The synchronization answers 503.
  syncFails?: boolean;
  // The synchronization finds no file to skip.
  syncSkipsNothing?: boolean;
  // The width the panel was left at.
  storedPanelWidth?: number;
  storedFilters?: Partial<Filters>;
  // The columns chosen, in the order they were chosen.
  selectedColumns?: Array<string>;
  timezone?: string;
  // The image edit answered 409: the name is taken.
  updateConflict?: boolean;
  // The files whose name is taken in the folder, unless overwritten.
  uploadConflicts?: Array<string>;
  // The uploads wait to be answered until `releaseUploads()`.
  holdUploads?: boolean;
  // The files the API refuses (422).
  uploadFails?: Array<string>;
  // The files the web server refuses as too large (413, in HTML).
  uploadTooLarge?: Array<string>;
  // The files whose upload gets no answer.
  uploadUnreachable?: Array<string>;
}

// The API's own words, as its validators and exceptions put them.
export const moveRefusedMessage =
  '[folder_id] This image folder does not exist or is not accessible.';
export const imageNameTakenMessage =
  'An image named "server" already exists in this folder.';
export const folderNameTakenMessage = 'A folder named "logos" already exists.';
export const folderOnDiskMessage =
  'A directory named "brand" already exists on disk: synchronize the images first.';
export const sharedDirectoryMessage =
  'Another folder keeps its files in the same directory on disk: rename or delete that folder first.';
export const missingFileMessage =
  'The file of this image is missing from disk: synchronize the images to forget it, or delete it.';
export const brokenLinkMessage =
  'The directory of this folder is a link that leads to no reachable directory, such as a disk not mounted: restore what it points to, or remove the link.';
export const missingDirectoryMessage =
  'The directory of this folder is missing from disk: restore it, or synchronize the images to forget the images it held.';
export const unmovableImageMessage =
  'The stored name of this image holds a path: it can only be commented or deleted.';
export const movedMeanwhileMessage =
  'The image was moved meanwhile: reload and try again.';
// The codes of the conflicts that are not a name taken.
const unmovableImageCode = 40903;
const sharedDirectoryCode = 40904;
const missingFileCode = 40905;
const missingDirectoryCode = 40906;
const movedMeanwhileCode = 40909;

const folderRefusals = {
  missingDirectory: {
    body: { code: missingDirectoryCode, message: missingDirectoryMessage },
    status: 409
  },
  nameTaken: {
    body: { code: folderNameTakenCode, message: folderNameTakenMessage },
    status: 409
  },
  // A validation error: the field first, then the message, on its own line.
  onDisk: {
    body: { code: 422, message: `[name] ${folderOnDiskMessage}\n` },
    status: 422
  },
  sharedDirectory: {
    body: { code: sharedDirectoryCode, message: sharedDirectoryMessage },
    status: 409
  }
};

// The uploads held, answered when the test says so.
let heldUploads: Array<() => void> = [];
export const releaseUploads = (): void => {
  heldUploads.forEach((release) => {
    release();
  });
  heldUploads = [];
  heldDeletes = new Map();
};
// The deletions held, by image, answered when the test says so.
let heldDeletes = new Map<number, () => void>();
export const releaseDeletes = (
  ids: Array<number> = [...heldDeletes.keys()]
): void => {
  ids.forEach((id) => {
    heldDeletes.get(id)?.();
    heldDeletes.delete(id);
  });
};
export const deleteRefusedMessage = 'The image could not be deleted.';
export const uploadRefusedMessage = 'The file content does not match its type.';
export const uploadConflictMessage =
  'An image with this name already exists in this folder.';
export const createdFolderId = 7;

export const syncRefusedMessage =
  'The image folders could not be read: try again later.';
export const missingHeaderMessage = 'Cross-site request refused.';

// A deletion or an edit answers 204, without a body.
const noContent = (): Response => new HttpResponse(null, { status: 204 });

const initialize = ({
  canWrite = true,
  deleteFails = [],
  deleteGone = [],
  deleteUnreachable = [],
  holdDeletes = false,
  folderRefusal,
  deleteFolderConflict = false,
  withPathNamedImage = false,
  withMissingFile = false,
  isEmpty = false,
  isFolderAdmin = true,
  listFails = false,
  many = false,
  moveFails = [],
  moveConflicts = [],
  moveUnreachable = [],
  brokenLinkFolder,
  missingFiles = [],
  movedMeanwhile = [],
  noFolders = false,
  manyFolders = false,
  tooManyFolders = false,
  foldersFail = false,
  syncFails = false,
  syncSkipsNothing = false,
  selectedColumns,
  storedFilters,
  storedPanelWidth,
  timezone,
  updateConflict = false,
  uploadConflicts = [],
  holdUploads = false,
  uploadFails = [],
  uploadTooLarge = [],
  uploadUnreachable = []
}: InitializeProps = {}): RenderResult => {
  i18next.use(initReactI18next).init({ lng: 'en', resources: {} });

  // The listing state survives reloads through the storage, and the page is
  // not reloaded between tests.
  [filtersStorageKey, selectedColumnsStorageKey, panelWidthStorageKey].forEach(
    (key) => {
      localStorage.removeItem(key);
    }
  );

  heldUploads = [];

  const store = createStore();
  store.set(userPermissionsAtom, {
    administration_images_folders_write: isFolderAdmin,
    administration_images_write: canWrite
  } as UserPermissions);

  if (selectedColumns) {
    store.set(selectedColumnIdsAtom, selectedColumns);
  }
  if (storedFilters) {
    store.set(filtersAtom, { ...defaultFilters, ...storedFilters });
  }
  if (storedPanelWidth) {
    store.set(panelWidthAtom, storedPanelWidth);
  }
  if (timezone) {
    store.set(userAtom, { ...store.get(userAtom), timezone });
  }

  const listResponse = (): unknown => {
    if (listFails) {
      return { code: 500, message: 'Internal error' };
    }
    if (isEmpty) {
      return emptyImagesResponse;
    }

    if (withPathNamedImage) {
      return withPathNamedImageResponse;
    }

    if (withMissingFile) {
      return withMissingFileResponse;
    }

    return many ? manyImagesResponse : imagesResponse;
  };

  interceptAPIRequest({
    alias: 'getImages',
    method: Method.GET,
    path: `**${imagesEndpoint}?**`,
    response: listResponse(),
    statusCode: listFails ? 500 : 200
  });

  interceptRequest(
    Method.GET,
    `**${foldersEndpoint}?**`,
    ({ request }) => {
      if (foldersFail) {
        return HttpResponse.json(
          { code: 500, message: 'Internal error' },
          { status: 500 }
        );
      }

      if (isEmpty || noFolders) {
        return HttpResponse.json(emptyFoldersResponse);
      }

      if (tooManyFolders) {
        return HttpResponse.json(
          tooManyFoldersPage(Number(request.url.searchParams.get('page')))
        );
      }

      if (many) {
        return HttpResponse.json(manyImagesFoldersResponse);
      }

      if (!manyFolders) {
        return HttpResponse.json(foldersResponse);
      }

      const page = Number(request.url.searchParams.get('page'));

      return HttpResponse.json(manyFoldersPages[page - 1]);
    },
    'getFolders'
  );

  interceptAPIRequest({
    alias: 'getImage10',
    method: Method.GET,
    path: `**${getImageEndpoint({ id: 10 })}`,
    response: logoDetails
  });
  interceptAPIRequest({
    alias: 'getImage11',
    method: Method.GET,
    path: `**${getImageEndpoint({ id: 11 })}`,
    response: darkLogoDetails
  });

  interceptAPIRequest({
    alias: 'getImage12',
    method: Method.GET,
    path: `**${getImageEndpoint({ id: 12 })}`,
    response: legacyServerDetails
  });

  interceptRequest(
    Method.GET,
    '**/img/media/logos/logo-dark.svg',
    () =>
      new HttpResponse(darkLogoSvg, {
        headers: { 'Content-Type': 'image/svg+xml' }
      }),
    'getDarkLogoFile'
  );

  // Served, so that its preview does not turn into the broken-image icon.
  interceptRequest(
    Method.GET,
    '**/img/media/logos/logo.png',
    () =>
      new HttpResponse(darkLogoSvg, {
        headers: { 'Content-Type': 'image/svg+xml' }
      }),
    'getLogoFile'
  );

  interceptRequest(
    Method.GET,
    '**/img/media/logos/gone.png',
    () => new HttpResponse(null, { status: 404 }),
    'getMissingFile'
  );

  interceptAPIRequest({
    alias: 'getImage14',
    method: Method.GET,
    path: `**${getImageEndpoint({ id: 14 })}`,
    response: pathNamedDetails
  });
  // Its rename and its move are refused; its comment changes.
  interceptRequest(
    Method.PATCH,
    `**${getImageEndpoint({ id: 14 })}`,
    ({ request }) => {
      const body = request.body as Record<string, unknown>;

      return 'name' in body || 'folder_id' in body
        ? HttpResponse.json(
            { code: unmovableImageCode, message: unmovableImageMessage },
            { status: 409 }
          )
        : noContent();
    },
    'patchImage14'
  );

  [10, 11, 12].forEach((id) => {
    interceptRequest(
      Method.DELETE,
      `**${getImageEndpoint({ id })}`,
      async () => {
        if (holdDeletes) {
          await new Promise<void>((release) => {
            heldDeletes.set(id, release);
          });
        }

        if (deleteUnreachable.includes(id)) {
          return HttpResponse.error();
        }

        if (deleteGone.includes(id)) {
          return HttpResponse.json(
            { code: 404, message: 'Media not found' },
            { status: 404 }
          );
        }

        return deleteFails.includes(id)
          ? HttpResponse.json(
              { code: 503, message: deleteRefusedMessage },
              { status: 503 }
            )
          : noContent();
      },
      `deleteImage${id}`
    );

    interceptRequest(
      Method.PATCH,
      `**${getImageEndpoint({ id })}`,
      ({ request }) => {
        if (
          brokenLinkFolder !== undefined &&
          (request.body as Record<string, unknown>)?.folder_id ===
            brokenLinkFolder
        ) {
          return HttpResponse.json(
            { code: missingDirectoryCode, message: brokenLinkMessage },
            { status: 409 }
          );
        }

        if (moveUnreachable.includes(id)) {
          return HttpResponse.error();
        }

        if (moveFails.includes(id)) {
          return HttpResponse.json(
            { code: 422, message: `${moveRefusedMessage}\n` },
            { status: 422 }
          );
        }

        if (movedMeanwhile.includes(id)) {
          return HttpResponse.json(
            { code: movedMeanwhileCode, message: movedMeanwhileMessage },
            { status: 409 }
          );
        }

        if (missingFiles.includes(id)) {
          return HttpResponse.json(
            { code: missingFileCode, message: missingFileMessage },
            { status: 409 }
          );
        }

        return updateConflict || moveConflicts.includes(id)
          ? HttpResponse.json(
              { code: imageNameTakenCode, message: imageNameTakenMessage },
              { status: 409 }
            )
          : noContent();
      },
      `patchImage${id}`
    );
  });

  interceptRequest(
    Method.POST,
    `**${imagesEndpoint}`,
    async ({ request }) => {
      const fields = readMultipart(request.body);

      if (holdUploads) {
        await new Promise<void>((release) => {
          heldUploads.push(release);
        });
      }

      if (
        brokenLinkFolder !== undefined &&
        fields.folder_id === String(brokenLinkFolder)
      ) {
        return HttpResponse.json(
          { code: missingDirectoryCode, message: brokenLinkMessage },
          { status: 409 }
        );
      }

      if (uploadTooLarge.includes(fields.file)) {
        return new HttpResponse(
          '<html><body><h1>413 Request Entity Too Large</h1></body></html>',
          { headers: { 'Content-Type': 'text/html' }, status: 413 }
        );
      }

      if (uploadUnreachable.includes(fields.file)) {
        return HttpResponse.error();
      }

      if (uploadFails.includes(fields.file)) {
        return HttpResponse.json(
          { code: 422, message: uploadRefusedMessage },
          { status: 422 }
        );
      }

      if (
        uploadConflicts.includes(fields.file) &&
        fields.overwrite !== 'true'
      ) {
        return HttpResponse.json(
          { code: imageNameTakenCode, message: uploadConflictMessage },
          { status: 409 }
        );
      }

      return HttpResponse.json(
        { ...darkLogoDetails, id: 99, path: fields.file },
        { status: 201 }
      );
    },
    'uploadImage'
  );

  interceptAPIRequest({
    alias: 'createFolder',
    method: Method.POST,
    path: `**${foldersEndpoint}`,
    response: folderRefusal
      ? folderRefusals[folderRefusal].body
      : {
          '@context': '/centreon/api/contexts/MediaFolder',
          '@id': `/centreon/api/administration/images/folders/${createdFolderId}`,
          '@type': 'MediaFolder',
          id: createdFolderId,
          image_count: 0,
          name: 'new_folder',
          used_by: 0
        },
    statusCode: folderRefusal ? folderRefusals[folderRefusal].status : 201
  });

  [1, 2, 3].forEach((id) => {
    interceptRequest(
      Method.PATCH,
      `**${getFolderEndpoint({ id })}`,
      () =>
        folderRefusal
          ? HttpResponse.json(folderRefusals[folderRefusal].body, {
              status: folderRefusals[folderRefusal].status
            })
          : noContent(),
      `patchFolder${id}`
    );
    interceptRequest(
      Method.DELETE,
      `**${getFolderEndpoint({ id })}`,
      () =>
        deleteFolderConflict
          ? HttpResponse.json(
              { code: sharedDirectoryCode, message: sharedDirectoryMessage },
              { status: 409 }
            )
          : noContent(),
      `deleteFolder${id}`
    );
  });

  interceptAPIRequest({
    alias: 'synchronize',
    method: Method.POST,
    path: `**${synchronizationEndpoint}`,
    response: syncFails
      ? { code: 503, message: syncRefusedMessage }
      : syncSkipsNothing
        ? synchronizationNothingSkippedResponse
        : synchronizationResponse,
    statusCode: syncFails ? 503 : 200
  });

  // As the API: the upload and the synchronization are refused without the
  // header that a page of another site cannot set. Checked before the mocks
  // above, which answer the requests that carry it.
  const requireSameSiteHeader = ({ request }: { request: Request }) =>
    request.headers.get(sameSiteHeader.name) === sameSiteHeader.value
      ? undefined
      : HttpResponse.json(
          { code: 403, message: missingHeaderMessage },
          { status: 403 }
        );
  worker.use(
    http.post(`*${imagesEndpoint}`, requireSameSiteHeader),
    http.post(`*${synchronizationEndpoint}`, requireSameSiteHeader)
  );

  // A client of its own, so no cache leaks from one test to the next.
  const queryClient = new QueryClient({
    defaultOptions: { queries: { gcTime: 0, retry: false } }
  });

  return render(
    <Router>
      <SnackbarProvider>
        <QueryClientProvider client={queryClient}>
          <Provider store={store}>
            <div style={{ height: '100vh' }}>
              <Images />
            </div>
          </Provider>
        </QueryClientProvider>
      </SnackbarProvider>
    </Router>
  );
};

export default initialize;
