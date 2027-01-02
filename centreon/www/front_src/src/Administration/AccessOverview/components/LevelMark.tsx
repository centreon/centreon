import type { ReactElement } from 'react';

import type { AccessLevel } from '../access';

const heights: Record<AccessLevel, string> = {
  none: 'h-0',
  read: 'h-1/2',
  write: 'h-full'
};

// Full, half or empty: told without the help of a color. What it means is
// written next to it, or given by its label.
const LevelMark = ({
  label,
  level
}: {
  label?: string;
  level: AccessLevel;
}): ReactElement => {
  const mark = (
    <span
      aria-hidden
      className="inline-flex size-5 shrink-0 items-end overflow-hidden rounded border border-solid border-text-secondary align-middle"
    >
      <span className={`block w-full bg-primary-main ${heights[level]}`} />
    </span>
  );

  return label === undefined ? (
    mark
  ) : (
    <span aria-label={label} role="img" title={label}>
      {mark}
    </span>
  );
};

export default LevelMark;
