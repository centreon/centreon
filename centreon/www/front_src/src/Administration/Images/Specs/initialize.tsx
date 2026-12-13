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
import { delay, HttpResponse, http } from 'msw';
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
  manyImagesResponse,
  readMultipart,
  synchronizationResponse,
  tooManyFoldersPage
} from './utils';

export interface InitializeProps {
  canWrite?: boolean;
  // The images whose deletion the API refuses (503).
  deleteFails?: Array<number>;
  // The folder create or rename answered 409.
  folderConflict?: boolean;
  isEmpty?: boolean;
  isFolderAdmin?: boolean;
  // The listing answers an error.
  listFails?: boolean;
  // 75 images in all, on several pages.
  many?: boolean;
  // The images whose move the API refuses (403).
  moveFails?: Array<number>;
  noFolders?: boolean;
  // 102 folders, on two pages.
  manyFolders?: boolean;
  // 1,500 folders: more than the pages read hold.
  tooManyFolders?: boolean;
  // The folders answer an error.
  foldersFail?: boolean;
  // The synchronization answers 503.
  syncFails?: boolean;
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
  // How long each upload takes to be answered.
  uploadDelay?: number;
  // The files the API refuses (422).
  uploadFails?: Array<string>;
  // The files the web server refuses as too large (413, in HTML).
  uploadTooLarge?: Array<string>;
  // The files whose upload gets no answer.
  uploadUnreachable?: Array<string>;
}

export const moveRefusedMessage = 'You are not allowed to access this folder.';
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
  folderConflict = false,
  isEmpty = false,
  isFolderAdmin = true,
  listFails = false,
  many = false,
  moveFails = [],
  noFolders = false,
  manyFolders = false,
  tooManyFolders = false,
  foldersFail = false,
  syncFails = false,
  selectedColumns,
  storedFilters,
  storedPanelWidth,
  timezone,
  updateConflict = false,
  uploadConflicts = [],
  uploadDelay = 0,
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

  [10, 11, 12].forEach((id) => {
    interceptRequest(
      Method.DELETE,
      `**${getImageEndpoint({ id })}`,
      () =>
        deleteFails.includes(id)
          ? HttpResponse.json(
              { code: 503, message: deleteRefusedMessage },
              { status: 503 }
            )
          : noContent(),
      `deleteImage${id}`
    );

    interceptRequest(
      Method.PATCH,
      `**${getImageEndpoint({ id })}`,
      () => {
        if (moveFails.includes(id)) {
          return HttpResponse.json(
            { code: 403, message: moveRefusedMessage },
            { status: 403 }
          );
        }

        return updateConflict
          ? HttpResponse.json(
              { code: 409, message: uploadConflictMessage },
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

      if (uploadDelay > 0) {
        await delay(uploadDelay);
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
          { code: 409, message: uploadConflictMessage },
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
    response: folderConflict
      ? { code: 409, message: 'This folder already exists.' }
      : {
          '@context': '/centreon/api/contexts/MediaFolder',
          '@id': `/centreon/api/administration/images/folders/${createdFolderId}`,
          '@type': 'MediaFolder',
          id: createdFolderId,
          image_count: 0,
          name: 'new_folder',
          used_by: 0
        },
    statusCode: folderConflict ? 409 : 201
  });

  [1, 2, 3].forEach((id) => {
    interceptRequest(
      Method.PATCH,
      `**${getFolderEndpoint({ id })}`,
      () =>
        folderConflict
          ? HttpResponse.json(
              { code: 409, message: 'This folder already exists.' },
              { status: 409 }
            )
          : noContent(),
      `patchFolder${id}`
    );
    interceptRequest(
      Method.DELETE,
      `**${getFolderEndpoint({ id })}`,
      noContent,
      `deleteFolder${id}`
    );
  });

  interceptAPIRequest({
    alias: 'synchronize',
    method: Method.POST,
    path: `**${synchronizationEndpoint}`,
    response: syncFails
      ? { code: 503, message: syncRefusedMessage }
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
