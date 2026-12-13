import type { UploadItem, UploadState, UploadStatus } from '../models';
import {
  applyOutcome,
  getConflictCount,
  getItemsToStart,
  getReadyCount,
  getSummary,
  isFinished,
  isSettled,
  markUploading,
  removeItems,
  resolveAllConflicts,
  resolveConflict,
  setProgress,
  startBatch,
  toUploadItems
} from './uploadState';

const target = { comment: '', folderId: 1 };

const item = (id: string, status: UploadStatus): UploadItem => ({
  file: new File(['x'], `${id}.png`, { type: 'image/png' }),
  id,
  previewUrl: null,
  status
});

const state = (
  statuses: Array<UploadStatus>,
  conflictPolicy: UploadState['conflictPolicy'] = 'ask'
): UploadState => ({
  conflictPolicy,
  items: statuses.map((status, index) => item(`f${index}`, status)),
  target
});

const kinds = ({ items }: UploadState): Array<string> =>
  items.map(({ status }) => status.kind);

const statusOf = ({ items }: UploadState, id: string): UploadStatus =>
  items.find((candidate) => candidate.id === id)?.status as UploadStatus;

describe('toUploadItems', () => {
  it('takes every file, refusing those that cannot be sent with their reason', () => {
    let id = 0;
    const items = toUploadItems({
      files: [
        new File(['x'], 'logo.png', { type: 'image/png' }),
        new File(['x'], 'notes.txt', { type: 'text/plain' }),
        new File([], 'empty.gif', { type: 'image/gif' })
      ],
      getId: () => {
        id += 1;

        return `f${id}`;
      },
      getPreviewUrl: (file) => `blob:${file.name}`
    });

    expect(items.map(({ id: itemId, status }) => [itemId, status])).toEqual([
      ['f1', { kind: 'ready' }],
      ['f2', { kind: 'refused', reason: 'type' }],
      ['f3', { kind: 'refused', reason: 'empty' }]
    ]);
    // A refused file is not drawn.
    expect(items.map(({ previewUrl }) => previewUrl)).toEqual([
      'blob:logo.png',
      null,
      null
    ]);
  });
});

describe('a batch', () => {
  it('queues the files ready, and asks again on conflicts', () => {
    const started = startBatch(
      state([{ kind: 'ready' }, { kind: 'refused', reason: 'size' }], 'skip'),
      target
    );

    expect(kinds(started)).toEqual(['queued', 'refused']);
    expect(started.conflictPolicy).toBe('ask');
    expect(started.target).toBe(target);
  });

  it('sends no more files at once than allowed', () => {
    const queued: UploadStatus = { kind: 'queued', overwrite: false };
    const uploading: UploadStatus = {
      kind: 'uploading',
      overwrite: false,
      progress: 0
    };

    expect(
      getItemsToStart(state([queued, queued, queued, queued]), 3).map(
        ({ id }) => id
      )
    ).toEqual(['f0', 'f1', 'f2']);
    expect(
      getItemsToStart(state([uploading, uploading, queued, queued]), 3).map(
        ({ id }) => id
      )
    ).toEqual(['f2']);
    expect(
      getItemsToStart(state([uploading, uploading, uploading, queued]), 3)
    ).toEqual([]);
  });

  it('follows the progress of a file, between 0 and 1', () => {
    const uploading = markUploading(
      state([{ kind: 'queued', overwrite: true }]),
      'f0'
    );

    expect(statusOf(uploading, 'f0')).toEqual({
      kind: 'uploading',
      overwrite: true,
      progress: 0
    });
    expect(statusOf(setProgress(uploading, 'f0', 0.4), 'f0')).toMatchObject({
      progress: 0.4
    });
    expect(statusOf(setProgress(uploading, 'f0', 1.2), 'f0')).toMatchObject({
      progress: 1
    });
  });
});

describe('applyOutcome', () => {
  const uploading = (overwrite = false): UploadStatus => ({
    kind: 'uploading',
    overwrite,
    progress: 1
  });

  it('settles an uploaded file, telling whether it replaced an image', () => {
    expect(
      statusOf(
        applyOutcome(state([uploading()]), 'f0', { kind: 'uploaded' }),
        'f0'
      )
    ).toEqual({ kind: 'uploaded', overwritten: false });
    expect(
      statusOf(
        applyOutcome(state([uploading(true)]), 'f0', { kind: 'uploaded' }),
        'f0'
      )
    ).toEqual({ kind: 'uploaded', overwritten: true });
  });

  it('keeps the reason of a failure', () => {
    expect(
      statusOf(
        applyOutcome(state([uploading()]), 'f0', {
          kind: 'failed',
          message: 'Not an image'
        }),
        'f0'
      )
    ).toEqual({ kind: 'failed', message: 'Not an image' });
  });

  it.each([
    ['ask', { kind: 'conflict', message: 'Taken' }],
    ['overwrite', { kind: 'queued', overwrite: true }],
    ['skip', { kind: 'skipped' }]
  ] as const)(
    'settles a conflict met with the policy %s',
    (policy, expected) => {
      expect(
        statusOf(
          applyOutcome(state([uploading()], policy), 'f0', {
            kind: 'conflict',
            message: 'Taken'
          }),
          'f0'
        )
      ).toEqual(expected);
    }
  );

  it('fails a conflict met while overwriting, rather than sending it again', () => {
    expect(
      statusOf(
        applyOutcome(state([uploading(true)], 'overwrite'), 'f0', {
          kind: 'conflict',
          message: 'Taken'
        }),
        'f0'
      )
    ).toEqual({ kind: 'failed', message: 'Taken' });
  });
});

describe('conflicts', () => {
  const conflict: UploadStatus = { kind: 'conflict', message: 'Taken' };
  const queued: UploadStatus = { kind: 'queued', overwrite: false };

  it('settles one file as the user chooses', () => {
    const conflicts = state([conflict, conflict]);

    expect(kinds(resolveConflict(conflicts, 'f0', 'overwrite'))).toEqual([
      'queued',
      'conflict'
    ]);
    expect(
      statusOf(resolveConflict(conflicts, 'f0', 'overwrite'), 'f0')
    ).toEqual({ kind: 'queued', overwrite: true });
    expect(kinds(resolveConflict(conflicts, 'f1', 'skip'))).toEqual([
      'conflict',
      'skipped'
    ]);
  });

  it('settles every file in conflict, and those to come, at once', () => {
    const resolved = resolveAllConflicts(
      state([conflict, queued, conflict]),
      'skip'
    );

    expect(kinds(resolved)).toEqual(['skipped', 'queued', 'skipped']);
    expect(resolved.conflictPolicy).toBe('skip');
  });

  it('counts the files in conflict', () => {
    expect(getConflictCount(state([conflict, queued, conflict]))).toBe(2);
  });
});

describe('the end of a batch', () => {
  it('is reached once no file is on its way or waiting for a choice', () => {
    expect(
      isSettled(
        state([{ kind: 'uploaded', overwritten: false }, { kind: 'ready' }])
      )
    ).toBe(true);
    expect(isSettled(state([{ kind: 'conflict', message: '' }]))).toBe(false);
    expect(isSettled(state([{ kind: 'queued', overwrite: false }]))).toBe(
      false
    );
  });

  it('sums up what happened to the files', () => {
    expect(
      getSummary(
        state([
          { kind: 'uploaded', overwritten: false },
          { kind: 'uploaded', overwritten: false },
          { kind: 'uploaded', overwritten: true },
          { kind: 'skipped' },
          { kind: 'failed', message: '' },
          { kind: 'refused', reason: 'type' },
          { kind: 'ready' }
        ])
      )
    ).toEqual({
      failed: 1,
      overwritten: 1,
      refused: 1,
      skipped: 1,
      uploaded: 2
    });
    expect(getReadyCount(state([{ kind: 'ready' }, { kind: 'skipped' }]))).toBe(
      1
    );
  });

  it('takes off the files done with, never those on their way', () => {
    const { removed, state: remaining } = removeItems(
      state([
        { kind: 'uploaded', overwritten: false },
        { kind: 'uploading', overwrite: false, progress: 0.5 },
        { kind: 'ready' },
        { kind: 'failed', message: '' }
      ]),
      isFinished
    );

    expect(removed.map(({ id }) => id)).toEqual(['f0', 'f3']);
    expect(kinds(remaining)).toEqual(['uploading', 'ready']);
  });
});
