import { Typography } from '@mui/material';

import { useLocaleDateTimeFormat } from '@centreon/ui';

import { useEffect, useRef, useState } from 'react';

const Clock = (): JSX.Element => {
  const refreshIntervalRef = useRef<number | undefined>(undefined);
  const [dateTime, setDateTime] = useState(new Date());

  const { format, toTime } = useLocaleDateTimeFormat();

  const updateDateTime = (): void => {
    setDateTime(new Date());
  };

  useEffect(() => {
    updateDateTime();

    const thirtySeconds = 30 * 1000;
    refreshIntervalRef.current = window.setInterval(
      updateDateTime,
      thirtySeconds
    );

    return (): void => {
      clearInterval(refreshIntervalRef.current);
    };
  }, []);

  return (
    <div
      className="ml-8 flex items-baseline gap-2 whitespace-nowrap text-text-primary max-[769px]:hidden"
      data-cy="clock"
    >
      <Typography variant="body2">
        {format({ date: dateTime, formatString: 'LL' })}
      </Typography>

      <Typography variant="body1">{toTime(dateTime)}</Typography>
    </div>
  );
};

export default Clock;
