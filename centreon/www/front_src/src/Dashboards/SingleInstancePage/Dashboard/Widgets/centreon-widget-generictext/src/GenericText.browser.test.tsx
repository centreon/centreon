import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';

import GenericText from '.';

const paragraph = (text?: string): string =>
  JSON.stringify({
    root: {
      children: [
        {
          children: text
            ? [
                {
                  detail: 0,
                  format: 0,
                  mode: 'normal',
                  style: '',
                  text,
                  type: 'text',
                  version: 1
                }
              ]
            : [],
          direction: 'ltr',
          format: '',
          indent: 0,
          type: 'paragraph',
          version: 1
        }
      ],
      direction: 'ltr',
      format: '',
      indent: 0,
      type: 'root',
      version: 1
    }
  });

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

  it('renders nothing when the description is empty', () => {
    const widget = initialize({ content: paragraph(), enabled: true });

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
});
