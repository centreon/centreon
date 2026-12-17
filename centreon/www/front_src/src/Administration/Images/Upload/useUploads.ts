import { useStore } from 'jotai';
import { useTranslation } from 'react-i18next';

import { uploadImage } from '../api/upload';
import { uploadAtom } from '../atoms';
import { useRefreshImages } from '../hooks/useRefreshImages';
import type {
  UploadItem,
  UploadOutcome,
  UploadState,
  UploadTarget
} from '../models';
import {
  labelFileTooLargeForServer,
  labelServerUnreachable,
  labelUnexpectedError,
  labelUploadFailed,
  labelUploadTimedOut
} from '../translatedLabels';
import { uploadConcurrency } from '../utils';
import {
  applyOutcome,
  type ConflictDecision,
  getItemsToStart,
  isFinished,
  markUploading,
  removeItems,
  resolveAllConflicts,
  resolveConflict,
  setProgress,
  startBatch,
  toUploadItems
} from './uploadState';

// The ids of the files picked, unique for the page's life.
let lastItemId = 0;
const getItemId = (): string => {
  lastItemId += 1;

  return `upload-${lastItemId}`;
};

const revokePreviews = (items: Array<UploadItem>): void => {
  items.forEach(({ previewUrl }) => {
    if (previewUrl) {
      URL.revokeObjectURL(previewUrl);
    }
  });
};

interface UploadsState {
  addFiles: (files: Array<File>) => void;
  clearFinished: () => void;
  removeFile: (id: string) => void;
  resolve: (id: string, decision: ConflictDecision) => void;
  resolveAll: (decision: ConflictDecision) => void;
  start: (target: UploadTarget) => void;
}

// Drives the uploads: the state lives in the store, so the uploads go on
// when the panel closes. A few files go at once; each settled file frees a
// slot for the next one. The listing is refreshed whenever nothing is on its
// way, the files in conflict waiting for the user.
export const useUploads = (): UploadsState => {
  const { t } = useTranslation();
  const store = useStore();
  const refresh = useRefreshImages();

  const messages = {
    failed: t(labelUploadFailed),
    timedOut: t(labelUploadTimedOut),
    tooLarge: t(labelFileTooLargeForServer),
    unreachable: t(labelServerUnreachable)
  };

  const update = (change: (state: UploadState) => UploadState): void => {
    store.set(uploadAtom, change(store.get(uploadAtom)));
  };

  const isIdle = (): boolean =>
    !store
      .get(uploadAtom)
      .items.some(({ status }) =>
        ['queued', 'uploading'].includes(status.kind)
      );

  const pump = (): void => {
    getItemsToStart(store.get(uploadAtom), uploadConcurrency).forEach(
      (item) => {
        const { status, target } = item;

        if (target === null) {
          return;
        }

        update((current) => markUploading(current, item.id));
        uploadImage(
          {
            comment: target.comment,
            file: item.file,
            folderId: target.folderId,
            onProgress: (progress) =>
              update((current) => setProgress(current, item.id, progress)),
            overwrite: status.kind === 'queued' && status.overwrite
          },
          messages
        )
          // A throw is a bug, logged: the file fails and frees its slot.
          .catch((error: unknown): UploadOutcome => {
            // biome-ignore lint/suspicious/noConsole: a bug, kept for investigation
            console.error(error);

            return { kind: 'failed', message: t(labelUnexpectedError) };
          })
          .then((outcome) => {
            update((current) => applyOutcome(current, item.id, outcome));
            pump();

            if (isIdle()) {
              refresh();
            }
          });
      }
    );
  };

  const remove = (shouldRemove: (item: UploadItem) => boolean): void => {
    const { removed, state } = removeItems(store.get(uploadAtom), shouldRemove);

    revokePreviews(removed);
    store.set(uploadAtom, state);
  };

  return {
    addFiles: (files) =>
      update((state) => ({
        ...state,
        items: [
          ...state.items,
          ...toUploadItems({
            files,
            getId: getItemId,
            getPreviewUrl: (file) => URL.createObjectURL(file)
          })
        ]
      })),
    clearFinished: () => remove(isFinished),
    removeFile: (id) => remove((item) => item.id === id),
    resolve: (id, decision) => {
      update((state) => resolveConflict(state, id, decision));
      pump();
    },
    resolveAll: (decision) => {
      update((state) => resolveAllConflicts(state, decision));
      pump();
    },
    start: (target) => {
      update((state) => startBatch(state, target));
      pump();
    }
  };
};
