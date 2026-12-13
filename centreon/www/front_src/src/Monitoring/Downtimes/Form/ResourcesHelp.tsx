import { useTranslation } from 'react-i18next';

import { labelResourcesHelp } from '../translatedLabels';

// How the groups and pollers picked are read.
const ResourcesHelp = (): JSX.Element => {
  const { t } = useTranslation();

  return (
    <p className="m-0 text-sm text-text-secondary">{t(labelResourcesHelp)}</p>
  );
};

export default ResourcesHelp;
