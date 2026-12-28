import AddCircleIcon from '@mui/icons-material/AddCircle';
import { Button, Divider } from '@mui/material';

import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { labelAddAHost } from '../../../translatedLabels';

interface Props {
  addButtonDisabled?: boolean;
  onAddItem: () => void;
}

const AddButton = ({
  addButtonDisabled = false,
  onAddItem
}: Props): ReactElement => {
  const { t } = useTranslation();

  return (
    <Divider>
      <Button
        aria-label={t(labelAddAHost)}
        data-testid={labelAddAHost}
        disabled={addButtonDisabled}
        onClick={onAddItem}
        startIcon={<AddCircleIcon />}
      >
        {t(labelAddAHost)}
      </Button>
    </Divider>
  );
};

export default AddButton;
