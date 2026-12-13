import { SnackbarProvider } from '@centreon/ui';
import {
  type UserPermissions,
  userAtom,
  userPermissionsAtom
} from '@centreon/ui-context';

import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { interceptAPIRequest, interceptRequest, Method } from '@test-setup/api';
import { render } from '@test-setup/render';
import type { RenderResult } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { delay, HttpResponse } from 'msw';
import { initReactI18next } from 'react-i18next';
import { BrowserRouter as Router } from 'react-router';

import Images from '..';
import {
  foldersEndpoint,
  getFolderEndpoint,
  getImageEndpoint,
  imagesEndpoint,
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
  logoDetails,
  manyImagesResponse,
  readMultipart,
  synchronizationResponse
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
}

export const moveRefusedMessage = 'You are not allowed to access this folder.';
export const deleteRefusedMessage = 'The image could not be deleted.';
export const uploadRefusedMessage = 'The file content does not match its type.';
export const uploadConflictMessage =
  'An image with this name already exists in this folder.';
export const createdFolderId = 7;

// A deletion answers 204, without a body.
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
  selectedColumns,
  storedFilters,
  storedPanelWidth,
  timezone,
  updateConflict = false,
  uploadConflicts = [],
  uploadDelay = 0,
  uploadFails = []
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

  interceptAPIRequest({
    alias: 'getFolders',
    method: Method.GET,
    path: `**${foldersEndpoint}?**`,
    response: isEmpty || noFolders ? emptyFoldersResponse : foldersResponse
  });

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

    interceptAPIRequest({
      alias: `patchImage${id}`,
      method: Method.PATCH,
      path: `**${getImageEndpoint({ id })}`,
      response: moveFails.includes(id)
        ? { code: 403, message: moveRefusedMessage }
        : updateConflict
          ? { code: 409, message: uploadConflictMessage }
          : { ...logoDetails, id },
      statusCode: moveFails.includes(id) ? 403 : updateConflict ? 409 : 200
    });
  });

  interceptRequest(
    Method.POST,
    `**${imagesEndpoint}`,
    async ({ request }) => {
      const fields = readMultipart(request.body);

      if (uploadDelay > 0) {
        await delay(uploadDelay);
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
        { status: fields.overwrite === 'true' ? 200 : 201 }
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
      : { id: createdFolderId, image_count: 0, name: 'new_folder' },
    statusCode: folderConflict ? 409 : 201
  });

  [1, 2, 3].forEach((id) => {
    interceptAPIRequest({
      alias: `patchFolder${id}`,
      method: Method.PATCH,
      path: `**${getFolderEndpoint({ id })}`,
      response: folderConflict
        ? { code: 409, message: 'This folder already exists.' }
        : { id, image_count: 0, name: 'renamed' },
      statusCode: folderConflict ? 409 : 200
    });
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
    response: synchronizationResponse
  });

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
