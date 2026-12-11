// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import LaunchIcon from '@mui/icons-material/Launch';
import SaveAsImageIcon from '@mui/icons-material/SaveAlt';
import {
  alpha,
  Divider,
  Menu,
  MenuItem,
  Typography,
  useTheme
} from '@mui/material';

import {
  ContentWithCircularLoading,
  IconButton,
  useLocaleDateTimeFormat
} from '@centreon/ui';

import { useAtomValue } from 'jotai';
import { isNil } from 'ramda';
import { type MouseEvent, type MutableRefObject, useState } from 'react';
import { useTranslation } from 'react-i18next';
import { useNavigate } from 'react-router';
import { makeStyles } from 'tss-react/mui';

import { useIsPageAllowed } from '../../../Configuration/useIsPageAllowed';
import FederatedComponent from '../../../components/FederatedComponents';
import {
  getPerformanceGraphsUrl,
  performanceGraphsPath
} from '../../../Monitoring/PerformanceGraphs/deepLink';
import { selectedResourceDetailsEndpointDerivedAtom } from '../../Details/detailsAtoms';
import type { ResourceDetails } from '../../Details/models';
import type { TimelineEvent } from '../../Details/tabs/Timeline/models';
import memoizeComponent from '../../memoizedComponent';
import { type Resource, ResourceType } from '../../models';
import {
  labelCSV,
  labelExport,
  labelExportAs,
  labelPerformancePage,
  labelPNGAsDisplayed,
  labelPNGMediumSize,
  labelPNGSmallSize
} from '../../translatedLabels';
import exportToPng from './ExportableGraphWithTimeline/exportToPng';

interface Props {
  end: string;
  performanceGraphRef?: MutableRefObject<HTMLDivElement>;
  resource?: Resource | ResourceDetails;
  start: string;
  timeline?: Array<TimelineEvent>;
}

const useStyles = makeStyles()((theme) => ({
  buttonGroup: {
    alignItems: 'center',
    columnGap: theme.spacing(1),
    display: 'flex',
    justifyContent: 'flex-end',
    paddingRight: theme.spacing(1)
  },
  exportAs: {
    '&:hover': {
      backgroundColor: 'transparent'
    },
    cursor: 'auto'
  },
  menu: {
    width: theme.spacing(22)
  },
  menuHeader: {
    color: theme.palette.primary.main,
    fontWeight: theme.typography.fontWeightBold
  },
  menuItem: {
    color: alpha(theme.palette.text.primary, 0.7),
    fontWeight: theme.typography.fontWeightRegular
  }
}));

const GraphActions = ({
  resource,
  timeline,
  performanceGraphRef,
  end,
  start
}: Props): JSX.Element | null => {
  const { classes } = useStyles();
  const theme = useTheme();
  const { t } = useTranslation();
  const [menuAnchor, setMenuAnchor] = useState<Element | null>(null);
  const [exporting, setExporting] = useState<boolean>(false);

  const { format } = useLocaleDateTimeFormat();
  const navigate = useNavigate();

  const isNewPerformancePageAllowed = useIsPageAllowed(performanceGraphsPath);
  const resourceDetailsEndPoint = useAtomValue(
    selectedResourceDetailsEndpointDerivedAtom
  );

  const openSizeExportMenu = (event: MouseEvent<HTMLButtonElement>): void => {
    setMenuAnchor(event.currentTarget);
  };
  const closeSizeExportMenu = (): void => {
    setMenuAnchor(null);
  };

  const graphToCsvEndpoint = `${resource?.links?.endpoints.performance_graph}/download?start_date=${start}&end_date=${end}`;

  const exportToCsv = (): void => {
    window.open(graphToCsvEndpoint, 'noopener', 'noreferrer');
  };

  const goToPerformancePage = (): void => {
    // The React page draws regular services; meta services are left to the legacy page.
    if (
      isNewPerformancePageAllowed &&
      resource?.type !== ResourceType.metaservice
    ) {
      navigate(
        getPerformanceGraphsUrl({
          end: new Date(end),
          hostName: resource?.parent?.name,
          serviceName: resource?.name,
          start: new Date(start)
        })
      );

      return;
    }

    const startTimestamp = format({
      date: start,
      formatString: 'X'
    });
    const endTimestamp = format({
      date: end,
      formatString: 'X'
    });
    const svcId =
      resource?.type === ResourceType.metaservice
        ? `_Module_Meta;meta_${resource?.id}`
        : `${resource?.parent?.name};${resource?.name}`;

    const urlParameters = (): string => {
      const params = new URLSearchParams({
        end: endTimestamp,
        mode: '0',
        start: startTimestamp,
        svc_id: svcId
      });

      return params.toString();
    };

    navigate(`/main.php?p=204&${urlParameters()}`);
  };

  const convertToPng = (ratio: number): void => {
    if (!performanceGraphRef) {
      return;
    }
    setMenuAnchor(null);
    setExporting(true);
    exportToPng({
      backgroundColor: theme.palette.background.paper,
      element: performanceGraphRef.current as HTMLElement,
      ratio,
      title: `${resource?.name}-performance`
    }).finally(() => {
      setExporting(false);
    });
  };

  return (
    <div className={classes.buttonGroup}>
      <ContentWithCircularLoading
        alignCenter={false}
        loading={exporting}
        loadingIndicatorSize={16}
      >
        <IconButton
          ariaLabel={t(labelPerformancePage) as string}
          color="primary"
          data-testid={labelPerformancePage}
          disableTouchRipple
          onClick={goToPerformancePage}
          size="small"
          title={t(labelPerformancePage) as string}
        >
          <LaunchIcon fontSize="inherit" />
        </IconButton>
        <IconButton
          ariaLabel={t(labelExport) as string}
          data-testid={labelExport}
          disabled={isNil(timeline)}
          disableTouchRipple
          onClick={openSizeExportMenu}
          size="small"
          title={t(labelExport) as string}
        >
          <SaveAsImageIcon fontSize="inherit" />
        </IconButton>
        <FederatedComponent
          path="/anomaly-detection/configuration-button"
          styleMenuSkeleton={{ height: 2.5, width: 2.25 }}
          type={resource?.type}
        />
        <FederatedComponent
          end={end}
          path="/anomaly-detection/modal"
          resourceEndpoint={resourceDetailsEndPoint}
          start={start}
          styleMenuSkeleton={{ height: 0, width: 0 }}
          type={resource?.type}
        />
        <Menu
          anchorEl={menuAnchor}
          keepMounted
          onClose={closeSizeExportMenu}
          open={Boolean(menuAnchor)}
        >
          <div className={classes.menu}>
            <MenuItem className={classes.exportAs} data-testid={labelExportAs}>
              <Typography className={classes.menuHeader}>
                {t(labelExportAs)}
              </Typography>
            </MenuItem>
            <Divider />

            <MenuItem
              data-testid={labelPNGAsDisplayed}
              onClick={(): void => convertToPng(1)}
            >
              <Typography className={classes.menuItem} variant="body2">
                {t(labelPNGAsDisplayed)}
              </Typography>
            </MenuItem>
            <MenuItem
              data-testid={labelPNGMediumSize}
              onClick={(): void => convertToPng(0.75)}
            >
              <Typography className={classes.menuItem} variant="body2">
                {t(labelPNGMediumSize)}
              </Typography>
            </MenuItem>
            <MenuItem
              data-testid={labelPNGSmallSize}
              onClick={(): void => convertToPng(0.5)}
            >
              <Typography className={classes.menuItem} variant="body2">
                {t(labelPNGSmallSize)}
              </Typography>
            </MenuItem>
            <Divider />
            <MenuItem data-testid={labelCSV} onClick={exportToCsv}>
              <Typography className={classes.menuItem} variant="body2">
                {t(labelCSV)}
              </Typography>
            </MenuItem>
          </div>
        </Menu>
      </ContentWithCircularLoading>
    </div>
  );
};

const MemoizedGraphActions = memoizeComponent<Props>({
  Component: GraphActions,
  memoProps: ['resource', 'timeline', 'performanceGraphRef', 'end', 'start']
});

export default MemoizedGraphActions;
