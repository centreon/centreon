import { Typography } from '@mui/material';

import { useLocaleDateTimeFormat } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { Period } from '../period';
import { labelExportedOn, labelHostGraphsTitle } from '../translatedLabels';

interface Props {
  hostLabel: string;
  period: Period;
}

/** Only printed: which host, over which period, and when, since the page header is left out of the print. */
const PrintHeader = ({ hostLabel, period }: Props): ReactElement => {
  const { t } = useTranslation();
  const { format } = useLocaleDateTimeFormat();

  return (
    <header className="hidden flex-col gap-1 pb-4 print:flex">
      <Typography component="h1" variant="h5">
        {t(labelHostGraphsTitle, { host: hostLabel })}
      </Typography>
      <Typography variant="body1">
        {`${format({ date: period.start, formatString: 'lll' })} – ${format({ date: period.end, formatString: 'lll' })}`}
      </Typography>
      <Typography color="text.secondary" variant="body2">
        {t(labelExportedOn, {
          date: format({ date: new Date(), formatString: 'lll' })
        })}
      </Typography>
    </header>
  );
};

export default PrintHeader;
