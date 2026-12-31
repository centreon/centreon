import { isNil } from 'ramda';

import { pageReloader } from './utils';

// The messages browsers and bundlers give when a lazy chunk cannot be loaded,
// typically because a deployment replaced the static files of the build the
// tab is running.
const chunkLoadErrorMessages = [
  /Loading chunk [\w-]+ failed/i,
  /Loading CSS chunk [\w-]+ failed/i,
  /Failed to fetch dynamically imported module/i,
  /error loading dynamically imported module/i,
  /Importing a module script failed/i,
  // The entry file of a module, or the page served in its place.
  /Remote loaded successfully but .+ could not be found/i,
  /Loading script failed/i
];

export const lastAutomaticReloadKey = 'centreon-last-automatic-reload';

// The minimum delay between two automatic reloads: a chunk that still fails
// after a reload shows a message instead of reloading in a loop.
export const automaticReloadInterval = 30_000;

export const isChunkLoadError = (error: unknown): boolean => {
  if (isNil(error) || typeof error !== 'object') {
    return false;
  }

  const { name, message } = error as Partial<Error>;

  if (name === 'ChunkLoadError') {
    return true;
  }

  return (
    typeof message === 'string' &&
    chunkLoadErrorMessages.some((pattern) => pattern.test(message))
  );
};

interface CanReloadAutomaticallyProps {
  lastReloadAt: string | null;
  now: number;
}

export const canReloadAutomatically = ({
  lastReloadAt,
  now
}: CanReloadAutomaticallyProps): boolean => {
  const lastReloadTime = Number(lastReloadAt);

  if (isNil(lastReloadAt) || Number.isNaN(lastReloadTime)) {
    return true;
  }

  return now - lastReloadTime >= automaticReloadInterval;
};

interface ReloadAutomaticallyProps {
  getStorage?: () => Storage;
  now?: number;
  reload?: () => void;
}

// Reloads the page unless it was reloaded automatically less than
// `automaticReloadInterval` ago, and tells whether it did. Without a usable
// session storage, it never reloads: nothing would prevent a loop.
export const reloadAutomatically = ({
  getStorage = () => window.sessionStorage,
  now = Date.now(),
  reload = () => pageReloader.reload()
}: ReloadAutomaticallyProps = {}): boolean => {
  try {
    const storage = getStorage();

    if (
      !canReloadAutomatically({
        lastReloadAt: storage.getItem(lastAutomaticReloadKey),
        now
      })
    ) {
      return false;
    }

    storage.setItem(lastAutomaticReloadKey, String(now));
  } catch {
    return false;
  }

  reload();

  return true;
};
