import { useFullscreen as useAppFullscreen } from '@centreon/ui';

import { useEffect, useRef } from 'react';

interface UseFullscreenState {
  isFullscreen: boolean;
  toggleFullscreen: () => void;
}

// The app-wide fullscreen mode, the one of the F key: the whole document goes
// fullscreen and the app hides its menu and header. Menus, tooltips and
// dialogs, rendered at the end of the body, thus stay visible.
export const useFullscreen = (): UseFullscreenState => {
  const {
    exitFullscreen,
    isFullscreenActivated,
    resetVariables,
    toggleFullscreen
  } = useAppFullscreen();

  const hasEnteredFullscreenRef = useRef(false);
  const exitFullscreenRef = useRef(exitFullscreen);
  exitFullscreenRef.current = exitFullscreen;

  useEffect(() => {
    // Escape leaves fullscreen without going through the toggle. The
    // fullscreen the dashboard entered is over: a later one is not its own.
    const onFullscreenChange = (): void => {
      if (!document.fullscreenElement) {
        hasEnteredFullscreenRef.current = false;
        resetVariables();
      }
    };

    document.addEventListener('fullscreenchange', onFullscreenChange);

    return () =>
      document.removeEventListener('fullscreenchange', onFullscreenChange);
  }, [resetVariables]);

  // Leaving the dashboard leaves the fullscreen it entered.
  useEffect(
    () => () => {
      if (hasEnteredFullscreenRef.current && document.fullscreenElement) {
        exitFullscreenRef.current();
      }
    },
    []
  );

  return {
    isFullscreen: isFullscreenActivated,
    toggleFullscreen: (): void => {
      hasEnteredFullscreenRef.current = !isFullscreenActivated;
      toggleFullscreen(document.body);
    }
  };
};
