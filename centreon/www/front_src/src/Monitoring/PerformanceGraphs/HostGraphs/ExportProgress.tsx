import {
  Dialog,
  DialogActions,
  DialogContent,
  LinearProgress,
  Typography
} from '@mui/material';

import { Button } from '@centreon/ui/components';

import { type ReactElement, useId } from 'react';
import { useTranslation } from 'react-i18next';

import {
  labelCancel,
  labelExportToPdf,
  labelPreparingExport
} from '../translatedLabels';

interface Props {
  count: number;
  onCancel: () => void;
  total: number;
}

/** While every graph is drawn for printing: how far along it is, and a way out. */
const ExportProgress = ({ count, onCancel, total }: Props): ReactElement => {
  const { t } = useTranslation();
  const titleId = useId();
  const label = t(labelPreparingExport, { count, total });

  return (
    <Dialog aria-labelledby={titleId} open>
      <DialogContent className="flex w-96 flex-col gap-3">
        <Typography component="h2" id={titleId} variant="h6">
          {t(labelExportToPdf)}
        </Typography>
        <Typography variant="body2">{label}</Typography>
        <LinearProgress
          aria-label={label}
          value={total === 0 ? 100 : (count / total) * 100}
          variant="determinate"
        />
      </DialogContent>
      <DialogActions>
        <Button onClick={onCancel} size="small" variant="ghost">
          {t(labelCancel)}
        </Button>
      </DialogActions>
    </Dialog>
  );
};

export default ExportProgress;
