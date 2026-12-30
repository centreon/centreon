import { Box, Typography } from '@mui/material';

import type { ReactElement } from 'react';

type PageHeaderMessageProps = {
  message: string;
};

const PageHeaderMessage = ({
  message
}: PageHeaderMessageProps): ReactElement => (
  <Box className="flex items-center gap-2 text-warning-main">
    {message && (
      <>
        <Box className="flex size-7 items-center justify-center rounded-full bg-warning-main/70">
          <Box className="flex size-5 items-center justify-center rounded-full bg-warning-main text-white">
            !
          </Box>
        </Box>
        <Typography aria-label="page header message" variant="h6">
          {message}
        </Typography>
      </>
    )}
  </Box>
);

export { PageHeaderMessage };
