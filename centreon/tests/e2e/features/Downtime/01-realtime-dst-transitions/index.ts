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
  transitionDay,
  wallClockPickerDate
} from '../common';

interface ResolvedService {
  hostId: number;
  serviceId: number;
}

let service: ResolvedService;
let appliedKey: string;

// The case's wall-clock times are typed as they read in the form of the
// Downtimes page, in the Europe/Paris timezone of the user: the page sends them
// with their offset. The form resolves a repeated wall-clock time (fall back)
// to its first occurrence, and moves a skipped one (spring forward) an hour
// later: the expected windows say so.
const applyRealtimeDowntime = (key: string): void => {
  appliedKey = key;
  const { transition, start, end, expected } = realtimeCases[key];
  const day = transitionDay(transition);

  scheduleDowntimeThroughForm({
    end: wallClockPickerDate(day, end),
    hostId: service.hostId,
    serviceId: service.serviceId,
    // the picker shows a skipped time resolved, as it will be scheduled
    shownEnd: expected ? wallClockPickerDate(day, expected.end) : undefined,
    shownStart: expected ? wallClockPickerDate(day, expected.start) : undefined,
    start: wallClockPickerDate(day, start)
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
  'a realtime downtime starting at a non-existent spring-forward time is applied',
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
    // The listing's rows have no box of their own (display: contents): their
    // text is what shows.
    cy.contains('tr, [role="row"]', centralHost)
      .contains(centralHost)
      .should('be.visible');
  }
);

afterEach(() => {
  cy.stopContainers();
});
