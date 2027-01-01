import {
  federatedModulesAtom,
  federatedWidgetsAtom
} from '@centreon/ui-context';

import { useQueryClient } from '@tanstack/react-query';
import { useAtomValue } from 'jotai';
import { equals } from 'ramda';
import { useCallback, useEffect, useRef } from 'react';
import { useLocation } from 'react-router';

import { isNewVersionServed, type LoadedVersion } from './isNewVersionServed';

export const checkInterval = 5 * 60 * 1000;

const reloadPage = (): void => window.location.reload();

// A tab left open during an update keeps running the former version, whose files
// may be gone. The new one is loaded when the user opens another page: never
// while a page is in use, as a form could be open.
export const useReloadOnNewVersion = (reload = reloadPage): void => {
  const { pathname } = useLocation();
  const queryClient = useQueryClient();
  const modules = useAtomValue(federatedModulesAtom);
  const widgets = useAtomValue(federatedWidgetsAtom);

  const loadedVersionRef = useRef<LoadedVersion>({ modules, widgets });
  loadedVersionRef.current = { modules, widgets } as LoadedVersion;

  const lastPathnameRef = useRef(pathname);
  const lastCheckRef = useRef(Date.now());
  const isNewVersionAvailableRef = useRef(false);

  const check = useCallback(async (): Promise<void> => {
    if (
      isNewVersionAvailableRef.current ||
      Date.now() - lastCheckRef.current < checkInterval
    ) {
      return;
    }

    lastCheckRef.current = Date.now();
    isNewVersionAvailableRef.current = await isNewVersionServed(
      loadedVersionRef.current
    );
  }, []);

  useEffect(() => {
    if (equals(lastPathnameRef.current, pathname)) {
      return;
    }

    lastPathnameRef.current = pathname;

    // A reload would leave the full screen, or cancel what the former page is
    // still saving: the next change of page will do.
    const canReload =
      !document.fullscreenElement && equals(queryClient.isMutating(), 0);

    if (isNewVersionAvailableRef.current && canReload) {
      reload();

      return;
    }

    check();
  }, [pathname]);

  useEffect(() => {
    const checkWhenVisible = (): void => {
      if (!document.hidden) {
        check();
      }
    };

    document.addEventListener('visibilitychange', checkWhenVisible);

    return () => {
      document.removeEventListener('visibilitychange', checkWhenVisible);
    };
  }, []);
};
