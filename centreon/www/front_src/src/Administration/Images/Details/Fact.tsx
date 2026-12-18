import type { ReactElement, ReactNode } from 'react';

interface Props {
  children: ReactNode;
  label: string;
}

// A line of the image's details: its label, then its value.
const Fact = ({ children, label }: Props): ReactElement => (
  <div className="grid grid-cols-[--spacing(32)_1fr] items-baseline gap-3">
    <dt className="text-sm text-text-secondary">{label}</dt>
    <dd className="m-0 min-w-0 break-words text-text-primary">{children}</dd>
  </div>
);

export default Fact;
