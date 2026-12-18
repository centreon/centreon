import { isEmpty, isNil } from 'ramda';

import { getUrlFromEntry } from '../../Navigation/getUrlFromEntry';
import type { Page } from '../../Navigation/models';

const firstOf = (pages?: Array<Page>): Page | undefined =>
  isNil(pages) || isEmpty(pages) ? undefined : pages[0];

/** The URL of a menu entry, or of the first page under it: what opening the entry from the menu leads to. */
const searchUrlFromEntry = (page: Page): string | null | undefined => {
  const child = firstOf(page.children);
  if (child) {
    const grandchild = firstOf(child.groups);

    return searchUrlFromEntry(grandchild ?? child);
  }

  const group = firstOf(page.groups);
  if (group) {
    const grandchild = firstOf(group.children);

    return searchUrlFromEntry(grandchild ?? group);
  }

  return getUrlFromEntry(page);
};

/** The menu entry of a legacy page number, searched depth-first through children and groups. */
const findPage = (
  pages: Array<Page> | undefined,
  pageNumber: string
): Page | undefined => {
  for (const page of pages ?? []) {
    if (String(page.page) === pageNumber) {
      return page;
    }
    const found =
      findPage(page.children, pageNumber) ?? findPage(page.groups, pageNumber);
    if (found) {
      return found;
    }
  }

  return undefined;
};

/**
 * The legacy pages rewritten in React whose main.php links are redirected to the React page: 204 (Performances) and
 * 20401 (Graphs). An allowlist rather than every page with a React route, because some of those still serve a legacy
 * target through main.php (a topology_url_substitute, such as the command help popup of page 608), which a redirect
 * would break.
 */
export const legacyPagesServedByReact = ['204', '20401'];

/** Whether a legacy link points at a page rewritten in React, whose link is to be redirected. */
export const isRedirectedLegacyPage = (search: string): boolean =>
  legacyPagesServedByReact.includes(new URLSearchParams(search).get('p') ?? '');

/**
 * Where a legacy link (main.php?p=<page>&…) to a page rewritten in React goes: the React route of the page, or of the
 * first page under it the user may open, with the other parameters of the link, which the page reads as a deep link.
 * Null for a page outside legacyPagesServedByReact, one whose menu entry is still a legacy URL, or one missing from the
 * user's menu, which is how ACLs hide it: the link then loads in the iframe like any legacy link.
 */
export const getReactRedirection = ({
  menu,
  search
}: {
  menu?: Array<Page>;
  search: string;
}): string | null => {
  const parameters = new URLSearchParams(search);
  const pageNumber = parameters.get('p');
  if (!pageNumber || !isRedirectedLegacyPage(search)) {
    return null;
  }

  const page = findPage(menu, pageNumber);
  const url = page ? searchUrlFromEntry(page) : null;
  if (!url || url.startsWith('/main.php')) {
    return null;
  }

  parameters.delete('p');
  const query = parameters.toString();

  return query === '' ? url : `${url}?${query}`;
};
