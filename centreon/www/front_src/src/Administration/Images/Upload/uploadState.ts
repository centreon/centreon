import type {
  UploadItem,
  UploadOutcome,
  UploadState,
  UploadStatus,
  UploadSummary,
  UploadTarget
} from '../models';
import { getRefusalReason } from '../utils';

// The steps of the upload of batches of files, as pure functions of the
// state: the panel picks files, starts them, a few at a time, and settles
// each one from the API's answer. A name already used in the folder asks
// the user, once per file or once for all those left. Each file keeps the
// folder, the comment and the choice of its own batch.

export const toUploadItems = ({
  files,
  getId,
  getPreviewUrl
}: {
  files: Array<File>;
  getId: () => string;
  getPreviewUrl: (file: File) => string | null;
}): Array<UploadItem> =>
  files.map((file) => {
    const reason = getRefusalReason(file);

    return {
      conflictPolicy: 'ask',
      file,
      id: getId(),
      // A refused file is not drawn: it may not be an image at all.
      previewUrl: reason === null ? getPreviewUrl(file) : null,
      status: reason === null ? { kind: 'ready' } : { kind: 'refused', reason },
      target: null
    };
  });

const setStatus = (
  state: UploadState,
  id: string,
  getStatus: (item: UploadItem) => UploadStatus
): UploadState => ({
  ...state,
  items: state.items.map((item) =>
    item.id === id ? { ...item, status: getStatus(item) } : item
  )
});

// Queues the files picked since the last batch, to the folder and with the
// comment given. A new batch asks again on conflicts.
export const startBatch = (
  state: UploadState,
  target: UploadTarget
): UploadState => ({
  ...state,
  items: state.items.map((item) =>
    item.status.kind === 'ready'
      ? {
          ...item,
          conflictPolicy: 'ask',
          status: { kind: 'queued', overwrite: false },
          target
        }
      : item
  )
});

// The queued files to send now, so that no more than `concurrency` go at once.
export const getItemsToStart = (
  state: UploadState,
  concurrency: number
): Array<UploadItem> => {
  const uploading = state.items.filter(
    ({ status }) => status.kind === 'uploading'
  ).length;

  return state.items
    .filter(({ status }) => status.kind === 'queued')
    .slice(0, Math.max(0, concurrency - uploading));
};

export const markUploading = (state: UploadState, id: string): UploadState =>
  setStatus(state, id, ({ status }) =>
    status.kind === 'queued'
      ? { kind: 'uploading', overwrite: status.overwrite, progress: 0 }
      : status
  );

export const setProgress = (
  state: UploadState,
  id: string,
  progress: number
): UploadState =>
  setStatus(state, id, ({ status }) =>
    status.kind === 'uploading'
      ? { ...status, progress: Math.min(1, Math.max(0, progress)) }
      : status
  );

// Settles a file from the API's answer. A conflict follows the choice made
// for all the files left, if any; a conflict on a file sent to overwrite
// cannot be settled by sending it again.
export const applyOutcome = (
  state: UploadState,
  id: string,
  outcome: UploadOutcome
): UploadState =>
  setStatus(state, id, ({ conflictPolicy, status }): UploadStatus => {
    const overwrite = status.kind === 'uploading' && status.overwrite;

    if (outcome.kind === 'uploaded') {
      return { kind: 'uploaded', overwritten: overwrite };
    }

    if (outcome.kind === 'failed' || overwrite) {
      return { kind: 'failed', message: outcome.message };
    }

    switch (conflictPolicy) {
      case 'overwrite':
        return { kind: 'queued', overwrite: true };
      case 'skip':
        return { kind: 'skipped' };
      default:
        return { kind: 'conflict' };
    }
  });

export type ConflictDecision = 'overwrite' | 'skip';

const decide = (decision: ConflictDecision): UploadStatus =>
  decision === 'overwrite'
    ? { kind: 'queued', overwrite: true }
    : { kind: 'skipped' };

export const resolveConflict = (
  state: UploadState,
  id: string,
  decision: ConflictDecision
): UploadState =>
  setStatus(state, id, ({ status }) =>
    status.kind === 'conflict' ? decide(decision) : status
  );

const pendingKinds: Array<UploadStatus['kind']> = [
  'queued',
  'uploading',
  'conflict'
];

// The user's choice for every file in conflict, and for those of the
// batches under way that will be. A batch started later asks again.
export const resolveAllConflicts = (
  state: UploadState,
  decision: ConflictDecision
): UploadState => ({
  ...state,
  items: state.items.map((item) => {
    if (!pendingKinds.includes(item.status.kind)) {
      return item;
    }

    return {
      ...item,
      conflictPolicy: decision,
      status: item.status.kind === 'conflict' ? decide(decision) : item.status
    };
  })
});

// Whether the batches are over: every file sent is settled.
export const isSettled = (state: UploadState): boolean =>
  !state.items.some(({ status }) => pendingKinds.includes(status.kind));

export const getConflictCount = (state: UploadState): number =>
  state.items.filter(({ status }) => status.kind === 'conflict').length;

// The files the user has to look at: a conflict to decide, or a failure.
export const getAttentionCount = (state: UploadState): number =>
  state.items.filter(({ status }) =>
    ['conflict', 'failed'].includes(status.kind)
  ).length;

export const getSummary = (state: UploadState): UploadSummary =>
  state.items.reduce<UploadSummary>(
    (summary, { status }) => {
      switch (status.kind) {
        case 'uploaded':
          return status.overwritten
            ? { ...summary, overwritten: summary.overwritten + 1 }
            : { ...summary, uploaded: summary.uploaded + 1 };
        case 'skipped':
          return { ...summary, skipped: summary.skipped + 1 };
        case 'failed':
          return { ...summary, failed: summary.failed + 1 };
        case 'refused':
          return { ...summary, refused: summary.refused + 1 };
        default:
          return summary;
      }
    },
    { failed: 0, overwritten: 0, refused: 0, skipped: 0, uploaded: 0 }
  );

// A file can be taken off the list unless it is on its way.
export const isRemovable = ({ status }: UploadItem): boolean =>
  !['queued', 'uploading'].includes(status.kind);

export const removeItems = (
  state: UploadState,
  shouldRemove: (item: UploadItem) => boolean
): { removed: Array<UploadItem>; state: UploadState } => {
  const removed = state.items.filter(
    (item) => isRemovable(item) && shouldRemove(item)
  );

  return {
    removed,
    state: {
      ...state,
      items: state.items.filter((item) => !removed.includes(item))
    }
  };
};

export const isFinished = ({ status }: UploadItem): boolean =>
  ['uploaded', 'skipped', 'failed', 'refused'].includes(status.kind);

// Whether a batch has started since the list was emptied.
export const hasStarted = (state: UploadState): boolean =>
  state.items.some(({ target }) => target !== null);

export const getReadyCount = (state: UploadState): number =>
  state.items.filter(({ status }) => status.kind === 'ready').length;
