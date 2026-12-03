import { Box } from '@mui/material';

import type { ReactElement } from 'react';
import { Trans } from 'react-i18next';

import { linkStyle, resetParagraph } from '../styles';
import { labelContributorsNotice } from '../translatedLabels';

const contributorsGraphUrl =
  'https://github.com/centreon/centreon/graphs/contributors';

const Credits = (): ReactElement => {
  return (
    <div>
      <Box
        component="p"
        sx={{
          ...resetParagraph,
          '& a': linkStyle,
          fontSize: '0.875rem',
          lineHeight: '1.25rem'
        }}
      >
        <Trans
          components={{
            contributors: (
              // biome-ignore lint/a11y/useAnchorContent: Trans fills in the link text
              <a
                href={contributorsGraphUrl}
                rel="noreferrer noopener"
                target="_blank"
              />
            )
          }}
          defaults={labelContributorsNotice}
        />
      </Box>
    </div>
  );
};

export default Credits;
