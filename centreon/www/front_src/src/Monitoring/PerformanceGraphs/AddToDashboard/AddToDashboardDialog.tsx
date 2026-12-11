import {
  Alert,
  FormControlLabel,
  Radio,
  RadioGroup,
  Typography
} from '@mui/material';

import {
  Method,
  type ResponseError,
  type SelectEntry,
  SingleAutocompleteField,
  TextField,
  useFetchQuery,
  useMutationQuery,
  useSnackbar
} from '@centreon/ui';
import { Button, Modal } from '@centreon/ui/components';
import { userAtom } from '@centreon/ui-context';

import { useAtomValue } from 'jotai';
import { type FormEvent, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router';
import type { JsonDecoder } from 'ts.data.json';

import {
  getDashboardEditionPath,
  requestWidgetAddition
} from '../../../Dashboards/SingleInstancePage/Dashboard/widgetFromNavigation';
import { createdDashboardDecoder, dashboardsDecoder } from '../api/decoders';
import { dashboardsEndpoint, getDashboardsEndpoint } from '../api/endpoints';
import {
  fetchMetricsOnHostsByName,
  MetricsRequestError,
  TooManyMetricsError
} from '../api/fetchMetrics';
import {
  displayAtom,
  periodAtom,
  selectedMetricsAtom,
  showThresholdsAtom
} from '../atoms';
import { getMainType, hasBars } from '../Display/display';
import { chartTypeOptions } from '../Display/options';
import useDebouncedValue from '../Picker/useDebouncedValue';
import {
  labelAdd,
  labelAddToDashboard,
  labelAddToDashboardDescription,
  labelCancel,
  labelDashboard,
  labelDashboardDrawsAlike,
  labelExistingDashboard,
  labelName,
  labelNewDashboard,
  labelNoEditableDashboard,
  labelSomethingWentWrong,
  labelTooManyMetricsForDashboard
} from '../translatedLabels';
import { toGraphWidget } from './toGraphWidget';

/**
 * Beyond this many metrics of one name on the selected hosts, listing them for the exclusions of toGraphWidget would
 * take too many requests: the user is asked to narrow the selection instead.
 */
const maxMetricsPerName = 2000;

interface Props {
  onClose: () => void;
  title: string;
}

/** The mutation resolves, rather than rejects, with a ResponseError when the request fails. */
const isError = <T,>(value: T | ResponseError): value is ResponseError =>
  (value as ResponseError).isError === true;

/** The payload creating an empty dashboard, refreshed with the global setting. */
interface NewDashboard {
  description: null;
  name: string;
  panels: [];
  refresh: { interval: null; type: 'global' };
}

/**
 * The "Add to dashboard" dialog: picks a dashboard the user may edit, or names a new one (created at once, empty),
 * then opens it in edit mode with the chart on display added as a graph widget; the user saves the dashboard to keep
 * the widget. The widget is handed over through session storage (requestWidgetAddition), since the dashboard page
 * cannot receive router state. Warns first when the widget cannot look like the chart.
 */
const AddToDashboardDialog = ({ onClose, title }: Props): JSX.Element => {
  const { t } = useTranslation();
  const navigate = useNavigate();
  const { showErrorMessage } = useSnackbar();
  const { dashboard: rights } = useAtomValue(userAtom);
  const metrics = useAtomValue(selectedMetricsAtom);
  const period = useAtomValue(periodAtom);
  const showThresholds = useAtomValue(showThresholdsAtom);
  const display = useAtomValue(displayAtom);
  const metricIds = metrics.map(({ id }) => id);
  const mainType = getMainType(display, metricIds);
  // the widget has neither per-curve styles nor sampling intervals, while bars here are always sampled
  const looksDifferent =
    mainType.isMixed ||
    display.interval !== 'auto' ||
    hasBars(display, metricIds);

  const [target, setTarget] = useState<'existing' | 'new'>('existing');
  const [dashboard, setDashboard] = useState<SelectEntry | null>(null);
  const [newName, setNewName] = useState(title);
  const [isWorking, setIsWorking] = useState(false);
  const [search, setSearch] = useState('');
  const debouncedSearch = useDebouncedValue(search);

  const { data, isLoading } = useFetchQuery<{
    result: Array<{ id: number; name: string; own_role: string }>;
  }>({
    decoder: dashboardsDecoder,
    getEndpoint: () => getDashboardsEndpoint(debouncedSearch),
    getQueryKey: () => [
      'performance-graphs',
      'editable-dashboards',
      debouncedSearch
    ]
  });

  // the rule of the dashboard library: an editor of the dashboard, or a manager of all of them
  const editableDashboards = (data?.result ?? [])
    .filter(
      ({ own_role }) =>
        rights?.manageAllDashboards ||
        (rights?.createDashboards && own_role === 'editor')
    )
    .map(({ id, name }) => ({ id, name }));
  // a search that finds nothing still leaves the choice of an existing dashboard
  const hasEditableDashboard =
    editableDashboards.length > 0 || debouncedSearch !== '';
  const actualTarget = hasEditableDashboard ? target : 'new';

  // useMutationQuery types the payload and the response alike: the payload is the new dashboard, the response its id
  const createDashboard = useMutationQuery<
    { id: number } | NewDashboard,
    undefined
  >({
    decoder: createdDashboardDecoder as JsonDecoder.Decoder<
      { id: number } | NewDashboard
    >,
    getEndpoint: () => dashboardsEndpoint,
    method: Method.POST
  });

  const getDashboardId = async (): Promise<number | null> => {
    if (actualTarget === 'existing') {
      return dashboard ? Number(dashboard.id) : null;
    }

    const created = await createDashboard.mutateAsync({
      payload: {
        description: null,
        name: newName.trim(),
        panels: [],
        refresh: { interval: null, type: 'global' }
      }
    });

    // a failed request has shown its error in a snackbar; a successful one was decoded by createdDashboardDecoder
    return isError(created) ? null : (created as { id: number }).id;
  };

  const submit = async (event: FormEvent): Promise<void> => {
    event.preventDefault();
    if (!period) {
      return;
    }
    setIsWorking(true);

    try {
      // the metrics of the same names on the same hosts, which the widget would draw too unless excluded
      const candidates = await fetchMetricsOnHostsByName({
        hostIds: [...new Set(metrics.map(({ hostId }) => hostId))],
        limit: maxMetricsPerName,
        names: metrics.map(({ name }) => name)
      });
      const dashboardId = await getDashboardId();

      if (dashboardId === null) {
        setIsWorking(false);

        return;
      }

      requestWidgetAddition({
        dashboardId,
        widget: toGraphWidget({
          candidates,
          display,
          metrics,
          period,
          showThresholds,
          title
        })
      });
      navigate(getDashboardEditionPath(dashboardId));
    } catch (error) {
      // the API tells why the metrics could not be listed; anything else is a bug
      if (error instanceof TooManyMetricsError) {
        showErrorMessage(t(labelTooManyMetricsForDashboard));
      } else if (error instanceof MetricsRequestError) {
        showErrorMessage(error.message);
      } else {
        // biome-ignore lint/suspicious/noConsole: a bug, logged for whoever reports it
        console.error(error);
        showErrorMessage(t(labelSomethingWentWrong));
      }
      setIsWorking(false);
    }
  };

  const canSubmit =
    !isWorking &&
    (actualTarget === 'existing' ? dashboard !== null : newName.trim() !== '');

  return (
    <Modal onClose={onClose} open size="medium">
      <Modal.Header>{t(labelAddToDashboard)}</Modal.Header>
      <form onSubmit={submit}>
        <Modal.Body>
          <div className="flex flex-col gap-4 pt-2">
            <Typography color="text.secondary" variant="body2">
              {t(labelAddToDashboardDescription)}
            </Typography>
            {looksDifferent && (
              <Alert severity="info">
                {t(labelDashboardDrawsAlike, {
                  type: t(chartTypeOptions[mainType.type].label)
                })}
              </Alert>
            )}
            {!isLoading && !hasEditableDashboard && (
              <Typography variant="body2">
                {t(labelNoEditableDashboard)}
              </Typography>
            )}
            {hasEditableDashboard && (
              <RadioGroup
                onChange={(_event, value): void =>
                  setTarget(value as 'existing' | 'new')
                }
                row
                value={actualTarget}
              >
                <FormControlLabel
                  control={<Radio size="small" />}
                  label={t(labelExistingDashboard)}
                  value="existing"
                />
                <FormControlLabel
                  control={<Radio size="small" />}
                  label={t(labelNewDashboard)}
                  value="new"
                />
              </RadioGroup>
            )}
            {actualTarget === 'existing' ? (
              <SingleAutocompleteField
                dataTestId="target-dashboard"
                label={t(labelDashboard)}
                loading={isLoading}
                onChange={(_event, value): void =>
                  setDashboard(value as SelectEntry | null)
                }
                onTextChange={(event): void => setSearch(event.target.value)}
                options={editableDashboards}
                value={dashboard}
              />
            ) : (
              <TextField
                dataTestId="new-dashboard-name"
                fullWidth
                label={t(labelName)}
                onChange={(event): void => setNewName(event.target.value)}
                required
                slotProps={{ htmlInput: { maxLength: 200 } }}
                value={newName}
              />
            )}
          </div>
        </Modal.Body>
        <Modal.Actions>
          <Button onClick={onClose} size="small" variant="ghost">
            {t(labelCancel)}
          </Button>
          <Button
            disabled={!canSubmit}
            size="small"
            type="submit"
            variant="primary"
          >
            {t(labelAdd)}
          </Button>
        </Modal.Actions>
      </form>
    </Modal>
  );
};

export default AddToDashboardDialog;
