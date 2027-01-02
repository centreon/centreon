import { Typography } from '@mui/material';

import type { ReactElement, ReactNode } from 'react';

interface Props {
  // on the right of the title
  action?: ReactNode;
  children: ReactNode;
  title: string;
}

const Card = ({ action, children, title }: Props): ReactElement => (
  <section
    aria-label={title}
    className="flex min-w-0 flex-col gap-4 rounded-lg border border-solid border-divider bg-background-paper p-4"
  >
    <div className="flex flex-wrap items-center justify-between gap-2">
      <Typography component="h2" variant="h6">
        {title}
      </Typography>
      {action}
    </div>
    {children}
  </section>
);

export default Card;
