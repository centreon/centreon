import { Divider, Typography } from '@mui/material';

import { useTranslation } from 'react-i18next';

import { useDashboardStyles } from '../Dashboard.styles';
import useDashboardPropertiesDraft from '../hooks/useDashboardPropertiesDraft';
import type { DashboardProperties } from '../models';
import { labelDescription, labelName } from '../translatedLabels';
import EditableText from './EditableText';

interface Props {
  description?: string | null;
  isEditable: boolean;
  name?: string;
}

// The name and description of the dashboard, which are edited in place while
// the dashboard is edited and saved along with its widgets.
const DashboardTitle = ({
  description,
  isEditable,
  name
}: Props): JSX.Element => {
  const { t } = useTranslation();
  const { classes } = useDashboardStyles();
  const { changeProperty, draft, errors } = useDashboardPropertiesDraft();

  const saved = { description: description || '', name: name || '' };
  const displayed = { ...saved, ...draft };

  const change =
    (property: keyof DashboardProperties) =>
    (value: string): void =>
      changeProperty({
        property,
        savedValue: saved[property],
        value
      });

  if (isEditable && name) {
    return (
      <div className="flex min-w-0 flex-1 items-center gap-3">
        <EditableText
          className={classes.titleText}
          dataTestId="dashboard-name"
          error={errors.name}
          inputClassName="font-bold text-header-page-title text-xl"
          label={t(labelName)}
          onChange={change('name')}
          value={displayed.name}
        />
        <Divider
          className={classes.titleSeparator}
          flexItem
          orientation="vertical"
        />
        <EditableText
          className={classes.titleDescription}
          // Shortened before the name when the header lacks room.
          containerClassName="shrink-[1000]"
          dataTestId="dashboard-description"
          error={errors.description}
          inputClassName="text-header-page-description text-sm"
          label={t(labelDescription)}
          onChange={change('description')}
          value={displayed.description}
        />
      </div>
    );
  }

  return (
    <div className={classes.titleGroup}>
      <Typography
        aria-label="page header title"
        className={classes.titleText}
        title={displayed.name}
        variant="h1"
      >
        {displayed.name}
      </Typography>
      {displayed.description && (
        <>
          <Divider
            className={classes.titleSeparator}
            flexItem
            orientation="vertical"
          />
          <Typography
            aria-label="page header description"
            className={classes.titleDescription}
            title={displayed.description}
            variant="body2"
          >
            {displayed.description}
          </Typography>
        </>
      )}
    </div>
  );
};

export default DashboardTitle;
