import type { ReactElement } from 'react';
import { useTranslation } from 'react-i18next';

import { useCount } from '../hooks/useCount';
import { labelAllHosts, labelOutOf } from '../translatedLabels';
import { unescaped } from '../unescaped';

const HostShare = ({
  count,
  total
}: {
  count: number;
  total: number;
}): ReactElement => {
  const { t } = useTranslation();
  const toCount = useCount();

  return (
    <div className="flex min-w-28 flex-col gap-1">
      <span className="tabular-nums">
        {total > 0 && count >= total
          ? t(labelAllHosts)
          : t(labelOutOf, {
              count: toCount(count) as unknown as number,
              total: toCount(total),
              ...unescaped
            })}
      </span>
      <div
        aria-hidden
        className="h-1.5 overflow-hidden rounded-full bg-background-panel"
      >
        <div
          className="h-full rounded-full bg-[#257de0] dark:bg-[#338ced]"
          style={{
            width: `${total === 0 ? 0 : Math.min(1, count / total) * 100}%`
          }}
        />
      </div>
    </div>
  );
};

export default HostShare;
