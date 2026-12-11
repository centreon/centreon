// @ts-nocheck
// TODO: re-enable type-check after fixing this file
import { PageSkeleton, useFullscreen } from '@centreon/ui';

import { useAtomValue } from 'jotai';
import { equals, includes, isNil, replace } from 'ramda';
import { useEffect, useState } from 'react';
import { useLocation, useNavigate } from 'react-router';

import navigationAtom from '../../Navigation/navigationAtoms';
import {
  getReactRedirection,
  isRedirectedLegacyPage
} from './getReactRedirection';

const LegacyRoute = (): JSX.Element => {
  const [loading, setLoading] = useState(true);
  const location = useLocation();
  const navigate = useNavigate();

  const { toggleFullscreen } = useFullscreen();

  const handleHref = (event): void => {
    const { href } = event.detail;

    window.history.pushState(null, href, href);
  };

  const load = (): void => {
    setLoading(false);

    // each page the iframe loads is a new document: the shortcut is listened to on each
    document
      .getElementById('main-content')
      ?.contentWindow?.addEventListener('keypress', toggle, false);

    document
      .getElementById('main-content')
      ?.contentWindow?.document.querySelectorAll('a')
      .forEach((element) => {
        element.addEventListener(
          'click',
          (e) => {
            const href = (e.target as HTMLLinkElement).getAttribute('href');
            const target = (e.target as HTMLLinkElement).getAttribute('target');

            if (equals(target, '_blank')) {
              return;
            }

            e.preventDefault();

            if (isNil(href)) {
              return;
            }

            const formattedHref = replace('./', '', href);

            if (
              equals(formattedHref, '#') ||
              !formattedHref.match(/^main.php/)
            ) {
              return;
            }

            navigate(`/${formattedHref}`, { replace: true });
          },
          { once: true }
        );
      });
  };

  const toggle = (event: KeyboardEvent): void => {
    if (
      includes(
        document.getElementById('main-content')?.contentWindow?.document
          .activeElement?.tagName,
        ['INPUT', 'TEXTAREA']
      ) ||
      equals(
        document
          .getElementById('main-content')
          ?.contentWindow?.document.activeElement?.getAttribute(
            'contenteditable'
          ),
        'true'
      ) ||
      !equals(event.code, 'KeyF')
    ) {
      return;
    }

    toggleFullscreen(document.querySelector('body'));
  };

  useEffect(() => {
    window.addEventListener('react.href.update', handleHref, false);

    return () => {
      window.removeEventListener('react.href.update', handleHref);
      document
        .getElementById('main-content')
        ?.contentWindow?.removeEventListener('keypress', toggle);
    };
  }, []);

  const { search, hash } = location;

  // A legacy link to a page rewritten in React goes to its React route, with its parameters. The menu, which the user's
  // ACLs filter, tells the route and whether the user may open it.
  const navigation = useAtomValue(navigationAtom);
  const isRedirectedPage = isRedirectedLegacyPage(search || '');
  const reactRedirection =
    isRedirectedPage && navigation
      ? getReactRedirection({ menu: navigation.result, search: search || '' })
      : null;

  useEffect(() => {
    if (reactRedirection) {
      navigate(reactRedirection, { replace: true });
    }
  }, [reactRedirection]);

  const params = (search || '') + (hash || '');

  // only a page rewritten in React waits for the menu, which tells whether the user may open it
  if ((isRedirectedPage && !navigation) || reactRedirection) {
    return <PageSkeleton />;
  }

  return (
    <>
      {loading && <PageSkeleton />}
      <iframe
        frameBorder="0"
        id="main-content"
        name="main-content"
        onLoad={load}
        scrolling="yes"
        src={`./main.get.php${params}`}
        style={{ height: '100%', width: '100%' }}
        title="Main Content"
      />
    </>
  );
};

export default LegacyRoute;
