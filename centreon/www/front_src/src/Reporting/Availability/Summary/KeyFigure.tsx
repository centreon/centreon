import type { ReactElement } from 'react';

// A figure of a report that reads at a glance, and what it amounts to.
const KeyFigure = ({
  detail,
  label,
  value
}: {
  detail?: string;
  label: string;
  value: string;
}): ReactElement => (
  <div className="flex flex-col gap-1 rounded-lg bg-background-widget p-3">
    <dt className="text-sm text-text-secondary">{label}</dt>
    <dd className="m-0 text-xl font-medium">{value}</dd>
    {detail && <dd className="m-0 text-xs text-text-secondary">{detail}</dd>}
  </div>
);

export default KeyFigure;
