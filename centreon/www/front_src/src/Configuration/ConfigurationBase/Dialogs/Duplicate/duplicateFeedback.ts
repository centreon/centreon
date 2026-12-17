import { isNil, last, uniq } from 'ramda';

// One outcome per copy made, or per resource not copied.
interface DuplicateEntry {
  id?: number;
  message?: string;
  status: number;
}

interface LegacyResult {
  href?: string | null;
  message?: string | null;
  status: number;
}

interface Member {
  message?: string | null;
  source_id?: number | null;
  status: number;
}

export interface DuplicateResponse {
  member?: Array<Member>;
  results?: Array<LegacyResult>;
}

interface Item {
  id: number | string;
  name: string;
}

export interface DuplicateFeedback {
  message: string;
  severity: 'error' | 'success' | 'warning';
}

interface Labels {
  // Followed by the names of the resources not copied.
  failedSome: string;
  failedAll: string;
  // Given the number of resources not copied that the response does not name.
  notCopied: (count: number) => string;
  success: string;
}

const succeeded = 204;

const toId = (
  value: string | number | null | undefined
): number | undefined => {
  const id = Number.parseInt(last(String(value ?? '').split('/')) ?? '', 10);

  return Number.isNaN(id) ? undefined : id;
};

// The legacy API answers `results` named by their `href`, the new one a
// `member` named by its `source_id`, which some resources leave out.
export const toDuplicateEntries = ({
  member,
  results
}: DuplicateResponse): Array<DuplicateEntry> | undefined =>
  results?.map(({ href, message, status }) => ({
    id: toId(href),
    message: message ?? undefined,
    status
  })) ??
  member?.map(({ message, source_id, status }) => ({
    id: toId(source_id),
    message: message ?? undefined,
    status
  }));

const withReasons = (label: string, reasons: Array<string>): string =>
  reasons.length > 0 ? `${label}: ${reasons.join(', ')}` : label;

export const getDuplicateFeedback = ({
  items,
  labels,
  response
}: {
  items: Array<Item>;
  labels: Labels;
  response: DuplicateResponse;
}): DuplicateFeedback => {
  const entries = toDuplicateEntries(response);

  // Nothing to tell apart: the request itself succeeded.
  if (isNil(entries)) {
    return { message: labels.success, severity: 'success' };
  }

  const failures = entries.filter(({ status }) => status !== succeeded);

  if (failures.length === 0) {
    return { message: labels.success, severity: 'success' };
  }

  const reasonsOf = (entriesWithReasons: Array<DuplicateEntry>) =>
    uniq(
      entriesWithReasons
        .map(({ message }) => message)
        .filter((message): message is string => !!message)
    );

  if (failures.length === entries.length) {
    return {
      message: withReasons(labels.failedAll, reasonsOf(failures)),
      severity: 'error'
    };
  }

  const named = failures.flatMap((failure) => {
    const item = items.find(({ id }) => Number(id) === failure.id);

    return item ? [{ ...failure, name: item.name }] : [];
  });
  const unnamed = failures.filter(
    (failure) => !items.some(({ id }) => Number(id) === failure.id)
  );

  const parts = [
    named.length > 0
      ? `${labels.failedSome}: ${named
          .map(({ message, name }) => (message ? `${name} (${message})` : name))
          .join(', ')}`
      : null,
    unnamed.length > 0
      ? withReasons(labels.notCopied(unnamed.length), reasonsOf(unnamed))
      : null
  ].filter((part): part is string => !!part);

  return { message: parts.join('. '), severity: 'warning' };
};
