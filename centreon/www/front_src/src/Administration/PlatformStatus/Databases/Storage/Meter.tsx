import type { ReactElement } from 'react';

interface Props {
  isHigh?: boolean;
  // from 0 to 1
  share: number;
}

// The share its text tells, as a bar.
const Meter = ({ isHigh = false, share }: Props): ReactElement => (
  <div
    aria-hidden
    className="h-2 overflow-hidden rounded-full bg-background-panel"
  >
    <div
      className={`h-full rounded-full transition-[width] duration-700 motion-reduce:transition-none ${isHigh ? 'bg-error-main' : 'bg-[#257de0] dark:bg-[#338ced]'}`}
      style={{ width: `${Math.min(1, share) * 100}%` }}
    />
  </div>
);

export default Meter;
