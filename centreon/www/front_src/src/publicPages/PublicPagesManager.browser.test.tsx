import { federatedModulesAtom } from '@centreon/ui-context';

import { render } from '@test-setup/render';
import { screen } from '@testing-library/react';
import i18next from 'i18next';
import { createStore, Provider } from 'jotai';
import { initReactI18next } from 'react-i18next';
import { MemoryRouter } from 'react-router';

import type { FederatedModule } from '../federatedModules/models';
import PublicPagesManager from './PublicPagesManager';
import {
  labelPageCannotBeLoaded,
  labelSomethingWentWrong
} from './translatedLabels';

const translatedPageCannotBeLoaded = 'La page ne peut pas être chargée';
const translatedSomethingWentWrong = "Oups, quelque chose s'est mal passé";

const brokenModule = {
  federatedPages: [
    { component: './Playlist', route: '/home/dashboards/playlists/:id' }
  ],
  moduleFederationName: 'brokenPlaylists',
  moduleName: 'broken-playlists',
  remoteEntry: 'remoteEntry.0123.js'
} as unknown as FederatedModule;

describe('Public pages', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  it('tells in the language of the user that the page of a module cannot be loaded', async () => {
    await i18next.use(initReactI18next).init({
      lng: 'fr',
      nsSeparator: false,
      resources: {
        fr: {
          translation: {
            [labelPageCannotBeLoaded]: translatedPageCannotBeLoaded,
            [labelSomethingWentWrong]: translatedSomethingWentWrong
          }
        }
      }
    });
    Object.assign(window, {
      brokenPlaylists: { get: () => Promise.reject(new Error('Broken module')) }
    });
    const store = createStore();
    store.set(federatedModulesAtom, [brokenModule]);

    render(
      <Provider store={store}>
        <MemoryRouter initialEntries={['/public/dashboards/playlists/hash']}>
          <PublicPagesManager />
        </MemoryRouter>
      </Provider>
    );

    // The page loads three files in a row first.
    expect(
      await screen.findByText(
        translatedPageCannotBeLoaded,
        {},
        { timeout: 5000 }
      )
    ).toBeVisible();
    expect(screen.getByText(translatedSomethingWentWrong)).toBeVisible();
  });
});
