import type { PartitionedTable } from './models';

export const problemKinds = [
  'not_partitioned',
  'stopped',
  'late',
  'cleaning_late',
  'never_cleaned'
] as const;

export type ProblemKind = (typeof problemKinds)[number];

export interface Problem {
  kind: ProblemKind;
  severity: 'error' | 'warning';
  tableNames: Array<string>;
}

const severities: Record<ProblemKind, Problem['severity']> = {
  cleaning_late: 'warning',
  late: 'warning',
  never_cleaned: 'warning',
  not_partitioned: 'error',
  stopped: 'error'
};

export const getProblemKinds = ({
  isCleaningLate,
  retentionInDays,
  state
}: PartitionedTable): Array<ProblemKind> => [
  ...(state === 'up_to_date' ? [] : [state]),
  ...(isCleaningLate ? (['cleaning_late'] as const) : []),
  ...(retentionInDays === null ? (['never_cleaned'] as const) : [])
];

// What is wrong with the way the tables are split and cleaned, the worst first.
// Each problem shows once, with the tables it is about.
export const getProblems = (tables: Array<PartitionedTable>): Array<Problem> =>
  problemKinds
    .map((kind) => ({
      kind,
      severity: severities[kind],
      tableNames: tables
        .filter((table) => getProblemKinds(table).includes(kind))
        .map(({ name }) => name)
    }))
    .filter(({ tableNames }) => tableNames.length > 0);
