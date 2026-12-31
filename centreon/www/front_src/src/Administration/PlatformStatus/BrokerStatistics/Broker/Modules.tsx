import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { unescaped } from '../../unescaped';
import type { BrokerModule } from '../models';
import { labelModules, labelNotLoaded } from '../translatedLabels';

const Modules = ({
  modules
}: {
  modules: Array<BrokerModule>;
}): ReactElement => {
  const { t } = useTranslation();

  return (
    <div className="flex flex-wrap items-center gap-2 text-xs">
      <span className="text-text-secondary">{t(labelModules)}</span>
      <ul className="m-0 flex list-none flex-wrap gap-2 p-0">
        {modules.map(({ isLoaded, name }) => (
          <li
            className={`rounded-sm px-2 py-1 ${isLoaded ? 'bg-background-widget' : 'bg-status-background-warning text-black'}`}
            key={name}
          >
            {isLoaded ? name : t(labelNotLoaded, { ...unescaped, name })}
          </li>
        ))}
      </ul>
    </div>
  );
};

export default Modules;
