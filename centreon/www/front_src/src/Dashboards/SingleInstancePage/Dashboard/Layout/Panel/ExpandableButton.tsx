// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { IconButton } from '@centreon/ui';

import { useTranslation } from 'react-i18next';

import { ExpandableData } from './models';

interface Props {
  expandableData?: ExpandableData;
}

const ExpandableButton = ({ expandableData }: Props): JSX.Element => {
  const { t } = useTranslation();

  const { label, toggleExpand, Icon } = expandableData || {};

  return (
    <>
      {expandableData && (
        <IconButton
          ariaLabel={t(label as string)}
          onClick={toggleExpand}
          title={t(label as string)}
        >
          <Icon fontSize="small" />
        </IconButton>
      )}
    </>
  );
};

export default ExpandableButton;
