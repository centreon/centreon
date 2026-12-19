import { Typography } from '@mui/material';

import type { InputPropsWithoutGroup } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

// A line of help between fields, its text the input's label.
const Hint = ({ label }: InputPropsWithoutGroup): ReactElement => {
  const { t } = useTranslation();

  return (
    <Typography color="textSecondary" variant="body2">
      {t(label)}
    </Typography>
  );
};

export default Hint;
