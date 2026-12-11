import BookmarkAddOutlinedIcon from '@mui/icons-material/BookmarkAddOutlined';
import DashboardCustomizeOutlinedIcon from '@mui/icons-material/DashboardCustomizeOutlined';
import QueryStatsIcon from '@mui/icons-material/QueryStats';
import { FormControlLabel } from '@mui/material';

import { Button, Switch } from '@centreon/ui/components';
import { userAtom } from '@centreon/ui-context';

import { useAtom, useAtomValue, useSetAtom } from 'jotai';
import { useState } from 'react';
import { useTranslation } from 'react-i18next';

import AddToDashboardDialog from '../AddToDashboard/AddToDashboardDialog';
import { isTrendsViewAtom, showThresholdsAtom } from '../atoms';
import DisplayMenu from '../Display/DisplayMenu';
import SaveGraphDialog from '../SavedGraphs/SaveGraphDialog';
import {
  labelAddToDashboard,
  labelAnalyzeTrends,
  labelSave,
  labelShowThresholds
} from '../translatedLabels';

interface Props {
  /** The length of the period on display, which decides the intervals the display menu offers. */
  periodSeconds: number;
  /** The chart title, proposed as the name of the saved graph or the widget. */
  title: string;
}

/** Shows or hides the threshold lines; shared with the trends view, and saved with the graph. */
export const ThresholdsSwitch = (): JSX.Element => {
  const { t } = useTranslation();
  const [showThresholds, setShowThresholds] = useAtom(showThresholdsAtom);

  return (
    <FormControlLabel
      className="m-0 shrink-0 gap-1"
      control={
        <Switch
          checked={showThresholds}
          onChange={(_event, checked): void => setShowThresholds(checked)}
          size="small"
        />
      }
      label={t(labelShowThresholds)}
      slotProps={{ typography: { variant: 'body2' } }}
    />
  );
};

/**
 * The toolbar of the chart: thresholds, display menu, trends view, save, and add to a dashboard. The dialogs are
 * mounted only while open, so that each opening starts from the current chart.
 */
const ChartActions = ({ title, periodSeconds }: Props): JSX.Element => {
  const { t } = useTranslation();
  const { dashboard } = useAtomValue(userAtom);
  const setIsTrendsView = useSetAtom(isTrendsViewAtom);
  const [openDialog, setOpenDialog] = useState<'save' | 'dashboard' | null>(
    null
  );

  // the right the dashboard library asks to create a dashboard or edit one: without it, the dialog could do nothing
  const canAddToDashboard = Boolean(
    dashboard?.createDashboards || dashboard?.manageAllDashboards
  );
  const close = (): void => setOpenDialog(null);

  return (
    <div className="flex shrink-0 flex-wrap items-center justify-end gap-2">
      <ThresholdsSwitch />
      <DisplayMenu periodSeconds={periodSeconds} />
      <Button
        icon={<QueryStatsIcon />}
        iconVariant="start"
        onClick={(): void => setIsTrendsView(true)}
        size="small"
        variant="secondary"
      >
        {t(labelAnalyzeTrends)}
      </Button>
      <Button
        icon={<BookmarkAddOutlinedIcon />}
        iconVariant="start"
        onClick={(): void => setOpenDialog('save')}
        size="small"
        variant="secondary"
      >
        {t(labelSave)}
      </Button>
      {canAddToDashboard && (
        <Button
          icon={<DashboardCustomizeOutlinedIcon />}
          iconVariant="start"
          onClick={(): void => setOpenDialog('dashboard')}
          size="small"
          variant="primary"
        >
          {t(labelAddToDashboard)}
        </Button>
      )}
      {openDialog === 'save' && (
        <SaveGraphDialog defaultName={title} onClose={close} />
      )}
      {openDialog === 'dashboard' && (
        <AddToDashboardDialog onClose={close} title={title} />
      )}
    </div>
  );
};

export default ChartActions;
