import { type RefObject, useEffect, useRef, useState } from 'react';

/** The width of an element, kept up to date as it resizes. */
const useWidth = (): {
  ref: RefObject<HTMLDivElement | null>;
  width: number;
} => {
  const ref = useRef<HTMLDivElement>(null);
  const [width, setWidth] = useState(0);

  useEffect(() => {
    const element = ref.current;
    if (!element) {
      return undefined;
    }
    const observer = new ResizeObserver(([entry]) =>
      setWidth(entry.contentRect.width)
    );
    observer.observe(element);

    return (): void => observer.disconnect();
  }, []);

  return { ref, width };
};

export default useWidth;
