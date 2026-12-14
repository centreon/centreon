import { DashboardLayout, rowHeight } from '@centreon/ui';

import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';

import GenericText from '.';

const textNode = (text: string): object => ({
  detail: 0,
  format: 0,
  mode: 'normal',
  style: '',
  text,
  type: 'text',
  version: 1
});

const block = (text?: string, tag?: string): object => ({
  children: text ? [textNode(text)] : [],
  direction: 'ltr',
  format: '',
  indent: 0,
  ...(tag ? { tag, type: 'heading' } : { type: 'paragraph' }),
  version: 1
});

const richText = (...children: Array<object>): string =>
  JSON.stringify({
    root: {
      children,
      direction: 'ltr',
      format: '',
      indent: 0,
      type: 'root',
      version: 1
    }
  });

const paragraph = (text?: string): string => richText(block(text));

const initialize = (description: {
  content?: string;
  enabled: boolean;
}): HTMLElement =>
  render(
    <div data-testid="widget">
      <GenericText panelOptions={{ description }} />
    </div>
  ).getByTestId('widget');

describe('Generic text widget', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('displays the text when the description is enabled and filled', async () => {
    initialize({ content: paragraph('Section title'), enabled: true });

    expect(await screen.findByText('Section title')).toBeVisible();
  });

  it('displays the text when it follows an empty line', async () => {
    initialize({
      content: richText(block(), block('Section title')),
      enabled: true
    });

    expect(await screen.findByText('Section title')).toBeVisible();
  });

  it('renders nothing when the description is empty', () => {
    const widget = initialize({ content: paragraph(), enabled: true });

    expect(widget).toBeEmptyDOMElement();
  });

  it('renders nothing when the description only holds blank lines', () => {
    const widget = initialize({
      content: richText(block('   '), block(), block('\t')),
      enabled: true
    });

    expect(widget).toBeEmptyDOMElement();
  });

  it('renders nothing when the description has no content', () => {
    const widget = initialize({ enabled: true });

    expect(widget).toBeEmptyDOMElement();
  });

  it('renders nothing when the description is disabled', () => {
    const widget = initialize({
      content: paragraph('Section title'),
      enabled: false
    });

    expect(widget).toBeEmptyDOMElement();
    expect(screen.queryByText('Section title')).not.toBeInTheDocument();
  });

  it('does not clip the heading of a one row high widget', async () => {
    render(
      <div style={{ height: rowHeight, width: 600 }}>
        <DashboardLayout.Item header={<div style={{ height: 36 }} />} id="text">
          {[
            // Mirrors the scrollable content of a dashboard panel.
            <div
              data-testid="panel-content"
              key="content"
              style={{ height: '100%', overflow: 'auto' }}
            >
              <GenericText
                panelOptions={{
                  description: {
                    content: richText(block('Section title', 'h3')),
                    enabled: true
                  }
                }}
              />
            </div>
          ]}
        </DashboardLayout.Item>
      </div>
    );

    const heading = (await screen.findByText('Section title')).closest('h3');
    const panelContent = screen.getByTestId('panel-content');

    expect(heading?.getBoundingClientRect().top).toBeGreaterThanOrEqual(
      panelContent.getBoundingClientRect().top
    );
    expect(panelContent.scrollTop).toBe(0);
  });
});
