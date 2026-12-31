import type { ReactElement } from 'react';

interface Props {
  // draws the attention to a figure that tells of a problem
  isProblem?: boolean;
  label: string;
  value: string;
}

// A figure that reads at a glance.
const KeyFigure = ({
  isProblem = false,
  label,
  value
}: Props): ReactElement => (
  <div
    className={`flex flex-col gap-1 rounded-lg border border-solid border-divider border-l-4 bg-background-paper p-4 ${isProblem ? 'border-l-error-main' : 'border-l-success-main'}`}
  >
    <dt className="text-sm text-text-secondary">{label}</dt>
    <dd className="m-0 text-2xl font-medium tabular-nums">{value}</dd>
  </div>
);

export default KeyFigure;
