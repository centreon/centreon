import { Typography } from '@mui/material';

import type { ReactElement, ReactNode } from 'react';

interface Props {
  // on the right of the title
  actions?: ReactNode;
  children: ReactNode;
  description?: ReactNode;
  title: string;
}

// A titled part of a report.
const Section = ({
  actions,
  children,
  description,
  title
}: Props): ReactElement => (
  <section
    aria-label={title}
    className="flex flex-col gap-4 rounded-lg border border-solid border-divider bg-background-paper p-4"
  >
    <div className="flex flex-wrap items-center justify-between gap-2">
      <div>
        <Typography component="h2" variant="h6">
          {title}
        </Typography>
        {description && (
          <Typography
            className="text-text-secondary"
            component="div"
            variant="body2"
          >
            {description}
          </Typography>
        )}
      </div>
      {actions}
    </div>
    {children}
  </section>
);

export default Section;
