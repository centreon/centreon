import { Box } from '@mui/material';

import { useLocaleDateTimeFormat } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { resetParagraph } from '../styles';
import { labelMadeWithCare } from '../translatedLabels';

const Copyright = (): ReactElement => {
  const { t } = useTranslation();
  const { format } = useLocaleDateTimeFormat();

  const year = format({
    date: new Date(),
    formatString: 'YYYY'
  });

  return (
    <Box
      id="about-footer"
      sx={{
        '& p': resetParagraph,
        alignItems: 'center',
        color: 'text.secondary',
        display: 'flex',
        flexWrap: 'wrap',
        fontSize: '0.75rem',
        gap: 1,
        justifyContent: 'space-between',
        lineHeight: '1rem',
        mt: 3
      }}
    >
      <p>Copyright © 2005 - {year} Centreon</p>
      <p>{t(labelMadeWithCare)}</p>
    </Box>
  );
};

export default Copyright;
