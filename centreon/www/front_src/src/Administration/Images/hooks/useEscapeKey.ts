import { useEffect } from 'react';

// Calls `onEscape` when Escape is pressed while `isActive`. A dialog or a
// menu open above handles its own Escape and stops it there, so only an
// Escape meant for the page reaches this one.
export const useEscapeKey = ({
  isActive,
  onEscape
}: {
  isActive: boolean;
  onEscape: () => void;
}): void => {
  useEffect(() => {
    if (!isActive) {
      return undefined;
    }

    const handleKeyDown = (event: KeyboardEvent): void => {
      if (event.key === 'Escape' && !event.defaultPrevented) {
        onEscape();
      }
    };

    document.addEventListener('keydown', handleKeyDown);

    return () => document.removeEventListener('keydown', handleKeyDown);
  }, [isActive, onEscape]);
};
