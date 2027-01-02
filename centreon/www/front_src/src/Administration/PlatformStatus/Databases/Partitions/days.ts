import type { Partition, PartitionedTable } from '../models';

const halfADay = 12 * 3600 * 1000;

// `rest`: the last partition, which takes what no day does
export type DayKind = 'past' | 'rest' | 'today' | 'upcoming';

export interface Day extends Partition {
  // a time of the day it holds, null for the last partition
  date: string | null;
  kind: DayKind;
}

// What each partition holds, from the oldest to the newest. The last one is
// left out while it is empty, as it should be.
export const getDays = (
  { partitions, state }: PartitionedTable,
  now: number
): Array<Day> => {
  const firstNotOver = partitions.findIndex(
    ({ endsAt }) => endsAt !== null && new Date(endsAt).getTime() > now
  );

  return partitions.flatMap((partition, index): Array<Day> => {
    if (partition.endsAt === null) {
      return partition.rowCount > 0 || state === 'stopped'
        ? [{ ...partition, date: null, kind: 'rest' }]
        : [];
    }
    const end = new Date(partition.endsAt).getTime();
    const getKind = (): DayKind => {
      if (end <= now) {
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
