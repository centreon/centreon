import type { TFunction } from 'i18next';

import type { ResourceRow } from '../../../Configuration/models';
import type { GraphTemplateUsage } from './models';
import {
  labelCommandCount,
  labelCommandsCount,
  labelMetaServiceCount,
  labelMetaServicesCount,
  labelServiceCount,
  labelServicesCount,
  labelUsedByWarning
} from './translatedLabels';

const counts: Array<[keyof GraphTemplateUsage, string, string]> = [
  ['services', labelServiceCount, labelServicesCount],
  ['metaServices', labelMetaServiceCount, labelMetaServicesCount],
  ['commands', labelCommandCount, labelCommandsCount]
];

// What uses a template, its counts left out when zero: `null` when unused.
export const formatUsage = ({
  separator,
  t,
  usage
}: {
  separator: string;
  t: TFunction;
  usage: GraphTemplateUsage;
}): string | null => {
  const parts = counts
    .filter(([key]) => usage[key] > 0)
    .map(([key, one, other]) =>
      t(usage[key] === 1 ? one : other, { count: usage[key] })
    );

  return parts.length > 0 ? parts.join(separator) : null;
};

// What falls back to the default template once the rows are deleted. The
// default itself is never deleted, so it is left out.
export const getDeleteWarning = ({
  rows,
  t
}: {
  rows: Array<ResourceRow>;
  t: TFunction;
}): string | null => {
  const usage = rows
    .filter(({ isDefault }) => !isDefault)
    .map((row) => row.usage as GraphTemplateUsage | null | undefined)
    .reduce<GraphTemplateUsage>(
      (total, rowUsage) => ({
        commands: total.commands + (rowUsage?.commands ?? 0),
        metaServices: total.metaServices + (rowUsage?.metaServices ?? 0),
        services: total.services + (rowUsage?.services ?? 0)
      }),
      { commands: 0, metaServices: 0, services: 0 }
    );

  const usedBy = formatUsage({ separator: ', ', t, usage });

  return usedBy
    ? t(labelUsedByWarning, {
        interpolation: { escapeValue: false },
        usage: usedBy
      })
    : null;
};
