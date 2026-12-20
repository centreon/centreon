import { Typography } from '@mui/material';

import type { ReactElement, ReactNode } from 'react';

interface Props {
  action?: ReactNode;
  description: string;
  title: string;
}

/** Shown in place of the graphs when none can be drawn: no host in the link, none found, or several answering. */
const HostGraphsMessage = ({
  action,
  description,
  title
}: Props): ReactElement => (
  <div className="mx-auto flex h-full max-w-xl flex-col items-center justify-center gap-3 text-center">
    <Typography component="h2" variant="h5">
      {title}
    </Typography>
    <Typography color="text.secondary" variant="body1">
      {description}
    </Typography>
    {action}
  </div>
);

export default HostGraphsMessage;
