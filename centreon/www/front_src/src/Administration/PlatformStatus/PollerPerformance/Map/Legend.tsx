import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import {
  labelConnected,
  labelDisconnected,
  labelUnknown
} from '../../BrokerStatistics/translatedLabels';
import type { Health } from '../health';
import { labelNotEstablished } from '../translatedLabels';
import { dashes, strokes } from './strokes';

const entries: Array<{ health: Health; label: string }> = [
  { health: 'established', label: labelConnected },
  { health: 'waiting', label: labelNotEstablished },
  { health: 'down', label: labelDisconnected },
  { health: 'unknown', label: labelUnknown }
];

const Legend = (): ReactElement => {
  const { t } = useTranslation();

  return (
    <ul
      aria-hidden
      className="m-0 flex list-none flex-wrap gap-4 p-0 text-xs text-text-secondary"
    >
      {entries.map(({ health, label }) => (
        <li className="flex items-center gap-2" key={label}>
          <svg height={2} width={28}>
            <path
              className={strokes[health]}
              d="M 0 1 H 28"
              strokeDasharray={dashes[health]}
              strokeWidth={2}
            />
          </svg>
          {t(label)}
        </li>
      ))}
    </ul>
  );
};

export default Legend;
