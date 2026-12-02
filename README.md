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

**Fleetbase 0.9.0 or later**, the release with the new Extensions registry. The
extension requires `fleetbase/core-api` `^2.0`. Fleetbase 0.8.x and earlier,
including v0.7 and its core-api 1.x, are not supported on this branch; `main`
is the line for 0.8. PHP `^8.2` and Node `>= 22` are also required; see
[docs/SETUP.md](docs/SETUP.md#requirements).

## Quick start

Fleetbase 0.9 installs an extension from the Extensions registry without
rebuilding the console: the API installs the Composer package, and the console
mounts the extension's prebuilt engine at boot. Open Extensions in the console
and choose Install, or from the Fleetbase directory run the Fleetbase CLI 2:

```bash
flb install @unchartedwaters/extended-service-rates-engine
```

The installer only adds the packages. From the Fleetbase API directory, run
`php artisan migrate --force` and `php artisan fleetbase:create-permissions`
(both are part of Fleetbase's `api/deploy.sh`), then reload the console.

An administrator then gives the `extended-service-rates` permissions to roles or
users in the console's IAM settings. Extended Service Rates appears in the console header,
or under its "⋯" menu when the header is full.

The rest of setup, including the permissions, is in
[docs/SETUP.md](docs/SETUP.md).

## What this release contains

- The profile format and its checks: every problem is found before a profile
  is saved, with the path of the value and a translated message.
- The pricing engine: a plain PHP class that prices one order from a profile,
  a customer's overrides, the dated changes in effect and the chosen rate list
  row, in exact arithmetic, into invoice lines with quantities and unit
  amounts.
- The tables that store profiles and their versions, customers, rate lists and
  dated changes, and the console's **Extended Service Rates** page: profiles and their
  versions, the profile editor, subtotal fees and their dated changes, each
  customer's overrides (read-only) and rate lists (rows can be edited, imported
  and exported), and a quote preview.
- Console endpoints to list, add and remove an order's manual charges, priced
  by the engine's rules and stored with the charge.
- Tests for every rule, and the worked examples priced end to end.

Pricing orders as they are made, and the order form and order details
screens, arrive in later releases.

## How it fits with Service Rates

Fleetbase already has Service Rates, its built-in pricing structures. Extended
Service Rates adds to them; it does not replace them.

- An order priced by this extension appears in the quote list as "Extended
  Service Rates", next to the built-in Service Rates.
- A company has one default profile. Customers on it are priced from it.
- A customer can be an exception: put on another profile, or given overrides
  and a rate list of their own.
- When someone explicitly picks a built-in Service Rate, that pick always wins
  and the extension does not price the order.
- Inside a profile, the way the main delivery charge is worked out is called a
  rate method, so it is not confused with Fleetbase's Service Rates.

## Documentation

- [Profile format](docs/profile-format.md): the profile's JSON, how each rule
  prices an order, overrides, dated changes, limits and errors.
- [Pricing engine](docs/pricing-engine.md): how to call the engine and read
  its quote, with an example.
- [Holiday calendars](docs/holidays.md): filling holiday lists by country and
  state or province, and adding a country.
- [Setup](docs/SETUP.md): requirements, install and publishing.
- [Contributing](CONTRIBUTING.md): development setup, tests and conventions.

## License

AGPL-3.0-or-later. See [LICENSE.md](LICENSE.md).
