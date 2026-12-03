# Overview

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
