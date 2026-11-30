import { equals } from 'ramda';

import {
  type ChildrenProps,
  type Node,
  StandaloneTree,
  type TreeProps
} from '.';
import { ComplexContent, SimpleContent } from './stories/contents';
import {
  type ComplexData,
  complexData,
  type SimpleData,
  simpleData
} from './stories/datas';

const validateTree = (tree): void => {
  if (!tree.children) {
    cy.contains(tree.data.name).should('be.visible');

    return;
  }

  cy.contains(new RegExp(`^${tree.data.name}$`)).should('be.visible');
  tree.children.forEach((child) => {
    validateTree(child);
  });
};

interface InitializeProps
  extends Pick<TreeProps<SimpleData | ComplexData>, 'treeLink' | 'children'> {
  data?: Node<SimpleData | ComplexData>;
  isDefaultExpanded?: (data: SimpleData | ComplexData) => boolean;
}

const initializeStandaloneTree = ({
  data = simpleData,
  isDefaultExpanded = undefined,
  treeLink,
  children = SimpleContent
}: InitializeProps): void => {
  cy.adjustViewport();

  cy.mount({
    Component: (
      <div style={{ height: '99vh' }}>
        <StandaloneTree
          node={{ height: 70, isDefaultExpanded, width: 70 }}
          tree={data}
          treeLink={treeLink}
        >
          {children}
        </StandaloneTree>
      </div>
    )
  });
};

describe('Simple data tree', () => {
  it('displays the whole tree', () => {
    initializeStandaloneTree({});

    validateTree(simpleData);

    cy.makeSnapshot();
  });

  it("collapses a node's childrens when a node is clicked", () => {
    initializeStandaloneTree({});

    cy.contains(/^E$/).should('be.visible');
    cy.contains(/^E1$/).should('be.visible');

    cy.contains(/^C$/).click();

    cy.contains(/^E$/).should('not.exist');
    cy.contains(/^E1$/).should('not.exist');

    cy.makeSnapshot();
  });

  it("expands a node's childrens when a node is clicked", () => {
    initializeStandaloneTree({});

    cy.contains(/^A$/).click();

    cy.contains(/^A1$/).should('not.exist');
    cy.contains(/^A2$/).should('not.exist');
    cy.contains(/^A3$/).should('not.exist');
    cy.contains(/^C$/).should('not.exist');

    cy.contains(/^A$/).click();

    cy.contains(/^A1$/).should('be.visible');
    cy.contains(/^A2$/).should('be.visible');
    cy.contains(/^A3$/).should('be.visible');
    cy.contains(/^C$/).should('be.visible');

    cy.makeSnapshot();
  });

  it('cannot collapses a node when a leaf is clicked', () => {
    initializeStandaloneTree({});

    cy.contains(/^Z$/).click();

    cy.contains(/^Z$/).should('be.visible');

    cy.makeSnapshot();
  });

  it('expands nodes by default when a prop is set', () => {
    initializeStandaloneTree({
      isDefaultExpanded: (data: SimpleData) => equals('critical', data.status)
    });

    cy.contains(/^T$/).should('be.visible');
    cy.contains(/^A$/).should('be.visible');
    cy.contains(/^A3$/).should('be.visible');
    cy.contains(/^C$/).should('be.visible');
    cy.contains(/^E$/).should('be.visible');
    cy.contains(/^E1$/).should('be.visible');

    cy.contains(/^B1$/).should('not.exist');
    cy.contains(/^D1$/).should('not.exist');

    cy.makeSnapshot();
  });

  it('displays customized links when a prop is set', () => {
    initializeStandaloneTree({
      treeLink: {
        getStroke: ({ target }) => (target.status === 'ok' ? 'grey' : 'black'),
        getStrokeDasharray: ({ target }) =>
          target.status === 'ok' ? '5,5' : '0',
        getStrokeOpacity: ({ target }) => (target.status === 'ok' ? 0.8 : 1),
        getStrokeWidth: ({ target }) => (target.status === 'ok' ? 1 : 2)
      }
    });

    cy.contains(/^Z$/).should('be.visible');

    cy.makeSnapshot();
  });
});

describe('Complex data tree', () => {
  it('cannot collapse a node when a node is not clickable', () => {
    initializeStandaloneTree({
      children: ComplexContent,
      data: complexData
    });

    cy.contains('BA 3').should('be.visible');

    cy.contains('BA 2').click();

    cy.contains('BA 3').should('be.visible');

    cy.makeSnapshot();
  });

  it('collapses a node when a node is clickable', () => {
    initializeStandaloneTree({
      children: ComplexContent,
      data: complexData
    });

    cy.contains('BA 3').should('be.visible');

    cy.contains('2').click();

    cy.contains('BA 3').should('not.exist');

    cy.makeSnapshot();
  });

  it('displays the tree with step links when a prop is set', () => {
    initializeStandaloneTree({
      treeLink: {
        type: 'step'
      }
    });

    cy.contains(/^T$/).should('be.visible');

    cy.makeSnapshot();
  });

  it('displays the tree with line links when a prop is set', () => {
    initializeStandaloneTree({
      treeLink: {
        type: 'line'
      }
    });

    cy.contains(/^T$/).should('be.visible');

    cy.makeSnapshot();
  });
});

const dispatchQuickClick = (name: string): void => {
  // mousedown and mouseup are dispatched in the same task, so React has no
  // chance to re-render between them: this reproduces a quick real click.
  cy.contains(new RegExp(`^${name}$`)).then(([element]) => {
    element.dispatchEvent(new MouseEvent('mousedown', { bubbles: true }));
    element.dispatchEvent(new MouseEvent('mouseup', { bubbles: true }));
  });
};

describe('Node click gate', () => {
  const initializeClickableTree = (): void => {
    const nodeClick = cy.stub().as('nodeClick');

    const ClickableContent = ({
      node,
      onMouseDown,
      onMouseUp
    }: ChildrenProps<SimpleData>): JSX.Element => (
      <button
        onMouseDown={onMouseDown}
        onMouseUp={onMouseUp(() => nodeClick(node.data.name))}
        type="button"
      >
        {node.data.name}
      </button>
    );

    initializeStandaloneTree({
      children: ClickableContent as TreeProps<
        SimpleData | ComplexData
      >['children']
    });
  };

  it('calls the click callback of each node when two nodes are clicked one after the other', () => {
    initializeClickableTree();

    dispatchQuickClick('A');
    cy.get('@nodeClick').should('have.been.calledOnceWith', 'A');

    // Let the previous press timestamp become older than the 120 ms gate.
    cy.wait(200);

    dispatchQuickClick('Z');
    cy.get('@nodeClick').should('have.been.calledTwice');
    cy.get('@nodeClick').should('have.been.calledWith', 'Z');
  });

  it('does not call the click callback when a node is pressed for more than 120 ms', () => {
    initializeClickableTree();

    cy.contains(/^A$/).trigger('mousedown');
    cy.wait(200);
    cy.contains(/^A$/).trigger('mouseup');

    cy.get('@nodeClick').should('not.have.been.called');

    dispatchQuickClick('A');
    cy.get('@nodeClick').should('have.been.calledOnceWith', 'A');
  });
});
