import type { Page } from '../../Navigation/models';
import { searchUrlFromEntry } from '../../Navigation/Sidebar/helpers/getUrlFromEntry';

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
 * The legacy pages rewritten in React whose links are sent to the React page. Only these: other pages may still have
 * a legacy target behind their React one (a topology_url_substitute, such as the command help popup of page 608).
 */
export const legacyPagesServedByReact = ['204', '20401'];

/** Whether a legacy link points at a page rewritten in React, whose link is to be redirected. */
export const isRedirectedLegacyPage = (search: string): boolean =>
  legacyPagesServedByReact.includes(new URLSearchParams(search).get('p') ?? '');

/**
 * Where a legacy link (main.php?p=<page>&…) to a page rewritten in React goes: the React route of the page, or
 * of the first page under it the user may open, with the other parameters of the link, which the page reads. Null
 * while the page is still a legacy one, or is not in the user's menu.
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
