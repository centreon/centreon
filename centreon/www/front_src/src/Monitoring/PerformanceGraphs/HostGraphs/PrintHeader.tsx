import { Typography } from '@mui/material';

import { useLocaleDateTimeFormat } from '@centreon/ui';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import type { Period } from '../period';
import {
  labelExportedOn,
  labelHostGraphsTitle,
  labelPrintedAsShown
} from '../translatedLabels';

interface Props {
  hostLabel: string;
  /** Whether "Export to PDF" prints, every graph drawn; otherwise the browser's own print shows what is drawn. */
  isExporting: boolean;
  period: Period;
}

/** Only printed: which host, over which period, and when, since the page header is left out of the print. */
const PrintHeader = ({
  hostLabel,
  isExporting,
  period
}: Props): ReactElement => {
  const { t } = useTranslation();
  const { format } = useLocaleDateTimeFormat();

  return (
    <header className="hidden flex-col gap-1 pb-4 print:flex">
      <Typography component="h1" variant="h5">
        {t(labelHostGraphsTitle, {
          host: hostLabel,
          // React escapes the text: i18next escaping it too would show "&#x2F;" for a "/" in the name
          interpolation: { escapeValue: false }
        })}
      </Typography>
      <Typography variant="body1">
        {`${format({ date: period.start, formatString: 'lll' })} – ${format({ date: period.end, formatString: 'lll' })}`}
      </Typography>
      <Typography color="text.secondary" variant="body2">
        {t(labelExportedOn, {
          date: format({ date: new Date(), formatString: 'lll' }),
          interpolation: { escapeValue: false }
        })}
      </Typography>
      {!isExporting && (
        <Typography color="text.secondary" variant="body2">
          {t(labelPrintedAsShown)}
        </Typography>
      )}
    </header>
  );
};

export default PrintHeader;
