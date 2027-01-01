import {
  automaticReloadInterval,
  canReloadAutomatically,
  isChunkLoadError,
  lastAutomaticReloadKey,
  reloadAutomatically
} from './chunkLoadError';

const createChunkLoadError = (message: string): Error =>
  Object.assign(new Error(message), { name: 'ChunkLoadError' });

const createStorage = (initialValues: Record<string, string> = {}): Storage => {
  const values = new Map(Object.entries(initialValues));

  return {
    clear: () => values.clear(),
    getItem: (key) => values.get(key) ?? null,
    key: (index) => [...values.keys()][index] ?? null,
    get length() {
      return values.size;
    },
    removeItem: (key) => {
      values.delete(key);
    },
    setItem: (key, value) => {
      values.set(key, value);
    }
  };
};

describe('isChunkLoadError', () => {
  it.each([
    ['a ChunkLoadError', createChunkLoadError('Loading chunk 6357 failed.')],
    [
      'a ChunkLoadError whatever its message',
      createChunkLoadError('Unexpected token')
    ],
    [
      'a failed JS chunk',
      new Error(
        'Loading chunk 6357 failed.\n(error: https://centreon/static/6357.js)'
      )
    ],
    ['a failed named chunk', new Error('Loading chunk vendors-ui failed.')],
    ['a failed CSS chunk', new Error('Loading CSS chunk 812 failed.')],
    [
      'a dynamic import failing in Chromium',
      new TypeError(
        'Failed to fetch dynamically imported module: https://centreon/static/main.js'
      )
    ],
    [
      'a dynamic import failing in Firefox',
      new TypeError('error loading dynamically imported module')
    ],
    [
      'a dynamic import failing in Safari',
      new TypeError('Importing a module script failed.')
    ],
    [
      'a missing module entry file',
      Object.assign(
        new Error(
          'Loading script failed.\n(missing: https://centreon/entry.js)'
        ),
        { name: 'ScriptExternalLoadError' }
      )
    ],
    [
      'a page served in place of a module entry file',
      new Error('Remote loaded successfully but map could not be found!')
    ],
    [
      'an error from another realm',
      { message: 'Loading chunk 12 failed.', name: 'Error' }
    ]
  ])('detects %s', (_, error) => {
    expect(isChunkLoadError(error as Error)).toBe(true);
  });

  it.each([
    ['an ordinary error', new Error('Cannot read properties of undefined')],
    ['an error that mentions chunks', new Error('Chunk size is too large')],
    ['a string', 'Loading chunk 6357 failed.'],
    ['null', null],
    ['undefined', undefined],
    ['an object without message', { status: 404 }]
  ])('does not detect %s', (_, error) => {
    expect(isChunkLoadError(error as Error)).toBe(false);
  });
});

describe('canReloadAutomatically', () => {
  const now = 1_700_000_000_000;

  it('allows a reload when none was recorded', () => {
    expect(canReloadAutomatically({ lastReloadAt: null, now })).toBe(true);
  });

  it('allows a reload when the recorded time is not a number', () => {
    expect(canReloadAutomatically({ lastReloadAt: 'garbage', now })).toBe(true);
  });

  it('prevents a reload within the interval of the last one', () => {
    expect(
      canReloadAutomatically({
        lastReloadAt: String(now - automaticReloadInterval + 1),
        now
      })
    ).toBe(false);
  });

  it('allows a reload once the interval has elapsed', () => {
    expect(
      canReloadAutomatically({
        lastReloadAt: String(now - automaticReloadInterval),
        now
      })
    ).toBe(true);
  });
});

describe('reloadAutomatically', () => {
  const now = 1_700_000_000_000;

  it('reloads the page and records the time of the reload', () => {
    const storage = createStorage();
    const reload = jest.fn();

    expect(
      reloadAutomatically({ getStorage: () => storage, now, reload })
    ).toBe(true);
    expect(reload).toHaveBeenCalledTimes(1);
    expect(storage.getItem(lastAutomaticReloadKey)).toBe(String(now));
  });

  it('does not reload twice within the interval', () => {
    const storage = createStorage();
    const reload = jest.fn();

    reloadAutomatically({ getStorage: () => storage, now, reload });

    expect(
      reloadAutomatically({
        getStorage: () => storage,
        now: now + automaticReloadInterval - 1,
        reload
      })
    ).toBe(false);
    expect(reload).toHaveBeenCalledTimes(1);
    expect(storage.getItem(lastAutomaticReloadKey)).toBe(String(now));
  });

  it('reloads again once the interval has elapsed', () => {
    const storage = createStorage({
      [lastAutomaticReloadKey]: String(now - automaticReloadInterval)
    });
    const reload = jest.fn();

    expect(
      reloadAutomatically({ getStorage: () => storage, now, reload })
    ).toBe(true);
    expect(reload).toHaveBeenCalledTimes(1);
  });

  it('does not reload when the session storage is unavailable', () => {
    const reload = jest.fn();

    expect(
      reloadAutomatically({
        getStorage: () => {
          throw new DOMException('Access denied', 'SecurityError');
        },
        now,
        reload
      })
    ).toBe(false);
    expect(reload).not.toHaveBeenCalled();
  });

  it('does not reload when the time of the reload cannot be recorded', () => {
    const storage = Object.assign(createStorage(), {
      setItem: () => {
        throw new DOMException('Quota exceeded', 'QuotaExceededError');
      }
    });
    const reload = jest.fn();

    expect(
      reloadAutomatically({ getStorage: () => storage, now, reload })
    ).toBe(false);
    expect(reload).not.toHaveBeenCalled();
  });
});
