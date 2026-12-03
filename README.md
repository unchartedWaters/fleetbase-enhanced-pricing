# Fleetbase Extended Service Rates

Extended Service Rates is a [Fleetbase](https://www.fleetbase.io) extension that
prices Fleet-Ops orders from profiles. A profile describes a
business's products, rate methods, fees, subtotal fees and manual charges as
configuration. Each customer can have their own rate lists and overrides, and
any global value can change on a date set ahead of time.

The extension names no business's products. Every product, rate method and fee
is configuration, so the same code prices a courier, a moving company or a
rental business.

## Requirements

**Fleetbase 0.8.1 or later.** The extension requires `fleetbase/core-api`
`^2.0`, and its compatibility workflow last passed on Fleetbase v0.8.3.
Fleetbase v0.7 and earlier use core-api 1.x, so Composer refuses to install
the extension there. PHP `^8.2` and Node `>= 22` are also required; see
[docs/SETUP.md](docs/SETUP.md#requirements).

## Quick start

From the Fleetbase directory, install the extension from the Fleetbase
registry:

```bash
flb install @unchartedwaters/extended-service-rates-engine
```

`flb install` only adds the packages. From the Fleetbase API directory, run
`php artisan migrate --force` and `php artisan fleetbase:create-permissions`
(both are part of Fleetbase's `api/deploy.sh`), then rebuild or restart the
console so it includes the engine.

An administrator then gives the `extended-service-rates` permissions to roles or
users in the console's IAM settings. Extended Service Rates appears in the console header,
or under its "⋯" menu when the header is full.

The rest of setup, including the permissions, is in
[docs/SETUP.md](docs/SETUP.md).

## Documentation

- [Profile format](docs/profile-format.md): the profile's JSON, how each rule
  prices an order, overrides, dated changes, limits and errors.
- [Pricing engine](docs/pricing-engine.md): how to call the engine and read
  its quote, with an example.
- [Holiday calendars](docs/holidays.md): filling holiday lists by country and
  state or province, and adding a country.
- [Overview](docs/overview.md): what this release contains, and how it fits with
  Fleetbase's Service Rates.
- [Setup](docs/SETUP.md): requirements, install and publishing.
- [Contributing](CONTRIBUTING.md): development setup, tests and conventions.

## License

AGPL-3.0-or-later. See [LICENSE.md](LICENSE.md).
