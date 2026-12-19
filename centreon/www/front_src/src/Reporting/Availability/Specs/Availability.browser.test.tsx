import Groups from './Availability.Groups';
import Hosts from './Availability.Hosts';
import Period from './Availability.Period';
import Services from './Availability.Services';

describe('Reporting > Availability: ', () => {
  beforeEach(() => {
    expect.hasAssertions();
  });

  Hosts();
  Services();
  Groups();
  Period();
});
