import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router';

import useResourceStatusLink from './useResourceStatusLink';

const Link = ({ link }: { link: string }): JSX.Element => {
  const { href } = useResourceStatusLink({ linkToResourceStatus: link });

  return <span data-testid="href">{href ?? 'none'}</span>;
};

describe('Resources Status link of a widget', () => {
  [
    'https://example.com/',
    'mailto:admin@example.com',
    '//example.com/',
    '/\\example.com/'
  ].forEach((link) => {
    it(`does not offer a link outside the app: ${link}`, () => {
      render(
        <MemoryRouter>
          <Link link={link} />
        </MemoryRouter>
      );

      expect(screen.getByTestId('href')).toHaveTextContent('none');
    });
  });
});
