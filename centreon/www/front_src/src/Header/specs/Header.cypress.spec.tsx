import HeaderHostsSpecs from './Header.hosts';
import HeaderPollers from './Header.poller';
import HeaderServicesSpecs from './Header.services';
import HeaderUserMenu from './Header.usermenu';
import { initialize } from './Header.utils';

describe('Header', () => {
  it('renders all top menus items', () => {
    initialize();
    cy.viewport(1024, 300);
    cy.findByRole('link', { name: 'Services', timeout: 10000 }).should(
      'be.visible'
    );
    cy.findByRole('link', { name: 'Hosts', timeout: 10000 }).should(
      'be.visible'
    );
    cy.findByRole('button', { name: 'Pollers', timeout: 10000 }).should(
      'be.visible'
    );
    cy.get('[aria-label="Profile"]', { timeout: 10000 }).should('be.visible');
    cy.makeSnapshot();
  });

  it('marks the top bar as the anchor of the Pendo guides', () => {
    initialize();
    cy.get('header[data-plg-header]').should('have.length', 1);
  });

  it('modify layout when viewport width is smaller than 769px', () => {
    initialize();
    cy.viewport(768, 300);
    cy.findByRole('link', { name: 'Services', timeout: 10000 }).should(
      'be.visible'
    );
    cy.findByRole('link', { name: 'Hosts', timeout: 10000 }).should(
      'be.visible'
    );
    cy.findByRole('button', { name: 'Pollers', timeout: 10000 }).should(
      'be.visible'
    );
    cy.get('[aria-label="Profile"]', { timeout: 10000 }).should('be.visible');
    cy.makeSnapshot();
  });

  it('modify layout when viewport width is smaller than 600 px', () => {
    initialize();
    cy.viewport(599, 300);
    cy.findByRole('link', { name: 'Services', timeout: 10000 }).should(
      'be.visible'
    );
    cy.findByRole('link', { name: 'Hosts', timeout: 10000 }).should(
      'be.visible'
    );
    cy.findByRole('button', { name: 'Pollers', timeout: 10000 }).should(
      'be.visible'
    );
    cy.get('[aria-label="Profile"]', { timeout: 10000 }).should('be.visible');
    cy.makeSnapshot();
  });

  HeaderPollers();
  HeaderServicesSpecs();
  HeaderHostsSpecs();
  HeaderUserMenu();
});
