import { Button, ButtonGroup, Checkbox, Typography } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { PageRight } from '../../models';
import {
  labelNoAccess,
  labelReadOnly,
  labelReadWrite
} from '../../translatedLabels';

interface Props {
  disabled: boolean;
  hasReadOnlyRight: boolean;
  id: number;
  name: string;
  onChange: (right: PageRight | null) => void;
  right: PageRight | null;
}

const options = [
  { label: labelNoAccess, value: null },
  { label: labelReadOnly, value: PageRight.ReadOnly },
  { label: labelReadWrite, value: PageRight.ReadWrite }
];

const RightControl = ({
  disabled,
  hasReadOnlyRight,
  id,
  name,
  onChange,
  right
}: Props): ReactElement => {
  const { t } = useTranslation();

  if (!hasReadOnlyRight) {
    return (
      <div className="flex items-center">
        {/* Set by the API or CLAPI: this form opens such a page in full. */}
        {right === PageRight.ReadOnly && (
          <Typography color="textSecondary" variant="caption">
            {t(labelReadOnly)}
          </Typography>
        )}
        <Checkbox
          checked={right !== null}
          disabled={disabled}
          // Read only for the pages under it that have that right, in full for
          // this one: see getApplicableRight.
          onChange={(_, checked) =>
            onChange(checked ? PageRight.ReadOnly : null)
          }
          size="small"
          slotProps={{
            input: {
              'aria-label': name,
              'data-testid': `page-right-${id}`
            } as object
          }}
        />
      </div>
    );
  }

  return (
    <ButtonGroup aria-label={name} disabled={disabled} size="small">
      {options.map(({ label, value }) => (
        <Button
          aria-pressed={right === value}
          className="h-6 px-2 py-0 font-normal text-xs normal-case"
          data-testid={`page-right-${id}-${value ?? 'none'}`}
          key={label}
          onClick={() => onChange(value)}
          variant={right === value ? 'contained' : 'outlined'}
        >
          {t(label)}
        </Button>
      ))}
    </ButtonGroup>
  );
};

export default RightControl;
