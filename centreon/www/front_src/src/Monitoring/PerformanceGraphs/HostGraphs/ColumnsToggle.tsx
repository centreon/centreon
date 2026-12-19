import GridViewOutlinedIcon from '@mui/icons-material/GridViewOutlined';
import ViewAgendaOutlinedIcon from '@mui/icons-material/ViewAgendaOutlined';
import { ToggleButton, ToggleButtonGroup, Tooltip } from '@mui/material';

import { useAtom } from 'jotai';
import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { hostGraphsColumnsAtom } from '../atoms';
import {
  labelColumns,
  labelOneColumn,
  labelTwoColumns
} from '../translatedLabels';

/** Draws the graphs of the host one under the other, or two by two. */
const ColumnsToggle = (): ReactElement => {
  const { t } = useTranslation();
  const [columns, setColumns] = useAtom(hostGraphsColumnsAtom);

  return (
    <ToggleButtonGroup
      aria-label={t(labelColumns)}
      exclusive
      onChange={(_event, value: 1 | 2 | null): void => {
        // clicking the pressed button gives null: the choice stays
        if (value) {
          setColumns(value);
        }
      }}
      size="small"
      value={columns}
    >
      <Tooltip title={t(labelOneColumn)}>
        <ToggleButton aria-label={t(labelOneColumn)} value={1}>
          <ViewAgendaOutlinedIcon fontSize="small" />
        </ToggleButton>
      </Tooltip>
      <Tooltip title={t(labelTwoColumns)}>
        <ToggleButton aria-label={t(labelTwoColumns)} value={2}>
          <GridViewOutlinedIcon fontSize="small" />
        </ToggleButton>
      </Tooltip>
    </ToggleButtonGroup>
  );
};

export default ColumnsToggle;
