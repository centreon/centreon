import type { Partition, PartitionedTable } from '../models';

const halfADay = 12 * 3600 * 1000;

// the availability of a day is written once it is over, in the next partition
const tablesWrittenTheDayAfter = ['log_archive_host', 'log_archive_service'];

// `rest`: the last partition, which takes what no day does
export type DayKind = 'past' | 'rest' | 'today' | 'upcoming';

export interface Day extends Partition {
  // a time of the day it holds, null for the last partition
  date: string | null;
  kind: DayKind;
}

// What each partition holds, from the oldest to the newest. The last one is
// left out while it is empty, as it should be, and so are the first ones: a new
// platform starts with a partition for the day before.
export const getDays = (
  { name, partitions, state }: PartitionedTable,
  now: number
): Array<Day> => {
  const delay = tablesWrittenTheDayAfter.includes(name) ? 2 * halfADay : 0;
  const getEnd = (endsAt: string): number => new Date(endsAt).getTime() - delay;
  const firstNotOver = partitions.findIndex(
    ({ endsAt }) => endsAt !== null && getEnd(endsAt) > now
  );
  const firstFilled = partitions.findIndex(({ rowCount }) => rowCount > 0);

  return partitions.flatMap((partition, index): Array<Day> => {
    if (partition.endsAt === null) {
      return partition.rowCount > 0 || state === 'stopped'
        ? [{ ...partition, date: null, kind: 'rest' }]
        : [];
    }
    const end = getEnd(partition.endsAt);
    const isOver = end <= now;
    if (isOver && (firstFilled === -1 || index < firstFilled)) {
      return [];
    }
    const getKind = (): DayKind => {
      if (isOver) {
        return 'past';
      }

      return index === firstNotOver ? 'today' : 'upcoming';
    };

    return [
      {
        ...partition,
        // it ends at midnight, the next day
        date: new Date(end - halfADay).toISOString(),
        kind: getKind()
      }
    ];
  });
};
