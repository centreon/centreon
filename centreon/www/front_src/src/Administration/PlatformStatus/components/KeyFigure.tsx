import type { ReactElement } from 'react';

interface Props {
  detail?: string;
  // draws the attention to a figure that tells of a problem
  isProblem?: boolean;
  label: string;
  value: string;
}

// A figure that reads at a glance, and what it amounts to.
const KeyFigure = ({
  detail,
  isProblem = false,
  label,
  value
}: Props): ReactElement => (
  <div
    className={`flex flex-col gap-1 rounded-lg border border-solid border-l-4 bg-background-paper p-4 ${isProblem ? 'border-divider border-l-error-main' : 'border-divider border-l-success-main'}`}
  >
    <dt className="text-sm text-text-secondary">{label}</dt>
    <dd className="m-0 text-2xl font-medium">{value}</dd>
    {detail && <dd className="m-0 text-xs text-text-secondary">{detail}</dd>}
  </div>
);

export default KeyFigure;
