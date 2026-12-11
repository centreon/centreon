import ShieldOutlinedIcon from '@mui/icons-material/ShieldOutlined';
import { Box } from '@mui/material';

import type { ReactElement } from 'react';
import { Trans } from 'react-i18next';

import { linkStyle, resetParagraph } from '../styles';
import { labelSecurityNotice } from '../translatedLabels';

const securityPolicyUrl =
  'https://github.com/centreon/centreon/security/policy';

const SecurityNotice = (): ReactElement => {
  return (
    <Box sx={{ alignItems: 'center', display: 'flex', gap: 1.5 }}>
      <ShieldOutlinedIcon
        sx={{ color: 'success.main', flexShrink: 0, fontSize: '1.25rem' }}
      />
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
            policy: (
              // biome-ignore lint/a11y/useAnchorContent: Trans fills in the link text
              <a
                href={securityPolicyUrl}
                rel="noreferrer noopener"
                target="_blank"
              />
            )
          }}
          defaults={labelSecurityNotice}
        />
      </Box>
    </Box>
  );
};

export default SecurityNotice;
