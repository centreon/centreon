import { PageRight } from '../../models';
import { buildTree, filterTree, getDescendants, setRight } from './menuTree';

const { ReadOnly, ReadWrite } = PageRight;

const page = (
  id: number,
  parentId: number | null,
  hasReadOnlyRight = false
) => ({ hasReadOnlyRight, id, name: `Page ${id}`, parentId, section: null });

const [root, other] = buildTree([
  page(1, null),
  page(11, 1),
  page(111, 11, true),
  page(112, 11),
  page(12, 1, true),
  page(2, null)
]);
const [first] = root.children;
const [readable, simple] = first.children;

describe('Menu tree', () => {
  it('nests each page under its parent, in the order of the menu', () => {
    expect([root.id, other.id]).toEqual([1, 2]);
    expect(root.children.map(({ id }) => id)).toEqual([11, 12]);
    expect(first.children.map(({ id }) => id)).toEqual([111, 112]);
  });

  it('opens the menus above a page', () => {
    expect(
      setRight({
        ancestors: [root, first],
        node: readable,
        right: ReadOnly,
        rights: {}
      })
    ).toEqual({ 1: ReadWrite, 11: ReadWrite, 111: ReadOnly });
  });

  it('keeps the right a menu above already has', () => {
    expect(
      setRight({
        ancestors: [root, first],
        node: simple,
        right: ReadOnly,
        rights: { 1: ReadOnly }
      })
    ).toEqual({ 1: ReadOnly, 11: ReadWrite, 112: ReadWrite });
  });

  it('applies to everything under a menu', () => {
    expect(
      setRight({ ancestors: [], node: root, right: ReadOnly, rights: {} })
    ).toEqual({
      1: ReadWrite,
      11: ReadWrite,
      12: ReadOnly,
      111: ReadOnly,
      112: ReadWrite
    });
  });

  it('closes a menu with all that is under it, and nothing else', () => {
    expect(
      setRight({
        ancestors: [root],
        node: first,
        right: null,
        // 99 is a page the platform does not show
        rights: {
          1: ReadWrite,
          11: ReadWrite,
          12: ReadOnly,
          99: ReadWrite,
          111: ReadOnly
        }
      })
    ).toEqual({ 1: ReadWrite, 12: ReadOnly, 99: ReadWrite });
  });

  it('finds a page whatever its case and accents, with the menus above it', () => {
    const search = (text: string) =>
      filterTree({
        getName: ({ id, name }) => (id === 112 ? 'Événements' : name),
        nodes: [root, other],
        search: text
      });

    const [found, ...others] = search(' evene');

    expect(others).toEqual([]);
    expect(found.id).toBe(1);
    expect(found.children.map(({ id }) => id)).toEqual([11]);
    expect(found.children[0].children.map(({ id }) => id)).toEqual([112]);
    // a menu found by its own name keeps all that is under it
    expect(search('page 11')[0].children[0].children).toEqual([
      readable,
      simple
    ]);
    // a change on a menu applies to the pages the search hides too
    expect(getDescendants(found).map(({ id }) => id)).toEqual([
      11, 111, 112, 12
    ]);
    expect(search('nothing')).toEqual([]);
    expect(search('')).toEqual([root, other]);
  });
});
