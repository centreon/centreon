import type { UploadItem, UploadState, UploadStatus } from '../models';
import {
  applyOutcome,
  getAttentionCount,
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

type ConflictPolicy = UploadItem['conflictPolicy'];

const item = (
  id: string,
  status: UploadStatus,
  conflictPolicy: ConflictPolicy = 'ask'
): UploadItem => ({
  conflictPolicy,
  file: new File(['x'], `${id}.png`, { type: 'image/png' }),
  id,
  previewUrl: null,
  status,
  target: status.kind === 'ready' || status.kind === 'refused' ? null : target
});

const state = (
  statuses: Array<UploadStatus>,
  conflictPolicy: ConflictPolicy = 'ask'
): UploadState => ({
  items: statuses.map((status, index) =>
    item(`f${index}`, status, conflictPolicy)
  )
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
    expect(started.items[0]).toMatchObject({ conflictPolicy: 'ask', target });
    // A refused file goes nowhere.
    expect(started.items[1].target).toBeNull();
  });

  it('keeps each file going where its own batch sent it', () => {
    const otherTarget = { comment: 'Second', folderId: 2 };
    const firstBatch = startBatch(
      { items: [item('a', { kind: 'ready' }), item('b', { kind: 'ready' })] },
      target
    );
    // The first file meets a conflict, then a second batch starts.
    const withConflict = applyOutcome(markUploading(firstBatch, 'a'), 'a', {
      kind: 'conflict',
      message: 'Taken'
    });
    const secondBatch = startBatch(
      { items: [...withConflict.items, item('c', { kind: 'ready' })] },
      otherTarget
    );
    const resolved = resolveConflict(secondBatch, 'a', 'overwrite');

    const targetOf = (id: string): unknown =>
      resolved.items.find((candidate) => candidate.id === id)?.target;
    expect(targetOf('a')).toEqual(target);
    expect(targetOf('b')).toEqual(target);
    expect(targetOf('c')).toEqual(otherTarget);
    expect(getItemsToStart(resolved, 3).map(({ id }) => id)).toEqual([
      'a',
      'b',
      'c'
    ]);
  });

  it('asks again on the conflicts of a batch started after a choice for all', () => {
    const skipped = resolveAllConflicts(
      state([{ kind: 'conflict' }, { kind: 'queued', overwrite: false }]),
      'skip'
    );
    const withLater = startBatch(
      { items: [...skipped.items, item('later', { kind: 'ready' })] },
      target
    );
    const conflict = { kind: 'conflict', message: 'Taken' } as const;
    const firstSettled = applyOutcome(
      markUploading(withLater, 'f1'),
      'f1',
      conflict
    );
    const afterConflicts = applyOutcome(
      markUploading(firstSettled, 'later'),
      'later',
      conflict
    );

    expect(statusOf(afterConflicts, 'f1')).toEqual({ kind: 'skipped' });
    expect(statusOf(afterConflicts, 'later')).toEqual({ kind: 'conflict' });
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
    ['ask', { kind: 'conflict' }],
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
  const conflict: UploadStatus = { kind: 'conflict' };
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
    // The file still on its way follows the same choice.
    expect(resolved.items[1].conflictPolicy).toBe('skip');
  });

  it('counts the files in conflict', () => {
    expect(getConflictCount(state([conflict, queued, conflict]))).toBe(2);
  });
});

describe('getAttentionCount', () => {
  it('counts the files in conflict and those failed', () => {
    expect(
      getAttentionCount(
        state([
          { kind: 'conflict' },
          { kind: 'failed', message: 'Refused' },
          { kind: 'uploading', overwrite: false, progress: 0.5 },
          { kind: 'uploaded', overwritten: false },
          { kind: 'refused', reason: 'type' }
        ])
      )
    ).toBe(2);
  });
});

describe('the end of a batch', () => {
  it('is reached once no file is on its way or waiting for a choice', () => {
    expect(
      isSettled(
        state([{ kind: 'uploaded', overwritten: false }, { kind: 'ready' }])
      )
    ).toBe(true);
    expect(isSettled(state([{ kind: 'conflict' }]))).toBe(false);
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
