import CheckIcon from '@mui/icons-material/Check';
import RestartAltIcon from '@mui/icons-material/RestartAlt';
import {
  Divider,
  ListItemIcon,
  ListItemText,
  ListSubheader,
  Menu,
  MenuItem
} from '@mui/material';

import { useAtom } from 'jotai';
import { useTranslation } from 'react-i18next';

import { displayAtom } from '../atoms';
import {
  labelAsChart,
  labelChartType,
  labelLineShape
} from '../translatedLabels';
import { getSeriesStyle, isBarType, withSeriesStyle } from './display';
import { curveShapes, seriesTypes } from './models';
import { chartTypeOptions, curveShapeLabels } from './options';

interface Props {
  legend: string;
  metricId: number;
  onClose: () => void;
  position: { left: number; top: number };
}

/** How one curve is drawn, apart from the rest of the chart: opened by right-clicking it in the legend. */
const SeriesStyleMenu = ({
  metricId,
  legend,
  position,
  onClose
}: Props): JSX.Element => {
  const { t } = useTranslation();
  const [display, setDisplay] = useAtom(displayAtom);
  const style = getSeriesStyle(display, metricId);
  const hasOverride = display.series.some(
    (series) => series.metricId === metricId
  );

  return (
    <Menu
      anchorPosition={position}
      anchorReference="anchorPosition"
      onClose={onClose}
      open
      slotProps={{
        list: { dense: true },
        paper: { className: 'min-w-[220px]' }
      }}
    >
      <ListSubheader className="max-w-[320px] truncate font-semibold leading-8">
        {legend}
      </ListSubheader>
      <ListSubheader className="leading-7">{t(labelChartType)}</ListSubheader>
      {seriesTypes.map((type) => {
        const { Icon, label } = chartTypeOptions[type];

        return (
          <MenuItem
            key={type}
            onClick={(): void => {
              setDisplay(withSeriesStyle(display, metricId, { type }));
              onClose();
            }}
            selected={style.type === type}
          >
            <ListItemIcon>
              <Icon fontSize="small" />
            </ListItemIcon>
            <ListItemText>{t(label)}</ListItemText>
          </MenuItem>
        );
      })}
      <Divider />
      <ListSubheader className="leading-7">{t(labelLineShape)}</ListSubheader>
      {curveShapes.map((curve) => (
        <MenuItem
          disabled={isBarType(style.type)}
          key={curve}
          onClick={(): void => {
            setDisplay(withSeriesStyle(display, metricId, { curve }));
            onClose();
          }}
        >
          <ListItemIcon>
            {style.curve === curve && <CheckIcon fontSize="small" />}
          </ListItemIcon>
          <ListItemText>{t(curveShapeLabels[curve])}</ListItemText>
        </MenuItem>
      ))}
      {hasOverride && <Divider />}
      {hasOverride && (
        <MenuItem
          onClick={(): void => {
            setDisplay({
              ...display,
              series: display.series.filter(
                (series) => series.metricId !== metricId
              )
            });
            onClose();
          }}
        >
          <ListItemIcon>
            <RestartAltIcon fontSize="small" />
          </ListItemIcon>
          <ListItemText>{t(labelAsChart)}</ListItemText>
        </MenuItem>
      )}
    </Menu>
  );
};

export default SeriesStyleMenu;
