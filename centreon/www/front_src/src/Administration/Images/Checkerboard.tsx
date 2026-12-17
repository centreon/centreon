import type { ReactElement, ReactNode } from 'react';

interface Props {
  children: ReactNode;
  className?: string;
}

// The squares drawn behind an image, so that its transparent parts show as
// such, in both themes: the divider and the paper colours.
const Checkerboard = ({ children, className = '' }: Props): ReactElement => (
  <span
    className={`flex items-center justify-center overflow-hidden rounded-sm bg-[image:repeating-conic-gradient(var(--color-divider)_0_25%,var(--color-background-paper)_0_50%)] bg-size-[--spacing(3)_--spacing(3)] ${className}`}
  >
    {children}
  </span>
);

export default Checkerboard;
