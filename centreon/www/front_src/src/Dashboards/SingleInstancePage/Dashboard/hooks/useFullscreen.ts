import { useEffect, useState } from 'react';

interface UseFullscreenState {
  isFullscreen: boolean;
  toggleFullscreen: () => void;
}

// Puts the element with the given id in fullscreen, or leaves fullscreen.
export const useFullscreen = (elementId: string): UseFullscreenState => {
  const [isFullscreen, setIsFullscreen] = useState(() =>
    Boolean(document.fullscreenElement)
  );

  useEffect(() => {
    const onFullscreenChange = (): void => {
      setIsFullscreen(Boolean(document.fullscreenElement));
    };

    document.addEventListener('fullscreenchange', onFullscreenChange);

    return () =>
      document.removeEventListener('fullscreenchange', onFullscreenChange);
  }, []);

  const toggleFullscreen = (): void => {
    if (document.fullscreenElement) {
      document.exitFullscreen?.();

      return;
    }

    document.getElementById(elementId)?.requestFullscreen?.();
  };

  return { isFullscreen, toggleFullscreen };
};
