import { Given, Then, When } from '@badeball/cypress-cucumber-preprocessor';
import { INTERCEPTORS } from 'fixtures/shared/constants/interceptors';
import { PAGES } from 'fixtures/shared/constants/pages';

import {
  centralHost,
  expectedSeconds,
  latestDowntimeQuery,
  monitoredServiceQuery,
  realtimeCases,
  scheduleDowntimeThroughForm,
  transitionDay
} from '../common';

interface ResolvedService {
  hostId: number;
  serviceId: number;
  serviceDescription: string;
}

let service: ResolvedService;
let appliedKey: string;

// The case's wall-clock times are typed in the form of the Downtimes page, in
// the Europe/Paris timezone of the user: the page sends them with their offset.
// The form resolves a repeated wall-clock time (fall back) to its first
// occurrence, for the start as for the end: both are resolved 'earlier'.
const applyRealtimeDowntime = (key: string): void => {
  appliedKey = key;
  const { transition, start, end } = realtimeCases[key];
  const day = transitionDay(transition);

  scheduleDowntimeThroughForm({
    end: expectedSeconds(day, end, 'earlier'),
    hostId: service.hostId,
    name: `${centralHost} / ${service.serviceDescription}`,
    serviceId: service.serviceId,
    start: expectedSeconds(day, start, 'earlier')
  });
};

beforeEach(() => {
  cy.startContainers();

  // loginByTypeOfUser waits on this alias, so it must be registered up front.
  cy.intercept({ method: 'GET', url: INTERCEPTORS.api.navigation_list }).as(
    'getNavigationList'
  );
});

// NB: the slash in "Europe/Paris" must be escaped — in a Cucumber Expression an
// unescaped "/" means alternation, so the literal step text would never match.
Given('a user logged in with the Europe\\/Paris timezone', () => {
  cy.executeActionViaClapi({
    bodyContent: {
      action: 'SETPARAM',
      object: 'CONTACT',
      values: 'admin;timezone;Europe/Paris'
    }
  });
  cy.loginByTypeOfUser({ jsonName: 'admin', loginViaApi: true });
});

Given('a passive service is monitored', () => {
  // reuse the first monitored service of the central host from the dataset
  cy.requestOnDatabase({
    database: 'centreon',
    query: monitoredServiceQuery()
  }).then(([rows]) => {
    expect(
      rows.length,
      'expected at least one active service on the central host'
    ).to.be.greaterThan(0);

    service = {
      hostId: Number(rows[0].host_id),
      serviceDescription: String(rows[0].service_description),
      serviceId: Number(rows[0].service_id)
    };
  });
});

When(
  'a realtime downtime covering the whole spring-forward day is applied',
  () => applyRealtimeDowntime('fullSpring')
);
When('a realtime downtime covering the whole fall-back day is applied', () =>
  applyRealtimeDowntime('fullFall')
);
When(
  'a realtime downtime starting at the non-existent spring-forward time is applied',
  () => applyRealtimeDowntime('nonExistentStart')
);
When('a realtime downtime fully inside the spring-forward gap is applied', () =>
  applyRealtimeDowntime('insideGap')
);

Then(
  'the scheduled downtime matches the expected start, end and duration',
  () => {
    const { transition, expected } = realtimeCases[appliedKey];
    if (expected === null) {
      throw new Error(`Case '${appliedKey}' has no expected scheduled window`);
    }
    const day = transitionDay(transition);
    const expectedStart = expectedSeconds(day, expected.start);
    const expectedEnd = expectedSeconds(day, expected.end);

    cy.waitUntil(
      () =>
        cy
          .requestOnDatabase({
            database: 'centreon_storage',
            query: latestDowntimeQuery(service.hostId, service.serviceId)
          })
          .then(([rows]) => {
            if (rows.length === 0) return false;
            const start = Number(rows[0].start_time);
            const end = Number(rows[0].end_time);

            return (
              start === expectedStart &&
              end === expectedEnd &&
              end - start === expected.durationSeconds
            );
          }),
      {
        errorMsg:
          'Scheduled downtime does not match expected start/end/duration',
        timeout: 60000
      }
    );

    // UI check: the scheduled downtime is visible in the monitoring list, a
    // React page whose listing is in the page, not in a legacy iframe.
    cy.visit(PAGES.monitoring.downtimes);
    cy.contains('tr, [role="row"]', centralHost).should('be.visible');
  }
);

Then('the downtime is not scheduled', () => {
  // A window fully inside the spring-forward gap is rejected at the form's
  // timestamp conversion: no SCHEDULE command is ever emitted, so the rejection
  // is verified by the absence in DB and in the UI list (not via the engine log).
  cy.requestOnDatabase({
    database: 'centreon_storage',
    query: latestDowntimeQuery(service.hostId, service.serviceId)
  }).then(([rows]) => {
    expect(
      rows.length,
      'no downtime should be scheduled inside the DST gap'
    ).to.eq(0);
  });

  // UI check: the monitoring list confirms nothing was scheduled.
  cy.visit(PAGES.monitoring.downtimes);
  cy.contains('No downtime scheduled').should('be.visible');
});

afterEach(() => {
  cy.stopContainers();
});
