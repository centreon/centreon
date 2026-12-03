import { Box } from '@mui/material';

import type { ReactElement, ReactNode } from 'react';
import { useTranslation } from 'react-i18next';

import { breakpoints, resetParagraph } from './styles';

interface Props {
  children: ReactNode;
  id: string;
  label: string;
  withTopDivider?: boolean;
}

const Row = ({
  id,
  label,
  children,
  withTopDivider = true
}: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <Box
      id={id}
      sx={{
        alignItems: 'center',
        borderTop: withTopDivider ? 1 : 0,
        borderTopColor: 'divider',
        columnGap: 3.5,
        display: 'grid',
        gridTemplateColumns: '1fr',
        py: 3,
        rowGap: 0.5,
        [breakpoints.md]: { gridTemplateColumns: '188px 1fr' }
      }}
    >
      <Box
        component="p"
        sx={{
          ...resetParagraph,
          color: 'text.primary',
          fontSize: '1rem',
          fontWeight: 500,
          lineHeight: 1.25
        }}
      >
        {t(label)}
      </Box>
      <div>{children}</div>
    </Box>
  );
};

export default Row;
