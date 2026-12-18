import { type RefObject, useEffect, useRef, useState } from 'react';

/** The content width of the element `ref` is attached to, kept up to date as it resizes; 0 until measured. */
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
