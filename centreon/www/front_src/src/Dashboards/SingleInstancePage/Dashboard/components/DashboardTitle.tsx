import { Divider, Typography } from '@mui/material';

import { useTranslation } from 'react-i18next';

import useDashboardPropertiesDraft from '../hooks/useDashboardPropertiesDraft';
import type { DashboardProperties } from '../models';
import { labelDescription, labelName } from '../translatedLabels';
import EditableText from './EditableText';

interface Props {
  description?: string | null;
  isEditable: boolean;
  name?: string;
}

const nameColorClassName = 'text-header-page-title';
const nameTextClassName = 'font-bold text-[24px] leading-9';
const descriptionColorClassName = 'text-header-page-description';
const descriptionTextClassName = 'text-xs';
const descriptionWidthClassName = 'max-w-105';
// Shortened before the name when the header lacks room.
const descriptionShrinkClassName = 'shrink-[1000]';

const TitleSeparator = (): JSX.Element => (
  <Divider
    className="h-5 self-center border-header-page-description"
    orientation="vertical"
  />
);

// The name and description of the dashboard, which are edited in place while
// the dashboard is edited and saved along with its widgets.
const DashboardTitle = ({
  description,
  isEditable,
  name
}: Props): JSX.Element => {
  const { t } = useTranslation();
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
      <div className="flex min-w-0 flex-1 items-center gap-4">
        <EditableText
          colorClassName={nameColorClassName}
          dataTestId="dashboard-name"
          error={errors.name}
          label={t(labelName)}
          onChange={change('name')}
          textClassName={nameTextClassName}
          value={displayed.name}
        />
        <TitleSeparator />
        <EditableText
          colorClassName={descriptionColorClassName}
          containerClassName={descriptionShrinkClassName}
          dataTestId="dashboard-description"
          displayClassName={descriptionWidthClassName}
          error={errors.description}
          label={t(labelDescription)}
          onChange={change('description')}
          textClassName={descriptionTextClassName}
          value={displayed.description}
        />
      </div>
    );
  }

  return (
    <div className="flex min-w-0 items-center gap-4">
      <Typography
        aria-label="page header title"
        className={`truncate ${nameTextClassName} ${nameColorClassName}`}
        title={displayed.name}
        variant="h1"
      >
        {displayed.name}
      </Typography>
      {displayed.description && (
        <>
          <TitleSeparator />
          <Typography
            aria-label="page header description"
            className={`truncate ${descriptionTextClassName} ${descriptionColorClassName} ${descriptionWidthClassName} ${descriptionShrinkClassName}`}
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
