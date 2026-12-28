import { Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

interface Props {
  label: string;
}

const Title = ({ label }: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <Typography className="mb-2 text-base font-bold" variant="h6">
      {t(label)}
    </Typography>
  );
};

export default Title;
