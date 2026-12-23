import type { MenuNode, MenuPage, PageRights } from '../../models';
import { PageRight } from '../../models';

// The API lists a parent before its children, siblings in menu order.
export const buildTree = (pages: Array<MenuPage>): Array<MenuNode> => {
  const nodes = new Map<number, MenuNode>();
  const roots: Array<MenuNode> = [];

  pages.forEach((page) => {
    const node = { ...page, children: [] };
    const siblings =
      page.parentId === null ? roots : nodes.get(page.parentId)?.children;

    nodes.set(page.id, node);
    siblings?.push(node);
  });

  return roots;
};

// Those a search leaves out included.
export const getDescendants = (node: MenuNode): Array<MenuNode> =>
  (node.whole ?? node).children.flatMap((child) => [
    child,
    ...getDescendants(child)
  ]);

// A page that does not tell reading from writing is fully open, or not at all.
const getApplicableRight = (page: MenuPage, right: PageRight): PageRight =>
  page.hasReadOnlyRight ? right : PageRight.ReadWrite;

interface SetRightProps {
  // From the first level down to the parent of the node.
  ancestors: Array<MenuNode>;
  node: MenuNode;
  right: PageRight | null;
  rights: PageRights;
}

// What applies to a menu applies to all that is under it, and a page is out of
// reach without the menus above it, which are opened with it.
export const setRight = ({
  ancestors,
  node,
  right,
  rights
}: SetRightProps): PageRights => {
  const subtree = [node, ...getDescendants(node)];

  if (right === null) {
    const closedIds = new Set(subtree.map(({ id }) => String(id)));

    return Object.fromEntries(
      Object.entries(rights).filter(([id]) => !closedIds.has(id))
    );
  }

  return {
    ...rights,
    ...Object.fromEntries(
      ancestors
        .filter(({ id }) => !rights[id])
        .map((page) => [page.id, getApplicableRight(page, right)])
    ),
    ...Object.fromEntries(
      subtree.map((page) => [page.id, getApplicableRight(page, right)])
    )
  };
};

const normalize = (text: string): string =>
  text
    .normalize('NFD')
    .replace(/\p{Diacritic}/gu, '')
    .toLowerCase();

// The nodes whose name matches, with all that is under them and the menus that
// lead to them.
export const filterTree = ({
  getName,
  nodes,
  search
}: {
  getName: (node: MenuNode) => string;
  nodes: Array<MenuNode>;
  search: string;
}): Array<MenuNode> => {
  if (!search.trim()) {
    return nodes;
  }

  return nodes.flatMap((node) => {
    if (normalize(getName(node)).includes(normalize(search.trim()))) {
      return [node];
    }

    const children = filterTree({ getName, nodes: node.children, search });

    return children.length > 0 ? [{ ...node, children, whole: node }] : [];
  });
};
