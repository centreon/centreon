import type { Action } from '@centreon/e2e-config/cypress/e2e/commands/aclActions';

interface LinkMenuToGroupProps {
  aclGroupName: string;
  aclMenuName: string;
}

Cypress.Commands.add(
  'addAclMenuToAclGroup',
  ({ aclGroupName, aclMenuName }: LinkMenuToGroupProps) => {
    return cy.executeActionViaClapi({
      bodyContent: {
        action: 'ADDMENU',
        object: 'ACLGROUP',
        values: `${aclGroupName};${aclMenuName}`
      }
    });
  }
);

interface Credentials {
  login: string;
  password: string;
}

Cypress.Commands.add(
  'loginByCredentials',
  ({ login, password }: Credentials) => {
    return cy
      .request({
        body: {
          login,
          password
        },
        method: 'POST',
        url: '/centreon/authentication/providers/configurations/local'
      })
      .visit(`${Cypress.config().baseUrl}`)
      .wait('@getNavigationList');
  }
);

type AclActionType = {
  aclGroups: Array<string>;
  actions: Array<Action>;
  description: string;
  name: string;
};

Cypress.Commands.add(
  'executeActionOnIframe',
  (
    textToFind: string,
    action: (body: JQuery<HTMLElement>) => void,
    retryAttempts: number,
    retryDelay: number
  ) => {
    const attempt = (iframe): Promise<boolean> => {
      return new Cypress.Promise((resolve) => {
        const Body = iframe.contents().find('body');
        const containsText = Body.text().includes(textToFind);
        if (containsText) {
          action(Body);
          resolve(true);
        } else {
          resolve(false);
        }
      });
    };

    const attemptWithRetry = (attemptNumber): Cypress.Chainable => {
      cy.wrap(`Attempt number ${attemptNumber}`);
      if (attemptNumber > retryAttempts) {
        throw new Error(`The ${textToFind} not found in the iframe body`);
      }

      return cy.get('iframe#main-content').then((iframe) => {
        return attempt(iframe).then((found) => {
          if (!found) {
            return new Cypress.Promise((resolve) => {
              setTimeout(() => {
                resolve(attemptWithRetry(attemptNumber + 1));
              }, retryDelay);
            });
          }
        });
      });
    };

    cy.wrap(null).then(() => attemptWithRetry(1));
  }
);

interface LinkActionToGroupProps {
  aclActionName: string;
  aclGroupName: string;
}

Cypress.Commands.add(
  'addAclActionToAclGroup',
  ({ aclGroupName, aclActionName }: LinkActionToGroupProps) => {
    return cy.executeActionViaClapi({
      bodyContent: {
        action: 'ADDACTION',
        object: 'ACLGROUP',
        values: `${aclGroupName};${aclActionName}`
      }
    });
  }
);

interface LinkResourceToGroupProps {
  aclGroupName: string;
  aclResourceName: string;
}

Cypress.Commands.add(
  'addAclResourceToAclGroup',
  ({ aclGroupName, aclResourceName }: LinkResourceToGroupProps) => {
    return cy.executeActionViaClapi({
      bodyContent: {
        action: 'ADDRESOURCE',
        object: 'ACLGROUP',
        values: `${aclGroupName};${aclResourceName}`
      }
    });
  }
);

declare global {
  // biome-ignore lint/style/noNamespace: false positive
  namespace Cypress {
    interface Chainable {
      addAclActionToAclGroup: (
        props: LinkActionToGroupProps
      ) => Cypress.Chainable;
      addAclMenuToAclGroup: (props: LinkMenuToGroupProps) => Cypress.Chainable;
      addAclResourceToAclGroup: (
        props: LinkResourceToGroupProps
      ) => Cypress.Chainable;
      executeActionOnIframe: (
        textToFind: string,
        action: (body: JQuery<HTMLElement>) => void,
        retryAttempts: number,
        retryDelay: number
      ) => Cypress.Chainable;
      loginByCredentials: (props: Credentials) => Cypress.Chainable;
    }
  }
}

export type { AclActionType, Action };
